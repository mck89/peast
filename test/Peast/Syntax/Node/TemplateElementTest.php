<?php
namespace Peast\test\Syntax\Node;

use Peast\Peast;
use Peast\Syntax\Node;
use Peast\test\TestBase;

class TemplateElementTest extends TestBase
{
    public function setValueProvider()
    {
        return array(
            array("q", "q"),
            array('${y}', '\\${y}'),
            array('a`b', 'a\\`b'),
            array('a\\b', 'a\\\\b'),
            array("a\nb", "a\nb"),
            array("a\rb", "a\\rb"),
            array("a\r\nb", "a\\r\nb"),
            array("a\xE2\x80\xA8b\xE2\x80\xA9c", "a\xE2\x80\xA8b\xE2\x80\xA9c"),
            array('a$b{c}', 'a$b{c}'),
            array('$', '$'),
        );
    }

    /**
     * @dataProvider setValueProvider
     */
    public function testSetValue($value, $raw)
    {
        $node = new Node\TemplateElement;
        $node->setValue($value);
        $this->assertEquals($value, $node->getValue());
        $this->assertEquals($raw, $node->getRawValue());
    }

    /**
     * @dataProvider setValueProvider
     */
    public function testSetValueRoundTrip($value)
    {
        //The value is set on both elements, so it is tested before and after
        //a substitution
        $ast = Peast::latest('x = `a${b}c`')->parse();
        $quasis = $ast->getBody()[0]->getExpression()->getRight()->getQuasis();
        foreach ($quasis as $quasi) {
            $quasi->setValue($value);
        }

        $code = $ast->render(new \Peast\Formatter\Compact);
        $ast = Peast::latest($code)->parse();
        $quasis = $ast->getBody()[0]->getExpression()->getRight()->getQuasis();
        $this->assertCount(2, $quasis);
        foreach ($quasis as $quasi) {
            $this->assertEquals($value, $quasi->getValue());
        }
    }

    public function rawValueProvider()
    {
        return array(
            array("\\0", "\0"),
            array("\\0a", "\0a"),
            //Invalid sequences in tagged templates are kept as they are
            array("\\08", "\\08"),
            array("\\12", "\\12"),
            array("\\8", "\\8"),
            array("a\\\r\nb", "ab"),
            array("a\\\xE2\x80\xA8b", "ab"),
            //Lone surrogates are replaced with U+FFFD
            array("\\uD800", "\xEF\xBF\xBD"),
            array("\\u{DC00}", "\xEF\xBF\xBD"),
        );
    }

    /**
     * @dataProvider rawValueProvider
     */
    public function testSetRawValue($rawValue, $value)
    {
        $node = new Node\TemplateElement;
        $node->setRawValue($rawValue);
        $this->assertSame($value, $node->getValue());
        $this->assertSame($rawValue, $node->getRawValue());
    }
}
