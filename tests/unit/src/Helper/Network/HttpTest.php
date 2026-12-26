<?php

declare(strict_types=1);

namespace Dotclear\Helper\Network {
    use Exception;

    function dotclear_exit(): void
    {
        throw new Exception('Exit application', 13);
    }
}

namespace Dotclear\Tests\Helper\Network {
    use PHPUnit\Framework\Attributes\BackupGlobals;
    use PHPUnit\Framework\TestCase;

    class HttpTest extends TestCase
    {
        private string $testDirectory;

        protected function setUp(): void
        {
            $this->testDirectory                                = (string) realpath(implode(DIRECTORY_SEPARATOR, [__DIR__, '..', '..', '..', 'fixtures', 'src', 'Helper', 'File']));
            \Dotclear\Helper\Network\Http::$https_scheme_on_443 = false;
            \Dotclear\Helper\Network\Http::$reverse_proxy       = false;
            \Dotclear\Helper\Network\Http::$cache_max_age       = 0;
        }

        #[BackupGlobals(true)]
        public function testGetHost(): void
        {
            /* Test getHost
             * In CLI mode superglobal variable $_SERVER is not set correctly
             */

            // Normal
            $_SERVER['HTTP_HOST']   = 'localhost';
            $_SERVER['SERVER_PORT'] = 80;

            $this->assertEquals(
                'http://localhost',
                \Dotclear\Helper\Network\Http::getHost()
            );

            // On a different port
            $_SERVER['SERVER_PORT'] = 8080;

            $this->assertEquals(
                'http://localhost:8080',
                \Dotclear\Helper\Network\Http::getHost()
            );

            // On a mapped port (container, …): client port is in host header, server listens on another one
            $_SERVER['HTTP_HOST']   = 'localhost:8080';
            $_SERVER['SERVER_PORT'] = 80;

            $this->assertEquals(
                'http://localhost:8080',
                \Dotclear\Helper\Network\Http::getHost()
            );

            // On a mapped default port
            $_SERVER['HTTP_HOST']   = 'localhost:80';
            $_SERVER['SERVER_PORT'] = 8080;

            $this->assertEquals(
                'http://localhost',
                \Dotclear\Helper\Network\Http::getHost()
            );

            $_SERVER['HTTP_HOST'] = 'localhost';

            // On secure port without enforcing TLS
            $_SERVER['SERVER_PORT'] = 443;

            $this->assertContains(
                \Dotclear\Helper\Network\Http::getHost(),
                ['http://localhost:443', 'https://localhost']
            );

            // On secure via $_SERVER
            $_SERVER['HTTPS'] = 'on';

            $this->assertEquals(
                'https://localhost',
                \Dotclear\Helper\Network\Http::getHost()
            );

            // On sercure port with enforcing TLS
            $_SERVER['SERVER_PORT']                             = 443;
            \Dotclear\Helper\Network\Http::$https_scheme_on_443 = true;

            $this->assertEquals(
                'https://localhost',
                \Dotclear\Helper\Network\Http::getHost()
            );
        }

        #[BackupGlobals(true)]
        public function testGetHostFallbackToServerName(): void
        {
            unset($_SERVER['HTTP_HOST']);
            $_SERVER['SERVER_NAME'] = 'localhost';
            $_SERVER['SERVER_PORT'] = 80;

            $this->assertSame(
                'http://localhost',
                \Dotclear\Helper\Network\Http::getHost()
            );
        }

        public function testGetHostFromURL(): void
        {
            $this->assertEquals(
                'https://www.dotclear.org',
                \Dotclear\Helper\Network\Http::getHostFromURL('https://www.dotclear.org/is-good-for-you/')
            );

            // Note: An empty string might be confuse
            $this->assertEquals(
                '',
                \Dotclear\Helper\Network\Http::getHostFromURL('http:/www.dotclear.org/is-good-for-you/')
            );
        }

        #[BackupGlobals(true)]
        public function testGetSelfURI(): void
        {
            $_SERVER['HTTP_HOST']   = 'localhost';
            $_SERVER['SERVER_PORT'] = 80;
            $_SERVER['REQUEST_URI'] = '/test.html';

            $this->assertEquals(
                'http://localhost/test.html',
                \Dotclear\Helper\Network\Http::getSelfURI()
            );

            // It's usually unlikly, but unlikly is not impossible.
            $_SERVER['REQUEST_URI'] = 'test.html';

            $this->assertEquals(
                'http://localhost/test.html',
                \Dotclear\Helper\Network\Http::getSelfURI()
            );

            // Check with HTTPS
            $_SERVER['HTTPS']       = 'on';
            $_SERVER['HTTP_HOST']   = 'localhost';
            $_SERVER['SERVER_PORT'] = 80;
            $_SERVER['REQUEST_URI'] = '/test.html';

            $this->assertEquals(
                'https://localhost/test.html',
                \Dotclear\Helper\Network\Http::getSelfURI()
            );

            // Check with HTTPS and port 443
            $_SERVER['HTTPS']       = 'on';
            $_SERVER['HTTP_HOST']   = 'localhost';
            $_SERVER['SERVER_PORT'] = 443;
            $_SERVER['REQUEST_URI'] = '/test.html';

            $this->assertEquals(
                'https://localhost/test.html',
                \Dotclear\Helper\Network\Http::getSelfURI()
            );

            // Force scheme
            \Dotclear\Helper\Network\Http::$https_scheme_on_443 = true;

            $_SERVER['HTTP_HOST']   = 'localhost';
            $_SERVER['SERVER_PORT'] = 80;
            $_SERVER['REQUEST_URI'] = '/test.html';

            $this->assertEquals(
                'https://localhost/test.html',
                \Dotclear\Helper\Network\Http::getSelfURI()
            );

            $_SERVER['HTTP_HOST']   = 'localhost';
            $_SERVER['SERVER_PORT'] = 443;
            $_SERVER['REQUEST_URI'] = '/test.html';

            $this->assertEquals(
                'https://localhost/test.html',
                \Dotclear\Helper\Network\Http::getSelfURI()
            );
        }

        #[BackupGlobals(true)]
        public function testPrepareRedirect(): void
        {
            $_SERVER['HTTP_HOST']   = 'localhost';
            $_SERVER['SERVER_PORT'] = 80;
            $_SERVER['REQUEST_URI'] = '/test.html';

            $prepareRedirect = new \ReflectionMethod(\Dotclear\Helper\Network\Http::class, 'prepareRedirect');

            $this->assertEquals(
                'http://www.dotclear.org/auth.html',
                $prepareRedirect->invokeArgs(null, ['http://www.dotclear.org/auth.html'])
            );
            $this->assertEquals(
                'https://www.dotclear.org/auth.html',
                $prepareRedirect->invokeArgs(null, ['https://www.dotclear.org/auth.html'])
            );

            $_SERVER['PHP_SELF'] = 'bin';
            $this->assertEquals(
                'http://localhost/auth.html',
                $prepareRedirect->invokeArgs(null, ['auth.html'])
            );
            $this->assertEquals(
                'http://localhost/admin/auth.html',
                $prepareRedirect->invokeArgs(null, ['/admin/auth.html'])
            );

            $_SERVER['PHP_SELF'] = '/test.php';

            $this->assertEquals(
                'http://localhost/auth.html',
                $prepareRedirect->invokeArgs(null, ['auth.html'])
            );
        }

        public function testConcatURL(): void
        {
            $this->assertEquals(
                'http://localhost/index.html',
                \Dotclear\Helper\Network\Http::concatURL('http://localhost', 'index.html')
            );
            $this->assertEquals(
                'http://localhost/page/index.html',
                \Dotclear\Helper\Network\Http::concatURL('http://localhost', 'page/index.html')
            );
            $this->assertEquals(
                'http://localhost/page/index.html',
                \Dotclear\Helper\Network\Http::concatURL('http://localhost', '/page/index.html')
            );
            $this->assertEquals(
                'http://localhost/index.html',
                \Dotclear\Helper\Network\Http::concatURL('http://localhost/', 'index.html')
            );
            $this->assertEquals(
                'http://localhost/page/index.html',
                \Dotclear\Helper\Network\Http::concatURL('http://localhost/', 'page/index.html')
            );
            $this->assertEquals(
                'http://localhost/page/index.html',
                \Dotclear\Helper\Network\Http::concatURL('http://localhost/', '/page/index.html')
            );
            $this->assertEquals(
                'http://localhost/admin/index.html',
                \Dotclear\Helper\Network\Http::concatURL('http://localhost/admin', 'index.html')
            );
            $this->assertEquals(
                'http://localhost/admin/page/index.html',
                \Dotclear\Helper\Network\Http::concatURL('http://localhost/admin', 'page/index.html')
            );
            $this->assertEquals(
                'http://localhost/page/index.html',
                \Dotclear\Helper\Network\Http::concatURL('http://localhost/admin', '/page/index.html')
            );
            $this->assertEquals(
                'http://localhost/admin/index.html',
                \Dotclear\Helper\Network\Http::concatURL('http://localhost/admin/', 'index.html')
            );
            $this->assertEquals(
                'http://localhost/admin/page/index.html',
                \Dotclear\Helper\Network\Http::concatURL('http://localhost/admin/', 'page/index.html')
            );
            $this->assertEquals(
                'http://localhost/page/index.html',
                \Dotclear\Helper\Network\Http::concatURL('http://localhost/admin/', '/page/index.html')
            );
        }

        #[BackupGlobals(true)]
        public function testRealIP(): void
        {
            $this->assertNull(
                \Dotclear\Helper\Network\Http::realIP()
            );

            $_SERVER['REMOTE_ADDR'] = '192.168.0.42';

            $this->assertEquals(
                '192.168.0.42',
                \Dotclear\Helper\Network\Http::realIP()
            );
        }

        #[BackupGlobals(true)]
        public function testBrowserUID(): void
        {
            unset($_SERVER['HTTP_USER_AGENT'], $_SERVER['HTTP_ACCEPT_CHARSET']);

            $this->assertEquals(
                'd82ae3c43cf5af4d0a8a8bc1f691ee5cc89332fd',
                \Dotclear\Helper\Network\Http::browserUID('dotclear')
            );

            $_SERVER['HTTP_USER_AGENT'] = 'Dotclear';

            $this->assertEquals(
                'ef1c4702c3b684637a95d482e39536a943fef7a1',
                \Dotclear\Helper\Network\Http::browserUID('dotclear')
            );

            $_SERVER['HTTP_ACCEPT_CHARSET'] = 'ISO-8859-1,utf-8;q=0.7,*;q=0.3';

            $this->assertEquals(
                'ce3880093944405b1c217b4e2fba05e93ccc07e4',
                \Dotclear\Helper\Network\Http::browserUID('dotclear')
            );

            unset($_SERVER['HTTP_USER_AGENT']);

            $this->assertEquals(
                'c1bb85ca96d62726648053f97922eee5ceda78e9',
                \Dotclear\Helper\Network\Http::browserUID('dotclear')
            );
        }

        #[BackupGlobals(true)]
        public function testGetAcceptLanguage(): void
        {
            unset($_SERVER['HTTP_ACCEPT_LANGUAGE']);

            $this->assertEquals(
                '',
                \Dotclear\Helper\Network\Http::getAcceptLanguage()
            );

            $_SERVER['HTTP_ACCEPT_LANGUAGE'] = 'fr-FR,fr;q=0.9,en-US;q=0.8,en;q=0.7';

            $this->assertEquals(
                'fr',
                \Dotclear\Helper\Network\Http::getAcceptLanguage()
            );
        }

        #[BackupGlobals(true)]
        public function testGetAcceptLanguages(): void
        {
            unset($_SERVER['HTTP_ACCEPT_LANGUAGE']);

            $this->assertEmpty(
                \Dotclear\Helper\Network\Http::getAcceptLanguages()
            );

            $_SERVER['HTTP_ACCEPT_LANGUAGE'] = 'fr-FR,fr;q=0.9,en-US;q=0.8,en;q=0.7';

            $list = \Dotclear\Helper\Network\Http::getAcceptLanguages();

            $this->assertCount(
                4,
                $list
            );
            $this->assertSame(
                ['fr-fr', 'fr', 'en-us', 'en'],
                $list
            );
        }

        #[BackupGlobals(true)]
        public function testCache(): void
        {
            \Dotclear\Helper\Network\Http::cache([]);

            $arr = \Dotclear\Helper\File\Files::getDirList($this->testDirectory);
            $fl  = [];
            if ($arr !== null) {
                foreach ($arr['files'] as $file) {
                    if ($file !== '.' && $file !== '..') {
                        $fl[] = $file;
                    }
                }
            }
            $_SERVER['HTTP_IF_MODIFIED_SINCE'] = 'Tue, 27 Feb 2004 10:17:09 GMT';

            // @phpstan-ignore method.deprecated
            $this->expectNotToPerformAssertions();
            \Dotclear\Helper\Network\Http::cache($fl);
        }

        #[BackupGlobals(true)]
        public function testEtag(): void
        {
            $_SERVER['HTTP_IF_NONE_MATCH'] = 'W/"67ab43", "54ed21", "7892dd"';

            // @phpstan-ignore method.deprecated
            $this->expectNotToPerformAssertions();
            \Dotclear\Helper\Network\Http::etag();
            \Dotclear\Helper\Network\Http::etag('bfc13a64729c4290ef5b2c2730249c88ca92d82d');
        }

        public function testHead(): void
        {
            // @phpstan-ignore method.deprecated
            $this->expectNotToPerformAssertions();
            \Dotclear\Helper\Network\Http::head(200);
            \Dotclear\Helper\Network\Http::head(200, '\\o/');
        }

        #[BackupGlobals(true)]
        public function testTrimRequest(): void
        {
            $_GET['single']      = 'single';
            $_GET['trim_single'] = ' trim_single ';
            $_GET['multiple']    = ['one ', 'two', ' three', ' four ', [' five ']];

            $_POST['post']       = ' test  ';
            $_REQUEST['request'] = ' test\\\'n\\\'test  ';
            $_COOKIE['cookie']   = ' test  ';

            \Dotclear\Helper\Network\Http::trimRequest();

            $this->assertEquals(
                'single',
                $_GET['single']
            );
            $this->assertEquals(
                'trim_single',
                $_GET['trim_single']
            );
            $multiple = $_GET['multiple'];
            $this->assertIsArray($multiple);
            $this->assertEquals(
                'one',
                $multiple[0]
            );
            $this->assertEquals(
                'two',
                $multiple[1]
            );
            $this->assertEquals(
                'three',
                $multiple[2]
            );
            $this->assertEquals(
                'four',
                $multiple[3]
            );
            $this->assertIsArray($multiple[4]);
            $this->assertEquals(
                'five',
                $multiple[4][0]
            );

            $this->assertEquals(
                'test',
                $_POST['post']
            );

            $this->assertEquals(
                'test\\\'n\\\'test',
                $_REQUEST['request']
            );

            $this->assertEquals(
                'test',
                $_COOKIE['cookie']
            );
        }

        #[BackupGlobals(true)]
        public function testReverseProxyHost(): void
        {
            \Dotclear\Helper\Network\Http::$reverse_proxy = true;
            $_SERVER['HTTP_X_FORWARDED_FOR']              = '192.0.2.1';
            $_SERVER['HTTP_X_FORWARDED_PROTO']            = 'https';
            $_SERVER['HTTP_HOST']                         = 'example.test:443';

            $this->assertSame('https://example.test', \Dotclear\Helper\Network\Http::getHost());

            $_SERVER['HTTP_X_FORWARDED_PROTO'] = 'http';
            $_SERVER['HTTP_HOST']              = 'example.test:80';
            $this->assertSame('http://example.test', \Dotclear\Helper\Network\Http::getHost());

            unset($_SERVER['HTTP_HOST']);
            $_SERVER['SERVER_NAME'] = 'fallback.test';
            $_SERVER['SERVER_PORT'] = '8080';
            $this->assertSame('http://fallback.test:8080', \Dotclear\Helper\Network\Http::getHost());

            $_SERVER['HTTP_HOST'] = 'example.test:0';
            $this->assertSame('http://example.test', \Dotclear\Helper\Network\Http::getHost());
        }

        #[BackupGlobals(true)]
        public function testReverseProxyRequiresProtocol(): void
        {
            \Dotclear\Helper\Network\Http::$reverse_proxy = true;
            $_SERVER['HTTP_X_FORWARDED_FOR']              = '192.0.2.1';
            unset($_SERVER['HTTP_X_FORWARDED_PROTO']);

            $this->expectException(\Exception::class);
            $this->expectExceptionMessageIsOrContains('Reverse proxy parametter is setted');
            \Dotclear\Helper\Network\Http::getHost();
        }

        #[BackupGlobals(true)]
        public function testCacheAndEtagNotModified(): void
        {
            $file = tempnam(sys_get_temp_dir(), 'http-cache-');
            $this->assertNotFalse($file);
            file_put_contents($file, 'cache');
            $time = filemtime($file);
            $this->assertNotFalse($time);
            $_SERVER['HTTP_IF_MODIFIED_SINCE'] = gmdate('D, d M Y H:i:s', $time) . ' GMT';

            try {
                try {
                    \Dotclear\Helper\Network\Http::cache([$file]);
                    $this->fail('Expected matching modification time to return a 304 response.');
                } catch (\Exception $exception) {
                    $this->assertSame('Exit application', $exception->getMessage());
                }

                $etag                          = '"' . md5('feed') . '"';
                $_SERVER['HTTP_IF_NONE_MATCH'] = 'W/"other", ' . addslashes($etag);

                try {
                    \Dotclear\Helper\Network\Http::etag('feed');
                    $this->fail('Expected matching entity tag to return a 304 response.');
                } catch (\Exception $exception) {
                    $this->assertSame('Exit application', $exception->getMessage());
                }
            } finally {
                unlink($file);
            }
        }
    }
}
