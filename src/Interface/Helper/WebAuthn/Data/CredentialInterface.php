<?php

/**
 * @package     Dotclear
 *
 * @copyright   Olivier Meunier & Association Dotclear
 * @copyright   AGPL-3.0
 */
declare(strict_types=1);

namespace Dotclear\Interface\Helper\WebAuthn\Data;

use Dotclear\Interface\Helper\WebAuthn\Attestation\AttestationInterface;

/**
 * @brief   WebAuthn credential data interface.
 *
 * @author  Jean-Christian Paul Denis
 * @since   2.36
 */
interface CredentialInterface
{
    /**
     * Parse data from Attestation Object from response.
     *
     * Since 2.41, the transports given by the browser (JSON encoded list from
     * AuthenticatorAttestationResponse.getTransports()) can be stored with the credential.
     *
     * @param   AttestationInterface    $attestation    The attestation intance
     * @param   string                  $label          The key friendly name
     * @param   string                  $transports     The JSON encoded transports list from browser
     */
    public function fromAttestation(AttestationInterface $attestation, string $label = '', string $transports = ''): void;

    /**
     * Parse data from an array.
     *
     * @param   array<string, mixed>    $res    The data to parse
     */
    public function fromArray(array $res): void;

    /**
     * Parse data from an array to a new instance.
     *
     * @param   array<string, mixed>    $res    The data to parse
     *
     * @return  CredentialInterface     Self instance clone
     */
    public function newFromArray(array $res): CredentialInterface;

    /**
     * Get data.
     *
     * @return  array<string, mixed>    The data
     */
    public function getData(): array;

    /**
     * Get creation date.
     *
     * @return  string  The creation date
     */
    public function createDate(): string;

    /**
     * Get key label.
     *
     * @return  string  The key label
     */
    public function label(): string;

    /**
     * Get relying party ID.
     *
     * @return  string  The relying party ID
     */
    public function rpId(): string;

    /**
     * Get attestation format.
     *
     * @return  string  The attestation format
     */
    public function attestationFormat(): string;

    /**
     * Get credential ID.
     *
     * @return  string  The credential ID.
     */
    public function credentialId(): string;

    /**
     * Get credential public key.
     *
     * @return  string  The credential public key
     */
    public function credentialPublicKey(): string;

    /**
     * Get certificate chain.
     *
     * @return  string  The certificate chain
     */
    public function certificateChain(): string;

    /**
     * Get certificate.
     *
     * @return  string  The certificate
     */
    public function certificate(): string;

    /**
     * Get certificate issuer.
     *
     * @return  string  The certificate issuer
     */
    public function certificateIssuer(): string;

    /**
     * Get certificate subject.
     *
     * @return  string  The certificate subject
     */
    public function certificateSubject(): string;

    /**
     * Get signature counter.
     *
     * @return  int     The signature counter
     */
    public function signatureCounter(): int;

    /**
     * Get the AAGUID.
     *
     * @return  string  The AAGUID
     */
    public function AAGUID(): string;

    /**
     * Get the UUID (formatted AAGUID).
     *
     * @return  string  The AAGUID
     */
    public function UUID(): string;

    /**
     * Check if user is present.
     *
     * @return  bool    The user presence
     */
    public function userPresent(): bool;

    /**
     * Check if user verified
     *
     * @return  bool    The user verification
     */
    public function userVerified(): bool;

    /**
     * Check if backup is eligible.
     *
     * @return  bool    The backup eligibilty
     */
    public function isBackupEligible(): bool;

    /**
     * Check if it is backuped.
     *
     * @return  bool    If backuped
     */
    public function isBackedUp(): bool;

    /**
     * Get credential transports.
     *
     * Transports are the ones given by the browser on credential creation.
     * An empty list means that transports are unknown (credential created before 2.41).
     *
     * @since   2.41
     *
     * @return  list<string>    The transports values
     */
    public function transports(): array;
}
