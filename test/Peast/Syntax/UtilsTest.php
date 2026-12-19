<?php
namespace Peast\test\Syntax;

use Peast\Syntax\Utils;
use Peast\test\TestBase;

class UtilsTest extends TestBase
{
    public function isNumericProvider()
    {
        return array(
            array(5, true),
            array(2.5, true),
            array("5", true),
            array("-5", true),
            array("+5", true),
            array("2.5", true),
            array(".5", true),
            array("5.", true),
            array("1e3", true),
            array("1.5E-3", true),
            array("9223372036854775808", true),
            // Values whose is_numeric result depends on the PHP version
            array("0x1A", false),
            array("5 ", false),
            array(" 5", false),
            array("5\n", false),
            array("", false),
            array(".", false),
            array("1e", false),
            array("1_000", false),
            array("abc", false),
            array("5abc", false),
            array(true, false),
            array(null, false),
            array(array(5), false),
        );
    }

    /**
     * @dataProvider isNumericProvider
     */
    public function testIsNumeric($value, $expected)
    {
        $this->assertSame($expected, Utils::isNumeric($value));
    }
}
