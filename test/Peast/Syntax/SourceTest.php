<?php
namespace Peast\test\Syntax;

use Peast\Syntax\EncodingException;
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
            array("UTF-16LE", "\xFF\xFE"),
            array("UTF-32BE", "\x00\x00\xFE\xFF"),
            array("UTF-32LE", "\xFF\xFE\x00\x00")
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

    public function BOMWithEncodingProvider()
    {
        return array(
            array("UTF-16LE", "\xFF\xFE", "UTF-16"),
            array("UTF-16BE", "\xFE\xFF", "UTF-16"),
            array("UTF-16LE", "\xFF\xFE", "UTF-16LE"),
            array("UTF-32LE", "\xFF\xFE\x00\x00", "UTF-32"),
            array("UTF-32BE", "\x00\x00\xFE\xFF", "UTF-32"),
            array("UTF-32LE", "\xFF\xFE\x00\x00", "UTF-32LE"),
            array("UTF-32LE", "\xFF\xFE\x00\x00", "utf32")
        );
    }

    /**
     * @dataProvider BOMWithEncodingProvider
     */
    public function testBOMWithSourceEncoding($encoding, $bom, $sourceEncoding)
    {
        if (!function_exists("mb_convert_encoding")) {
            $this->markTestSkipped("mbstring is required");
        }
        $str = "'" . chr(0xc2) . chr(0xb0) . "'";
        $encoded = $encoding === "UTF-8" ?
                   $str :
                   mb_convert_encoding($str, $encoding, "UTF-8");
        //The byte order of encodings without it is taken from the BOM
        $source = new Source($bom . $encoded, $sourceEncoding);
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

    public function testExceptionOnInvalidSourceEncoding()
    {
        if (!class_exists("ValueError")) {
            $this->markTestSkipped("Invalid encodings throw only on PHP 8+");
        }
        $this->expectException('Peast\Syntax\EncodingException');
        new Source("a", "INVALID");
    }

    public function testExceptionOnPCREErrorInStringToUTF8Array()
    {
        $oldJit = ini_set("pcre.jit", "0");
        $oldLimit = ini_set("pcre.backtrack_limit", "0");
        $exception = $result = null;
        try {
            $result = Utils::stringToUTF8Array("abc");
        } catch (EncodingException $e) {
            $exception = $e;
        }
        ini_set("pcre.backtrack_limit", $oldLimit);
        if ($oldJit !== false) {
            ini_set("pcre.jit", $oldJit);
        }
        if ($result) {
            $this->markTestSkipped("The PCRE limit is not applied");
        }
        $this->assertNotNull($exception);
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

    /**
     * @dataProvider sourceProvider
     */
    public function testSubstr($str)
    {
        //Every portion must match the one obtained from the characters array
        $source = new Source($str);
        $chars = Utils::stringToUTF8Array($str);
        $len = count($chars);
        for ($start = 0; $start <= $len; $start++) {
            for ($l = 0; $l <= $len - $start + 1; $l++) {
                $this->assertSame(
                    implode("", array_slice($chars, $start, $l)),
                    $source->substr($start, $l)
                );
            }
        }
        $this->assertSame("", $source->substr($len + 5, 2));
    }

    public function testSpanOf()
    {
        $e = chr(0xc3) . chr(0xa9); //U+00E9
        $source = new Source("ab1{$e}c  \t\nx");
        $this->assertSame(3, $source->spanOf("abc123", 0));
        $this->assertSame(1, $source->spanOf("abc123", 2));
        //Multibyte characters stop the sequence
        $this->assertSame(0, $source->spanOf("abc123", 3));
        $this->assertSame(1, $source->spanOf("abc", 4));
        $this->assertSame(4, $source->spanOf(" \t\n", 5));
        $this->assertSame(0, $source->spanOf("abc", 10));
        $this->assertSame(0, $source->spanOf("abc", 20));
    }

    public function testIndexOf()
    {
        $j = chr(0xe6) . chr(0x97) . chr(0xa5); //U+65E5
        $source = new Source("/* {$j}{$j} * / */ x */");
        $this->assertSame(10, $source->indexOf("*/", 2));
        $this->assertSame(15, $source->indexOf("*/", 11));
        $this->assertNull($source->indexOf("*/", 16));
        $this->assertNull($source->indexOf("*/", 30));
    }

    public function testIndexOfAny()
    {
        $j = chr(0xe6) . chr(0x97) . chr(0xa5); //U+65E5
        $ls = chr(0xe2) . chr(0x80) . chr(0xa8); //U+2028
        $ps = chr(0xe2) . chr(0x80) . chr(0xa9); //U+2029
        $source = new Source("a{$j}b{$ls}c\nd{$ps}");
        $lt = array("\n", "\r", $ls, $ps);
        $this->assertSame(3, $source->indexOfAny($lt, 0));
        $this->assertSame(5, $source->indexOfAny($lt, 4));
        $this->assertSame(7, $source->indexOfAny($lt, 6));
        $this->assertNull($source->indexOfAny($lt, 8));
        //Multibyte characters that are not searched are skipped
        $this->assertSame(2, $source->indexOfAny(array("b"), 0));
        $this->assertSame(1, $source->indexOfAny(array($j), 0));
        $this->assertNull($source->indexOfAny(array("x", $j), 2));
        //ASCII only source
        $source = new Source("abc'def\\'");
        $this->assertSame(3, $source->indexOfAny(array("'", "\\", $ls), 0));
        $this->assertSame(7, $source->indexOfAny(array("'", "\\", $ls), 4));
        $this->assertNull($source->indexOfAny(array($ls), 0));
    }
}
