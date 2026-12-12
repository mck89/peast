<?php
namespace Peast\test\Syntax\Node;

use Peast\Syntax\Node;
use Peast\test\TestBase;

class CommentTest extends TestBase
{
    public function testAddComments()
    {
        $node = new Node\Comment;
        $node2 = new Node\Comment;

        $node->setLeadingComments(array($node2));
        $node->setTrailingComments(array($node2));

        $this->assertEquals(0, count($node->getLeadingComments()));
        $this->assertEquals(0, count($node->getTrailingComments()));
    }

    public function testInvalidRawText()
    {
        $this->expectException('Exception');

        $node = new Node\Comment;
        $node->setRawText("test");
    }

    public function emptyRawTextProvider()
    {
        return array(
            array("//", Node\Comment::KIND_INLINE),
            array("/**/", Node\Comment::KIND_MULTILINE),
            array("#!", Node\Comment::KIND_HASHBANG),
            array("<!--", Node\Comment::KIND_HTML_OPEN),
            array("-->", Node\Comment::KIND_HTML_CLOSE),
        );
    }

    /**
     * @dataProvider emptyRawTextProvider
     */
    public function testEmptyRawText($rawText, $kind)
    {
        $node = new Node\Comment;
        $node->setRawText($rawText);

        $this->assertSame($kind, $node->getKind());
        $this->assertSame("", $node->getText());
        $this->assertSame($rawText, $node->getRawText());
    }

    public function testJsonConversion()
    {
        $node = new Node\Comment;
        $node->setRawText("/*test*/");

        $json = json_decode(json_encode($node));

        $this->assertTrue(!isset($json->leadingComments));
        $this->assertTrue(!isset($json->trailingComments));
    }
}