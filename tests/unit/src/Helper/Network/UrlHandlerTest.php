<?php

declare(strict_types=1);

namespace Dotclear\Tests\Helper\Network;

use Exception;
use PHPUnit\Framework\Attributes\BackupGlobals;
use PHPUnit\Framework\TestCase;

class UrlHandlerTest extends TestCase
{
    // Default handler
    public static function defaultHandler(?string $args = null): void
    {
        echo 'urlHandler:' . 'default' . ':' . ($args ?? '');
    }

    // Specific handler
    public static function myHandler(?string $args = null): void
    {
        echo 'urlHandler:' . 'my' . ':' . ($args ?? '');
    }

    // Specific handler
    public static function altHandler(?string $args = null): void
    {
        echo 'urlHandler:' . 'alt' . ':' . ($args ?? '');
    }

    // Exception handler
    public static function exceptionHandler(?string $args = null): void
    {
        echo 'urlHandler:' . 'exception' . ':' . ($args ?? '');
    }

    // Error handler, catch exception and output full error message
    public static function catchHandler(?string $args, string $type, Exception $e): bool
    {
        echo 'urlHandler:' . 'catch' . ':' . $type . ':' . ($args ?? '') . ':' . $e->getMessage() . ':' . $e->getCode();

        return true;
    }

    // Test methods

    public function test(): void
    {
        $url = new \Dotclear\Helper\Network\UrlHandler();

        $typeHandler = function (string $type, ?string $args = null) use ($url): string|false {
            ob_start();
            $url->callHandler($type, $args);
            $output = ob_get_contents();
            ob_end_clean();

            return $output;
        };

        $defaultHandler = function (?string $args = null) use ($url): string|false {
            ob_start();
            $url->callDefaultHandler($args);
            $output = ob_get_contents();
            ob_end_clean();

            return $output;
        };

        $this->expectException(Exception::class);

        $url->registerDefault([static::class, 'defaultHandler']);

        $this->assertEquals(
            'urlHandler:default:',
            $defaultHandler()
        );

        $url->register('my', '', '.*', [static::class, 'myHandler']);

        $this->assertEquals(
            'urlHandler:my:',
            $typeHandler('my')
        );

        $url->register('alt', '', '.*', [static::class, 'altHandler']);

        $this->assertEquals(
            'urlHandler:alt:',
            $typeHandler('alt')
        );

        $this->assertEquals(
            [
                'my',
                'alt',
            ],
            array_keys($url->getTypes())
        );

        $url->register('exception', '', '.*', [static::class, 'exceptionHandler']);

        $this->expectException(Exception::class);
        $this->expectExceptionMessageIsOrContains(
            'Error Processing Request'
        );

        $typeHandler('exception');

        $url->registerError([static::class, 'catchHandler']);

        $this->assertEquals(
            'urlHandler:exception:',
            $typeHandler('exception')
        );

        $url->unregister('my');

        $this->expectException(Exception::class);
        $this->expectExceptionMessageIsOrContains(
            'Unknown URL type'
        );

        $url->callHandler('my');
    }

    public function testUnset(): void
    {
        $url = new \Dotclear\Helper\Network\UrlHandler();

        $this->expectException(Exception::class);
        $this->expectExceptionMessageIsOrContains(
            'Undefined default URL handler'
        );

        $url->callDefaultHandler();

        $this->expectException(Exception::class);
        $this->expectExceptionMessageIsOrContains(
            'Unknown URL type'
        );

        $url->callHandler('default');

        $this->expectException(Exception::class);
        $this->expectExceptionMessageIsOrContains(
            'Unknown URL type'
        );

        $url->callHandler('my');
    }

    public function testGetBase(): void
    {
        $url = new \Dotclear\Helper\Network\UrlHandler();
        $url->registerDefault([static::class, 'defaultHandler']);
        $url->register('lang', '', 'lang', [static::class, 'myHandler']);
        $url->register('post', 'post', '^post/(.+)$', [static::class, 'altHandler']);
        $url->registerError([static::class, 'catchHandler']);

        $this->assertEquals(
            '',
            $url->getBase('lang')
        );
        $this->assertEquals(
            'post',
            $url->getBase('post')
        );
        $this->assertEquals(
            '',
            $url->getBase('top')
        );
        $this->assertEquals(
            '',
            $url->getBase('default')
        );
    }

    #[BackupGlobals(true)]
    public function testGetArgs(): void
    {
        $url = new \Dotclear\Helper\Network\UrlHandler();
        $url->registerDefault([static::class, 'defaultHandler']);
        $url->register('lang', '', 'lang', [static::class, 'myHandler']);
        $url->register('post', 'post', '^post/(.+)$', [static::class, 'altHandler']);
        $url->registerError([static::class, 'catchHandler']);

        $_SERVER['QUERY_STRING'] = '';
        $_SERVER['REQUEST_URI']  = 'https://example.com/index.php';

        $_SERVER['URL_REQUEST_PART'] = '';

        $type = '';
        $args = '';

        $url->getArgs($_SERVER['URL_REQUEST_PART'], $type, $args);

        $this->assertNull(
            $type
        );
        $this->assertNull(
            $args
        );

        $_SERVER['QUERY_STRING'] = 'lang';
        $_SERVER['REQUEST_URI']  = 'https://example.com/index.php?lang';
        $_GET['lang']            = '';
        $_REQUEST['lang']        = '';

        $_SERVER['URL_REQUEST_PART'] = 'lang';

        $type = '';
        $args = '';

        $url->getArgs($_SERVER['URL_REQUEST_PART'], $type, $args);

        $this->assertEquals(
            'lang',
            $type
        );
        $this->assertNull(
            $args
        );

        $_SERVER['QUERY_STRING'] = 'top=2';
        $_SERVER['REQUEST_URI']  = 'https://example.com/index.php?top=2';
        $_GET['top']             = '2';
        $_REQUEST['top']         = '2';

        $_SERVER['URL_REQUEST_PART'] = 'top=2';

        $type = '';
        $args = '';

        $url->getArgs($_SERVER['URL_REQUEST_PART'], $type, $args);

        $this->assertEquals(
            '',
            $type
        );
        $this->assertEquals(
            'top=2',
            $args
        );
    }

    #[BackupGlobals(true)]
    public function testGetArgsQueryString(): void
    {
        $url = new \Dotclear\Helper\Network\UrlHandler('query_string');
        $url->registerDefault([static::class, 'defaultHandler']);
        $url->register('lang', '', '^([a-zA-Z]{2}(?:-[a-z]{2})?(?:/page/[0-9]+)?)$', [static::class, 'myHandler']);
        $url->register('post', 'post', '^post/(.+)$', [static::class, 'altHandler']);
        $url->registerError([static::class, 'catchHandler']);

        $_SERVER['QUERY_STRING'] = 'post/2023/03/26/mypost&pub=1';
        $_SERVER['REQUEST_URI']  = 'https://example.com/index.php?post/2023/03/26/mypost&pub=1';
        $_GET['pub']             = '1';
        $_REQUEST['pub']         = '1';

        $_SERVER['URL_REQUEST_PART'] = 'post/2023/03/26/mypost&pub=1';

        $type = '';
        $args = '';

        $url->getArgs($_SERVER['URL_REQUEST_PART'], $type, $args);

        $this->assertEquals(
            'post',
            $type
        );
        $this->assertEquals(
            '2023/03/26/mypost&pub=1',
            $args
        );
    }

    #[BackupGlobals(true)]
    public function testGetArgsPathInfo(): void
    {
        $url = new \Dotclear\Helper\Network\UrlHandler('path_info');
        $url->registerDefault([static::class, 'defaultHandler']);
        $url->register('lang', '', '^([a-zA-Z]{2}(?:-[a-z]{2})?(?:/page/[0-9]+)?)$', [static::class, 'myHandler']);
        $url->register('post', 'post', '^post/(.+)$', [static::class, 'altHandler']);
        $url->registerError([static::class, 'catchHandler']);

        $_SERVER['QUERY_STRING'] = 'post/2023/03/26/mypost&pub=1';
        $_SERVER['REQUEST_URI']  = 'https://example.com/index.php/post/2023/03/26/mypost&pub=1';
        $_SERVER['PATH_INFO']    = 'post/2023/03/26/mypost';
        $_GET['pub']             = '1';
        $_REQUEST['pub']         = '1';

        $_SERVER['URL_REQUEST_PART'] = 'post/2023/03/26/mypost&pub=1';

        $type = '';
        $args = '';

        $url->getArgs($_SERVER['URL_REQUEST_PART'], $type, $args);

        $this->assertEquals(
            'post',
            $type
        );
        $this->assertEquals(
            '2023/03/26/mypost&pub=1',
            $args
        );
    }

    #[BackupGlobals(true)]
    public function testGetDocumentQueryString(): void
    {
        $url = new \Dotclear\Helper\Network\UrlHandler('query_string');
        $url->registerDefault([static::class, 'defaultHandler']);
        $url->register('lang', '', '^([a-zA-Z]{2}(?:-[a-z]{2})?(?:/page/[0-9]+)?)$', [static::class, 'myHandler']);
        $url->register('post', 'post', '^post/(.+)$', [static::class, 'altHandler']);
        $url->registerError([static::class, 'catchHandler']);

        $getDocument = function () use ($url): string|false {
            ob_start();
            $url->getDocument();
            $output = ob_get_contents();
            ob_end_clean();

            return $output;
        };

        $_SERVER['QUERY_STRING'] = 'post/2023/03/26/mypost&pub=1';
        $_SERVER['REQUEST_URI']  = 'https://example.com/index.php?post/2023/03/26/mypost&pub=1';
        $_GET['pub']             = '1';
        $_REQUEST['pub']         = '1';

        $this->assertEquals(
            'urlHandler:alt:2023/03/26/mypost',
            $getDocument()
        );
        $this->assertEquals(
            [
                'pub' => '1',
            ],
            $_GET
        );
        $this->assertEquals(
            [
                'pub' => '1',
            ],
            $_REQUEST
        );
    }

    #[BackupGlobals(true)]
    public function testGetDocumentPathInfo(): void
    {
        $url = new \Dotclear\Helper\Network\UrlHandler('path_info');
        $url->registerDefault([static::class, 'defaultHandler']);
        $url->register('lang', '', '^([a-zA-Z]{2}(?:-[a-z]{2})?(?:/page/[0-9]+)?)$', [static::class, 'myHandler']);
        $url->register('post', 'post', '^post/(.+)$', [static::class, 'altHandler']);
        $url->registerError([static::class, 'catchHandler']);

        $getDocument = function () use ($url): string|false {
            ob_start();
            $url->getDocument();
            $output = ob_get_contents();
            ob_end_clean();

            return $output;
        };

        $_SERVER['QUERY_STRING'] = 'post/2023/03/26/mypost&pub=1';
        $_SERVER['REQUEST_URI']  = 'https://example.com/index.php?post/2023/03/26/mypost&pub=1';
        $_SERVER['PATH_INFO']    = '/post/2023/03/26/mypost';
        $_GET['pub']             = '1';
        $_REQUEST['pub']         = '1';

        $this->assertEquals(
            'urlHandler:alt:2023/03/26/mypost',
            $getDocument()
        );
        $this->assertEquals(
            [
                'pub' => '1',
            ],
            $_GET
        );
        $this->assertEquals(
            [
                'pub' => '1',
            ],
            $_REQUEST
        );
    }

    #[BackupGlobals(true)]
    public function testGetDocumentDefault(): void
    {
        $url = new \Dotclear\Helper\Network\UrlHandler('query_string');
        $url->registerDefault([static::class, 'defaultHandler']);
        $url->register('lang', '', '^([a-zA-Z]{2}(?:-[a-z]{2})?(?:/page/[0-9]+)?)$', [static::class, 'myHandler']);
        $url->register('post', 'post', '^post/(.+)$', [static::class, 'altHandler']);
        $url->registerError([static::class, 'catchHandler']);

        $getDocument = function () use ($url): string|false {
            ob_start();
            $url->getDocument();
            $output = ob_get_contents();
            ob_end_clean();

            return $output;
        };

        $_SERVER['QUERY_STRING'] = 'top';
        $_SERVER['REQUEST_URI']  = 'https://example.com/index.php?top';
        $_GET['top']             = '';
        $_REQUEST['top']         = '';

        $this->assertEquals(
            'urlHandler:default:top',
            $getDocument()
        );
        $this->assertEquals(
            [],
            $_GET
        );
        $this->assertEquals(
            [],
            $_REQUEST
        );

        $this->assertEquals(
            'default',
            $url->getType()
        );
        $this->assertEquals(
            'query_string',
            $url->getMode()
        );

        $url->setType('static');
        $this->assertEquals(
            'static',
            $url->getType()
        );

        $url->setMode('path_info');
        $this->assertEquals(
            'path_info',
            $url->getMode()
        );
    }

    public function testTypesAndErrorHandlerPropagation(): void
    {
        $url = new \Dotclear\Helper\Network\UrlHandler();
        $url->register('post', 'post', '^post/(.+)$', static function (): void {
            throw new Exception('handler failed', 7);
        });

        $url->setType('post');
        $url->setMode('query_string');
        $this->assertSame('post', $url->getType());
        $this->assertTrue($url->isType('post'));
        $this->assertTrue($url->isType(['default', 42, 'post']));
        $this->assertFalse($url->isType(['default', 42]));
        $this->assertSame('query_string', $url->getMode());
        $this->assertArrayHasKey('post', $url->getTypes());

        $url->registerError(static fn (?string $args, string $type, Exception $exception): bool => false);
        $url->registerError(static fn (?string $args, string $type, Exception $exception): bool => true);
        $url->callHandler('post', '42');

        $propagating = new \Dotclear\Helper\Network\UrlHandler();
        $propagating->register('post', 'post', '^post/(.+)$', static function (): void {
            throw new Exception('handler failed', 7);
        });
        $propagating->registerError(static fn (?string $args, string $type, Exception $exception): bool => false);
        $this->expectException(Exception::class);
        $this->expectExceptionMessageIsOrContains('handler failed');
        $propagating->callHandler('post', '43');
    }
}
