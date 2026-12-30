<?php

/**
 * @package     Dotclear
 *
 * @copyright   Olivier Meunier & Association Dotclear
 * @copyright   AGPL-3.0
 */
declare(strict_types=1);

namespace Dotclear\Helper\OAuth2\Client;

/**
 * @brief   oAuth2 client storage class.
 *
 * @author  Jean-Christian Paul Denis
 * @since   2.36
 */
abstract class Store
{
    /**
     * @var string CONTAINER_ID
     */
    public const CONTAINER_ID = 'OAuth2ClientConsumer';

    /**
     * Create new store instance.
     *
     * @param   string  $redirect_url   Redirect URL
     */
    public function __construct(protected string $redirect_url)
    {
    }

    /**
     * Get default redirect URL.
     *
     * @return  string  The redirect URL
     */
    public function getRedirectUrl(): string
    {
        return $this->redirect_url;
    }

    /**
     * Check if a consumer is configured.
     *
     * @param   string  $provider   The provider ID
     *
     * @return  bool    True if has configured provider
     */
    public function hasConsumer(string $provider): bool
    {
        return $this->getConsumer($provider)->isConfigured();
    }

    /**
     * Get a consumer representation.
     *
     * Read configured consumer from a database.
     *
     * @param   string  $provider   The provider ID
     *
     * @return  Consumer    The consumer instance
     */
    abstract public function getConsumer(string $provider): Consumer;

    /**
     * Set (save) a consumer.
     *
     * Write a configured consumer to a database.
     *
     * @param   string  $provider   The provider ID
     * @param   string  $key        The consumer key
     * @param   string  $secret     The consumer secret
     * @param   string  $domain     The consumer domain
     */
    abstract public function setConsumer(string $provider, #[\SensitiveParameter] string $key = '', #[\SensitiveParameter] string $secret = '', string $domain = ''): void;

    /**
     * Get a token (user).
     *
     * Read a configured user token from a database.
     *
     * @param   string  $provider   The provider ID
     * @param   string  $user       The user ID
     *
     * @return  Token   The token
     */
    abstract public function getToken(string $provider, string $user): Token;

    /**
     * Set (save) a token (user).
     *
     * Write a configured user token to a database.
     *
     * @param   string      $provider   The provider ID
     * @param   string      $user_id    The user ID
     * @param   null|Token  $token      The token instance
     */
    abstract public function setToken(string $provider, string $user_id, #[\SensitiveParameter] ?Token $token = null): void;

    /**
     * Unset (drop) a token (user).
     *
     * @param   string      $provider   The provider ID
     * @param   string      $user_id    The user ID
     */
    abstract public function delToken(string $provider, string $user_id): void;

    /**
     * Get user relation between provider account and blog account.
     *
     * @param   string  $provider   The provider ID
     * @param   string  $uid        The provider user ID
     *
     * @return  User  The blog user ID or an empty string
     */
    abstract public function getUser(string $provider, string $uid): User;

    /**
     * Set user relation between provider account and blog account.
     *
     * @param   string  $provider   The provider ID
     * @param   User    $user       The provider user ID
     * @param   string  $user_id    The blog user ID
     */
    abstract public function setUser(string $provider, User $user, string $user_id): void;

    /**
     * Unset user relation between provider account and blog account.
     *
     * @param   string      $provider   The provider ID
     * @param   string      $user_id    The user ID
     */
    abstract public function delUser(string $provider, string $user_id): void;

    /**
     * Get provider user info from local user.
     *
     * @param   string      $provider   The provider ID
     *
     * @return  User    The user instance
     */
    public function getLocalUser(string $provider): User
    {
        return new User([]);
    }

    /**
     * Get flow provider state from session.
     *
     * @param   string      $state   The state
     *
     * @return  string  The flow provider state
     */
    public function getState(string $state): string
    {
        if (static::CONTAINER_ID !== ''
            && isset($_SESSION[static::CONTAINER_ID])
            && is_array($_SESSION[static::CONTAINER_ID])
            && isset($_SESSION[static::CONTAINER_ID]['state'])
            && is_array($_SESSION[static::CONTAINER_ID]['state'])
            && array_key_exists($state, $_SESSION[static::CONTAINER_ID]['state'])
            && is_string($_SESSION[static::CONTAINER_ID]['state'][$state])
        ) {
            return $_SESSION[static::CONTAINER_ID]['state'][$state];
        }

        return '';
    }

    /**
     * Set flow provider state to session.
     *
     * @param   string      $provider   The provider ID
     * @param   string      $state      The provider state
     */
    public function setState(string $provider, string $state): void
    {
        if (static::CONTAINER_ID === '') {
            return;
        }

        if (!isset($_SESSION[static::CONTAINER_ID])
            || !is_array($_SESSION[static::CONTAINER_ID])
        ) {
            $_SESSION[static::CONTAINER_ID] = [];
        }

        if (!isset($_SESSION[static::CONTAINER_ID]['state'])
            || !is_array($_SESSION[static::CONTAINER_ID]['state'])
        ) {
            $_SESSION[static::CONTAINER_ID]['state'] = [];
        }

        $_SESSION[static::CONTAINER_ID]['state'][$state] = $provider;
    }

    /**
     * Delete flow provider state from session.
     *
     * @param   string      $provider   The provider ID
     */
    public function delState(string $provider): void
    {
        if (static::CONTAINER_ID !== ''
            && isset($_SESSION[static::CONTAINER_ID])
            && is_array($_SESSION[static::CONTAINER_ID])
            && isset($_SESSION[static::CONTAINER_ID]['state'])
            && is_array($_SESSION[static::CONTAINER_ID]['state'])
            && false !== ($state = array_search($provider, $_SESSION[static::CONTAINER_ID]['state'], true))
        ) {
            unset($_SESSION[static::CONTAINER_ID]['state'][$state]);
        }
    }

    /**
     * Delete all flow states from session.
     */
    public function delStates(): void
    {
        if (static::CONTAINER_ID !== ''
            && isset($_SESSION[static::CONTAINER_ID])
            && is_array($_SESSION[static::CONTAINER_ID])
            && isset($_SESSION[static::CONTAINER_ID]['state'])
        ) {
            unset($_SESSION[static::CONTAINER_ID]['state']);
        }
    }

    /**
     * Get flow redirection from session.
     *
     * @return  string  The flow redirection
     */
    public function getRedir(): string
    {
        if (static::CONTAINER_ID !== ''
            && isset($_SESSION[static::CONTAINER_ID])
            && is_array($_SESSION[static::CONTAINER_ID])
            && isset($_SESSION[static::CONTAINER_ID]['redir'])
            && is_string($_SESSION[static::CONTAINER_ID]['redir'])
        ) {
            return $_SESSION[static::CONTAINER_ID]['redir'];
        }

        return $this->redirect_url;
    }

    /**
     * Set flow redirection to session.
     *
     * @param   string      $redir  The flow redirection
     */
    public function setRedir(string $redir): void
    {
        if (static::CONTAINER_ID === '') {
            return;
        }

        if (!isset($_SESSION[static::CONTAINER_ID])
            || !is_array($_SESSION[static::CONTAINER_ID])
        ) {
            $_SESSION[static::CONTAINER_ID] = [];
        }

        $_SESSION[static::CONTAINER_ID]['redir'] = $redir;
    }

    /**
     * Delete flow redirection from session.
     */
    public function delRedir(): void
    {
        if (static::CONTAINER_ID === '') {
            return;
        }

        if (isset($_SESSION[static::CONTAINER_ID])
            && is_array($_SESSION[static::CONTAINER_ID])
            && isset($_SESSION[static::CONTAINER_ID]['redir'])
        ) {
            unset($_SESSION[static::CONTAINER_ID]['redir']);
        }
    }

    /**
     * Create specific credential type.
     *
     * Used for token and user stored in credential db.
     *
     * @param   string  $provider   The provider
     */
    protected static function getType(string $provider): string
    {
        return substr('oauth2_' . $provider, 0, 31);
    }
}
