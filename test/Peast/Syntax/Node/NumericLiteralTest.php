<?php
namespace Peast\test\Syntax\Node;

use Peast\Syntax\Node;
use Peast\test\TestBase;

class NumericLiteralTest extends TestBase
{
    public function testValue()
    {
        $node = new Node\NumericLiteral;

        $node->setValue(123);
        $this->assertEquals(123, $node->getValue());
        $this->assertEquals('123', $node->getRaw());
        $this->assertEquals(Node\NumericLiteral::DECIMAL, $node->getFormat());

        $node->setValue("123.45");
        $this->assertEquals(123.45, $node->getValue());
        $this->assertEquals('123.45', $node->getRaw());
        $this->assertEquals(Node\NumericLiteral::DECIMAL, $node->getFormat());
    }

    public function rawValuesProvider()
    {
        return array(
            array(123, 123, "123", Node\NumericLiteral::DECIMAL),
            array(123.45, 123.45, "123.45", Node\NumericLiteral::DECIMAL),
            array("123.0", 123, "123.0", Node\NumericLiteral::DECIMAL),
            array(".1", 0.1, ".1", Node\NumericLiteral::DECIMAL),
            array("1.", 1, "1.", Node\NumericLiteral::DECIMAL),
            array("0", 0, "0", Node\NumericLiteral::DECIMAL),
            array("123e2", 12300, "123e2", Node\NumericLiteral::DECIMAL),
            array("456e+3", 456000, "456e+3", Node\NumericLiteral::DECIMAL),
            array("789e-4", 0.0789, "789e-4", Node\NumericLiteral::DECIMAL),
            array("159.45e-2", 1.5945, "159.45e-2", Node\NumericLiteral::DECIMAL),
            array("0x20", 32, "0x20", Node\NumericLiteral::HEXADECIMAL),
            array("0XFFA", 4090, "0XFFA", Node\NumericLiteral::HEXADECIMAL),
            array("0o123", 83, "0o123", Node\NumericLiteral::OCTAL),
            array("0O77", 63, "0O77", Node\NumericLiteral::OCTAL),
            array("0b110011", 51, "0b110011", Node\NumericLiteral::BINARY),
            array("0B00001111", 15, "0B00001111", Node\NumericLiteral::BINARY),
            array("0777", 511, "0777", Node\NumericLiteral::OCTAL),
            array("088", 88, "088", Node\NumericLiteral::DECIMAL),
            //Values larger than PHP_INT_MAX
            array("0x10000000000000000", 18446744073709551616.0, "0x10000000000000000", Node\NumericLiteral::HEXADECIMAL),
            array("0x1_0000_0000_0000_0000", 18446744073709551616.0, "0x1_0000_0000_0000_0000", Node\NumericLiteral::HEXADECIMAL),
            array("0o2000000000000000000000", 18446744073709551616.0, "0o2000000000000000000000", Node\NumericLiteral::OCTAL),
            array("02000000000000000000000", 18446744073709551616.0, "02000000000000000000000", Node\NumericLiteral::OCTAL),
            array("0b1" . str_repeat("0", 64), 18446744073709551616.0, "0b1" . str_repeat("0", 64), Node\NumericLiteral::BINARY),
            //First value above the 64-bit integer range
            array("0x8000000000000000", 9223372036854775808.0, "0x8000000000000000", Node\NumericLiteral::HEXADECIMAL),
        );
    }

    public function testFormatChange()
    {
        $node = new Node\NumericLiteral;

        $node->setValue(1200);
        $this->assertEquals(1200, $node->getValue());
        $this->assertEquals('1200', $node->getRaw());
        $this->assertEquals(Node\NumericLiteral::DECIMAL, $node->getFormat());

        $node->setFormat(Node\NumericLiteral::HEXADECIMAL);
        $this->assertEquals(1200, $node->getValue());
        $this->assertEquals('0x4b0', $node->getRaw());
        $this->assertEquals(Node\NumericLiteral::HEXADECIMAL, $node->getFormat());

        $node->setFormat(Node\NumericLiteral::OCTAL);
        $this->assertEquals(1200, $node->getValue());
        $this->assertEquals('0o2260', $node->getRaw());
        $this->assertEquals(Node\NumericLiteral::OCTAL, $node->getFormat());

        $node->setFormat(Node\NumericLiteral::BINARY);
        $this->assertEquals(1200, $node->getValue());
        $this->assertEquals('0b10010110000', $node->getRaw());
        $this->assertEquals(Node\NumericLiteral::BINARY, $node->getFormat());
    }

    public function formatValuesProvider()
    {
        $cases = array(
            array(-1, Node\NumericLiteral::HEXADECIMAL, "-0x1"),
            array(-255, Node\NumericLiteral::OCTAL, "-0o377"),
            array(-5, Node\NumericLiteral::BINARY, "-0b101"),
            array(0, Node\NumericLiteral::HEXADECIMAL, "0x0"),
            array(1e20, Node\NumericLiteral::HEXADECIMAL, "0x56bc75e2d63100000"),
            array(1e20, Node\NumericLiteral::OCTAL, "0o12657072742654304000000"),
            array(18446744073709551616.0, Node\NumericLiteral::BINARY, "0b1" . str_repeat("0", 64)),
        );
        if (defined("PHP_INT_MIN")) {
            $cases[] = array(PHP_INT_MIN, Node\NumericLiteral::HEXADECIMAL, "-0x8" . str_repeat("0", PHP_INT_SIZE * 2 - 1));
        }
        return $cases;
    }

    /**
     * @dataProvider formatValuesProvider
     */
    public function testFormatValues($value, $format, $raw)
    {
        $node = new Node\NumericLiteral;
        $node->setValue($value);
        $node->setFormat($format);
        $this->assertSame($raw, $node->getRaw());
        $this->assertSame($format, $node->getFormat());

        //The raw value of non-negative numbers must produce the same value
        if ($value >= 0) {
            $check = new Node\NumericLiteral;
            $check->setRaw($raw);
            $this->assertEquals($value, $check->getValue());
        }
    }

    public function invalidFormatValuesProvider()
    {
        return array(
            array(1.5, Node\NumericLiteral::HEXADECIMAL),
            array(-0.25, Node\NumericLiteral::OCTAL),
            array(INF, Node\NumericLiteral::BINARY),
            array(NAN, Node\NumericLiteral::HEXADECIMAL),
        );
    }

    /**
     * @dataProvider invalidFormatValuesProvider
     */
    public function testInvalidFormatValues($value, $format)
    {
        $node = new Node\NumericLiteral;
        $node->setValue($value);
        $raw = $node->getRaw();
        try {
            $node->setFormat($format);
            $this->fail("Exception not thrown");
        } catch (\Exception $e) {
            $this->assertSame("Value cannot be represented in $format format", $e->getMessage());
        }
        //The node is not changed
        $this->assertSame($raw, $node->getRaw());
        $this->assertSame(Node\NumericLiteral::DECIMAL, $node->getFormat());
    }

    public function testSetValueFallbackToDecimal()
    {
        $node = new Node\NumericLiteral;
        $node->setRaw("0x10");
        $node->setValue(255);
        $this->assertSame("0xff", $node->getRaw());
        $this->assertSame(Node\NumericLiteral::HEXADECIMAL, $node->getFormat());

        $node->setValue(1.5);
        $this->assertSame("1.5", $node->getRaw());
        $this->assertSame(Node\NumericLiteral::DECIMAL, $node->getFormat());
    }

    public function nonFiniteValuesProvider()
    {
        return array(
            array(NAN, "NaN"),
            array(INF, "Infinity"),
            array(-INF, "-Infinity"),
        );
    }

    /**
     * @dataProvider nonFiniteValuesProvider
     */
    public function testNonFiniteValues($value, $raw)
    {
        $node = new Node\NumericLiteral;
        $node->setRaw("0x10");
        $node->setValue($value);
        $this->assertSame($raw, $node->getRaw());
        $this->assertSame(Node\NumericLiteral::DECIMAL, $node->getFormat());
    }

    /**
     * @dataProvider rawValuesProvider
     */
    public function testRaw($test, $value, $raw, $format)
    {
        $node = new Node\NumericLiteral;

        $node->setRaw($test);
        $this->assertEquals($value, $node->getValue());
        $this->assertEquals($raw, $node->getRaw());
        $this->assertEquals($format, $node->getFormat());
    }

    public function invalidNumbersProvider()
    {
        return array(
            array(array()),
            array(")"),
            array("."),
            array("e12"),
            array("21.21.21"),
            array("0x"),
            array("0o"),
            array("0b"),
            array("0xZ"),
            array("0o8"),
            array("0b13"),
        );
    }

    /**
     * @dataProvider invalidNumbersProvider
     */
    public function testInvalidNumbers($num)
    {
        $this->expectException('Exception');

        $node = new Node\NumericLiteral;
        $node->setRaw($num);
    }

    public function infiniteValuesProvider()
    {
        return array(
            array("1e999"),
            array(str_repeat("9", 400)),
        );
    }

    /**
     * @dataProvider infiniteValuesProvider
     */
    public function testJsonSerializeInfiniteValue($raw)
    {
        $node = new Node\NumericLiteral;
        $node->setRaw($raw);
        $this->assertTrue(is_infinite($node->getValue()));

        $json = json_encode($node);
        $this->assertNotFalse($json);
        $decoded = json_decode($json, true);
        $this->assertNull($decoded["value"]);
        $this->assertSame($raw, $decoded["raw"]);
    }

    public function testJsonSerializeAst()
    {
        $ast = \Peast\Peast::latest("x = 1e999")->parse();
        $json = json_encode($ast);
        $this->assertNotFalse($json);
        $decoded = json_decode($json, true);
        $literal = $decoded["body"][0]["expression"]["right"];
        $this->assertNull($literal["value"]);
        $this->assertSame("1e999", $literal["raw"]);
    }
}
