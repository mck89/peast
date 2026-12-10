<?php
namespace Peast\test\Syntax;

use Peast\Syntax\Source;
use Peast\Syntax\Utils;
use Peast\test\TestBase;

class SourceTest extends TestBase
{
    /**
     * Asserts that the characters returned by the source are the expected
     * ones and that null is returned beyond its end
     *
     * @param array  $expected Expected characters
     * @param Source $source   Source to check
     */
    protected function assertSourceChars($expected, Source $source)
    {
        $chars = array();
        for ($i = 0; $i < $source->length; $i++) {
            $chars[] = $source->charAt($i);
        }
        $this->assertSame($expected, $chars);
        $this->assertNull($source->charAt($source->length));
        $this->assertNull($source->charAt($source->length + 10));
    }

    public function sourceProvider()
    {
        $e = chr(0xc3) . chr(0xa9); //U+00E9
        $j = chr(0xe6) . chr(0x97) . chr(0xa5); //U+65E5
        $c = chr(0xc2) . chr(0x80); //U+0080, contains the byte 0x80
        $p = chr(0xf0) . chr(0x9f) . chr(0x98) . chr(0x80); //U+1F600
        return array(
            array(""),
            array("var a = 1;\n"),
            array("var caf$e = '$j$c$p';"),
            array("$j$j$e$c$p$p"),
            array("$e$e$e"),
            array("a{$e}b{$j}c{$e}d")
        );
    }

    /**
     * @dataProvider sourceProvider
     */
    public function testCharAt($str)
    {
        //The characters must be the same returned by stringToUTF8Array, that
        //is used as reference
        $source = new Source($str);
        $this->assertSourceChars(Utils::stringToUTF8Array($str), $source);
    }

    public function BOMProvider()
    {
        return array(
            array("UTF-8", "\xEF\xBB\xBF"),
            array("UTF-16BE", "\xFE\xFF"),
            array("UTF-16LE", "\xFF\xFE")
        );
    }

    /**
     * @dataProvider BOMProvider
     */
    public function testBOM($encoding, $bom)
    {
        if (!function_exists("mb_convert_encoding")) {
            $this->markTestSkipped("mbstring is required");
        }
        $str = "'" . chr(0xc2) . chr(0xb0) . "'";
        $encoded = $encoding === "UTF-8" ?
                   $str :
                   mb_convert_encoding($str, $encoding, "UTF-8");
        //The BOM is removed and determines the encoding
        $source = new Source($bom . $encoded);
        $this->assertSourceChars(Utils::stringToUTF8Array($str), $source);
    }

    public function testSourceEncoding()
    {
        if (!function_exists("mb_convert_encoding")) {
            $this->markTestSkipped("mbstring is required");
        }
        $str = "'" . chr(0xc2) . chr(0xb0) . "'";
        $source = new Source(
            mb_convert_encoding($str, "UTF-16BE", "UTF-8"), "UTF-16BE"
        );
        $this->assertSourceChars(Utils::stringToUTF8Array($str), $source);
    }

    public function invalidUTF8Provider()
    {
        $e = chr(0xc3) . chr(0xa9); //U+00E9
        return array(
            array(chr(0x80)), //Lone continuation byte
            array(chr(0xc3)), //Truncated 2 bytes sequence
            array(chr(0xe6) . chr(0x97)), //Truncated 3 bytes sequence
            array(chr(0xc0) . chr(0x80)), //Overlong encoding
            array(chr(0xed) . chr(0xa0) . chr(0x80)), //Surrogate
            array(chr(0xf4) . chr(0x90) . chr(0x80) . chr(0x80)), //> U+10FFFF
            array(chr(0xff)), //Invalid byte
            array($e . chr(0xc3) . $e) //Invalid sequence between valid ones
        );
    }

    /**
     * @dataProvider invalidUTF8Provider
     */
    public function testExceptionOnInvalidUTF8($invalid)
    {
        $this->expectException('Peast\Syntax\EncodingException');
        new Source("a = '$invalid';");
    }

    /**
     * @dataProvider invalidUTF8Provider
     */
    public function testInvalidUTF8WithoutStrictEncoding($invalid)
    {
        if (!function_exists("mb_convert_encoding")) {
            $this->markTestSkipped("mbstring is required");
        }
        //The replacement of invalid sequences depends on mbstring settings
        //and version, so the expected characters are computed in the same way
        $str = "a = '$invalid';";
        $expected = Utils::stringToUTF8Array(
            mb_convert_encoding($str, "UTF-8", "UTF-8")
        );
        $this->assertSourceChars($expected, new Source($str, null, false));
    }
}
