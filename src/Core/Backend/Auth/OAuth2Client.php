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
use Dotclear\Helper\Network\Http;
use Dotclear\Helper\OAuth2\Client\{ Client, Provider };
use Dotclear\Schema\OAuth2\{ Auth0Connect, GithubConnect, GoogleConnect, Lwa, SlackConnect };
use Exception;

/**
 * @brief   oAuth2 client helper.
 *
 * @author  Jean-Christian Paul Denis
 * @since   2.36
 */
class OAuth2Client extends Client
{
    public function __construct(string $redirect_url = '')
    {
        parent::__construct(new OAuth2Store($redirect_url));
    }

    public function getDefaultServices(): array
    {
        return [
            GoogleConnect::PROVIDER_ID => GoogleConnect::class,
            GithubConnect::PROVIDER_ID => GithubConnect::class,
            SlackConnect::PROVIDER_ID  => SlackConnect::class,
            Auth0Connect::PROVIDER_ID  => Auth0Connect::class,
            Lwa::PROVIDER_ID           => Lwa::class,
        ];
    }

    protected function checkSession(): void
    {
        App::session()->start();
    }

    protected function requestActionError(Exception $e): bool
    {
        App::error()->add($e->getMessage());

        return true;
    }

    protected function checkUser(string $user_id): bool
    {
        if (App::auth()->checkUser($user_id, null, null, false)) {
            App::session()->regenerate();
            App::session()->set('sess_user_id', $user_id);
            App::session()->set('sess_browser_uid', Http::browserUID(App::config()->masterKey()));

            return true;
        }

        return false;
    }

    public function getDisabledProviders(): array
    {
        $disabled = json_decode(App::blog()->settings()->get(self::CONTAINER_ID)->getStr('disabled_providers', false));
        if (!is_array($disabled)) {
            return [];
        }

        return array_filter($disabled, is_string(...)); // Ensure all values are string
    }

    public function setDisabledProviders(array $providers): void
    {
        App::blog()->settings()->get(self::CONTAINER_ID)->put('disabled_providers', json_encode(array_values($providers)), App::blogWorkspace()::NS_STRING);
    }

    public function getProviderLogo(Provider $provider): string
    {
        return App::backend()->helper()->adminIcon($provider::getIcon() ?: '', true, '', '', 'icon-mini');
    }
}
