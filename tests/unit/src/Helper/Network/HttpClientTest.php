<?php

declare(strict_types=1);

namespace Dotclear\Helper\Network\HttpClient {
    use Dotclear\Tests\Helper\Network\HttpClientTest;

    /**
     * @return list<string>
     */
    function stream_get_transports(): array
    {
        return HttpClientTest::stream_get_transports();
    }
}

namespace Dotclear\Helper\Network {
    use Dotclear\Tests\Helper\Network\HttpClientTest;

    /**
     * @return list<string>
     */
    function stream_get_transports(): array
    {
        return HttpClientTest::stream_get_transports();
    }

    /**
     * @param resource $stream
     *
     * @return array<string, mixed>
     */
    function stream_get_meta_data(mixed $stream): array
    {
        return HttpClientTest::stream_get_meta_data($stream);
    }
}

namespace Dotclear\Helper\Network\Socket {
    use Dotclear\Tests\Helper\Network\HttpClientTest;

    function fsockopen(
        string $hostname,
        int $port = -1,
        ?int &$error_code = null,
        ?string &$error_message = null,
        ?float $timeout = null
    ): mixed {
        return HttpClientTest::fsockopen($hostname, $port, $error_code, $error_message, $timeout);
    }

    /**
     * @param int<0, 7>     $flags
     * @param resource|null $context
     */
    function stream_socket_client(
        string $address,
        ?int &$error_code = null,
        ?string &$error_message = null,
        ?float $timeout = null,
        int $flags = STREAM_CLIENT_CONNECT,
        mixed $context = null
    ): mixed {
        return HttpClientTest::stream_socket_client($address, $error_code, $error_message, $timeout, $flags, $context);
    }

    /**
     * @param resource          $stream
     * @param int<0, max>|null  $length
     */
    function fwrite(mixed $stream, string $data, ?int $length = null): int|false
    {
        return HttpClientTest::socketWrite($stream, $data, $length);
    }

    /**
     * @param resource $stream
     *
     * @return array<string, mixed>
     */
    function stream_get_meta_data(mixed $stream): array
    {
        return HttpClientTest::stream_get_meta_data($stream);
    }
}

namespace Dotclear\Tests\Helper\Network {
    use Dotclear\Core\Trackback;
    use Dotclear\Exception\BadRequestException;
    use Exception;
    use PHPUnit\Framework\Attributes\BackupGlobals;
    use PHPUnit\Framework\Attributes\DataProvider;
    use PHPUnit\Framework\Attributes\RunInSeparateProcess;
    use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
    use PHPUnit\Framework\TestCase;

    #[RunTestsInSeparateProcesses]
    class HttpClientTest extends TestCase
    {
        private static bool $no_ssl = false;

        private static bool $simulate_timeout = false;

        private static bool $mock_enabled = false;

        private static mixed $mock_handle = null;

        /**
         * @var list<array{0: string, 1: mixed}>
         */
        private static array $connections = [];

        /**
         * @var list<string>
         */
        private static array $responses = [];

        protected function setUp(): void
        {
            self::$no_ssl           = false;
            self::$simulate_timeout = false;
            self::$mock_enabled     = true;
            self::$responses        = [];
            self::$connections      = [];
        }

        /**
         * @param list<string> $responses
         */
        private function setResponses(array $responses): void
        {
            self::$responses = $responses;
        }

        public static function fsockopen(
            string $hostname,
            int $port = -1,
            ?int &$error_code = null,
            ?string &$error_message = null,
            ?float $timeout = null
        ): mixed {
            if (!self::$mock_enabled) {
                return \fsockopen($hostname, $port, $error_code, $error_message, $timeout);
            }

            $handle = fopen('php://temp', 'w+b');
            if ($handle === false) {
                return false;
            }

            self::$mock_handle = $handle;
            self::$responses   = self::$responses ?: [self::httpResponse(200, 'OK', "Blog management made easy\n", ['Content-Type: text/html'])];

            if (!self::$simulate_timeout) {
                fwrite($handle, array_shift(self::$responses));
                rewind($handle);
            }

            return $handle;
        }

        /**
         * @param resource      $stream
         * @param int<0, max>|null  $length
         */
        public static function socketWrite(mixed $stream, string $data, ?int $length = null): int|false
        {
            if ($stream === self::$mock_handle) {
                return strlen($length === null ? $data : substr($data, 0, $length));
            }

            return \fwrite($stream, $data, $length);
        }

        /**
         * @param list<string> $headers
         */
        private static function httpResponse(int $status, string $reason, string $body = '', array $headers = []): string
        {
            $headers[] = 'Content-Length: ' . strlen($body);

            return sprintf("HTTP/1.1 %d %s\r\n%s\r\n\r\n%s", $status, $reason, implode("\r\n", $headers), $body);
        }

        /**
         * @param resource $stream
         *
         * @return array<string, mixed>
         */
        public static function stream_get_meta_data(mixed $stream): array
        {
            if (self::$simulate_timeout) {
                return ['timed_out' => true];
            }

            // Mocked sockets are php://temp streams, which have no 'timed_out' key (unlike real sockets)
            return \stream_get_meta_data($stream) + ['timed_out' => false];
        }

        /**
         * @return list<string>
         */
        public static function stream_get_transports(): array
        {
            if (self::$no_ssl) {
                fwrite(STDOUT, 'Being tested with: ' . 'NO SSL' . "\n");

                return [];
            }

            return \stream_get_transports();
        }

        public function test(): void
        {
            $client = new \Dotclear\Helper\Network\HttpClient('example.com', 443, 5);

            $client->useSSL(false);

            $this->assertSame(
                'http://example.com:443',
                $client->getRequestURL()
            );

            $client->useSSL(true);

            $this->assertSame(
                'https://example.com',
                $client->getRequestURL()
            );
        }

        /**
         * @param  array{string, bool, array{bool, string, int, string, ?string, ?string}}  $data
         */
        #[DataProvider('dataProviderReadURL')]
        public function testReadURL(string $url, bool $status, array $data): void
        {
            $ssl  = false;
            $host = '';
            $port = 0;
            $path = '';
            $user = '';
            $pass = '';

            $this->assertSame(
                $status,
                \Dotclear\Helper\Network\HttpClient::readURL($url, $ssl, $host, $port, $path, $user, $pass)
            );
            $this->assertEquals(
                $data,
                [$ssl, $host, $port, $path, $user, $pass]
            );
        }

        /**
         * @return list<array{string, bool, array{bool, string, int, string, ?string, ?string}}>
         */
        public static function dataProviderReadURL(): array
        {
            return [
                // URL, return value, [ssl, host, port=0, path=/, user=null, password=null]
                // @phpstan-ignore argument.type
                ['http://example.com', true, [false, 'example.com', 80, '/', null, null]],
                // @phpstan-ignore argument.type
                ['https://example.com', true, [true, 'example.com', 443, '/', null, null]],
                // @phpstan-ignore argument.type
                ['example.com', false, [false, '', 0, '', null, null]],
                // @phpstan-ignore argument.type
                ['http://example.com/debug', true, [false, 'example.com', 80, '/debug', null, null]],
                // @phpstan-ignore argument.type
                ['http://noname@example.com/debug', true, [false, 'example.com', 80, '/debug', 'noname', null]],
                // @phpstan-ignore argument.type
                ['http://noname:password@example.com/debug', true, [false, 'example.com', 80, '/debug', 'noname', 'password']],
                // @phpstan-ignore argument.type
                ['http://:password@example.com/debug', true, [false, 'example.com', 80, '/debug', '', 'password']],
                // @phpstan-ignore argument.type
                ['http://example.com:80', true, [false, 'example.com', 80, '/', null, null]],
                // @phpstan-ignore argument.type
                ['http://example.com:8080', true, [false, 'example.com', 8080, '/', null, null]],
                // @phpstan-ignore argument.type
                ['ssl://example.com', false, [false, '', 0, '', null, null]],
                // @phpstan-ignore argument.type
                ['http://noname@example.com/debug?my=42', true, [false, 'example.com', 80, '/debug?my=42', 'noname', null]],
            ];
        }

        public function testQuickGet(): void
        {
            $ret = \Dotclear\Helper\Network\HttpClient::quickGet('http://dotclear.org');

            $this->assertIsString($ret);
            $this->assertNotSame('', $ret);
            $this->assertFalse(\Dotclear\Helper\Network\HttpClient::quickGet('ptsv3.com'));
        }

        public function testQuickGetSsl(): void
        {
            $ret = \Dotclear\Helper\Network\HttpClient::quickGet('https://dotclear.org');

            $this->assertIsString($ret);
            $this->assertNotSame('', $ret);
        }

        public function testQuickPost(): void
        {
            $ret = \Dotclear\Helper\Network\HttpClient::quickPost('https://example.com/post', ['my' => 42]);

            $this->assertIsString($ret);
            $this->assertNotSame('', $ret);
            $this->assertFalse(\Dotclear\Helper\Network\HttpClient::quickPost('ptsv3.com', ['my' => 42]));
        }

        public function testRequestTimeout(): void
        {
            self::$simulate_timeout = true;

            $this->expectException(Exception::class);
            $this->expectExceptionMessageIsOrContains('Socket timeout');

            (new \Dotclear\Helper\Network\HttpClient('example.com'))->get('/');
        }

        public function testQuickGetTimeout(): void
        {
            self::$simulate_timeout = true;

            $this->assertFalse(
                \Dotclear\Helper\Network\HttpClient::quickGet('http://example.com')
            );
        }

        public function testQuickPostTimeout(): void
        {
            self::$simulate_timeout = true;

            $this->assertFalse(
                \Dotclear\Helper\Network\HttpClient::quickPost('http://example.com', ['my' => 42])
            );
        }

        public function testVariousData(): void
        {
            $client = new \Dotclear\Helper\Network\HttpClient('example.com', 80);

            $this->assertTrue(
                $client->get('/', ['my' => 42, 'tab' => ['a', 'b', 18]])
            );
            $this->assertSame(
                'http://example.com/?my=42&tab=a&tab=b&tab=18',
                $client->getRequestURL()
            );
            $this->assertTrue(
                $client->get('/', 'single')
            );
            $this->assertSame(
                'http://example.com/?single',
                $client->getRequestURL()
            );
        }

        #[BackupGlobals(true)]
        public function testSetProxy(): void
        {
            define('HTTP_PROXY_HOST', '127.0.0.1');
            define('HTTP_PROXY_PORT', 80);

            $client = new \Dotclear\Helper\Network\HttpClient('example.com', 80);

            $this->assertTrue(
                $client->get('/', ['my' => 42])
            );
            $this->assertSame(
                'http://example.com/?my=42',
                $client->getRequestURL()
            );

            $client->setProxy(null, null);

            $this->assertTrue(
                $client->get('/', ['my' => 42])
            );
            $this->assertSame(
                'http://example.com/?my=42',
                $client->getRequestURL()
            );
        }

        public function testProperties(): void
        {
            $this->setResponses([
                self::httpResponse(200, 'OK', '{"message":"Request recorded","status":"success"}', ['Content-Type: application/json']),
            ]);
            $client = new \Dotclear\Helper\Network\HttpClient('example.com', 80);

            $client->setAuthorization('noname', 'password');
            $client->setUserAgent('Dotclear HTTP Client');
            $client->useGzip(true);
            $client->setPersistReferers(true);
            $client->setPersistCookies(true);
            $client->setCookies([
                'dcxd-dc2-git' => '61af8c3f8fcfa8921814cc9d2db0d87482e1ff76',
            ]);
            $client->setMoreHeader('Set-Cookie: dcxd-dc2-hg=0');

            $this->assertTrue(
                $client->post('/dotclear', ['my' => 42], 'UTF-8')
            );
            $this->assertSame(
                'http://example.com/dotclear',
                $client->getRequestURL()
            );
            $this->assertArrayHasKey(
                'content-type',
                $client->getHeaders()
            );
            $this->assertEquals(
                'application/json',
                $client->getHeader('content-type')
            );
            $this->assertSame(
                200,
                $client->getStatus()
            );
            $this->assertStringContainsString(
                '{"message":"Request recorded","status":"success"}',
                $client->getContent()
            );
            $this->assertEquals(
                [
                    'dcxd-dc2-git' => '61af8c3f8fcfa8921814cc9d2db0d87482e1ff76',
                ],
                $client->getCookies()
            );
        }

        public function testOutput(): void
        {
            $client = new \Dotclear\Helper\Network\HttpClient('example.com', 80);
            $output = realpath(sys_get_temp_dir()) . DIRECTORY_SEPARATOR . 'dc-temp-test-' . bin2hex(random_bytes(8)) . '.txt';

            try {
                $client->setOutput($output);

                $this->assertTrue($client->get('/', false));
                $this->assertStringContainsString('Blog management made easy', (string) file_get_contents($output));
            } finally {
                if (file_exists($output)) {
                    unlink($output);
                }
            }
        }

        public function testHeadersOnly(): void
        {
            $client = new \Dotclear\Helper\Network\HttpClient('example.com', 80);
            $client->setHeadersOnly(true);

            $this->assertTrue($client->get('/', false));
            $this->assertSame(200, $client->getStatus());
            $this->assertSame('', $client->getContent());
            $this->assertArrayHasKey('content-type', $client->getHeaders());
        }

        public function testCompressedResponseAndCookies(): void
        {
            $compressed = gzencode('compressed fixture');
            $this->assertIsString($compressed);
            $this->setResponses([
                self::httpResponse(200, 'OK', $compressed, [
                    'Content-Type: text/plain',
                    'Content-Encoding: gzip',
                    'Set-Cookie: session=abc; Path=/',
                    'Set-Cookie: invalid',
                    'Set-Cookie: token=xyz; Secure',
                ]),
            ]);
            $client = new HttpClientTester('example.com', 80);
            $client->useGzip(true);
            $client->setCookieHost('example.com');

            $this->assertTrue($client->get('/'));
            $this->assertSame('compressed fixture', $client->getContent());
            $this->assertSame(['session' => 'abc', 'token' => 'xyz'], $client->getCookies());
        }

        public function testMoreHeader(): void
        {
            $client = new \Dotclear\Helper\Network\HttpClient('example.com', 80);
            $client->setAuthorization('noname', 'password');
            $client->setUserAgent('Dotclear HTTP Client');
            $client->useGzip(true);
            $client->setMoreHeader('Referrer Policy: strict-origin');

            $this->assertTrue($client->post('/', ['my' => 42], 'UTF-8'));
            $this->assertSame('http://example.com/', $client->getRequestURL());
            $this->assertArrayHasKey('content-type', $client->getHeaders());
            $this->assertSame(200, $client->getStatus());
            $this->assertStringContainsString('Blog management made easy', $client->getContent());
            $this->assertSame([], $client->getCookies());

            $client->voidMoreHeaders();

            $this->assertTrue($client->post('/', ['my' => 42], 'UTF-8'));
            $this->assertSame('http://example.com/', $client->getRequestURL());
            $this->assertArrayHasKey('content-type', $client->getHeaders());
            $this->assertSame(200, $client->getStatus());
            $this->assertSame([], $client->getCookies());
        }

        public function testRedirect(): void
        {
            $this->setResponses([
                self::httpResponse(302, 'Found', '', [
                    'Location: https://example.com/redirected',
                    'Location: https://ignored.example/second',
                ]),
                self::httpResponse(200, 'OK', 'redirected', ['Content-Type: text/plain']),
            ]);
            $client = new \Dotclear\Helper\Network\HttpClient('example.net', 80);

            $this->assertTrue($client->get('/'));
            $this->assertSame('https://example.com/redirected', $client->getRequestURL());
            $this->assertSame(200, $client->getStatus());
            $this->assertSame('redirected', $client->getContent());
        }

        /**
         * @param int<0, 7>     $flags
         * @param resource|null $context
         */
        public static function stream_socket_client(
            string $address,
            ?int &$error_code = null,
            ?string &$error_message = null,
            ?float $timeout = null,
            int $flags = STREAM_CLIENT_CONNECT,
            mixed $context = null
        ): mixed {
            if (!self::$mock_enabled) {
                return \stream_socket_client($address, $error_code, $error_message, $timeout, $flags, $context);
            }

            $options             = is_resource($context) ? stream_context_get_options($context) : [];
            $ssl                 = $options['ssl'] ?? [];
            self::$connections[] = [$address, is_array($ssl) ? ($ssl['peer_name'] ?? null) : null];

            // This one does not respond
            if (str_contains($address, '192.0.2.1:')) {
                return false;
            }

            return self::fsockopen($address);
        }

        public function testHostResolver(): void
        {
            $this->setResponses([
                self::httpResponse(302, 'Found', '', ['Location: https://example.com/redirected']),
                self::httpResponse(200, 'OK', 'redirected', ['Content-Type: text/plain']),
            ]);

            $hosts  = [];
            $client = new \Dotclear\Helper\Network\HttpClient('example.net', 80);
            $client->setHostResolver(function (string $host) use (&$hosts): array {
                $hosts[] = $host;

                return $host === 'example.net' ? ['192.0.2.1', '192.0.2.2'] : ['2001:db8::1'];
            });

            $this->assertTrue($client->get('/'));
            $this->assertSame('redirected', $client->getContent());

            // One resolution by connection, then connections are done with the given addresses only
            $this->assertSame(['example.net', 'example.com'], $hosts);
            $this->assertSame([
                ['tcp://192.0.2.1:80', 'example.net'],
                ['tcp://192.0.2.2:80', 'example.net'],
                ['ssl://[2001:db8::1]:443', 'example.com'],
            ], self::$connections);
        }

        public function testHostResolverRedirectToPrivateHost(): void
        {
            $this->setResponses([
                self::httpResponse(302, 'Found', '', ['Location: http://127.0.0.1/internal']),
            ]);
            $client = new \Dotclear\Helper\Network\HttpClient('192.0.2.2', 80);
            $client->setHostResolver(fn (string $host): array => $host === '192.0.2.2' ? [$host] : Trackback::getPublicAddresses($host));

            try {
                $client->get('/');
                $this->fail('Redirect to a private host should be refused');
            } catch (BadRequestException) {
                $this->assertSame([['tcp://192.0.2.2:80', '192.0.2.2']], self::$connections);
            }
        }

        public function testHostResolverWithoutAddress(): void
        {
            $client = new \Dotclear\Helper\Network\HttpClient('example.net', 80);
            $client->setHostResolver(fn (string $host): array => []);

            $this->expectException(Exception::class);
            $this->expectExceptionMessageIsOrContains('Unable to resolve host: example.net');

            $client->get('/');
        }

        #[DataProvider('dataProviderAddresses')]
        public function testPublicAddresses(string $ip, bool $public): void
        {
            if (!$public) {
                $this->expectException(BadRequestException::class);
            }

            $this->assertSame([$ip], Trackback::getPublicAddresses($ip));
        }

        /**
         * @return list<array{0: string, 1: bool}>
         */
        public static function dataProviderAddresses(): array
        {
            return [
                ['8.8.8.8', true],
                ['2001:4860:4860::8888', true],
                ['64:ff9b::808:808', true],
                ['0.0.0.0', false],
                ['10.0.0.1', false],
                ['100.64.0.1', false],
                ['127.0.0.1', false],
                ['169.254.169.254', false],
                ['224.0.0.1', false],
                ['255.255.255.255', false],
                ['::', false],
                ['::1', false],
                ['::127.0.0.1', false],
                ['::ffff:127.0.0.1', false],
                ['::ffff:a00:1', false],
                ['64:ff9b::7f00:1', false],
                ['2002:7f00:1::', false],
                ['fd00::1', false],
                ['fe80::1', false],
                ['fec0::1', false],
                ['ff02::1', false],
            ];
        }

        public function testRedirectValidator(): void
        {
            $this->setResponses([
                self::httpResponse(302, 'Found', '', ['Location: http://127.0.0.1/internal']),
            ]);
            $client = new \Dotclear\Helper\Network\HttpClient('example.net', 80);
            $client->setRedirectValidator(Trackback::checkPublicURL(...));

            $this->expectException(BadRequestException::class);
            $this->expectExceptionMessageIsOrContains('Source URL must target a public host.');

            $client->get('/');
        }

        public function testHandlerRedirect(): void
        {
            $this->setResponses([
                self::httpResponse(404, 'Not Found', 'missing', ['Content-Type: text/plain']),
            ]);
            $client = new \Dotclear\Helper\Network\HttpClient('example.net', 80);

            $client->setHandleRedirects(false);

            $this->assertTrue(
                $client->get('/')
            );
            $this->assertSame(
                'http://example.net/',
                $client->getRequestURL()
            );
            $this->assertArrayHasKey(
                'content-type',
                $client->getHeaders()
            );
            $this->assertSame(
                404,
                $client->getStatus()
            );
        }

        public function testMaxRedirect(): void
        {
            $client = new \Dotclear\Helper\Network\HttpClient('example.com', 80);

            $client->setMaxRedirects(1);

            $this->expectException(Exception::class);

            $client->get('/');

            $this->expectExceptionMessageIsOrContains('Number of redirects exceeded maximum (1)');
        }

        public function testInvalidStatusLine(): void
        {
            $this->setResponses(["not an HTTP status\r\n\r\n"]);
            $client = new \Dotclear\Helper\Network\HttpClient('example.com', 80);

            $this->expectException(Exception::class);
            $this->expectExceptionMessageIsOrContains('Status code line invalid: not an HTTP status');
            $client->get('/');
        }

        public function testDebug(): void
        {
            $client = new \Dotclear\Helper\Network\HttpClient('example.com', 443);
            $client->setDebug(true);

            ob_start();

            try {
                $this->assertTrue($client->get('/'));
                $this->assertStringContainsString('HttpClient Debug:', (string) ob_get_contents());
            } finally {
                ob_end_clean();
            }
        }

        #[RunInSeparateProcess]
        public function testSSLDisabled(): void
        {
            $client       = new \Dotclear\Helper\Network\HttpClient('example.com', 80);
            self::$no_ssl = true;

            $this->expectException(Exception::class);
            $this->expectExceptionMessageIsOrContains('SSL support is not available');
            $client->useSSL(true);
        }
    }

    class HttpClientTester extends \Dotclear\Helper\Network\HttpClient
    {
        public function setCookieHost(string $host): void
        {
            $this->cookie_host = $host;
        }
    }
}
