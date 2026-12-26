<?php

declare(strict_types=1);

namespace Dotclear\Tests\Helper\Html;

use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

class HtmlValidatorTestDouble extends \Dotclear\Helper\Html\HtmlValidator
{
    public function perform(string $html, string $charset = 'UTF-8'): bool
    {
        return !str_contains($html, '</b>');
    }

    public function getErrors(): string
    {
        return '<ol><li>invalid</li></ol>';
    }
}

#[AllowMockObjectsWithoutExpectations]
class HtmlValidatorTest extends TestCase
{
    public function testNetworkError(): void
    {
        $validator = $this->createPartialMock(\Dotclear\Helper\Html\HtmlValidator::class, ['getStatus', 'post']);
        $validator->method('getStatus')->willReturn(500);
        $validator->expects($this->exactly(2))->method('post');

        $this->expectException(\Exception::class);
        // @phpstan-ignore method.deprecated
        $this->expectExceptionMessageIsOrContains('Status code line invalid.');

        $doc = $validator->getDocument('<p>Hello</p>');
        $validator->perform($doc);
    }

    public function testGetDocument(): void
    {
        $validator = new \Dotclear\Helper\Html\HtmlValidator();
        $str       = <<<EODTIDY
            <p>Hello</p>
            EODTIDY;
        $doc = <<<EODTIDYV
            <!DOCTYPE html>
            <html>
            <head>
            <title>validation</title>
            </head>
            <body>
            <p>Hello</p>
            </body>
            </html>
            EODTIDYV;

        $this->assertSame(
            $doc,
            $validator->getDocument($str)
        );
    }

    public function testGetErrors(): void
    {
        $str = <<<EODTIDYE
            <p>Hello</b>
            EODTIDYE;
        $err = <<<EODTIDYF
            <ol><li class="error"><p><strong>Error</strong>: Stray end tag <code>b</code>.</p><p class="location">From line 7, column 9; to line 7, column 12</p><p class="extract"><code>&gt;↩&lt;p&gt;Hello&lt;/b&gt;↩&lt;/bod</code></p></li><li class="info warning"><p><strong>Warning</strong>: Consider adding a <code>lang</code> attribute to the <code>html</code> start tag to declare the language of this document.</p><p class="location">From line 1, column 16; to line 2, column 6</p><p class="extract"><code>TYPE html&gt;↩&lt;html&gt;↩&lt;head</code></p></li></ol>
            EODTIDYF;
        $response  = $err . '<p class="failure">There were errors.</p>';
        $validator = $this->createPartialMock(\Dotclear\Helper\Html\HtmlValidator::class, ['getStatus', 'getContent', 'post']);
        $validator->method('getStatus')->willReturn(200);
        $validator->method('getContent')->willReturn($response);

        $this->assertEquals(
            '',
            $validator->getErrors()
        );

        $this->assertEquals(
            false,
            $validator->perform($validator->getDocument($str))
        );

        $this->assertEquals(
            $err,
            $validator->getErrors()
        );
    }

    public function testValidate(): void
    {
        $validate = HtmlValidatorTestDouble::validate('<p>Hello</p>');

        $this->assertSame(['valid' => true, 'errors' => null], $validate);

        $validate = HtmlValidatorTestDouble::validate('<p>Hello</b>');

        $this->assertSame(false, $validate['valid']);
        $this->assertSame('<ol><li>invalid</li></ol>', $validate['errors']);
    }

    public function testUsesValidatorNuWhenPrimaryServiceFails(): void
    {
        $hosts     = [];
        $postCount = 0;
        $validator = $this->createPartialMock(\Dotclear\Helper\Html\HtmlValidator::class, ['getStatus', 'getContent', 'post']);
        $validator->method('getStatus')->willReturn(200);
        $validator->method('getContent')->willReturn('<p class="success">The document validates according to the specified schema(s).</p>');
        $validator->expects($this->exactly(2))
            ->method('post')
            ->willReturnCallback(function () use ($validator, &$hosts, &$postCount): bool {
                $hosts[] = parse_url($validator->getRequestURL(), PHP_URL_HOST);
                if (++$postCount === 1) {
                    throw new \Exception('Primary validator is unavailable.');
                }

                return true;
            });

        $this->assertTrue($validator->perform('<p>Hello</p>'));
        $this->assertSame(['validator.w3.org', 'validator.nu'], $hosts);
    }
}
