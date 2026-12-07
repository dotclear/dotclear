<?php

declare(strict_types=1);

namespace Dotclear\Tests\Core;

use ArrayObject;
use Dotclear\App;
use Dotclear\Core\Core;
use Dotclear\Core\Credential;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;

/**
 * Credential data encryption tests.
 *
 * Credential constructor requires a database connection,
 * the instance is created without it, only encryptData() and decryptData() are tested.
 */
class CredentialTest extends TestCase
{
    private const DATA = [
        'access_token'  => 'abc',
        'refresh_token' => 'déf',
        'expiry'        => 1234567890,
        'scope'         => ['read', 'write'],
    ];

    private function getCredential(): Credential
    {
        $credential = (new ReflectionClass(Credential::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty(Credential::class, 'core'))->setValue($credential, (new ReflectionProperty(Core::class, 'instance'))->getValue());

        return $credential;
    }

    /**
     * @return  ArrayObject<string, mixed>
     */
    private function getArrayObject(): ArrayObject
    {
        /** @var ArrayObject<string, mixed> */
        return new ArrayObject(self::DATA);
    }

    /**
     * Encrypt data exactly as Credential::encryptData() did before 2.41.
     *
     * @param   array<string, mixed>    $data
     */
    private function encryptLikeBefore(array $data): string
    {
        $config = App::config();
        $key    = hash($config->cryptAlgo(), $config->masterKey());
        $iv     = substr(hash($config->cryptAlgo(), $config->vendorName()), 0, 16);

        return base64_encode((string) openssl_encrypt((string) json_encode($data, JSON_UNESCAPED_SLASHES), 'aes-256-cbc', $key, 0, $iv));
    }

    public function testEncryptDecrypt(): void
    {
        $credential = $this->getCredential();
        $encrypted  = $credential->encryptData(self::DATA);

        $this->assertStringStartsWith(Credential::ENCRYPTION_PREFIX, $encrypted);
        $this->assertSame(self::DATA, $credential->decryptData($encrypted));
    }

    public function testEncryptArrayObject(): void
    {
        $credential = $this->getCredential();

        $this->assertSame(self::DATA, $credential->decryptData($credential->encryptData($this->getArrayObject())));
    }

    public function testEncryptedDataNeverRepeats(): void
    {
        $credential = $this->getCredential();
        $first      = $credential->encryptData(self::DATA);
        $second     = $credential->encryptData(self::DATA);

        $this->assertNotSame($first, $second);
        // Same plain text start must not give the same cipher text start (no fixed IV)
        $this->assertNotSame(substr($first, 0, 40), substr($second, 0, 40));
    }

    public function testAlteredDataIsRejected(): void
    {
        $credential = $this->getCredential();
        $raw        = (string) base64_decode(substr($credential->encryptData(self::DATA), strlen(Credential::ENCRYPTION_PREFIX)), true);

        // Flip one bit in nonce, tag and cipher text
        foreach ([0, 20, strlen($raw) - 1] as $position) {
            $altered            = $raw;
            $altered[$position] = chr(ord($altered[$position]) ^ 1);

            $this->assertSame([], $credential->decryptData(Credential::ENCRYPTION_PREFIX . base64_encode($altered)), 'Altered byte ' . $position);
        }
    }

    /**
     * @return  array<string, array{0: string}>
     */
    public static function dataProviderInvalidData(): array
    {
        return [
            'empty'          => [''],
            'prefix only'    => [Credential::ENCRYPTION_PREFIX],
            'invalid base64' => [Credential::ENCRYPTION_PREFIX . '@@@'],
            'too short'      => [Credential::ENCRYPTION_PREFIX . base64_encode(str_repeat('a', 28))],
            'not encrypted'  => ['not encrypted data'],
        ];
    }

    #[DataProvider('dataProviderInvalidData')]
    public function testInvalidData(string $data): void
    {
        $this->assertSame([], $this->getCredential()->decryptData($data));
    }

    public function testDataEncryptedBefore241IsStillReadable(): void
    {
        $legacy = $this->encryptLikeBefore(self::DATA);

        $this->assertStringStartsNotWith(Credential::ENCRYPTION_PREFIX, $legacy);
        $this->assertSame(self::DATA, $this->getCredential()->decryptData($legacy));
    }

    public function testScalarJsonGivesEmptyArray(): void
    {
        // A legacy plain value (no openssl) that is valid JSON but not an array
        $this->assertSame([], $this->getCredential()->decryptData(base64_encode('1')));
    }

    public function testEncryptionKeyIs256Bits(): void
    {
        $key = (new ReflectionMethod(Credential::class, 'getEncryptionKey'))->invoke($this->getCredential());

        $this->assertIsString($key);
        $this->assertSame(32, strlen($key));
    }
}
