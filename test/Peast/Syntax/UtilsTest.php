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

    public function floatToIntProvider()
    {
        $cases = array(
            array(5.0, 5),
            array(-5.0, -5),
            array(0.0, 0),
            array(2.5, 2.5),
            array(-0.25, -0.25),
            array(1e20, 1e20),
            array(-1e20, -1e20),
            array(INF, INF),
            array(-INF, -INF),
        );
        //Limits of the integer range: the smallest integer and the first
        //float above the range
        if (defined("PHP_INT_MIN")) {
            $limit = -(float) PHP_INT_MIN;
            $cases[] = array((float) PHP_INT_MIN, PHP_INT_MIN);
            $cases[] = array($limit, $limit);
        }
        return $cases;
    }

    /**
     * @dataProvider floatToIntProvider
     */
    public function testFloatToInt($value, $expected)
    {
        $this->assertSame($expected, Utils::floatToInt($value));
    }

    public function testFloatToIntNaN()
    {
        $result = Utils::floatToInt(NAN);
        $this->assertTrue(is_float($result) && is_nan($result));
    }

    public function decodeJSXEntitiesProvider()
    {
        return array(
            array("&amp;&lt;&gt;&quot;&apos;", "&<>\"'"),
            array("&#65;&#x41;&#00065;", "AAA"),
            array("&nbsp;", "\xC2\xA0"),
            array("&#x1F600;", "\xF0\x9F\x98\x80"),
            //Unknown, unterminated and invalid entities are left unchanged
            array("&foo;&amp&#0;&#xD800;", "&foo;&amp&#0;&#xD800;"),
            //Escape sequences are not interpreted
            array("\\n\\x41", "\\n\\x41"),
        );
    }

    /**
     * @dataProvider decodeJSXEntitiesProvider
     */
    public function testDecodeJSXEntities($str, $expected)
    {
        $this->assertSame($expected, Utils::decodeJSXEntities($str));
    }

    public function encodeJSXEntitiesProvider()
    {
        return array(
            array("a&b\"c'd", "", "a&amp;b\"c'd"),
            array("a&b\"c'd", "\"", "a&amp;b&quot;c'd"),
            array("a&b\"c'd", "'", "a&amp;b\"c&apos;d"),
            array("<a>{b}", "<>{}", "&lt;a&gt;&#123;b&#125;"),
            array("\\\n", "<>{}", "\\\n"),
        );
    }

    /**
     * @dataProvider encodeJSXEntitiesProvider
     */
    public function testEncodeJSXEntities($str, $chars, $expected)
    {
        $this->assertSame($expected, Utils::encodeJSXEntities($str, $chars));
        $this->assertSame($str, Utils::decodeJSXEntities($expected));
    }
}
