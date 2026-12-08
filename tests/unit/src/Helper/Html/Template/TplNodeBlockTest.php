<?php

declare(strict_types=1);

namespace Dotclear\Tests\Helper\Html\Template;

use ArrayObject;
use Dotclear\Helper\Html\Template\Template;
use Dotclear\Helper\Html\Template\TplNode;
use Dotclear\Helper\Html\Template\TplNodeBlock;
use Dotclear\Helper\Html\Template\TplNodeText;
use PHPUnit\Framework\TestCase;

class TplNodeBlockTest extends TestCase
{
    private function getTemplate(): Template
    {
        $tpl = new Template(sys_get_temp_dir(), '$tpl');

        // Block callback: render tag attributes and content in a predictable way
        $tpl->addBlock('MyBlock', static function (array|ArrayObject $attr, string $content): string {
            $attributes = [];
            foreach ($attr as $key => $value) {
                $attributes[] = $key . '=' . (is_scalar($value) ? (string) $value : '?');
            }

            return '[' . implode(',', $attributes) . ']' . $content . '[/]';
        });

        return $tpl;
    }

    public function testTag(): void
    {
        $node = new TplNodeBlock('MyBlock', ['attr' => 'value']);

        $this->assertSame('MyBlock', $node->getTag());
    }

    public function testClosing(): void
    {
        $node = new TplNodeBlock('MyBlock', []);

        $this->assertFalse($node->isClosed());

        $node->setClosing();

        $this->assertTrue($node->isClosed());

        // Closing twice keeps it closed
        $node->setClosing();

        $this->assertTrue($node->isClosed());
    }

    public function testCompileNotClosed(): void
    {
        $node = new TplNodeBlock('MyBlock', ['attr' => 'value']);
        $node->addChild(new TplNodeText('content'));

        // Unclosed block content is silently ignored
        $this->assertSame('', $node->compile($this->getTemplate()));
    }

    public function testCompileClosed(): void
    {
        $node = new TplNodeBlock('MyBlock', ['attr' => 'value', 'num' => 3]);
        $node->addChild(new TplNodeText('content'));
        $node->setClosing();

        $this->assertSame('[attr=value,num=3]content[/]', $node->compile($this->getTemplate()));
    }

    public function testCompileClosedWithoutChildren(): void
    {
        $node = new TplNodeBlock('MyBlock', []);
        $node->setClosing();

        $this->assertSame('[][/]', $node->compile($this->getTemplate()));
    }

    public function testCompileNested(): void
    {
        $inner = new TplNodeBlock('MyBlock', ['level' => 2]);
        $inner->addChild(new TplNodeText('inner'));
        $inner->setClosing();

        $outer = new TplNodeBlock('MyBlock', ['level' => 1]);
        $outer->addChild(new TplNodeText('before-'));
        $outer->addChild($inner);
        $outer->addChild(new TplNodeText('-after'));
        $outer->setClosing();

        $this->assertSame($outer, $inner->getParent());
        $this->assertSame('[level=1]before-[level=2]inner[/]-after[/]', $outer->compile($this->getTemplate()));
    }

    public function testCompileNestedNotClosed(): void
    {
        $inner = new TplNodeBlock('MyBlock', []);
        $inner->addChild(new TplNodeText('inner'));

        $outer = new TplNodeBlock('MyBlock', []);
        $outer->addChild(new TplNodeText('before-'));
        $outer->addChild($inner);
        $outer->setClosing();

        // Only the unclosed inner block is ignored
        $this->assertSame('[]before-[/]', $outer->compile($this->getTemplate()));
    }

    public function testCompileUnknownBlock(): void
    {
        $node = new TplNodeBlock('UnknownBlock', []);
        $node->addChild(new TplNodeText('content'));
        $node->setClosing();

        $tpl = $this->getTemplate();

        // No callback and no unknown block handler
        $this->assertSame('', $node->compile($tpl));

        // With an unknown block handler
        $tpl->setUnknownBlockHandler(static fn (string $tag, array|ArrayObject $attr, string $content): string => $tag . ':' . $content);

        $this->assertSame('UnknownBlock:content', $node->compile($tpl));
    }

    public function testInRootNode(): void
    {
        $node = new TplNodeBlock('MyBlock', []);
        $node->addChild(new TplNodeText('content'));
        $node->setClosing();

        $root = new TplNode();
        $root->addChild($node);

        $this->assertSame($root, $node->getParent());
        $this->assertSame('ROOT', $root->getTag());
        $this->assertSame('[]content[/]', $root->compile($this->getTemplate()));
    }
}
