<?php

declare(strict_types=1);

namespace Dotclear\Helper\WebAuthn\Util {
    use Dotclear\Tests\Helper\WebAuthn\Ed25519Test;

    // Allow to simulate a server without Sodium or without OpenSSL Ed25519 support

    function function_exists(string $name): bool
    {
        return !in_array($name, Ed25519Test::$missing, true) && \function_exists($name);
    }

    function defined(string $name): bool
    {
        return !in_array($name, Ed25519Test::$missing, true) && \defined($name);
    }
}

namespace Dotclear\Tests\Helper\WebAuthn {
    use Dotclear\Helper\WebAuthn\Attestation\Format\Packed;
    use Dotclear\Helper\WebAuthn\Exception\AttestationException;
    use Dotclear\Helper\WebAuthn\Util\ByteBuffer;
    use Dotclear\Helper\WebAuthn\Util\Ed25519;
    use Dotclear\Interface\Helper\WebAuthn\Attestation\AuthenticatorInterface;
    use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
    use PHPUnit\Framework\TestCase;

    #[RunTestsInSeparateProcesses]
    class Ed25519Test extends TestCase
    {
        private const SODIUM = 'sodium_crypto_sign_verify_detached';

        private const OPENSSL = 'OPENSSL_KEYTYPE_ED25519';

        // Test vector 2 of RFC 8032 (section 7.1)
        private const KEY = '3d4017c3e843895a92b70aa74d1b7ebc9c982ccf2ec4968cc0cd55f12af4660c';

        private const MESSAGE = "\x72";

        private const SIGNATURE = '92a009a9f0d4cab8720e820b5f642540a2b27b5416503f8fb3762223ebdb69da085ac1e43e15996e458f3613d0f11d8c387b2eaeb4302aeeb00d291612bb0c00';

        /**
         * Functions and constants to hide.
         *
         * @var string[]
         */
        public static array $missing = [];

        private function pem(): string
        {
            return "-----BEGIN PUBLIC KEY-----\n"
                . base64_encode("\x30\x2a\x30\x05\x06\x03\x2b\x65\x70\x03\x21\x00" . hex2bin(self::KEY)) . "\n"
                . "-----END PUBLIC KEY-----\n";
        }

        private function checkVerify(): void
        {
            $signature = (string) hex2bin(self::SIGNATURE);

            $this->assertTrue(Ed25519::isSupported());
            $this->assertTrue(Ed25519::verify(self::MESSAGE, $signature, $this->pem()));
            $this->assertFalse(Ed25519::verify('other', $signature, $this->pem()));
            $this->assertFalse(Ed25519::verify(self::MESSAGE, strrev($signature), $this->pem()));
            $this->assertFalse(Ed25519::verify(self::MESSAGE, 'short', $this->pem()));
            $this->assertFalse(Ed25519::verify(self::MESSAGE, $signature, 'not-a-key'));
        }

        public function testVerifyWithSodium(): void
        {
            if (!\function_exists(self::SODIUM)) {
                $this->markTestSkipped('Sodium is not available');
            }

            self::$missing = [self::OPENSSL];
            $this->checkVerify();
        }

        public function testVerifyWithOpenssl(): void
        {
            if (!\defined(self::OPENSSL)) {
                $this->markTestSkipped('OpenSSL Ed25519 keys require PHP 8.4+');
            }

            self::$missing = [self::SODIUM];
            $this->checkVerify();
        }

        public function testUnsupportedServerRejectsCleanly(): void
        {
            self::$missing = [self::SODIUM, self::OPENSSL];

            $this->assertFalse(Ed25519::isSupported());
            $this->assertFalse(Ed25519::verify(self::MESSAGE, (string) hex2bin(self::SIGNATURE), $this->pem()));

            $format = new Packed($this->createStub(AuthenticatorInterface::class));
            $this->expectException(AttestationException::class);
            $this->expectExceptionMessageIsOrContains('unsupported alg: -8');
            $format->initFormat(['attStmt' => ['alg' => -8, 'sig' => ByteBuffer::fromBinary('sig')]]);
        }

        public function testIsPublicKey(): void
        {
            $this->assertTrue(Ed25519::isPublicKey($this->pem()));
            $this->assertFalse(Ed25519::isPublicKey(''));

            $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
            $this->assertNotFalse($key);
            $details = openssl_pkey_get_details($key);
            $this->assertIsArray($details);
            $this->assertIsString($details['key']);
            $this->assertFalse(Ed25519::isPublicKey($details['key']));
        }
    }
}
