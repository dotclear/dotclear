<?php

/**
 * @package Dotclear
 * @subpackage Core
 *
 * @copyright Olivier Meunier & Association Dotclear
 * @copyright AGPL-3.0
 */
declare(strict_types=1);

namespace Dotclear\Core;

use Dotclear\Database\SessionHandler;
use Dotclear\Exception\SessionException;
use Dotclear\Interface\Core\SessionInterface;
use Throwable;

/**
 * @brief   Session handler.
 *
 * Transitionnal class to set Dotclear default session handler table.
 *
 * @since   2.28, container services have been added to constructor
 * @since   2.36, constructor arguments has been replaced by Core instance
 */
class Session implements SessionInterface
{
    /**
     * The cookie name.
     */
    protected string $cookie_name = '';

    /**
     * The cookie path.
     */
    protected string $cookie_path = '/';

    /**
     * The cookie domain.
     */
    protected string $cookie_domain = '';

    /**
     * The cookie secure.
     */
    protected bool $cookie_secure = false;

    /**
     * The cookie TTL (must be a negative duration as '-20 hours')
     */
    protected string $ttl = '-20 hours';

    /**
     * Session handler
     */
    protected SessionHandler $handler;

    /**
     * Constructs a new instance.
     *
     * @param   Core    $core   The core container
     */
    public function __construct(
        protected Core $core
    ) {
        register_shutdown_function(function (): void {
            try {
                if (session_id() !== false) {
                    // Explicitly close session before DB connection
                    session_write_close();
                }

                $this->core->db()->con()->close();
            } catch (Throwable) {
                // Ignore exceptions
            }
        });
    }

    public function configure(string $cookie_name, ?string $cookie_path = null, ?string $cookie_domain = null, bool $cookie_secure = false, ?string $ttl = null): void
    {
        if ($this->exists()) {
            throw new SessionException('Session is already configured');
        }

        $this->cookie_name   = $cookie_name;
        $this->cookie_path   = $cookie_path   ?? '/';
        $this->cookie_domain = $cookie_domain ?? '';
        $this->cookie_secure = $cookie_secure;
        $this->ttl           = $ttl ?? '-20 hours';

        if (function_exists('ini_set')) {
            @ini_set('session.use_cookies', '1');
            @ini_set('session.use_only_cookies', '1');
            @ini_set('url_rewriter.tags', '');
            @ini_set('session.use_trans_sid', '0');
            // Refuse unknown session identifiers (the handler validates them)
            @ini_set('session.use_strict_mode', '1');
            @ini_set('session.cookie_path', $this->cookie_path);
            @ini_set('session.cookie_domain', $this->cookie_domain);
            @ini_set('session.cookie_secure', (string) $this->cookie_secure);
            // Session cookie is not readable from javascript and not sent on cross-site requests (but top level navigation)
            @ini_set('session.cookie_httponly', '1');
            @ini_set('session.cookie_samesite', 'Lax');
        }
    }

    public function __destruct()
    {
        if (isset($_SESSION)) {
            session_write_close();
        }
    }

    public function start(): void
    {
        // We can't set session stuff (handler, id, name) if session already exists
        if ($this->exists()) {
            return;
        }

        if ($this->cookie_name === '') {
            throw new SessionException('Session is not configured');
        }

        $this->handler = (new SessionHandler($this->core->db()->con(), $this->core->db()->con()->prefix() . self::SESSION_TABLE_NAME, $this->ttl));
        session_set_save_handler($this->handler);

        if (isset($_SESSION) && session_name() !== $this->cookie_name) {
            $this->destroy();
        }

        if (!isset($_COOKIE[$this->cookie_name])) {
            // Session identifiers are 40 hexadecimal characters in Dotclear
            session_id(bin2hex(random_bytes(20)));
        }

        session_name($this->cookie_name);
        session_start();
    }

    public function regenerate(): void
    {
        if ($this->exists()) {
            // Keep session data, change session identifier and delete old session
            session_regenerate_id(true);
        }
    }

    public function destroy(): void
    {
        $_SESSION = [];
        session_unset();
        session_destroy();
        call_user_func_array(setcookie(...), $this->getCookieParameters(false, -600));
    }

    public function getCookieParameters(mixed $value = null, int $expire = 0): array
    {
        return [
            (string) session_name(),
            is_scalar($value) ? (string) $value : '',
            $expire,
            $this->cookie_path,
            $this->cookie_domain,
            $this->cookie_secure,
            true, // httponly
        ];
    }

    public function exists(): bool
    {
        return session_status() === PHP_SESSION_ACTIVE;
    }

    public function set(string $key, mixed $value): void
    {
        if ($value === null) {
            // keep session as clean as possible
            $this->unset($key);
        } else {
            $_SESSION[$key] = $value;
        }
    }

    public function get(string $key): mixed
    {
        return $_SESSION[$key] ?? null;
    }

    public function unset(string ...$keys): void
    {
        array_walk($keys, function (string $value): void {
            unset($_SESSION[$value]);
        });
    }
}
