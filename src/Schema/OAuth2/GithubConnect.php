<?php

/**
 * @package     Dotclear
 *
 * @copyright   Olivier Meunier & Association Dotclear
 * @copyright   AGPL-3.0
 */
declare(strict_types=1);

namespace Dotclear\Schema\OAuth2;

use Dotclear\Helper\OAuth2\Client\{ Methods, Token, User };

/**
 * @brief   Github oAuth2 client provider class.
 *
 * @note    This provider is limited to connection stuff
 *
 * @author  Jean-Christian Paul Denis
 * @since   2.36
 */
class GithubConnect extends Provider
{
    public const PROVIDER_ID = 'githubconnect';

    public const PROVIDER_NAME = 'Github';

    public const PROVIDER_DESCRIPTION = 'Allow user connection using %s application.';

    public const CONSOLE_URL = 'https://github.com/settings/applications/';

    public const AUTHORIZE_URL = 'https://github.com/login/oauth/authorize';

    public const ACCESS_TOKEN_URL = 'https://github.com/login/oauth/access_token';

    public const REVOKE_TOKEN_URL = 'https://api.github.com/applications/%s/token';

    public const REQUEST_URL = 'https://api.github.com/';

    public const DEFAULT_SCOPE = ['read:user', 'user:email'];

    /**
     * Delete the application token (not the "credentials/revoke" API, which is for exposed tokens and alerts the user).
     *
     * @see https://docs.github.com/rest/apps/oauth-applications#delete-an-app-token
     */
    public function getRevokeToken(string|array $parameters, array $headers): void
    {
        // We don't take care of response
        $this->http->request(Methods::DELETE, $this->getRevokeTokenUri(), $parameters, $headers);
    }

    public function getRevokeTokenUri(): string
    {
        $key = is_string($key = $this->consumer->get('key')) ? $key : '';

        return sprintf(static::REVOKE_TOKEN_URL, rawurlencode($key));
    }

    protected function getRevokeTokenParameters(#[\SensitiveParameter] Token $token): string
    {
        return (string) json_encode([
            'access_token' => $token->get('access_token'),
        ]);
    }

    protected function getRevokeTokenHeaders(#[\SensitiveParameter] Token $token): array
    {
        $key    = is_string($key = $this->consumer->get('key')) ? $key : '';
        $secret = is_string($secret = $this->consumer->get('secret')) ? $secret : '';

        return [
            'accept'        => 'application/vnd.github+json',
            'content-type'  => 'application/json',
            'authorization' => 'Basic ' . base64_encode($key . ':' . $secret),
        ];
    }

    public function getUser(#[\SensitiveParameter] Token $token): User
    {
        return User::parseUser($this->request(Methods::GET, 'user', [], $token), [
            'uid'         => 'id',
            'displayname' => 'name',
            'email'       => 'email',
            'avatar'      => 'avatar_url',
        ]);
    }
}
