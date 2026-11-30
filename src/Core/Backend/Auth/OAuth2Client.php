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
    /**
     * Session key of application link confirmation.
     *
     * @since   2.41
     *
     * @var     string  LINK_SESSION
     */
    protected const LINK_SESSION = 'sess_oauth2_link';

    /**
     * Application link confirmation lifetime, in seconds.
     *
     * @since   2.41
     *
     * @var     int     LINK_TTL
     */
    public const LINK_TTL = 300;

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
        // Same checks as password sign in
        if (!App::auth()->checkUser($user_id, null, null, false) || App::auth()->findUserBlog() === false) {
            throw new Exception(__('Insufficient permissions.'));
        }

        // User must change password before signing in
        if (App::auth()->mustChangePassword()) {
            if (!App::auth()->allowPassChange()) {
                throw new Exception(__('You have to change your password before you can login.'));
            }

            LoginStep::start(LoginStep::STEP_CHANGE, $user_id, false, false, true);

            return true;
        }

        // An application sign in does not skip two factors authentication
        $otp = App::backend()->auth()->otp();
        if ($otp !== false && $otp->setUser($user_id)->isVerified()) {
            LoginStep::start(LoginStep::STEP_2FA, $user_id, false, false, true);

            return true;
        }

        App::session()->regenerate();
        App::session()->set('sess_user_id', $user_id);
        App::session()->set('sess_browser_uid', Http::browserUID(App::config()->masterKey()));

        return true;
    }

    /**
     * Get the URL to link an application to current user.
     *
     * @since   2.41
     *
     * @param   string  $service    The provider ID
     * @param   string  $redir      The URL to go back to
     *
     * @return  string  The URL, empty string if provider is not available
     */
    public function getAuthorizeUrl(string $service, string $redir): string
    {
        if (!$this->checkProvider($service)) {
            return '';
        }

        $url  = $this->getRedirectUrl();
        $sign = str_ends_with($url, '?') ? '' : (str_contains($url, '?') ? '&' : '?');

        return $url . $sign . 'authorize=' . $service . '&redir=' . urlencode($redir);
    }

    /**
     * Confirm that current user can link an application.
     *
     * Must be called after a successful identity check (password, passkey).
     *
     * @since   2.41
     *
     * @param   string  $service    The provider ID
     */
    public function confirmLink(string $service): void
    {
        App::session()->set(static::LINK_SESSION, [
            'service' => $service,
            'user'    => App::auth()->userID(),
            'time'    => time(),
        ]);
    }

    /**
     * Linking an application to a signed in user requires a recent identity confirmation,
     * a stolen session must not be enough to add a way to sign in.
     */
    protected function requestAuthorizationCode(): void
    {
        if (App::auth()->userID() !== '') {
            $service = isset($_REQUEST['authorize']) && is_string($service = $_REQUEST['authorize']) ? $service : '';
            $data    = App::session()->get(static::LINK_SESSION);
            App::session()->unset(static::LINK_SESSION);

            if (!is_array($data)
                || !isset($data['service'], $data['user'], $data['time'])
                || $data['service'] !== $service
                || $data['user']    !== App::auth()->userID()
                || !is_int($data['time'])
                || $data['time'] + static::LINK_TTL < time()
            ) {
                throw new Exception(__('You must confirm your identity to link an application.'));
            }
        }

        parent::requestAuthorizationCode();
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
