<?php

declare(strict_types=1);

namespace Dotclear\Tests\Helper\WebAuthn;

use Dotclear\Helper\Container\Factories;
use Dotclear\Helper\WebAuthn\Credentials\Option\RpOption;
use Dotclear\Helper\WebAuthn\Data\Credential;
use Dotclear\Helper\WebAuthn\Data\Store;
use Dotclear\Helper\WebAuthn\Exception\ClientException;
use Dotclear\Helper\WebAuthn\Util\ByteBuffer;
use Dotclear\Helper\WebAuthn\WebAuthn;
use Dotclear\Helper\WebAuthn\WebAuthnContainer;
use Dotclear\Interface\Helper\WebAuthn\Credentials\Option\RpOptionInterface;
use Dotclear\Interface\Helper\WebAuthn\Data\CredentialInterface;
use Dotclear\Interface\Helper\WebAuthn\Data\StoreInterface;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

#[RunTestsInSeparateProcesses]
class WebAuthnChallengeTest extends TestCase
{
    private function webAuthn(): WebAuthn
    {
        $rp = (new RpOption())->configure(['id' => 'example.test', 'name' => 'Example']);

        Factories::addService(WebAuthnContainer::CONTAINER_ID, StoreInterface::class, ChallengeTestStore::class);
        Factories::addService(WebAuthnContainer::CONTAINER_ID, RpOptionInterface::class, fn (): RpOption => $rp);

        return new WebAuthn();
    }

    private function clientData(string $type, string $origin = 'https://example.test'): string
    {
        return json_encode([
            'type'      => $type,
            'challenge' => rtrim(strtr(base64_encode('nonce'), '+/', '-_'), '='),
            'origin'    => $origin,
        ], JSON_THROW_ON_ERROR);
    }

    public function testAssertionCanNotBeReplayed(): void
    {
        $webauthn = $this->webAuthn();

        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        $this->assertNotFalse($key);
        $details = openssl_pkey_get_details($key);
        $this->assertIsArray($details);

        // Synchronized passkeys always have a signature counter equal to zero
        ChallengeTestStore::$credentials = [(new Credential($webauthn->rpOption()))->newFromArray([
            'credentialId'        => 'credential',
            'credentialPublicKey' => $details['key'],
            'signatureCounter'    => 0,
        ])];

        $client        = $this->clientData('webauthn.get');
        $authenticator = hash('sha256', 'example.test', true) . "\x05" . pack('N', 0);
        openssl_sign($authenticator . hash('sha256', $client, true), $signature, $key, OPENSSL_ALGO_SHA256);
        $this->assertIsString($signature);

        $webauthn->store()->setChallenge(ByteBuffer::fromBinary('nonce'));
        $this->assertSame('user', $webauthn->processGet('credential', $client, $authenticator, $signature, 'user'));

        $this->expectException(ClientException::class);
        $this->expectExceptionMessage('invalid challenge');
        $webauthn->processGet('credential', $client, $authenticator, $signature, 'user');
    }

    public function testChallengeIsConsumedOnFailure(): void
    {
        $webauthn      = $this->webAuthn();
        $authenticator = hash('sha256', 'example.test', true) . "\x05" . pack('N', 0);

        foreach (['webauthn.get', 'webauthn.create'] as $type) {
            $webauthn->store()->setChallenge(ByteBuffer::fromBinary('nonce'));

            foreach (['http://example.test' => 'invalid origin', 'https://example.test' => 'invalid challenge'] as $origin => $message) {
                try {
                    if ($type === 'webauthn.get') {
                        $webauthn->processGet('', $this->clientData($type, $origin), $authenticator, '', '');
                    } else {
                        $webauthn->processCreate($this->clientData($type, $origin), '', '');
                    }

                    $this->fail('Request must be rejected');
                } catch (ClientException $exception) {
                    $this->assertSame($message, $exception->getMessage());
                }
            }
        }
    }
}

class ChallengeTestStore extends Store
{
    /** @var CredentialInterface[] */
    public static array $credentials = [];

    public function getCredentials(string $credential_id = '', string $user_id = ''): array
    {
        return self::$credentials;
    }
}
