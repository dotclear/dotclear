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
use Dotclear\App;
use Dotclear\Database\Statement\DeleteStatement;
use Throwable;

/**
 * @brief   Remember me tokens helper.
 *
 * A remember token is a random value stored in the remember cookie (ie: dc_admin).
 * It is made of a selector (to find the token) and a validator (only its hash is stored),
 * kept in credentials table (type "remember").
 *
 * A token can be used only once (a new one is given on each use),
 * expires, and all tokens of a user are revoked on password change.
 *
 * @since   2.41
 */
class RememberToken
{
    /**
     * Credential type of remember tokens.
     *
     * @var     string  CREDENTIAL_TYPE
     */
    public const CREDENTIAL_TYPE = 'remember';

    /**
     * Token lifetime, in seconds (15 days).
     *
     * @var     int     TTL
     */
    public const TTL = 1296000;

    /**
     * Maximum number of tokens (devices) for a user.
     *
     * @var     int     MAX_TOKENS
     */
    public const MAX_TOKENS = 10;

    /**
     * Selector length, in hexadecimal characters.
     */
    private const SELECTOR_LENGTH = 24;

    /**
     * Validator length, in hexadecimal characters.
     */
    private const VALIDATOR_LENGTH = 64;

    /**
     * Create a remember token for a user.
     *
     * @param   string  $user_id    The user ID
     *
     * @return  string  The cookie value, empty string on error
     */
    public static function create(string $user_id): string
    {
        if ($user_id === '') {
            return '';
        }

        try {
            static::cleanUser($user_id);

            $selector  = bin2hex(random_bytes(self::SELECTOR_LENGTH / 2));
            $validator = bin2hex(random_bytes(self::VALIDATOR_LENGTH / 2));

            $cur = App::credential()->openCredentialCursor();
            $cur->setField('user_id', $user_id);
            $cur->setField('credential_type', static::CREDENTIAL_TYPE);
            $cur->setField('credential_value', $selector);
            $cur->setField('credential_data', new ArrayObject([
                'hash'    => hash('sha256', $validator),
                'expires' => time() + static::TTL,
            ]));

            App::credential()->setCredential($user_id, $cur);

            return $selector . $validator;
        } catch (Throwable) {
            return '';
        }
    }

    /**
     * Use a remember token.
     *
     * The token is deleted (it can be used only once),
     * caller should create a new one if user is signed in.
     *
     * @param   string  $cookie     The cookie value
     *
     * @return  string  The user ID, empty string if token is invalid or expired
     */
    public static function consume(string $cookie): string
    {
        if (!static::isValidFormat($cookie)) {
            return '';
        }

        $selector  = substr($cookie, 0, self::SELECTOR_LENGTH);
        $validator = substr($cookie, self::SELECTOR_LENGTH);

        try {
            $rs = App::credential()->getCredentials([
                'credential_type'  => static::CREDENTIAL_TYPE,
                'credential_value' => $selector,
            ]);
            if ($rs->isEmpty()) {
                return '';
            }

            $user_id = $rs->strField('user_id');
            $data    = $rs->getAllData();

            // A token can be used only once (and is deleted if wrong)
            App::credential()->delCredentials(static::CREDENTIAL_TYPE, $selector, $user_id, true);

            if (!isset($data['hash'], $data['expires'])
                || !is_string($data['hash'])
                || !is_numeric($data['expires'])
                || (int) $data['expires'] < time()
                || !hash_equals($data['hash'], hash('sha256', $validator))
            ) {
                return '';
            }

            return $user_id;
        } catch (Throwable) {
            return '';
        }
    }

    /**
     * Revoke a remember token (ie: on logout).
     *
     * @param   string  $cookie     The cookie value
     */
    public static function revoke(string $cookie): void
    {
        static::consume($cookie);
    }

    /**
     * Revoke all remember tokens of a user (ie: on password change).
     *
     * @param   string  $user_id    The user ID
     */
    public static function revokeUser(string $user_id): void
    {
        if ($user_id === '') {
            return;
        }

        try {
            $sql = new DeleteStatement();
            $sql
                ->from(App::db()->con()->prefix() . App::credential()::CREDENTIAL_TABLE_NAME)
                ->where('credential_type = ' . $sql->quote(static::CREDENTIAL_TYPE))
                ->and('user_id = ' . $sql->quote($user_id))
                ->delete();
        } catch (Throwable) {
            // Credential table may not exist yet (upgrade)
        }
    }

    /**
     * Check if a cookie value looks like a remember token.
     *
     * @param   string  $cookie     The cookie value
     */
    public static function isValidFormat(string $cookie): bool
    {
        return (bool) preg_match('/^[0-9a-f]{' . (self::SELECTOR_LENGTH + self::VALIDATOR_LENGTH) . '}$/', $cookie);
    }

    /**
     * Delete expired tokens of a user, and keep only the newest ones.
     *
     * @param   string  $user_id    The user ID
     */
    protected static function cleanUser(string $user_id): void
    {
        $rs = App::credential()->getCredentials([
            'credential_type' => static::CREDENTIAL_TYPE,
            'user_id'         => $user_id,
            'order'           => 'credential_dt DESC',
        ]);

        $count = 0;
        while ($rs->fetch()) {
            $data    = $rs->getAllData();
            $expired = !isset($data['expires']) || !is_numeric($data['expires']) || (int) $data['expires'] < time();
            if ($expired || ++$count >= static::MAX_TOKENS) {
                App::credential()->delCredentials(static::CREDENTIAL_TYPE, $rs->strField('credential_value'), $user_id, true);
            }
        }
    }
}
