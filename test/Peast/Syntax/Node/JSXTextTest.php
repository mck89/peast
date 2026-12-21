<?php
namespace Peast\test\Syntax\Node;

use Peast\Syntax\Node;
use Peast\test\TestBase;

class JSXTextTest extends TestBase
{
    public function rawProvider()
    {
        return array(
            array("t&amp;&lt;&#123;&#x7D;", "t&<{}"),
            array("&foo;&amp \\n", "&foo;&amp \\n"),
            array("a\nb", "a\nb"),
        );
    }

    /**
     * @dataProvider rawProvider
     */
    public function testRaw($raw, $value)
    {
        $node = new Node\JSX\JSXText;
        $node->setRaw($raw);
        $this->assertSame($value, $node->getValue());
        $this->assertSame($raw, $node->getRaw());
    }

    public function valueProvider()
    {
        return array(
            array("<x>{y}", "&lt;x&gt;&#123;y&#125;"),
            array("a&amp;b", "a&amp;amp;b"),
            array("a\"b'c\\d\ne", "a\"b'c\\d\ne"),
        );
    }

    /**
     * @dataProvider valueProvider
     */
    public function testValue($value, $raw)
    {
        $node = new Node\JSX\JSXText;
        $node->setValue($value);
        $this->assertSame($value, $node->getValue());
        $this->assertSame($raw, $node->getRaw());

        //The raw value must be parsed again to the same value
        $source = "<a>" . $node->getRaw() . "</a>";
        $parsed = \Peast\Peast::latest($source, array("jsx" => true))->parse();
        $text = $parsed->getBody()[0]->getExpression()->getChildren()[0];
        $this->assertSame($value, $text->getValue());
        $this->assertSame($raw, $text->getRaw());
    }
}
