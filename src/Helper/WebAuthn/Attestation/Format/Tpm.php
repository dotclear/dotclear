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
use Dotclear\Interface\Helper\WebAuthn\Attestation\AuthenticatorInterface;
use Dotclear\Interface\Helper\WebAuthn\Attestation\Format\FormatTpmInterface;
use Dotclear\Interface\Helper\WebAuthn\Util\ByteBufferInterface;

/**
 * @brief   WebAuthn attestation format option for tpm format.
 *
 * @author  Jean-Christian Paul Denis
 * @since   2.36
 */
class Tpm extends FormatBase implements FormatTpmInterface
{
    private string $_TPM_GENERATED_VALUE = "\xFF\x54\x43\x47";

    private string $_TPM_ST_ATTEST_CERTIFY = "\x80\x17";

    private int $_alg;

    private string $_signature;

    private string $_x5c = '';

    private ByteBufferInterface $_certInfo;

    public function __construct(
        AuthenticatorInterface $authenticator,
        protected ByteBufferInterface $buffer
    ) {
        parent::__construct($authenticator);
    }

    public function initFormat(array $attestation): void
    {
        $this->attestation = $attestation;

        // check packed data
        $attStmt = $this->attestation['attStmt'];

        if (!is_array($attStmt)
            || !array_key_exists('ver', $attStmt)
            || $attStmt['ver'] !== '2.0'
        ) {
            $value = is_array($attStmt) && isset($attStmt['ver']) && is_string($value = $attStmt['ver']) ? $value : '';

            throw new AttestationException(sprintf('invalid tpm version: %s', $value));
        }

        if (!array_key_exists('alg', $attStmt)
            || !is_numeric($attStmt['alg'])
            || is_null($this->_getCoseAlgorithm((int) $attStmt['alg']))
        ) {
            $value = isset($attStmt['alg']) && is_scalar($attStmt['alg']) ? (string) $attStmt['alg'] : '';

            throw new AttestationException(sprintf('unsupported alg: %s', $value));
        }

        if (!array_key_exists('sig', $attStmt)
            || !is_object($attStmt['sig'])
            || !($attStmt['sig'] instanceof ByteBufferInterface)
        ) {
            throw new AttestationException('signature not found');
        }

        if (!array_key_exists('certInfo', $attStmt)
            || !is_object($attStmt['certInfo'])
            || !($attStmt['certInfo'] instanceof ByteBufferInterface)
        ) {
            throw new AttestationException('certInfo not found');
        }

        if (!array_key_exists('pubArea', $attStmt)
            || !is_object($attStmt['pubArea'])
            || !($attStmt['pubArea'] instanceof ByteBufferInterface)
        ) {
            throw new AttestationException('pubArea not found');
        }

        $this->_alg       = (int) $attStmt['alg'];
        $this->_signature = $attStmt['sig']->getBinaryString();
        $this->_certInfo  = $attStmt['certInfo'];

        // certificate for validation
        if (array_key_exists('x5c', $attStmt) && is_array($attStmt['x5c']) && $attStmt['x5c'] !== [] && array_is_list($attStmt['x5c'])) {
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
        } else {
            throw new AttestationException('no x5c certificate found');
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
        return $this->_validateOverX5c($clientDataHash);
    }

    public function validateRootCertificate(array $rootCas): bool
    {
        if ($this->_x5c === '') {
            return false;
        }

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
     * Validate if x5c is present.
     */
    protected function _validateOverX5c(string $clientDataHash): bool
    {
        $publicKey = openssl_pkey_get_public($this->getCertificatePem());

        if ($publicKey === false) {
            $error = is_string($error = openssl_error_string()) ? $error : '<unknown error>';

            throw new AttestationException(sprintf('invalid public key: %s', $error));
        }

        // Concatenate authenticatorData and clientDataHash to form attToBeSigned.
        $attToBeSigned = $this->authenticator->getBinary();
        $attToBeSigned .= $clientDataHash;

        // Validate that certInfo is valid:

        // Verify that magic is set to TPM_GENERATED_VALUE.
        if ($this->_certInfo->getBytes(0, 4) !== $this->_TPM_GENERATED_VALUE) {
            throw new AttestationException('tpm magic not TPM_GENERATED_VALUE');
        }

        // Verify that type is set to TPM_ST_ATTEST_CERTIFY.
        if ($this->_certInfo->getBytes(4, 2) !== $this->_TPM_ST_ATTEST_CERTIFY) {
            throw new AttestationException('tpm type not TPM_ST_ATTEST_CERTIFY');
        }

        $offset = 6;
        $this->_tpmReadLengthPrefixed($this->_certInfo, $offset);
        $extraData = $this->_tpmReadLengthPrefixed($this->_certInfo, $offset);
        $coseAlg   = $this->_getCoseAlgorithm($this->_alg);

        // Verify that extraData is set to the hash of attToBeSigned using the hash algorithm employed in "alg".
        $hash = isset($coseAlg->hash) && is_string($hash = $coseAlg->hash) ? $hash : '';
        if ($extraData->getBinaryString() !== hash($hash, $attToBeSigned, true)) {
            throw new AttestationException('certInfo:extraData not hash of attToBeSigned');
        }

        // Verify the sig is a valid signature over certInfo using the attestation
        // public key in aikCert with the algorithm specified in alg.
        $openssl = isset($coseAlg->openssl) && is_numeric($openssl = $coseAlg->openssl) ? (int) $openssl : 0;
        if ($openssl === 0) {
            $openssl = isset($coseAlg->openssl) && is_string($openssl = $coseAlg->openssl) ? $openssl : 0;
        }

        return openssl_verify($this->_certInfo->getBinaryString(), $this->_signature, $publicKey, $openssl) === 1;
    }

    /**
     * Returns next part of ByteBuffer.
     */
    protected function _tpmReadLengthPrefixed(ByteBufferInterface $buffer, int &$offset): ByteBufferInterface
    {
        $len  = $buffer->getUint16Val($offset);
        $data = $buffer->getBytes($offset + 2, $len);
        $offset += (2 + $len);

        return $this->buffer->fromBinary($data);
    }
}
