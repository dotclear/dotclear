<?php

declare(strict_types=1);

namespace Dotclear\Tests\Helper\Html\Template;

use ArrayObject;
use Dotclear\Helper\File\Files;
use Dotclear\Helper\Html\Template\Template;
use Dotclear\Helper\Html\Template\TplNodeBlockDefinition;
use Dotclear\Helper\Html\Template\TplNodeText;
use Dotclear\Helper\Html\Template\TplNodeValue;
use Dotclear\Helper\Html\Template\TplNodeValueParent;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Block definition exposing its internal state (children count, blocks stack)
 */
class TplNodeBlockDefinitionTester extends TplNodeBlockDefinition
{
    public function countChildren(): int
    {
        return $this->children->count();
    }

    public function getName(): string
    {
        return $this->name;
    }

    /**
     * @return array<string, array{pos: int, blocks: list<string|int>}>
     */
    public static function stackSummary(): array
    {
        // Compiled blocks are kept as is (string), not yet compiled ones are replaced by their children count
        $summary = [];
        foreach (self::$stack as $name => $entry) {
            $blocks = [];
            foreach ($entry['blocks'] as $block) {
                $blocks[] = is_string($block) ? $block : $block->count();
            }
            $summary[$name] = [
                'pos'    => $entry['pos'],
                'blocks' => $blocks,
            ];
        }

        return $summary;
    }

    public static function getCurrentBlock(): ?string
    {
        return self::$current_block;
    }
}

class TplNodeBlockDefinitionTest extends TestCase
{
    protected function setUp(): void
    {
        TplNodeBlockDefinition::reset();
    }

    protected function tearDown(): void
    {
        TplNodeBlockDefinition::reset();
    }

    private function getTemplate(): Template
    {
        $tpl = new Template(sys_get_temp_dir(), '$tpl');

        // Value callback: render the value name between brackets
        $tpl->addValue('MyValue', static fn (array|ArrayObject $attr, string $str_attr): string => '[value]');

        return $tpl;
    }

    /**
     * Build a closed block definition with text children
     */
    private function getBlock(string $name, string ...$texts): TplNodeBlockDefinitionTester
    {
        $block = new TplNodeBlockDefinitionTester('Block', ['name' => $name]);
        foreach ($texts as $text) {
            $block->addChild(new TplNodeText($text));
        }
        $block->setClosing();

        return $block;
    }

    public function testConstructor(): void
    {
        $block = new TplNodeBlockDefinitionTester('Block', ['name' => 'main']);

        $this->assertSame('Block', $block->getTag());
        $this->assertSame('main', $block->getName());
        $this->assertFalse($block->isClosed());
        $this->assertSame([], TplNodeBlockDefinitionTester::stackSummary());
    }

    /**
     * @param array<string, mixed> $attr
     */
    #[DataProvider('dataProviderConstructorWithoutValidName')]
    public function testConstructorWithoutValidName(array $attr): void
    {
        $block = new TplNodeBlockDefinitionTester('Block', $attr);

        // Missing or non string name gives an empty name
        $this->assertSame('', $block->getName());
    }

    /**
     * @return array<string, array{0: array<string, mixed>}>
     */
    public static function dataProviderConstructorWithoutValidName(): array
    {
        return [
            'no attribute' => [[]],
            'other attr'   => [['id' => 'main']],
            'int name'     => [['name' => 42]],
            'bool name'    => [['name' => true]],
            'null name'    => [['name' => null]],
            'array name'   => [['name' => ['main']]],
        ];
    }

    public function testSetClosingMovesChildrenToStack(): void
    {
        $block = new TplNodeBlockDefinitionTester('Block', ['name' => 'main']);
        $block->addChild(new TplNodeText('first'));
        $block->addChild(new TplNodeText('second'));

        $this->assertSame(2, $block->countChildren());

        $block->setClosing();

        $this->assertTrue($block->isClosed());
        $this->assertSame(0, $block->countChildren());
        $this->assertSame(
            [
                'main' => ['pos' => 0, 'blocks' => [2]],
            ],
            TplNodeBlockDefinitionTester::stackSummary()
        );
    }

    public function testSetClosingStacksBlocksWithSameName(): void
    {
        // Blocks are stacked in closing order (child template first, then its parents)
        $this->getBlock('main', 'child');
        $this->getBlock('main', 'parent', 'parent-bis');
        $this->getBlock('aside', 'aside');

        $this->assertSame(
            [
                'main'  => ['pos' => 0, 'blocks' => [1, 2]],
                'aside' => ['pos' => 0, 'blocks' => [1]],
            ],
            TplNodeBlockDefinitionTester::stackSummary()
        );
    }

    public function testCompile(): void
    {
        $block = $this->getBlock('main', 'Hello', ' ', 'World');

        $this->assertSame('Hello World', $block->compile($this->getTemplate()));
        $this->assertSame('main', TplNodeBlockDefinitionTester::getCurrentBlock());
    }

    public function testCompileWithValueChild(): void
    {
        $block = new TplNodeBlockDefinitionTester('Block', ['name' => 'main']);
        $block->addChild(new TplNodeText('before-'));
        $block->addChild(new TplNodeValue('MyValue', [], ''));
        $block->addChild(new TplNodeText('-after'));
        $block->setClosing();

        $this->assertSame('before-[value]-after', $block->compile($this->getTemplate()));
    }

    public function testCompileWithoutChildren(): void
    {
        $block = $this->getBlock('main');

        $this->assertSame('', $block->compile($this->getTemplate()));
    }

    public function testCompileKeepsCompiledBlock(): void
    {
        $tpl   = $this->getTemplate();
        $block = $this->getBlock('main', 'content');

        $this->assertSame('content', $block->compile($tpl));

        // Compiled block is stored as string in stack
        $this->assertSame(
            [
                'main' => ['pos' => 0, 'blocks' => ['content']],
            ],
            TplNodeBlockDefinitionTester::stackSummary()
        );

        // Second compilation uses the stored string
        $this->assertSame('content', $block->compile($tpl));
    }

    public function testCompileOverriddenBlock(): void
    {
        // Child template block is closed first, then parent template block with the same name
        $this->getBlock('main', 'child');
        $parent = $this->getBlock('main', 'parent');

        // Parent template renders the first defined (child) block
        $this->assertSame('child', $parent->compile($this->getTemplate()));
    }

    public function testCompileOverriddenBlockWithParent(): void
    {
        // Child block: "child[" {{tpl:parent}} "]"
        $child = new TplNodeBlockDefinitionTester('Block', ['name' => 'main']);
        $child->addChild(new TplNodeText('child['));
        $child->addChild(new TplNodeValueParent('parent', [], ''));
        $child->addChild(new TplNodeText(']'));
        $child->setClosing();

        // Parent block
        $parent = $this->getBlock('main', 'parent');

        $this->assertSame('child[parent]', $parent->compile($this->getTemplate()));

        // Position is restored after compilation, both levels are compiled
        $this->assertSame(
            [
                'main' => ['pos' => 0, 'blocks' => ['child[parent]', 'parent']],
            ],
            TplNodeBlockDefinitionTester::stackSummary()
        );
    }

    public function testCompileThreeLevelsWithParent(): void
    {
        $levels = ['grandchild', 'child'];
        foreach ($levels as $level) {
            $block = new TplNodeBlockDefinitionTester('Block', ['name' => 'main']);
            $block->addChild(new TplNodeText($level . '('));
            $block->addChild(new TplNodeValueParent('parent', [], ''));
            $block->addChild(new TplNodeText(')'));
            $block->setClosing();
        }
        $root = $this->getBlock('main', 'root');

        $this->assertSame('grandchild(child(root))', $root->compile($this->getTemplate()));
    }

    public function testCompileParentOfTopMostBlock(): void
    {
        // {{tpl:parent}} in the top most block: no parent block to render
        $block = new TplNodeBlockDefinitionTester('Block', ['name' => 'main']);
        $block->addChild(new TplNodeText('top['));
        $block->addChild(new TplNodeValueParent('parent', [], ''));
        $block->addChild(new TplNodeText(']'));
        $block->setClosing();

        $this->assertSame('top[]', $block->compile($this->getTemplate()));
    }

    public function testCompileUsesBlockCallback(): void
    {
        $tpl = $this->getTemplate();
        $tpl->addBlock('Block', static function (array|ArrayObject $attr, string $content): string {
            $name = $attr['name'] ?? '';

            return '<' . (is_string($name) ? $name : '?') . '>' . $content . '</>';
        });

        $block = $this->getBlock('main', 'content');

        $this->assertSame('<main>content</>', $block->compile($tpl));
    }

    public function testGetStackBlock(): void
    {
        $this->getBlock('main', 'child');
        $this->getBlock('main', 'parent');

        $tpl = $this->getTemplate();

        // Current position (0) is the first stacked block
        $this->assertSame('child', TplNodeBlockDefinition::getStackBlock('main', $tpl));
        $this->assertSame('main', TplNodeBlockDefinitionTester::getCurrentBlock());
    }

    public function testRenderParentUsesCurrentBlock(): void
    {
        $this->getBlock('main', 'main-content');
        $this->getBlock('aside', 'aside-content');

        $tpl = $this->getTemplate();

        $this->assertSame('aside-content', TplNodeBlockDefinition::getStackBlock('aside', $tpl));

        // Current block is now "aside", at position 0
        $this->assertSame('aside-content', TplNodeBlockDefinition::renderParent($tpl));
    }

    public function testReset(): void
    {
        $block = $this->getBlock('main', 'content');
        $block->compile($this->getTemplate());

        $this->assertNotSame([], TplNodeBlockDefinitionTester::stackSummary());
        $this->assertSame('main', TplNodeBlockDefinitionTester::getCurrentBlock());

        TplNodeBlockDefinition::reset();

        $this->assertSame([], TplNodeBlockDefinitionTester::stackSummary());
        $this->assertNull(TplNodeBlockDefinitionTester::getCurrentBlock());
    }

    public function testGetStackBlockUnknown(): void
    {
        $tpl = $this->getTemplate();
        [$result, $errors] = $this->callAndCatchErrors(static fn (): string => TplNodeBlockDefinition::getStackBlock('unknown', $tpl));

        // Unknown block: empty string, no warning and no entry added in stack
        $this->assertSame('', $result);
        $this->assertSame([], $errors);
        $this->assertSame([], TplNodeBlockDefinitionTester::stackSummary());
        $this->assertNull(TplNodeBlockDefinitionTester::getCurrentBlock());
    }

    public function testGetStackBlockUnknownKeepsExistingBlocks(): void
    {
        $this->getBlock('main', 'content');

        $tpl = $this->getTemplate();
        [$result, $errors] = $this->callAndCatchErrors(static fn (): string => TplNodeBlockDefinition::getStackBlock('unknown', $tpl));

        $this->assertSame('', $result);
        $this->assertSame([], $errors);
        $this->assertSame(
            [
                'main' => ['pos' => 0, 'blocks' => [1]],
            ],
            TplNodeBlockDefinitionTester::stackSummary()
        );
    }

    public function testRenderParentWithoutCurrentBlock(): void
    {
        // Same case as a theme template using {{tpl:parent}} outside of any <tpl:Block>
        $tpl = $this->getTemplate();
        [$result, $errors] = $this->callAndCatchErrors(static fn (): string => TplNodeBlockDefinition::renderParent($tpl));

        $this->assertSame('', $result);
        $this->assertSame([], $errors);
        $this->assertSame([], TplNodeBlockDefinitionTester::stackSummary());
    }

    public function testValueParentNodeWithoutCurrentBlock(): void
    {
        $node = new TplNodeValueParent('parent', [], '');

        $tpl = $this->getTemplate();
        [$result, $errors] = $this->callAndCatchErrors(static fn (): string => $node->compile($tpl));

        $this->assertSame('', $result);
        $this->assertSame([], $errors);
        $this->assertSame([], TplNodeBlockDefinitionTester::stackSummary());
    }

    public function testTemplateWithParentOutsideOfBlock(): void
    {
        // Real template using {{tpl:parent}} outside of any <tpl:Block>
        $root = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'tpl-block-definition-unit-' . bin2hex(random_bytes(6));
        mkdir($root, 0o777, true);
        file_put_contents($root . DIRECTORY_SEPARATOR . 'page.html', 'X{{tpl:parent}}Y');

        try {
            $tpl            = new Template($root, '$tpl');
            $tpl->use_cache = false;
            $tpl->setPath($root);

            [$result, $errors] = $this->callAndCatchErrors(static fn (): string => $tpl->getData('page.html'));

            $this->assertSame('XY', $result);
            $this->assertSame([], $errors);
            $this->assertSame([], TplNodeBlockDefinitionTester::stackSummary());
        } finally {
            Files::deltree($root);
        }
    }

    /**
     * Call a function and catch PHP errors (warnings, notices, deprecations) it emits
     *
     * @param   callable(): string  $callback
     *
     * @return  array{0: string, 1: list<string>}
     */
    private function callAndCatchErrors(callable $callback): array
    {
        $errors = [];
        set_error_handler(static function (int $errno, string $errstr) use (&$errors): bool {
            $errors[] = $errstr;

            return true;
        });

        try {
            $result = $callback();
        } finally {
            restore_error_handler();
        }

        return [$result, $errors];
    }
}
