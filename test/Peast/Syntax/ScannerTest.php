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
}