<?php

declare(strict_types=1);

namespace Dotclear\Tests\Helper\WebAuthn;

use Dotclear\Helper\WebAuthn\Credentials\Option\AllowCredentialsOption;
use Dotclear\Helper\WebAuthn\Credentials\Option\AttestationFormatsOption;
use Dotclear\Helper\WebAuthn\Credentials\Option\AttestationOption;
use Dotclear\Helper\WebAuthn\Credentials\Option\AuthenticatorSelectionOption;
use Dotclear\Helper\WebAuthn\Credentials\Option\ChallengeOption;
use Dotclear\Helper\WebAuthn\Credentials\Option\ExcludeCredentialsOption;
use Dotclear\Helper\WebAuthn\Credentials\Option\ExtensionsOption;
use Dotclear\Helper\WebAuthn\Credentials\Option\PubKeyCredParamsOption;
use Dotclear\Helper\WebAuthn\Credentials\Option\RpOption;
use Dotclear\Helper\WebAuthn\Credentials\Option\TimeoutOption;
use Dotclear\Helper\WebAuthn\Credentials\Option\UserOption;
use Dotclear\Helper\WebAuthn\Type\AlgEnum;
use Dotclear\Helper\WebAuthn\Type\AttestationEnum;
use Dotclear\Helper\WebAuthn\Type\AttestationFormatsEnum;
use Dotclear\Helper\WebAuthn\Type\AuthenticatorAttachmentEnum;
use Dotclear\Helper\WebAuthn\Type\CredentialMethodEnum;
use Dotclear\Helper\WebAuthn\Type\ResidentKeyEnum;
use Dotclear\Helper\WebAuthn\Type\TransportsEnum;
use Dotclear\Helper\WebAuthn\Type\UserVerificationEnum;
use Dotclear\Helper\WebAuthn\Util\ByteBuffer;
use Dotclear\Interface\Helper\WebAuthn\Data\CredentialInterface;
use Dotclear\Interface\Helper\WebAuthn\Data\StoreInterface;
use Dotclear\Interface\Helper\WebAuthn\Util\ByteBufferInterface;
use PHPUnit\Framework\TestCase;
use stdClass;

class OptionTest extends TestCase
{
    /**
     * Check that a credentials list option is a list of objects, and return its first entry.
     */
    private function firstCredential(mixed $credentials): stdClass
    {
        $this->assertIsArray($credentials);
        $this->assertArrayHasKey(0, $credentials);
        $this->assertInstanceOf(stdClass::class, $credentials[0]);

        return $credentials[0];
    }

    /**
     * Check that a credentials list option is a list of objects with binary ids, and return these ids.
     *
     * @return list<string>
     */
    private function credentialIds(mixed $credentials): array
    {
        $this->assertIsArray($credentials);
        $ids = [];
        foreach ($credentials as $credential) {
            $this->assertInstanceOf(stdClass::class, $credential);
            $this->assertInstanceOf(ByteBufferInterface::class, $credential->id);
            $ids[] = $credential->id->getBinaryString();
        }

        return $ids;
    }

    public function testRelyingPartyAndUserOptions(): void
    {
        $rp = (new RpOption())->configure(['id' => ' example.test ', 'name' => ' Example ']);
        $this->assertSame('example.test', $rp->id());
        $this->assertSame('Example', $rp->name());
        $this->assertSame(hash('sha256', 'example.test', true), $rp->hash());

        $create = new stdClass();
        $rp->parseCredentialTypeOptions(CredentialMethodEnum::CREATE, $create);
        $this->assertInstanceOf(stdClass::class, $create->rp);
        $this->assertSame('example.test', $create->rp->id);
        $this->assertSame('Example', $create->rp->name);
        $get = new stdClass();
        $rp->parseCredentialTypeOptions(CredentialMethodEnum::GET, $get);
        $this->assertSame('example.test', $get->rpId);

        $buffer = new ByteBuffer();
        $user   = (new UserOption($buffer))->configure(['id' => 'user-id', 'name' => 'login', 'displayname' => 'User']);
        $args   = new stdClass();
        $user->parseCredentialTypeOptions(CredentialMethodEnum::CREATE, $args);
        $this->assertInstanceOf(stdClass::class, $args->user);
        $this->assertInstanceOf(ByteBufferInterface::class, $args->user->id);
        $this->assertSame('user-id', $args->user->id->getBinaryString());
        $this->assertSame('login', $args->user->name);
        $this->assertSame('User', $args->user->displayName);
        $get = new stdClass();
        $user->parseCredentialTypeOptions(CredentialMethodEnum::GET, $get);
        $this->assertObjectNotHasProperty('user', $get);

        $this->assertSame('', (new RpOption())->id());
        $this->assertSame('', (new UserOption($buffer))->name());
    }

    public function testCreationAndRequestOptionShapes(): void
    {
        $attestation = (new AttestationOption())->configure(['attestation' => AttestationEnum::DIRECT]);
        $args        = new stdClass();
        $attestation->parseCredentialTypeOptions(CredentialMethodEnum::CREATE, $args);
        $this->assertSame(AttestationEnum::DIRECT->value, $args->attestation);
        $defaultAttestation = new stdClass();
        (new AttestationOption())->configure()->parseCredentialTypeOptions(CredentialMethodEnum::CREATE, $defaultAttestation);
        $this->assertSame(AttestationEnum::NONE->value, $defaultAttestation->attestation);

        $formats = (new AttestationFormatsOption())->configure(['formats' => [AttestationFormatsEnum::NONE, 'invalid']]);
        $args    = new stdClass();
        $formats->parseCredentialTypeOptions(CredentialMethodEnum::CREATE, $args);
        $this->assertSame(['none'], $args->attestationFormats);
        $this->assertCount(count(AttestationFormatsEnum::cases()), (new AttestationFormatsOption())->formats());

        $selection = (new AuthenticatorSelectionOption())->configure([
            'resident_key' => ResidentKeyEnum::REQUIRED,
            'user_verification' => UserVerificationEnum::REQUIRED,
            'authenticator_attachment' => AuthenticatorAttachmentEnum::CROSSPLATFORM,
        ]);
        $this->assertTrue($selection->requireUserPresent());
        $this->assertTrue($selection->requireUserVerification());
        $args = new stdClass();
        $selection->parseCredentialTypeOptions(CredentialMethodEnum::CREATE, $args);
        $this->assertInstanceOf(stdClass::class, $args->authenticatorSelection);
        $this->assertSame('cross-platform', $args->authenticatorSelection->authenticatorAttachment);
        $this->assertTrue($args->authenticatorSelection->requireResidentKey);
        $get = new stdClass();
        $selection->parseCredentialTypeOptions(CredentialMethodEnum::GET, $get);
        $this->assertSame(UserVerificationEnum::REQUIRED->value, $get->userVerification);
        $defaultSelection = new AuthenticatorSelectionOption();
        $this->assertTrue($defaultSelection->requireUserPresent());
        $defaultArguments = new stdClass();
        $defaultSelection->parseCredentialTypeOptions(CredentialMethodEnum::CREATE, $defaultArguments);
        $this->assertInstanceOf(stdClass::class, $defaultArguments->authenticatorSelection);
        $this->assertObjectNotHasProperty('authenticatorAttachment', $defaultArguments->authenticatorSelection);

        $timeout = (new TimeoutOption())->configure(['timeout' => 12]);
        $args = new stdClass();
        $timeout->parseCredentialTypeOptions(CredentialMethodEnum::CREATE, $args);
        $this->assertSame(12000, $args->timeout);
        $defaultTimeout = (new TimeoutOption())->configure(['timeout' => 'bad']);
        $get = new stdClass();
        $defaultTimeout->parseCredentialTypeOptions(CredentialMethodEnum::GET, $get);
        $this->assertSame(TimeoutOption::DEFAULT_TIMEOUT * 1000, $get->timeout);
        foreach ([0 => TimeoutOption::DEFAULT_TIMEOUT, -5 => TimeoutOption::DEFAULT_TIMEOUT, 3600 => TimeoutOption::MAX_TIMEOUT] as $value => $expected) {
            $args = new stdClass();
            (new TimeoutOption())->configure(['timeout' => $value])->parseCredentialTypeOptions(CredentialMethodEnum::CREATE, $args);
            $this->assertSame($expected * 1000, $args->timeout);
        }

        $extensions = (new ExtensionsOption())->configure();
        $args = new stdClass();
        $extensions->parseCredentialTypeOptions(CredentialMethodEnum::CREATE, $args);
        $this->assertInstanceOf(stdClass::class, $args->extensions);
        $this->assertTrue($args->extensions->exts);
        $get = new stdClass();
        $extensions->parseCredentialTypeOptions(CredentialMethodEnum::GET, $get);
        $this->assertObjectNotHasProperty('extensions', $get);

        $params = (new PubKeyCredParamsOption())->configure();
        $args = new stdClass();
        $params->parseCredentialTypeOptions(CredentialMethodEnum::CREATE, $args);
        $this->assertIsArray($args->pubKeyCredParams);
        $this->assertContains(AlgEnum::RS256->value, array_column($args->pubKeyCredParams, 'alg'));
    }

    public function testChallengeAndCredentialLists(): void
    {
        $store  = $this->createMock(StoreInterface::class);
        $buffer = new ByteBuffer();
        $store->expects($this->once())->method('setChallenge')->with($this->callback(fn (ByteBufferInterface $challenge): bool => $challenge->getLength() === 9));
        $challenge = (new ChallengeOption($store, $buffer))->configure(['length' => 9]);
        $args      = new stdClass();
        $challenge->parseCredentialTypeOptions(CredentialMethodEnum::CREATE, $args);
        $this->assertInstanceOf(ByteBufferInterface::class, $args->challenge);
        $this->assertSame(9, $args->challenge->getLength());
        $this->assertTrue((new ChallengeOption($store, $buffer))->configure(['length' => '5'])->isConfigured());

        $credential = $this->createStub(CredentialInterface::class);
        $credential->method('credentialId')->willReturn('cred');
        $credential->method('transports')->willReturn([TransportsEnum::INTERNAL->value, TransportsEnum::HYBRID->value]);
        $store->method('getCredentials')->willReturn([$credential]);
        $allow = (new AllowCredentialsOption($store, $buffer))->configure(['credentials' => ['a', '', 3]]);
        $args  = new stdClass();
        $allow->parseCredentialTypeOptions(CredentialMethodEnum::GET, $args);
        $this->assertIsArray($args->allowCredentials);
        $this->assertCount(1, $args->allowCredentials);
        $this->assertSame(['a'], $this->credentialIds($args->allowCredentials));
        // Transports are unknown for credentials given by ID, browser tries all of them
        $this->assertObjectNotHasProperty('transports', $this->firstCredential($args->allowCredentials));
        $this->assertObjectNotHasProperty('allowCredentials', (object) []);

        $emptyCredential = $this->createStub(CredentialInterface::class);
        $userStore = $this->createMock(StoreInterface::class);
        $userStore->expects($this->once())->method('getCredentials')->with('', 'owner')->willReturn([$credential, $emptyCredential]);
        $allowForUser = (new AllowCredentialsOption($userStore, $buffer))->configure(['user_id' => 'owner']);
        $args = new stdClass();
        $allowForUser->parseCredentialTypeOptions(CredentialMethodEnum::GET, $args);
        $this->assertSame(['cred'], $this->credentialIds($args->allowCredentials));
        $this->assertSame(['internal', 'hybrid'], $this->firstCredential($args->allowCredentials)->transports);

        $user = $this->createStub(\Dotclear\Interface\Helper\WebAuthn\Credentials\Option\UserOptionInterface::class);
        $user->method('id')->willReturn('user');
        $store->method('getUser')->willReturn($user);
        $exclude = (new ExcludeCredentialsOption($store, $buffer))->configure();
        $args    = new stdClass();
        $exclude->parseCredentialTypeOptions(CredentialMethodEnum::CREATE, $args);
        $excluded = $this->firstCredential($args->excludeCredentials);
        $this->assertInstanceOf(ByteBufferInterface::class, $excluded->id);
        $this->assertSame('cred', $excluded->id->getBinaryString());
        $this->assertSame('public-key', $excluded->type);
        $this->assertSame(['internal', 'hybrid'], $excluded->transports);

        // Credential without known transports (created before 2.41)
        $oldCredential = $this->createStub(CredentialInterface::class);
        $oldCredential->method('credentialId')->willReturn('old');
        $oldCredential->method('transports')->willReturn([]);
        $oldStore = $this->createStub(StoreInterface::class);
        $oldStore->method('getUser')->willReturn($user);
        $oldStore->method('getCredentials')->willReturn([$oldCredential]);
        $args = new stdClass();
        (new ExcludeCredentialsOption($oldStore, $buffer))->configure()->parseCredentialTypeOptions(CredentialMethodEnum::CREATE, $args);
        $this->assertObjectNotHasProperty('transports', $this->firstCredential($args->excludeCredentials));
        $args = new stdClass();
        (new AllowCredentialsOption($oldStore, $buffer))->configure(['user_id' => 'user'])->parseCredentialTypeOptions(CredentialMethodEnum::GET, $args);
        $this->assertObjectNotHasProperty('transports', $this->firstCredential($args->allowCredentials));
    }
}
