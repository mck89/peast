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
}