<?php

declare(strict_types=1);

namespace Dotclear\Tests\Helper\Html;

use PHPUnit\Framework\TestCase;

class XmlTagTest extends TestCase
{
    public function test(): void
    {
        $xml = new \Dotclear\Helper\Html\XmlTag();

        $this->assertSame(
            '',
            $xml->toXML()
        );
    }

    public function testWithName(): void
    {
        $xml = new \Dotclear\Helper\Html\XmlTag('mytag');

        $this->assertSame(
            '<mytag/>',
            $xml->toXML()
        );
    }

    public function testWithValue(): void
    {
        $xml = new \Dotclear\Helper\Html\XmlTag(null, 'myvalue');

        $this->assertSame(
            'myvalue',
            $xml->toXML()
        );
    }

    public function testWithNameAndValue(): void
    {
        $xml = new \Dotclear\Helper\Html\XmlTag('mytag', 'myvalue');

        $this->assertSame(
            '<mytag>myvalue</mytag>',
            $xml->toXML()
        );
    }

    public function testWithTrueValue(): void
    {
        $xml = new \Dotclear\Helper\Html\XmlTag(null, true);

        $this->assertSame(
            '1',
            $xml->toXML()
        );
    }

    public function testWithFalseValue(): void
    {
        $xml = new \Dotclear\Helper\Html\XmlTag(null, false);

        $this->assertSame(
            '0',
            $xml->toXML()
        );
    }

    public function testWithArrayValue(): void
    {
        $xml = new \Dotclear\Helper\Html\XmlTag(null, ['mystring' => 13, 'myvalue' => 42]);

        $this->assertSame(
            '<mystring>13</mystring><myvalue>42</myvalue>',
            $xml->toXML()
        );
    }

    public function testWithNodeValue(): void
    {
        $xml = new \Dotclear\Helper\Html\XmlTag('mytag', new \Dotclear\Helper\Html\XmlTag('node', 'nodevalue'));

        $this->assertSame(
            '<mytag><node>nodevalue</node></mytag>',
            $xml->toXML()
        );
    }

    public function testWithBadArrayValue(): void
    {
        $this->expectException(\TypeError::class);

        // @phpstan-ignore argument.type (int key tested on purpose: it must throw a TypeError)
        $xml = new \Dotclear\Helper\Html\XmlTag(null, ['mystring' => 13, 'myvalue' => 42, -1]);

        $this->assertSame(
            '<mystring>13</mystring><myvalue>42</myvalue>',
            $xml->toXML()
        );
    }

    public function testAddAttribute(): void
    {
        $xml = new \Dotclear\Helper\Html\XmlTag('mytag');

        $xml->insertAttr('myattr', 42);

        $this->assertSame(
            '<mytag myattr="42"/>',
            $xml->toXML()
        );
    }

    public function testMagicAddAttribute(): void
    {
        $xml = new \Dotclear\Helper\Html\XmlTag('mytag');

        $xml->myattr = 42;

        $this->assertSame(
            '<mytag myattr="42"/>',
            $xml->toXML()
        );
    }

    public function testInsertNode(): void
    {
        $xml = new \Dotclear\Helper\Html\XmlTag('mytag');

        $xml->insertNode();

        $this->assertSame(
            '<mytag></mytag>',
            $xml->toXML()
        );
    }

    public function testInsertNodeWithValue(): void
    {
        $xml = new \Dotclear\Helper\Html\XmlTag('mytag');

        $xml->insertNode('mynode');

        $this->assertSame(
            '<mytag>mynode</mytag>',
            $xml->toXML()
        );
    }

    public function testMagicInsertNode(): void
    {
        $xml = new \Dotclear\Helper\Html\XmlTag('mytag');

        $xml->myattr(42);

        $this->assertSame(
            '<mytag><myattr>42</myattr></mytag>',
            $xml->toXML()
        );
    }

    public function testMagicInsertNodeWithBadName(): void
    {
        $xml = new \Dotclear\Helper\Html\XmlTag('mytag');

        $this->assertFalse($xml->MYATTR(42));

        $this->assertSame(
            '<mytag/>',
            $xml->toXML()
        );
    }

    public function testMagicInsertNodeWithNoValue(): void
    {
        $xml = new \Dotclear\Helper\Html\XmlTag('mytag');

        $xml->myattr();

        $this->assertSame(
            '<mytag><myattr/></mytag>',
            $xml->toXML()
        );
    }

    public function testCDATA(): void
    {
        $xml = new \Dotclear\Helper\Html\XmlTag('mytag');

        $xml->CDATA('mydata');

        $this->assertSame(
            '<mytag>mydata</mytag>',
            $xml->toXML()
        );
    }

    public function testToXMLWithProlog(): void
    {
        $xml = new \Dotclear\Helper\Html\XmlTag('mytag', 'myvalue');

        $this->assertSame(
            '<?xml version="1.0" encoding="UTF-8" ?>' . "\n" . '<mytag>myvalue</mytag>',
            $xml->toXML(true)
        );
    }

    public function testToXMLWithPrologAndEnconding(): void
    {
        $xml = new \Dotclear\Helper\Html\XmlTag('mytag', 'myvalue');

        $this->assertSame(
            '<?xml version="1.0" encoding="ISO-8859-1" ?>' . "\n" . '<mytag>myvalue</mytag>',
            $xml->toXML(true, 'ISO-8859-1')
        );
    }

    public function testToXMLWithPrologButNoName(): void
    {
        $xml = new \Dotclear\Helper\Html\XmlTag();

        $this->assertSame(
            '',
            $xml->toXML(true)
        );
    }

    public function testGettersAndNonScalarAttributes(): void
    {
        $xml = new \Dotclear\Helper\Html\XmlTag('root');
        $xml->myattr = 'value';
        $xml->insertAttr('ignored', new \stdClass());
        $xml->insertNode('child');

        $this->assertSame('value', $xml->myattr);
        $this->assertNull($xml->missing);
        $this->assertSame('root', $xml->getName());
        $this->assertCount(1, $xml->getNodes());
        $this->assertSame('child', $xml->getNode(0));
        $this->assertSame('', $xml->getNode(1));
        $this->assertSame('<root myattr="value">child</root>', $xml->toXML());
    }

    public function testNestedArrayAndUnsupportedValues(): void
    {
        $xml = new \Dotclear\Helper\Html\XmlTag('root');
        $xml->item(['nested' => 'value']);
        $xml->ignored(new \stdClass());
        $xml->insertNode(['kept' => 'entry', 'ignored' => new \stdClass()]);
        $xml->insertNode(['deep' => ['child' => 'value']]);

        $this->assertSame(
            '<root><item><nested>value</nested></item><kept>entry</kept><deep><child>value</child></deep></root>',
            $xml->toXML()
        );
    }
}
