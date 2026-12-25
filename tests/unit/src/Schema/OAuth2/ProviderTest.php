<?php

declare(strict_types=1);

namespace Dotclear\Tests\Schema\OAuth2;

use Dotclear\Helper\OAuth2\Client\{Consumer, Http, Methods, Token, User};
use Dotclear\App;
use Dotclear\Schema\OAuth2\Auth0Connect;
use Dotclear\Schema\OAuth2\GithubConnect;
use Dotclear\Schema\OAuth2\GoogleConnect;
use Dotclear\Schema\OAuth2\Lwa;
use Dotclear\Schema\OAuth2\Provider;
use Dotclear\Schema\OAuth2\SlackConnect;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

interface SchemaProviderProbe
{
    /**
     * @param array<string, mixed> $response
     */
    public static function setResponse(array $response): void;
}

class LwaProbe extends Lwa implements SchemaProviderProbe
{
    use SchemaProviderProbeMethods;
}

class SlackConnectProbe extends SlackConnect implements SchemaProviderProbe
{
    use SchemaProviderProbeMethods;
}

class GoogleConnectProbe extends GoogleConnect implements SchemaProviderProbe
{
    use SchemaProviderProbeMethods;
}

class Auth0ConnectProbe extends Auth0Connect implements SchemaProviderProbe
{
    use SchemaProviderProbeMethods;
}

class GithubConnectProbe extends GithubConnect implements SchemaProviderProbe
{
    use SchemaProviderProbeMethods;
}

trait SchemaProviderProbeMethods
{
    /**
     * @var array<string, mixed>
     */
    public static array $response = [];

    /**
     * @param array<string, mixed> $response
     */
    public static function setResponse(array $response): void
    {
        static::$response = $response;
    }

    public function request(Methods $method, string $endpoint, array $query, Token $token, bool $json = true): string|array
    {
        return static::$response;
    }

    /**
     * @return string|array<string, string>
     */
    public function accessParameters(string $code): string|array
    {
        return $this->getAccessTokenParameters($code);
    }

    /**
     * @return array<string, string>
     */
    public function accessHeaders(string $code): array
    {
        return $this->getAccessTokenHeaders($code);
    }

    /**
     * @return string|array<array-key, mixed>
     */
    public function revokeParameters(Token $token): string|array
    {
        return $this->getRevokeTokenParameters($token);
    }

    /**
     * @return array<string, string>
     */
    public function revokeHeaders(Token $token): array
    {
        return $this->getRevokeTokenHeaders($token);
    }
}

class ProviderTest extends TestCase
{
    /**
     * @return array<string, array{class-string<Provider&SchemaProviderProbe>, array<string, mixed>}>
     */
    public static function providers(): array
    {
        return [
            'amazon' => [LwaProbe::class, ['user_id' => '42', 'name' => 'Amazon User', 'email' => 'user@example.test']],
            'slack' => [SlackConnectProbe::class, ['sub' => '42', 'name' => 'Slack User', 'picture' => 'https://example.test/avatar']],
            'google' => [GoogleConnectProbe::class, ['id' => '42', 'name' => 'Google User', 'email' => 'user@example.test', 'picture' => 'https://example.test/avatar']],
            'auth0' => [Auth0ConnectProbe::class, ['sub' => '42', 'nickname' => 'Auth0 User', 'email' => 'user@example.test', 'picture' => 'https://example.test/avatar']],
            'github' => [GithubConnectProbe::class, ['id' => '42', 'name' => 'GitHub User', 'email' => 'user@example.test', 'avatar_url' => 'https://example.test/avatar']],
        ];
    }

    /**
     * @param class-string<Provider&SchemaProviderProbe> $class
     * @param array<string, mixed>                        $response
     */
    #[DataProvider('providers')]
    public function testProviderParsesUserIdentity(string $class, array $response): void
    {
        $class::setResponse($response);
        $provider = new $class(
            new Consumer(['provider' => 'provider', 'key' => 'client', 'secret' => 'secret']),
            [],
            new Http()
        );

        $this->assertSame('OAUTH2', $class::getProtocol());
        $user = $provider->getUser(new Token());
        $this->assertSame('42', $user->get('uid'));
        $this->assertInstanceOf(User::class, $user);
    }

    public function testProviderSpecificTokenRequestFormats(): void
    {
        $consumer = new Consumer(['provider' => 'auth0connect', 'key' => 'client', 'secret' => 'secret']);
        $token = new Token(['access_token' => 'access', 'refresh_token' => 'refresh']);

        $previousSession = $_SESSION ?? null;
        App::session()->set('code_verifier', 'verifier');
        try {
            $lwa = new LwaProbe($consumer, [], new Http());
            $this->assertSame(['Accept' => 'application/json', 'Content-Type' => 'application/x-www-form-urlencoded;charset=UTF-8'], $lwa->accessHeaders('code'));
            $parameters = $lwa->accessParameters('code');
            $this->assertIsString($parameters);
            $this->assertStringContainsString('client_id=client', $parameters);
            $this->assertStringContainsString('code_verifier=verifier', $parameters);
        } finally {
            App::session()->set('code_verifier', null);
            if ($previousSession === null) {
                unset($_SESSION);
            } else {
                $_SESSION = $previousSession;
            }
        }

        $slack = new SlackConnectProbe($consumer, [], new Http());
        $this->assertSame([], $slack->revokeParameters($token));

        $auth0 = new Auth0ConnectProbe($consumer, [], new Http());
        $this->assertSame(['content-type' => 'application/json'], $auth0->revokeHeaders($token));
        $auth0Parameters = $auth0->revokeParameters($token);
        $this->assertIsString($auth0Parameters);
        $this->assertSame(
            ['client_id' => 'client', 'client_secret' => 'secret', 'token' => 'refresh'],
            json_decode($auth0Parameters, true)
        );

        $github = new GithubConnectProbe($consumer, [], new Http());
        $githubParameters = $github->revokeParameters($token);
        $this->assertIsString($githubParameters);
        $this->assertSame(['access_token' => 'access'], json_decode($githubParameters, true));
        $this->assertSame('application/vnd.github+json', $github->revokeHeaders($token)['accept']);
        $this->assertSame('Basic ' . base64_encode('client:secret'), $github->revokeHeaders($token)['authorization']);
    }
}
