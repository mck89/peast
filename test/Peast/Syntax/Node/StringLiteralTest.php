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