<?php
namespace Peast\test\Syntax\Node;

use Peast\Syntax\Node;
use Peast\test\TestBase;

class StringLiteralTest extends TestBase
{
    public function testValue()
    {
        $node = new Node\StringLiteral;

        $node->setValue('abc"def');
        $this->assertEquals('abc"def', $node->getValue());
        $this->assertEquals('"abc\\"def"', $node->getRaw());
        $this->assertEquals($node::DOUBLE_QUOTED, $node->getFormat());

        $node->setFormat($node::SINGLE_QUOTED);
        $this->assertEquals('abc"def', $node->getValue());
        $this->assertEquals("'abc\"def'", $node->getRaw());
        $this->assertEquals($node::SINGLE_QUOTED, $node->getFormat());
    }

    public function testRaw()
    {
        $node = new Node\StringLiteral;

        $node->setRaw("'abc\\x20'");
        $this->assertEquals("abc ", $node->getValue());
        $this->assertEquals("'abc\\x20'", $node->getRaw());
        $this->assertEquals($node::SINGLE_QUOTED, $node->getFormat());
    }

    public function escapeSequencesProvider()
    {
        return array(
            array("'\\0'", "\0"),
            array("'\\08'", "\x008"),
            array("'\\1'", "\x01"),
            array("'\\12'", "\n"),
            array("'\\123'", "S"),
            array("'\\377'", "\xC3\xBF"),
            array("'\\400'", " 0"),
            array("'\\78'", "\x078"),
            array("'\\8'", "8"),
            array("'a\\\nb'", "ab"),
            array("'a\\\rb'", "ab"),
            array("'a\\\r\nb'", "ab"),
            array("'a\\\xE2\x80\xA8b'", "ab"),
            array("'a\\\xE2\x80\xA9b'", "ab"),
            //Lone surrogates are replaced with U+FFFD, valid pairs are decoded
            array("'\\uD800'", "\xEF\xBF\xBD"),
            array("'\\uDFFF'", "\xEF\xBF\xBD"),
            array("'\\u{D800}'", "\xEF\xBF\xBD"),
            array("'a\\uDC00\\uD800b'", "a\xEF\xBF\xBD\xEF\xBF\xBDb"),
            array("'\\uD83D\\uDE00'", "\xF0\x9F\x98\x80"),
            array("'\\uD7FF\\uE000'", "\xED\x9F\xBF\xEE\x80\x80"),
        );
    }

    /**
     * @dataProvider escapeSequencesProvider
     */
    public function testEscapeSequences($raw, $value)
    {
        $node = new Node\StringLiteral;
        $node->setRaw($raw);
        $this->assertSame($value, $node->getValue());
    }

    public function testLoneSurrogateProducesValidUtf8()
    {
        $ast = \Peast\Peast::latest('x = "\\uD800"')->parse();
        $literal = $ast->getBody()[0]->getExpression()->getRight();
        $this->assertSame("\xEF\xBF\xBD", $literal->getValue());
        $this->assertSame('"\\uD800"', $literal->getRaw());
        $this->assertNotFalse(json_encode($ast));
    }

    public function roundTripProvider()
    {
        return array(
            array("a\nb", '"a\\nb"'),
            array("a\rb", '"a\\rb"'),
            array("a\r\nb", '"a\\r\\nb"'),
            array("a\xE2\x80\xA8b", '"a\\u2028b"'),
            array("a\xE2\x80\xA9b", '"a\\u2029b"'),
            array("a\x001", '"a\\x001"'),
            array("a\\b\"c'd", '"a\\\\b\\"c\'d"'),
        );
    }

    /**
     * @dataProvider roundTripProvider
     */
    public function testRoundTrip($value, $raw)
    {
        $node = new Node\StringLiteral;
        $node->setValue($value);
        $this->assertSame($raw, $node->getRaw());

        $source = $node->getRaw();
        $parsed = \Peast\Peast::latest($source)->parse()->getBody()[0];
        $this->assertSame($value, $parsed->getExpression()->getValue());
    }

    public function invalidStringsProvider()
    {
        return array(
            array("abc"),
            array("'abc"),
            array("abc'"),
            array("\"abc'"),
            array(""),
            array(array()),
        );
    }

    /**
     * @dataProvider invalidStringsProvider
     */
    public function testInvalidString($string)
    {
        $this->expectException('Exception');

        $node = new Node\StringLiteral;
        $node->setRaw($string);
    }

    public function jsxRawProvider()
    {
        return array(
            //Escape sequences are not interpreted
            array('"\\n"', '\\n'),
            array('"\\x41"', '\\x41'),
            array('"\\u{1F600}"', '\\u{1F600}'),
            array("\"z\\\nw\"", "z\\\nw"),
            array('"C:\\new\\"', 'C:\\new\\'),
            //Entities are decoded, unknown ones are left unchanged
            array('"&amp;&#65;&#x41;"', '&AA'),
            array("'&quot;&apos;'", '"\''),
            array('"&foo;&amp"', '&foo;&amp'),
            array('""', ''),
        );
    }

    /**
     * @dataProvider jsxRawProvider
     */
    public function testJSXRaw($raw, $value)
    {
        $node = new Node\StringLiteral;
        $node->setJSX(true);
        $node->setRaw($raw);
        $this->assertTrue($node->isJSX());
        $this->assertSame($value, $node->getValue());
        $this->assertSame($raw, $node->getRaw());
    }

    public function jsxValueProvider()
    {
        return array(
            array("a\"b'c", Node\StringLiteral::DOUBLE_QUOTED, "\"a&quot;b'c\""),
            array("a\"b'c", Node\StringLiteral::SINGLE_QUOTED, "'a\"b&apos;c'"),
            array("C:\\new", Node\StringLiteral::DOUBLE_QUOTED, "\"C:\\new\""),
            array("x\ny", Node\StringLiteral::DOUBLE_QUOTED, "\"x\ny\""),
            array("&amp;<>{}", Node\StringLiteral::DOUBLE_QUOTED, "\"&amp;amp;<>{}\""),
        );
    }

    /**
     * @dataProvider jsxValueProvider
     */
    public function testJSXValue($value, $format, $raw)
    {
        $node = new Node\StringLiteral;
        $node->setJSX(true);
        $node->setFormat($format);
        $node->setValue($value);
        $this->assertSame($raw, $node->getRaw());

        //The raw value must be parsed again to the same value
        $source = "<a b=" . $node->getRaw() . "/>";
        $parsed = \Peast\Peast::latest($source, array("jsx" => true))->parse();
        $attr = $parsed->getBody()[0]->getExpression()
                       ->getOpeningElement()->getAttributes()[0];
        $this->assertSame($value, $attr->getValue()->getValue());
        $this->assertSame($raw, $attr->getValue()->getRaw());
    }

    public function testJSXFlagKeepsValue()
    {
        $node = new Node\StringLiteral;
        $node->setValue("a\\b\n");
        $this->assertFalse($node->isJSX());
        $this->assertSame('"a\\\\b\\n"', $node->getRaw());

        $node->setJSX(true);
        $this->assertSame("a\\b\n", $node->getValue());
        $this->assertSame("\"a\\b\n\"", $node->getRaw());

        $node->setJSX(false);
        $this->assertSame("a\\b\n", $node->getValue());
        $this->assertSame('"a\\\\b\\n"', $node->getRaw());
    }

    public function testJSXFlagSetByJSXAttribute()
    {
        $node = new Node\StringLiteral;
        $node->setValue('a"b');
        $attr = new Node\JSX\JSXAttribute;
        $attr->setValue($node);
        $this->assertTrue($node->isJSX());
        $this->assertSame('a"b', $node->getValue());
        $this->assertSame('"a&quot;b"', $node->getRaw());
    }

    public function testJSXFlagNotExported()
    {
        $ast = \Peast\Peast::latest('<a b="x"/>', array("jsx" => true))->parse();
        $attr = $ast->getBody()[0]->getExpression()
                    ->getOpeningElement()->getAttributes()[0];
        $this->assertTrue($attr->getValue()->isJSX());
        $this->assertArrayNotHasKey(
            "jsx",
            json_decode(json_encode($attr->getValue()), true)
        );
    }
}