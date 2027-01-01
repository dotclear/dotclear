<?php

/**
 * @package     Dotclear
 *
 * @copyright   Olivier Meunier & Association Dotclear
 * @copyright   AGPL-3.0
 */
declare(strict_types=1);

namespace Dotclear\Helper\WebAuthn\Attestation\Format;

use Dotclear\Helper\WebAuthn\Exception\AttestationException;
use Dotclear\Helper\WebAuthn\Type\AlgEnum;
use Dotclear\Helper\WebAuthn\Util\Ed25519;
use Dotclear\Interface\Helper\WebAuthn\Attestation\Format\FormatPackedInterface;
use Dotclear\Interface\Helper\WebAuthn\Util\ByteBufferInterface;

/**
 * @brief   WebAuthn attestation format option for packed format.
 *
 * @author  Jean-Christian Paul Denis
 * @since   2.36
 */
class Packed extends FormatBase implements FormatPackedInterface
{
    private int $_alg;

    private string $_signature;

    private string $_x5c = '';

    /**
     * FIDO AAGUID certificate extension OID (id-fido-gen-ce-aaguid).
     *
     * @since   2.41
     */
    public const AAGUID_EXTENSION_OID = '1.3.6.1.4.1.45724.1.1.4';

    public function initFormat(array $attestation): void
    {
        $this->attestation = $attestation;

        // check packed data
        $attStmt = $this->attestation['attStmt'];

        if (!is_array($attStmt)
            || !array_key_exists('alg', $attStmt)
            || !is_numeric($attStmt['alg'])
            || !$this->_isSupportedAlgorithm((int) $attStmt['alg'])
        ) {
            $value = is_array($attStmt) && isset($attStmt['alg']) && is_scalar($attStmt['alg']) ? (string) $attStmt['alg'] : '';

            throw new AttestationException(sprintf('unsupported alg: %s', $value));
        }

        if (!array_key_exists('sig', $attStmt)
            || !is_object($attStmt['sig'])
            || !($attStmt['sig'] instanceof ByteBufferInterface)
        ) {
            throw new AttestationException('no signature found');
        }

        $this->_alg       = (int) $attStmt['alg'];
        $this->_signature = $attStmt['sig']->getBinaryString();

        // certificate for validation
        if (array_key_exists('x5c', $attStmt)
            && is_array($attStmt['x5c'])
            && $attStmt['x5c'] !== []
        ) {
            // x5c MUST be a CBOR array (list) of certificates
            if (!array_is_list($attStmt['x5c'])) {
                throw new AttestationException('invalid x5c certificate');
            }

            // The attestation certificate attestnCert MUST be the first element in the array
            $attestnCert = array_shift($attStmt['x5c']);

            if (!($attestnCert instanceof ByteBufferInterface)) {
                throw new AttestationException('invalid x5c certificate');
            }

            $this->_x5c = $attestnCert->getBinaryString();

            // certificate chain
            foreach ($attStmt['x5c'] as $chain) {
                if ($chain instanceof ByteBufferInterface) {
                    $this->_x5c_chain[] = $chain->getBinaryString();
                }
            }
        }
    }

    public function getCertificatePem(): string
    {
        if ($this->_x5c === '') {
            return '';
        }

        return $this->_createCertificatePem($this->_x5c);
    }

    public function validateAttestation(string $clientDataHash): bool
    {
        if ($this->_x5c !== '') {
            return $this->_validateOverX5c($clientDataHash);
        }

        return $this->_validateSelfAttestation($clientDataHash);
    }

    public function validateRootCertificate(array $rootCas): bool
    {
        if ($this->_x5c === '') {
            return false;
        }

        // Attestation certificate must meet packed requirements before being trusted
        $this->_checkCertificateRequirements();

        $chainC = $this->_createX5cChainFile();
        if (!empty($chainC)) {
            $rootCas[] = $chainC;
        }

        $v = openssl_x509_checkpurpose($this->getCertificatePem(), -1, $rootCas);
        if ($v === -1) {
            $error = is_string($error = openssl_error_string()) ? $error : '<unknown error>';

            throw new AttestationException(sprintf('error on validating root certificate: %s', $error));
        }

        return (bool) $v;
    }

    /**
     * Check if statement algorithm is supported.
     *
     * EdDSA has a built-in hash, so it is not in the list of COSE algorithms with their OpenSSL digest.
     *
     * @since   2.41
     */
    protected function _isSupportedAlgorithm(int $alg): bool
    {
        return $alg === AlgEnum::EDDSA->value ? Ed25519::isSupported() : !is_null($this->_getCoseAlgorithm($alg));
    }

    /**
     * Validate if x5c is present.
     */
    protected function _validateOverX5c(string $clientDataHash): bool
    {
        $publicKey = openssl_pkey_get_public($this->getCertificatePem());

        if ($publicKey === false) {
            $error = is_string($error = openssl_error_string()) ? $error : '<unknown error>';

            throw new AttestationException(sprintf('invalid public key: %s', $error));
        }

        // Verify that sig is a valid signature over the concatenation of authenticatorData and clientDataHash
        // using the attestation public key in attestnCert with the algorithm specified in alg.
        $dataToVerify = $this->authenticator->getBinary();
        $dataToVerify .= $clientDataHash;

        if ($this->_alg === AlgEnum::EDDSA->value) {
            $details = openssl_pkey_get_details($publicKey);

            return is_array($details) && is_string($details['key'] ?? null) && Ed25519::verify($dataToVerify, $this->_signature, $details['key']);
        }

        $coseAlgorithm = $this->_getCoseAlgorithm($this->_alg);

        // check certificate
        $openssl = isset($coseAlgorithm->openssl) && is_numeric($openssl = $coseAlgorithm->openssl) ? (int) $openssl : 0;
        if ($openssl === 0) {
            $openssl = isset($coseAlgorithm->openssl) && is_string($openssl = $coseAlgorithm->openssl) ? $openssl : 0;
        }

        return openssl_verify($dataToVerify, $this->_signature, $publicKey, $openssl) === 1;
    }

    /**
     * Validate if self attestation is in use.
     */
    protected function _validateSelfAttestation(string $clientDataHash): bool
    {
        // Verify that sig is a valid signature over the concatenation of authenticatorData and clientDataHash
        // using the credential public key with alg.
        $dataToVerify = $this->authenticator->getBinary();
        $dataToVerify .= $clientDataHash;

        // Validate that alg matches the algorithm of the credentialPublicKey in authenticatorData.
        if ($this->_alg !== $this->authenticator->getAttestedCredentialData()->getCredentialPublicKey()->getAlg()) {
            throw new AttestationException('self attestation algorithm does not match credential public key algorithm');
        }

        $publicKey = $this->authenticator->getPublicKeyPem();
        if ($this->_alg === AlgEnum::EDDSA->value) {
            return Ed25519::verify($dataToVerify, $this->_signature, $publicKey);
        }

        $coseAlgorithm = $this->_getCoseAlgorithm($this->_alg);
        $openssl       = isset($coseAlgorithm->openssl) && is_numeric($openssl = $coseAlgorithm->openssl) ? (int) $openssl : 0;
        if ($openssl === 0) {
            throw new AttestationException(sprintf('unsupported self attestation alg: %d', $this->_alg));
        }

        // check certificate
        return openssl_verify($dataToVerify, $this->_signature, $publicKey, $openssl) === 1;
    }

    /**
     * Check packed attestation certificate requirements.
     *
     * @see     https://www.w3.org/TR/webauthn/#sctn-packed-attestation-cert-requirements
     *
     * @since   2.41
     *
     * @throws  AttestationException
     */
    protected function _checkCertificateRequirements(): void
    {
        $info = openssl_x509_parse($this->getCertificatePem());
        if (!is_array($info)) {
            throw new AttestationException('invalid attestation certificate');
        }

        // Version MUST be set to 3 (which is indicated by an ASN.1 INTEGER with value 2)
        if (($info['version'] ?? null) !== 2) {
            throw new AttestationException('invalid attestation certificate version');
        }

        // Subject field MUST be set to: country (ISO 3166 code), vendor name, "Authenticator Attestation", and a vendor chosen string
        $subject = is_array($info['subject'] ?? null) ? $info['subject'] : [];
        if (!is_string($subject['C'] ?? null) || preg_match('/^[A-Z]{2}$/', $subject['C']) !== 1
            || !is_string($subject['O'] ?? null) || trim($subject['O']) === ''
            || ($subject['OU'] ?? null) !== 'Authenticator Attestation'
            || !is_string($subject['CN'] ?? null) || trim($subject['CN']) === ''
        ) {
            throw new AttestationException('invalid attestation certificate subject');
        }

        $extensions = is_array($info['extensions'] ?? null) ? $info['extensions'] : [];

        // The Basic Constraints extension MUST have the CA component set to false
        if (!is_string($extensions['basicConstraints'] ?? null) || !str_contains($extensions['basicConstraints'], 'CA:FALSE')) {
            throw new AttestationException('invalid attestation certificate basic constraints');
        }

        // If certificate contains AAGUID extension, it MUST match the AAGUID of authenticator data
        if (isset($extensions[self::AAGUID_EXTENSION_OID])) {
            // Extension value is an OCTET STRING (0x04) of 16 bytes (0x10)
            $aaguid = is_string($extensions[self::AAGUID_EXTENSION_OID]) ? $extensions[self::AAGUID_EXTENSION_OID] : '';
            if (strlen($aaguid) !== 18 || !str_starts_with($aaguid, "\x04\x10") || substr($aaguid, 2) !== $this->authenticator->getAAGUID()) {
                throw new AttestationException('invalid attestation certificate AAGUID');
            }
        }
    }
}
