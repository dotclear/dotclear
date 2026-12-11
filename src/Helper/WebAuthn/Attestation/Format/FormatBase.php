<?php

/**
 * @package     Dotclear
 *
 * @copyright   Olivier Meunier & Association Dotclear
 * @copyright   AGPL-3.0
 */
declare(strict_types=1);

namespace Dotclear\Helper\WebAuthn\Attestation\Format;

use Dotclear\Interface\Helper\WebAuthn\Attestation\AuthenticatorInterface;
use Dotclear\Interface\Helper\WebAuthn\Attestation\Format\FormatBaseInterface;
use stdClass;

/**
 * @brief   WebAuthn attestation format option helper.
 *
 * @author  Jean-Christian Paul Denis
 * @since   2.36
 */
abstract class FormatBase implements FormatBaseInterface
{
    /**
     * @var     string[]    $_x5c_chain
     */
    protected array $_x5c_chain = [];

    protected ?string $_x5c_tempFile = null;

    /**
     * @var     array<string,mixed>     $attestation
     */
    protected array $attestation;

    /**
     * @param   AuthenticatorInterface  $authenticator  The authenticatorData instance
     */
    public function __construct(
        protected AuthenticatorInterface $authenticator
    ) {
    }

    public function initFormat(array $attestation): void
    {
        $this->attestation = $attestation;
    }

    public function __destruct()
    {
        if ($this->_x5c_tempFile !== null && is_file($this->_x5c_tempFile)) {
            // Delete X.509 chain certificate file after use.
            unlink($this->_x5c_tempFile);
        }
    }

    public function getCertificateChain(): string
    {
        // Chain is built from attestation statement, it does not depend on root certificate validation
        return $this->_createX5cChainPem();
    }

    public function getCertificatePem(): string
    {
        // MUST be implemented by child class
        return '';
    }

    public function validateAttestation(string $clientDataHash): bool
    {
        // need to be overwritten
        return false;
    }

    public function validateRootCertificate(array $rootCas): bool
    {
        // need to be overwritten
        return false;
    }

    /**
     * Create a PEM encoded certificate with X.509 binary data.
     */
    protected function _createCertificatePem(string $x5c): string
    {
        return
            '-----BEGIN CERTIFICATE-----' . "\n" .
            chunk_split(base64_encode($x5c), 64, "\n") .
            '-----END CERTIFICATE-----' . "\n";
    }

    /**
     * Creates a PEM encoded chain file.
     */
    protected function _createX5cChainFile(): null|string
    {
        $content = $this->_createX5cChainPem();

        if ($content !== '') {
            $this->_x5c_tempFile = (string) tempnam(sys_get_temp_dir(), 'x5c_');
            if (file_put_contents($this->_x5c_tempFile, $content) !== false) {
                return $this->_x5c_tempFile;
            }
        }

        return null;
    }

    /**
     * Creates a PEM encoded chain, without self signed certificates.
     *
     * @since   2.41
     */
    protected function _createX5cChainPem(): string
    {
        $content = '';
        foreach ($this->_x5c_chain as $x5c) {
            $certInfo = openssl_x509_parse($this->_createCertificatePem($x5c));

            // check if certificate is self signed
            if (is_array($certInfo)
                && is_array($certInfo['issuer'])
                && is_array($certInfo['subject'])
            ) {
                $selfSigned = false;

                $subjectKeyIdentifier   = null;
                $authorityKeyIdentifier = null;

                if (is_array($certInfo['extensions'])
                    && isset($certInfo['extensions']['subjectKeyIdentifier'])
                    && is_string($certInfo['extensions']['subjectKeyIdentifier'])
                ) {
                    $subjectKeyIdentifier = $certInfo['extensions']['subjectKeyIdentifier'];
                }

                if (is_array($certInfo['extensions'])
                    && isset($certInfo['extensions']['authorityKeyIdentifier'])
                    && is_string($certInfo['extensions']['authorityKeyIdentifier'])
                ) {
                    $authorityKeyIdentifier = $certInfo['extensions']['authorityKeyIdentifier'];
                }

                if ($subjectKeyIdentifier !== null && str_starts_with($subjectKeyIdentifier, 'keyid:')) {
                    $subjectKeyIdentifier = substr($subjectKeyIdentifier, 6);
                }

                if ($authorityKeyIdentifier !== null && str_starts_with($authorityKeyIdentifier, 'keyid:')) {
                    $authorityKeyIdentifier = substr($authorityKeyIdentifier, 6);
                }

                if (($subjectKeyIdentifier !== null && $authorityKeyIdentifier === null)
                    || ($authorityKeyIdentifier !== null && $authorityKeyIdentifier === $subjectKeyIdentifier)
                ) {
                    $selfSigned = true;
                }

                if (!$selfSigned) {
                    $content .= "\n" . $this->_createCertificatePem($x5c) . "\n";
                }
            }
        }

        return $content;
    }

    /**
     * Returns the name and openssl key for provided cose number.
     */
    protected function _getCoseAlgorithm(int $coseNumber): null|stdClass
    {
        // https://www.iana.org/assignments/cose/cose.xhtml#algorithms
        $coseAlgorithms = [
            [
                'hash'    => 'SHA1',
                'openssl' => OPENSSL_ALGO_SHA1,
                'cose'    => [
                    -65535,  // RS1
                ]],

            [
                'hash'    => 'SHA256',
                'openssl' => OPENSSL_ALGO_SHA256,
                'cose'    => [
                    -257, // RS256
                    -37,  // PS256
                    -7,   // ES256
                    5,     // HMAC256
                ]],

            [
                'hash'    => 'SHA384',
                'openssl' => OPENSSL_ALGO_SHA384,
                'cose'    => [
                    -258, // RS384
                    -38,  // PS384
                    -35,  // ES384
                    6,     // HMAC384
                ]],

            [
                'hash'    => 'SHA512',
                'openssl' => OPENSSL_ALGO_SHA512,
                'cose'    => [
                    -259, // RS512
                    -39,  // PS512
                    -36,  // ES512
                    7,     // HMAC512
                ]],
        ];

        foreach ($coseAlgorithms as $coseAlgorithm) {
            if (in_array($coseNumber, $coseAlgorithm['cose'], true)) {
                $return          = new stdClass();
                $return->hash    = $coseAlgorithm['hash'];
                $return->openssl = $coseAlgorithm['openssl'];

                return $return;
            }
        }

        return null;
    }
}
