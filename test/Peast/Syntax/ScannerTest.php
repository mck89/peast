<?php
namespace Peast\test\Syntax;

use Peast\test\TestBase;

class ScannerTest extends TestBase
{
    public function testSourceEncodingConversion()
    {
        if (function_exists("mb_convert_encoding")) {
            $UTF8Char = chr(0xc2) . chr(0xb0);
            $encoding = "UTF-16BE";
            $source = mb_convert_encoding("'$UTF8Char'", $encoding, "UTF-8");
            $options = array("sourceEncoding" => $encoding);
            $tree = \Peast\Peast::latest($source, $options)->parse();
            $str = $tree->getBody()[0]->getExpression()->getValue();
            $this->assertEquals($UTF8Char, $str);
        }
    }

    public function testExceptionOnInvalidUTF8()
    {
        $this->expectException('Peast\Syntax\EncodingException');

        $UTF8Char = chr(0xc2) . chr(0xb0);
        $source = "'" . $UTF8Char . $UTF8Char[0] . "'";
        \Peast\Peast::latest($source)->parse();
    }

    public function testHandleInvalidUTF8UsingStrictEncodingOpt()
    {
        if (function_exists("mb_convert_encoding")) {
            $UTF8Char = chr(0xc2) . chr(0xb0);
            $source = "'" . $UTF8Char . $UTF8Char[0] . "'";
            $options = array("strictEncoding" => false);
            $tree = \Peast\Peast::latest($source, $options)->parse();
            $str = $tree->getBody()[0]->getExpression()->getValue();
            $this->assertTrue(strpos($str, $UTF8Char) !== false);
        }
    }

    /**
     * @dataProvider \Peast\test\Syntax\SourceTest::invalidUTF8Provider
     */
    public function testInvalidUTF8SequencesWithoutStrictEncoding($invalid)
    {
        if (!function_exists("mb_convert_encoding")) {
            $this->markTestSkipped("mbstring is required");
        }
        //The replacement of invalid sequences depends on mbstring settings
        //and version, so the expected string is computed in the same way
        $string = "'" . mb_convert_encoding($invalid, "UTF-8", "UTF-8") . "'";
        $options = array("strictEncoding" => false);
        $tokens = \Peast\Peast::latest("var a = '$invalid'; b", $options)
                    ->tokenize();
        $this->assertCount(6, $tokens);
        $this->assertEquals($string, $tokens[3]->value);
        //Indices are counted in characters, so the tokens that follow the
        //string must be shifted by the length of the replaced string
        $stringEnd = 8 + mb_strlen($string, "UTF-8");
        $this->assertEquals(8, $tokens[3]->location->start->getIndex());
        $this->assertEquals($stringEnd, $tokens[3]->location->end->getIndex());
        $this->assertEquals($stringEnd, $tokens[4]->location->start->getIndex());
        $this->assertEquals(";", $tokens[4]->value);
        $this->assertEquals($stringEnd + 2, $tokens[5]->location->start->getIndex());
        $this->assertEquals("b", $tokens[5]->value);
        $this->assertEquals($stringEnd + 2, $tokens[5]->location->start->getColumn());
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
    public function testHandleBOM($encoding, $bom)
    {
        if (function_exists("mb_convert_encoding")) {
            $UTF8Char = chr(0xc2) . chr(0xb0);
            $source = "'$UTF8Char'";
            if ($encoding !=="UTF-8") {
                $source = mb_convert_encoding($source, $encoding, "UTF-8");
            }
            $source = $bom . $source;
            $tree = \Peast\Peast::latest($source)->parse();
            $str = $tree->getBody()[0]->getExpression()->getValue();
            $this->assertEquals($UTF8Char, $str);
        }
    }

    public function whitespacesProvider()
    {
        $codes = array(
            0x09, 0x0B, 0x0C, 0x20, 0xA0, 0xFEFF, 0x1680, 0x2000, 0x2001,
            0x2002, 0x2003, 0x2004, 0x2005, 0x2006, 0x2007, 0x2008, 0x2009,
            0x200A, 0x202F, 0x205F, 0x3000
        );
        $ret = array();
        foreach ($codes as $code) {
            $ret[] = array(\Peast\Syntax\Utils::unicodeToUtf8($code));
        }
        return $ret;
    }

    /**
     * @dataProvider whitespacesProvider
     */
    public function testWhitespaces($ws)
    {
        //Whitespaces must be skipped without changing the line
        $source = "a" . $ws . "=" . $ws . "1" . $ws;
        $tokens = \Peast\Peast::latest($source)->tokenize();
        $this->assertCount(3, $tokens);
        $this->assertEquals("1", $tokens[2]->value);
        $this->assertEquals(1, $tokens[2]->location->start->getLine());
        $this->assertEquals(
            2 + 2 * mb_strlen($ws, "UTF-8"),
            $tokens[2]->location->start->getColumn()
        );

        //Whitespaces that are not line terminators are allowed between "/"
        //and a closing bracket at the beginning of a regexp
        $source = "x = /" . $ws . "]/g";
        $tree = \Peast\Peast::latest($source)->parse();
        $regex = $tree->getBody()[0]->getExpression()->getRight();
        $this->assertEquals($ws . "]", $regex->getPattern());
    }

    public function lineTerminatorsProvider()
    {
        return array(
            array("\n"),
            array("\r"),
            array("\r\n"),
            array(\Peast\Syntax\Utils::unicodeToUtf8(0x2028)),
            array(\Peast\Syntax\Utils::unicodeToUtf8(0x2029))
        );
    }

    /**
     * @dataProvider lineTerminatorsProvider
     */
    public function testLineTerminators($lt)
    {
        $source = "a" . $lt . "// c" . $lt . "<!-- h" . $lt . "--> h" . $lt .
                  "/* m" . $lt . "*/b";
        $options = array("comments" => true);
        $tree = \Peast\Peast::latest($source, $options)->parse();
        $body = $tree->getBody();
        $this->assertCount(2, $body);
        $b = $body[1];
        $this->assertEquals(6, $b->location->start->getLine());
        $this->assertEquals(2, $b->location->start->getColumn());
        $comments = array();
        foreach ($b->getLeadingComments() as $comment) {
            $comments[] = $comment->getRawText();
        }
        $this->assertEquals(
            array("// c", "<!-- h", "--> h", "/* m" . $lt . "*/"),
            $comments
        );
    }

    public function numbersProvider()
    {
        return array(
            array("1234567890", "1234567890"),
            array("0x0123456789abcdefABCDEF", "0x0123456789abcdefABCDEF"),
            array("0X1_F", "0X1_F"),
            array("0o01234567", "0o01234567"),
            array("0b0101", "0b0101"),
            array("0o2000000000000000000000", "0o2000000000000000000000"),
            array("02000000000000000000000", "02000000000000000000000"),
            array("0b1" . str_repeat("0", 64), "0b1" . str_repeat("0", 64)),
            array("1_000.5_5e1_0", "1_000.5_5e1_0"),
            array("0b2", null),
            array("0b12", null),
            array("0o8", null),
            array("0o78", null),
            array("0xG", null),
            array("1__0", null),
            array("1_", null)
        );
    }

    /**
     * @dataProvider numbersProvider
     */
    public function testNumbers($source, $expected)
    {
        if ($expected === null) {
            $this->expectException('Peast\Syntax\Exception');
        }
        $tokens = \Peast\Peast::latest($source)->tokenize();
        $this->assertCount(1, $tokens);
        $this->assertEquals($expected, $tokens[0]->value);
    }

    public function multibyteSourceProvider()
    {
        $e = chr(0xc3) . chr(0xa9); //U+00E9
        $j = chr(0xe6) . chr(0x97) . chr(0xa5); //U+65E5
        $s = chr(0xe2) . chr(0x98) . chr(0x83); //U+2603
        $c = chr(0xc2) . chr(0x80); //U+0080, contains the byte 0x80
        $p = chr(0xf0) . chr(0x9f) . chr(0x98) . chr(0x80); //U+1F600
        return array(
            //Few multibyte characters
            array(
                "var caf$e = '$j$c$p';\n/*$s*/ x / $e",
                array(
                    array("var", 0, 1, 0), array("caf$e", 4, 1, 4),
                    array("=", 9, 1, 9), array("'$j$c$p'", 11, 1, 11),
                    array(";", 16, 1, 16), array("x", 24, 2, 6),
                    array("/", 26, 2, 8), array("$e", 28, 2, 10)
                )
            ),
            //Mostly multibyte characters
            array(
                "$j$j$e='$s$s$s';\n$e",
                array(
                    array("$j$j$e", 0, 1, 0), array("=", 3, 1, 3),
                    array("'$s$s$s'", 4, 1, 4), array(";", 9, 1, 9),
                    array("$e", 11, 2, 0)
                )
            )
        );
    }

    /**
     * @dataProvider multibyteSourceProvider
     */
    public function testMultibyteSource($source, $expected)
    {
        $tokens = \Peast\Peast::latest($source)->tokenize();
        $this->assertCount(count($expected), $tokens);
        foreach ($tokens as $i => $token) {
            $start = $token->location->start;
            $this->assertEquals(
                $expected[$i],
                array(
                    $token->value, $start->getIndex(),
                    $start->getLine(), $start->getColumn()
                )
            );
        }
    }

    public function sequencesProvider()
    {
        $e = chr(0xc3) . chr(0xa9); //U+00E9
        $j = chr(0xe6) . chr(0x97) . chr(0xa5); //U+65E5
        $ls = chr(0xe2) . chr(0x80) . chr(0xa8); //U+2028
        return array(
            //Inline comment closed by a multibyte line terminator
            array(
                "a // c$j{$ls}b",
                array(
                    array("a", 0, 1, 0), array("// c$j", 2, 1, 2),
                    array("b", 8, 2, 0)
                )
            ),
            //String with an escaped line terminator sequence
            array(
                "x = 'a\\\r\nb$e';\r\ny",
                array(
                    array("x", 0, 1, 0), array("=", 2, 1, 2),
                    array("'a\\\r\nb$e'", 4, 1, 4), array(";", 12, 2, 3),
                    array("y", 15, 3, 0)
                )
            ),
            //Multiline comments and identifiers with multibyte characters
            array(
                "/* $j\n * */ ab1_\$cd{$e}f; /**/g",
                array(
                    array("/* $j\n * */", 0, 1, 0),
                    array("ab1_\$cd{$e}f", 11, 2, 6), array(";", 20, 2, 15),
                    array("/**/", 22, 2, 17), array("g", 26, 2, 21)
                )
            ),
            //Template with escapes, expressions and line terminators
            array(
                "`a$j\r\n\${b}c\\`d`",
                array(
                    array("`a$j\r\n\${", 0, 1, 0), array("b", 7, 2, 2),
                    array("}c\\`d`", 8, 2, 3)
                )
            ),
            //Html comments
            array(
                "a\n<!--x$j\n--> y\nb",
                array(
                    array("a", 0, 1, 0), array("<!--x$j", 2, 2, 0),
                    array("--> y", 9, 3, 0), array("b", 15, 4, 0)
                )
            )
        );
    }

    /**
     * @dataProvider sequencesProvider
     */
    public function testSequences($source, $expected)
    {
        $tokens = \Peast\Peast::latest($source, array("comments" => true))
                  ->tokenize();
        $this->assertCount(count($expected), $tokens);
        foreach ($tokens as $i => $token) {
            $start = $token->location->start;
            $this->assertEquals(
                $expected[$i],
                array(
                    $token->value, $start->getIndex(),
                    $start->getLine(), $start->getColumn()
                )
            );
        }
    }
}
