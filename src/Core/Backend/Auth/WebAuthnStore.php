<?php

/**
 * @package     Dotclear
 *
 * @copyright   Olivier Meunier & Association Dotclear
 * @copyright   AGPL-3.0
 */
declare(strict_types=1);

namespace Dotclear\Core\Backend\Auth;

use ArrayObject;
use Dotclear\App;
use Dotclear\Helper\Network\Http;
use Dotclear\Helper\WebAuthn\Data\Store;
use Dotclear\Helper\WebAuthn\Exception\StoreException;
use Dotclear\Interface\Helper\WebAuthn\Credentials\Option\RpOptionInterface;
use Dotclear\Interface\Helper\WebAuthn\Credentials\Option\UserOptionInterface;
use Dotclear\Interface\Helper\WebAuthn\Data\CredentialInterface;
use Dotclear\Interface\Helper\WebAuthn\Util\ByteBufferInterface;

/**
 * @brief   Dotclear backend WebAuthn store class.
 *
 * @author  Jean-Christian Paul Denis
 * @since   2.36
 */
class WebAuthnStore extends Store
{
    /**
     * The passkey providers file name.
     *
     * @var     string  PASSKEY_PROVIDERS_FILE
     */
    public const PASSKEY_PROVIDERS_FILE = 'webauthnpasskeyproviders.json';

    /**
     * Load services from container.
     *
     * @param   ByteBufferInterface     $buffer         The byte buffer interface
     * @param   RpOptionInterface       $rp             The relying party instance
     * @param   UserOptionInterface     $user           The user option instance
     * @param   CredentialInterface     $credential     The credential data interface
     */
    public function __construct(
        protected ByteBufferInterface $buffer,
        protected RpOptionInterface $rp,
        protected UserOptionInterface $user,
        protected CredentialInterface $credential
    ) {
    }

    public function getRelyingParty(): RpOptionInterface
    {
        $this->rp->configure([
            'id'     => (string) parse_url(Http::getHost(), PHP_URL_HOST),
            'name'   => App::config()->vendorName(),
            'origin' => App::config()->adminUrl(),
        ]);

        return $this->rp;
    }

    public function getUser(): UserOptionInterface
    {
        $user_cn = is_string($user_cn = App::auth()->getInfo('user_cn')) ? $user_cn : '';

        $this->user->configure([
            'id'          => App::auth()->userID(),
            'name'        => App::auth()->userID(),
            'displayname' => $user_cn,
        ]);

        return $this->user;
    }

    public function setCredential(CredentialInterface $credential): void
    {
        $this->delCredential($credential->credentialId());

        $cur = App::credential()->openCredentialCursor();
        $cur->setField('user_id', $this->getUser()->id());
        $cur->setField('credential_type', $this->getType());
        $cur->setField('credential_value', $this->encodeValue($credential->credentialId()));
        $cur->setField('credential_data', new ArrayObject($this->encodeData($credential->getData())));

        App::credential()->setCredential($this->getUser()->id(), $cur);
    }

    /**
     * Update a credential of a given user.
     *
     * Used to store new signature counter on authentication when user is not yet logged in.
     *
     * @param   string                  $user_id        The user ID
     * @param   CredentialInterface     $credential     The credential
     */
    public function updateCredential(string $user_id, CredentialInterface $credential): void
    {
        if ($user_id === '' || $credential->credentialId() === '') {
            return;
        }

        App::credential()->delCredentials(
            $this->getType(),
            $this->encodeValue($credential->credentialId()),
            $user_id,
            true
        );

        $cur = App::credential()->openCredentialCursor();
        $cur->setField('user_id', $user_id);
        $cur->setField('credential_type', $this->getType());
        $cur->setField('credential_value', $this->encodeValue($credential->credentialId()));
        $cur->setField('credential_data', new ArrayObject($this->encodeData($credential->getData())));

        App::credential()->setCredential($user_id, $cur);
    }

    /**
     * @return CredentialInterface[]
     */
    public function getCredentials(string $credential_id = '', string $user_id = ''): array
    {
        $data   = [];
        $params = [
            'credential_type'  => $this->getType(),
            'credential_value' => $this->encodeValue($credential_id),
            'user_id'          => $user_id,
        ];

        $rs = App::credential()->getCredentials($params);
        if (!$rs->isEmpty()) {
            while ($rs->fetch()) {
                $all_data = $rs->getAllData();
                $all_data = array_filter($all_data, is_string(...), 2); // Ensure all kays are string
                $data[]   = $this->credential->newFromArray($this->decodeData($all_data));
            }
        }

        return $data;
    }

    public function delCredential(string $credential_id): void
    {
        App::credential()->delCredentials(
            $this->getType(),
            $this->encodeValue($credential_id),
            $this->getUser()->id(),
            true
        );
    }

    public function setProviders(array $data): void
    {
        $path = App::config()->varRoot() . DIRECTORY_SEPARATOR . static::PASSKEY_PROVIDERS_FILE;

        if (!is_writable(dirname($path))) {
            throw new StoreException('Unable to write passkey providers file');
        }

        file_put_contents($path, json_encode($data));
    }

    public function getProviders(): array
    {
        $path = App::config()->varRoot() . DIRECTORY_SEPARATOR . static::PASSKEY_PROVIDERS_FILE;
        if (!file_exists($path)) {
            // no file, update list
            return [];
        }

        if (!is_readable($path)) {
            throw new StoreException('Unable to read passkey providers file');
        }

        if ((int) filemtime($path) < strtotime('-1 month')) {
            // cache file is too old, update list.
            return [];
        }

        $data = json_decode((string) file_get_contents($path), true);
        if (!is_array($data)) {
            return [];
        }

        return array_filter($data, fn ($value, $key): bool => is_string($value) && is_string($key), 1);
    }

    public function setChallenge(ByteBufferInterface $challenge): void
    {
        // encode binary string for database session store.
        App::session()->set('webauthn_challenge', static::encodeValue($challenge->getBinaryString()));
        App::session()->set('webauthn_challenge_time', time());
    }

    public function getChallenge(): ByteBufferInterface
    {
        $webauthn_challenge = is_string($webauthn_challenge = App::session()->get('webauthn_challenge')) ? $webauthn_challenge : '';
        $webauthn_time      = is_numeric($webauthn_time = App::session()->get('webauthn_challenge_time')) ? (int) $webauthn_time : 0;

        return $webauthn_challenge !== '' && !static::isChallengeExpired($webauthn_time) ? $this->buffer->fromBinary(static::decodeValue($webauthn_challenge)) : $this->buffer->randomBuffer(32);
    }

    public function delChallenge(): void
    {
        App::session()->unset('webauthn_challenge', 'webauthn_challenge_time');
    }
}
