<?php

/**
 * @package     Dotclear
 *
 * @copyright   Olivier Meunier & Association Dotclear
 * @copyright   AGPL-3.0
 */

declare(strict_types=1);

namespace Dotclear\Core\Backend\Auth;

use Dotclear\App;

/**
 * @brief   Pending login step helper.
 *
 * When a user has proven its identity (password or remember cookie)
 * but must do another step before being logged in (two factors authentication,
 * password change), the pending login is kept in session and a random token
 * is sent to the browser (in login form "login_data" field).
 *
 * The token is bound to the session, expires, can be used a limited number of times,
 * and does not reveal any long-lived secret (as the remember cookie).
 *
 * @since   2.41
 */
class LoginStep
{
    /**
     * Two factors authentication step.
     *
     * @var     string  STEP_2FA
     */
    public const STEP_2FA = '2fa';

    /**
     * Password change step.
     *
     * @var     string  STEP_CHANGE
     */
    public const STEP_CHANGE = 'change';

    /**
     * Pending login lifetime, in seconds.
     *
     * @var     int     TTL
     */
    public const TTL = 300;

    /**
     * Maximum number of tries for a pending login.
     *
     * @var     int     MAX_TRIES
     */
    public const MAX_TRIES = 5;

    /**
     * Session key of pending login.
     *
     * @var     string  SESSION_KEY
     */
    protected const SESSION_KEY = 'sess_login_step';

    /**
     * Start a pending login step.
     *
     * Any previous pending login is replaced.
     *
     * @param   string  $step           The step (see STEP_xxx constants)
     * @param   string  $user_id        The user ID
     * @param   bool    $remember       Set remember cookie on login
     * @param   bool    $safe_mode      Use safe mode on login
     * @param   bool    $deferred       Keep the token in session to show the step form after a redirection (see takeDeferred())
     *
     * @return  string  The token to send with the form
     */
    public static function start(string $step, string $user_id, bool $remember = false, bool $safe_mode = false, bool $deferred = false): string
    {
        $token = bin2hex(random_bytes(32));

        App::session()->set(static::SESSION_KEY, [
            'step'      => $step,
            'user'      => $user_id,
            'remember'  => $remember,
            'safe_mode' => $safe_mode,
            'hash'      => hash('sha256', $token),
            'time'      => time(),
            'tries'     => 0,
            'token'     => $deferred ? $token : '',
        ]);

        return $token;
    }

    /**
     * Get (once) a deferred pending login step.
     *
     * Used when a login step starts before a redirection (ie: oAuth2 sign in).
     *
     * @return  null|array{step: string, user: string, token: string}   The deferred step, null if none
     */
    public static function takeDeferred(): ?array
    {
        $data = App::session()->get(static::SESSION_KEY);
        if (
            !is_array($data)
            || !isset($data['token'], $data['step'], $data['user'], $data['time'])
            || !is_string($data['token'])
            || $data['token'] === ''
            || !is_string($data['step'])
            || !is_string($data['user'])
            || !is_int($data['time'])
            || $data['time'] + static::TTL < time()
        ) {
            return null;
        }

        $token         = $data['token'];
        $data['token'] = '';
        App::session()->set(static::SESSION_KEY, $data);

        return [
            'step'  => $data['step'],
            'user'  => $data['user'],
            'token' => $token,
        ];
    }

    /**
     * Get a pending login step.
     *
     * The token must match the current pending login, not be expired
     * and not have reached the maximum number of tries.
     * Each call counts as a try, call done() on success.
     *
     * @param   string  $step   The expected step
     * @param   string  $token  The token sent with the form
     *
     * @return  null|array{user: string, remember: bool, safe_mode: bool, tries: int}    The pending login, null if none or invalid
     */
    public static function get(string $step, #[\SensitiveParameter] string $token): ?array
    {
        $data = App::session()->get(static::SESSION_KEY);

        if (
            $token === ''
            || !is_array($data)
            || !isset($data['hash'])
            || !is_string($data['hash'])
            || !hash_equals($data['hash'], hash('sha256', $token))
        ) {
            // Not the pending login of this form, keep it untouched
            return null;
        }

        if (
            !isset($data['step'], $data['user'], $data['time'], $data['tries'])
            || $data['step'] !== $step
            || !is_string($data['user'])
            || $data['user'] === ''
            || !is_int($data['time'])
            || !is_int($data['tries'])
            || $data['time'] + static::TTL < time()
            || $data['tries'] >= static::MAX_TRIES
        ) {
            // Invalid or expired, forget it
            static::done();

            return null;
        }

        // Count try
        $data['tries']++;
        App::session()->set(static::SESSION_KEY, $data);

        return [
            'user'      => $data['user'],
            'remember'  => !empty($data['remember']),
            'safe_mode' => !empty($data['safe_mode']),
            'tries'     => $data['tries'],
        ];
    }

    /**
     * Check if pending login can still be tried.
     */
    public static function canRetry(): bool
    {
        $data = App::session()->get(static::SESSION_KEY);

        return is_array($data)
            && isset($data['tries'], $data['time'])
            && is_int($data['tries'])
            && is_int($data['time'])
            && $data['tries'] < static::MAX_TRIES
            && $data['time'] + static::TTL >= time();
    }

    /**
     * End pending login.
     */
    public static function done(): void
    {
        App::session()->unset(static::SESSION_KEY);
    }
}
