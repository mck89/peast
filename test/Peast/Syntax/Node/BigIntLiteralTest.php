<?php
namespace Peast\test\Syntax\Node;

use Peast\Syntax\Node;
use Peast\test\TestBase;

class BigIntLiteralTest extends TestBase
{
    public function bigintProvider()
    {
        return array(
            array("0n", "0"),
            array("123n", "123"),
            array("1_000_000n", "1000000"),
            array("0x1Fn", "31"),
            array("0X1_fn", "31"),
            array("0o777n", "511"),
            array("0O7_7n", "63"),
            array("0b101n", "5"),
            array("0B1_0n", "2"),
            //Values larger than PHP_INT_MAX must be converted without
            //precision loss
            array("0xFFFFFFFFFFFFFFFFFFFFn", "1208925819614629174706175"),
            array("0o1777777777777777777777n", "18446744073709551615"),
            array(
                "0b1" . str_repeat("0", 70) . "n",
                "1180591620717411303424"
            ),
            array(
                "123456789012345678901234567890n",
                "123456789012345678901234567890"
            ),
        );
    }

    /**
     * @dataProvider bigintProvider
     */
    public function testSetRaw($raw, $bigint)
    {
        $node = new Node\BigIntLiteral;
        $node->setRaw($raw);
        $this->assertSame($raw, $node->getRaw());
        $this->assertSame($raw, $node->getValue());
        $this->assertSame($bigint, $node->getBigint());

        $node = new Node\BigIntLiteral;
        $node->setValue($raw);
        $this->assertSame($raw, $node->getRaw());
        $this->assertSame($bigint, $node->getBigint());
    }

    /**
     * @dataProvider bigintProvider
     */
    public function testParse($raw, $bigint)
    {
        $tree = \Peast\Peast::latest($raw)->parse();
        $node = $tree->getBody()[0]->getExpression();
        $this->assertSame($raw, $node->getRaw());
        $this->assertSame($bigint, $node->getBigint());
    }

    public function testSetBigint()
    {
        $node = new Node\BigIntLiteral;

        $node->setBigint("31");
        $this->assertSame("31n", $node->getRaw());
        $this->assertSame("31", $node->getBigint());

        $node->setBigint(42);
        $this->assertSame("42n", $node->getRaw());
        $this->assertSame("42", $node->getBigint());

        $node->setBigint("0x1F");
        $this->assertSame("0x1Fn", $node->getRaw());
        $this->assertSame("31", $node->getBigint());

        $node->setBigint("1_0n");
        $this->assertSame("1_0n", $node->getRaw());
        $this->assertSame("10", $node->getBigint());
    }

    public function invalidProvider()
    {
        return array(
            array(""),
            array("n"),
            array("123"),
            array("123N"),
            array("01n"),
            array("00n"),
            array("1.5n"),
            array("1e3n"),
            array("_1n"),
            array("1_n"),
            array("1__0n"),
            array("0xn"),
            array("0x_1n"),
            array("0xGn"),
            array("0o8n"),
            array("0b2n"),
        );
    }

    /**
     * @dataProvider invalidProvider
     */
    public function testInvalidValue($raw)
    {
        $this->expectException('Exception');
        $node = new Node\BigIntLiteral;
        $node->setRaw($raw);
    }
}
