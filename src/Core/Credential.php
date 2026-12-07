<?php

/**
 * @package     Dotclear
 *
 * @copyright   Olivier Meunier & Association Dotclear
 * @copyright   AGPL-3.0
 */
declare(strict_types=1);

namespace Dotclear\Core;

use ArrayObject;
use DateTimeImmutable;
use Dotclear\Database\Cursor;
use Dotclear\Database\MetaRecord;
use Dotclear\Database\Statement\DeleteStatement;
use Dotclear\Database\Statement\JoinStatement;
use Dotclear\Database\Statement\SelectStatement;
use Dotclear\Exception\BadRequestException;
use Dotclear\Interface\Core\CredentialInterface;
use Dotclear\Schema\Extension\Credential as CredentialExtension;

/**
 * @brief   User credentials handler.
 *
 * @author  Jean-Christian Paul Denis
 * @since   2.36
 */
class Credential implements CredentialInterface
{
    /**
     * Legacy cipher (data written before 2.41), only used to read old data.
     *
     * @var string SSL_ENCRYPTION
     */
    public const SSL_ENCRYPTION = 'aes-256-cbc';

    /**
     * Authenticated cipher used to encrypt data.
     *
     * @var string ENCRYPTION_CIPHER
     */
    public const ENCRYPTION_CIPHER = 'aes-256-gcm';

    /**
     * Prefix of data encrypted with self::ENCRYPTION_CIPHER.
     *
     * Allows to change cipher later without breaking stored data.
     *
     * @var string ENCRYPTION_PREFIX
     */
    public const ENCRYPTION_PREFIX = 'v2:';

    /**
     * Nonce length (bytes).
     */
    private const ENCRYPTION_NONCE_LENGTH = 12;

    /**
     * Authentication tag length (bytes).
     */
    private const ENCRYPTION_TAG_LENGTH = 16;

    /**
     * Key derivation context.
     */
    private const ENCRYPTION_KEY_INFO = 'dotclear-credential-data';

    private readonly string $credential_table;

    /**
     * Constructs a new instance.
     *
     * @param   Core    $core   The core container
     */
    public function __construct(
        protected Core $core
    ) {
        $this->credential_table = $this->core->db()->con()->prefix() . self::CREDENTIAL_TABLE_NAME;
    }

    public function openCredentialCursor(): Cursor
    {
        return $this->core->db()->con()->openCursor($this->credential_table);
    }

    public function getCredentials(array|ArrayObject $params = [], bool $count_only = false): MetaRecord
    {
        $sql = new SelectStatement();

        if ($count_only) {
            $sql
                ->column($sql->count('K.user_id'))
                ->from($sql->as($this->credential_table, 'K'));
        } else {
            $sql
                ->columns([
                    'K.user_id',
                    'K.blog_id',
                    'credential_dt',
                    'credential_type',
                    'credential_value',
                    'credential_data',
                    'U.user_name',
                    'U.user_firstname',
                    'U.user_displayname',
                    'U.user_url',
                ])
                ->from($sql->as($this->credential_table, 'K'));

            if (!empty($params['columns'])) {
                $values = [];
                if (is_array($params['columns'])) {
                    $values = array_map(fn (mixed $v): string => is_string($v) ? $v : '', $params['columns']);
                } elseif (is_string($params['columns'])) {
                    $values = [$params['columns']];
                }

                $sql->columns($values);
            }

            $sql
                ->join(
                    (new JoinStatement())
                        ->left()
                        ->from($sql->as($this->core->db()->con()->prefix() . $this->core->auth()::USER_TABLE_NAME, 'U'))
                        ->on('K.user_id = U.user_id')
                        ->statement()
                );
        }

        $sql->where('NULL IS NULL');

        $params['credential_type'] ??= 'webauthn';

        if (!empty($params['credential_type']) && is_string($params['credential_type'])) {
            $sql->and('credential_type =' . $sql->quote($params['credential_type']));
        }

        if (!isset($params['blog_id'])) {
            $sql->and($sql->isNull('K.blog_id'));
        } elseif (!empty($params['blog_id']) && is_string($params['blog_id'])) {
            $sql->and('K.blog_id =' . $sql->quote($params['blog_id']));
        }

        // nothing to do

        if (!empty($params['user_id']) && is_string($params['user_id'])) {
            $sql->and('K.user_id =' . $sql->quote($params['user_id']));
        }

        if (!empty($params['credential_value']) && is_string($params['credential_value'])) {
            $sql->and('credential_value =' . $sql->quote($params['credential_value']));
        }

        if (!$count_only) {
            if (!empty($params['order']) && is_string($params['order'])) {
                $sql->order($sql->escape($params['order']));
            } else {
                $sql->order('credential_dt DESC');
            }
        }

        if (!$count_only && !empty($params['limit'])) {
            $values = is_array($params['limit']) ? array_values($params['limit']) : [$params['limit']];
            // Make $values an array of integer values
            $values = array_map(fn (mixed $v): int => is_numeric($v) ? (int) $v : 0, $values);

            /**
             * @var array{0: int, 1?: int}  $limit
             */
            $limit = [
                $values[0],
            ];
            if (isset($values[1])) {
                $limit[1] = $values[1];
            }

            $sql->limit($limit);
        }

        $rs = $sql->select();
        if ($rs instanceof MetaRecord) {
            $rs->extend(CredentialExtension::class);
        }

        return $rs ?? MetaRecord::newFromArray([]);
    }

    public function setCredential(string $user_id, Cursor $cur): void
    {
        if ('' === $cur->getField('blog_id')) {
            throw new BadRequestException('Invalid blog id');
        }

        if (null === $cur->strField('user_id', true)) {
            $cur->setField('user_id', $this->core->auth()->userID());
        }

        if ('' === $cur->strField('user_id')) {
            throw new BadRequestException('Invalid user id');
        }

        if ('' === $cur->strField('credential_dt')) {
            $cur->setField('credential_dt', (new DateTimeImmutable('now'))->format('Y-m-d H:i:00'));
        }

        if ('' === $cur->strField('credential_type')) {
            throw new BadRequestException('Invalid credential type');
        }

        if (null === $cur->getField('credential_value')) {
            $cur->setField('credential_value', '');
        }

        if (null !== $cur->getField('credential_data')) {
            $data = $cur->getField('credential_data');
            if (is_string($data)) {
                $data = ['data' => $data];
            }

            // @phpstan-ignore argument.type (should be reviewed)
            $cur->setField('credential_data', $this->encryptData($data));
        }

        $cur->insert();
    }

    public function delCredentials(string $credential_type, string $credential_value = '', ?string $user_id = null, bool $global = true): void
    {
        $sql = new DeleteStatement();
        $sql
            ->from($this->credential_table)
            ->where('credential_type = ' . $sql->quote($credential_type))
            ->and('credential_value = ' . $sql->quote($credential_value))
        ;

        if (null !== $user_id) {
            $sql->and('user_id =' . $sql->quote($user_id));
        }

        if ($global) {
            $sql->and($sql->isNull('blog_id'));
        } else {
            $sql->and('blog_id =' . $sql->quote($this->core->blog()->id()));
        }

        $sql->delete();
    }

    public function delUserCredentials(string $credential_type, string $user_id): void
    {
        $sql = new DeleteStatement();
        $sql
            ->from($this->credential_table)
            ->where('credential_type = ' . $sql->quote($credential_type))
            ->and('user_id = ' . $sql->quote($user_id))
            ->and($sql->isNull('blog_id'))
            ->delete();
    }

    public function encryptData(array|ArrayObject $data): string
    {
        $data = (string) json_encode($data, JSON_UNESCAPED_SLASHES);

        if ($this->hasCipher(static::ENCRYPTION_CIPHER)) {
            $nonce = random_bytes(self::ENCRYPTION_NONCE_LENGTH);
            $tag   = '';
            // @phpstan-ignore argument.type (waiting for typed constants support)
            $cipher = openssl_encrypt($data, static::ENCRYPTION_CIPHER, $this->getEncryptionKey(), OPENSSL_RAW_DATA, $nonce, $tag, '', self::ENCRYPTION_TAG_LENGTH);
            if ($cipher !== false && is_string($tag) && strlen($tag) === self::ENCRYPTION_TAG_LENGTH) {
                return static::ENCRYPTION_PREFIX . base64_encode($nonce . $tag . $cipher);
            }
        }

        return $this->encryptLegacyData($data);
    }

    public function decryptData(string $data): array
    {
        if (str_starts_with($data, static::ENCRYPTION_PREFIX)) {
            $data = $this->decryptAuthenticatedData(substr($data, strlen(static::ENCRYPTION_PREFIX)));
        } else {
            $data = $this->decryptLegacyData($data);
        }

        $data = json_decode($data, true);

        // @phpstan-ignore return.type
        return is_array($data) ? $data : [];
    }

    /**
     * Get the binary encryption key (256 bits) derived from Dotclear master key.
     */
    private function getEncryptionKey(): string
    {
        // Hash first as HKDF does not accept an empty input key (empty master key)
        return hash_hkdf('sha256', hash('sha256', $this->core->config()->masterKey(), true), 32, self::ENCRYPTION_KEY_INFO);
    }

    /**
     * Decrypt data encrypted with self::ENCRYPTION_CIPHER.
     *
     * @param   string  $data   The base64 encoded nonce, tag and cipher text
     *
     * @return  string  The JSON data, or an empty string on failure (bad key or altered data)
     */
    private function decryptAuthenticatedData(string $data): string
    {
        $data = base64_decode($data, true);
        if ($data === false
            || strlen($data) <= self::ENCRYPTION_NONCE_LENGTH + self::ENCRYPTION_TAG_LENGTH
            || !$this->hasCipher(static::ENCRYPTION_CIPHER)
        ) {
            return '';
        }

        $nonce  = substr($data, 0, self::ENCRYPTION_NONCE_LENGTH);
        $tag    = substr($data, self::ENCRYPTION_NONCE_LENGTH, self::ENCRYPTION_TAG_LENGTH);
        $cipher = substr($data, self::ENCRYPTION_NONCE_LENGTH + self::ENCRYPTION_TAG_LENGTH);

        // @phpstan-ignore argument.type (waiting for typed constants support)
        $data = openssl_decrypt($cipher, static::ENCRYPTION_CIPHER, $this->getEncryptionKey(), OPENSSL_RAW_DATA, $nonce, $tag);

        return $data === false ? '' : $data;
    }

    /**
     * Encrypt data the pre 2.41 way.
     *
     * Only used if the authenticated cipher is not available.
     * Without openssl, data are only base64 encoded.
     *
     * @param   string  $data   The JSON data
     */
    private function encryptLegacyData(string $data): string
    {
        if ($this->hasCipher(static::SSL_ENCRYPTION)) {
            [$key, $iv] = $this->getLegacyKeyAndIv();
            // @phpstan-ignore argument.type (waiting for typed constants support)
            $data = (string) openssl_encrypt($data, static::SSL_ENCRYPTION, $key, 0, $iv);
        }

        return base64_encode($data);
    }

    /**
     * Decrypt data encrypted the pre 2.41 way.
     *
     * @param   string  $data   The encoded data
     *
     * @return  string  The JSON data
     */
    private function decryptLegacyData(string $data): string
    {
        $data = (string) base64_decode($data, true);

        if ($this->hasCipher(static::SSL_ENCRYPTION)) {
            [$key, $iv] = $this->getLegacyKeyAndIv();
            // @phpstan-ignore argument.type (waiting for typed constants support)
            $data = (string) openssl_decrypt($data, static::SSL_ENCRYPTION, $key, 0, $iv);
        }

        return $data;
    }

    /**
     * Get pre 2.41 key and IV (weak: fixed IV, 128 bits key), only kept to read old data.
     *
     * @return  array{0: string, 1: string}
     */
    private function getLegacyKeyAndIv(): array
    {
        return [
            hash($this->core->config()->cryptAlgo(), $this->core->config()->masterKey()),
            substr(hash($this->core->config()->cryptAlgo(), $this->core->config()->vendorName()), 0, 16),
        ];
    }

    /**
     * Check if system has openssl_* methods and the given cipher.
     */
    private function hasCipher(string $cipher): bool
    {
        return function_exists('openssl_encrypt') && in_array($cipher, openssl_get_cipher_methods(), true);
    }
}
