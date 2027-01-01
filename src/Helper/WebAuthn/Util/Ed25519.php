<?php

/**
 * @package     Dotclear
 *
 * @copyright   Olivier Meunier & Association Dotclear
 * @copyright   AGPL-3.0
 */
declare(strict_types=1);

namespace Dotclear\Helper\WebAuthn\Util;

/**
 * @brief   WebAuthn Ed25519 (EdDSA) signature helper.
 *
 * EdDSA has a built-in hash, so there is no digest algorithm to give for these signatures.
 *
 * @author  Jean-Christian Paul Denis
 * @since   2.41
 */
class Ed25519
{
    /**
     * DER prefix of an Ed25519 public key.
     *
     * 30        = der sequence
     * 2a        = length 42 byte
     * 30        = der sequence
     * 05        = length 5 byte
     * 06        = der OID
     * 03        = OID length 3 byte
     * 2b 65 70  = OID 1.3.101.112 curveEd25519 (EdDSA 25519 signature algorithm)
     * 03        = der bit string
     * 21        = length 33 byte
     * 00        = null padding
     * [...]     = 32 byte x-curve
     *
     * @var     string  DER_PREFIX
     */
    private const DER_PREFIX = "\x30\x2a\x30\x05\x06\x03\x2b\x65\x70\x03\x21\x00";

    /**
     * Check if the server can verify Ed25519 signatures.
     *
     * Sodium is used if available, as OpenSSL supports it only since PHP 8.4.
     */
    public static function isSupported(): bool
    {
        return function_exists('sodium_crypto_sign_verify_detached') || defined('OPENSSL_KEYTYPE_ED25519');
    }

    /**
     * Check if a public key is an Ed25519 one.
     *
     * @param   string  $public_key     The (PEM format) public key
     */
    public static function isPublicKey(string $public_key): bool
    {
        return self::getRawKey($public_key) !== '';
    }

    /**
     * Check if an Ed25519 signature is valid.
     *
     * @param   string  $data           The signed data
     * @param   string  $signature      The signature binary
     * @param   string  $public_key     The (PEM format) public key
     *
     * @return  bool    True on success, false on bad signature, on other type of key or if server does not support Ed25519
     */
    public static function verify(string $data, string $signature, string $public_key): bool
    {
        $raw = self::getRawKey($public_key);

        // An Ed25519 signature is always 64 bytes long (Sodium throws an exception on other lengths)
        if ($raw === '' || strlen($signature) !== 64) {
            return false;
        }

        if (function_exists('sodium_crypto_sign_verify_detached')) {
            return sodium_crypto_sign_verify_detached($signature, $data, $raw);
        }

        if (!self::isSupported()) {
            return false;
        }

        $key = openssl_pkey_get_public($public_key);

        return $key !== false && openssl_verify($data, $signature, $key, 0) === 1;
    }

    /**
     * Get the 32 bytes of an Ed25519 public key.
     *
     * @param   string  $public_key     The (PEM format) public key
     *
     * @return  string  The raw key, or an empty string if it is not an Ed25519 public key
     */
    private static function getRawKey(string $public_key): string
    {
        $parts = [];
        if (!(bool) preg_match('/BEGIN PUBLIC KEY\-+(?:\s|\n|\r)+([^\-]+)(?:\s|\n|\r)*\-+END PUBLIC KEY/i', $public_key, $parts)) {
            return '';
        }

        $der = (string) base64_decode($parts[1], true);

        return strlen($der) === 44 && str_starts_with($der, self::DER_PREFIX) ? substr($der, strlen(self::DER_PREFIX)) : '';
    }
}
