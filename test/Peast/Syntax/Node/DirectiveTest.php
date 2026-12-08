<?php
namespace Peast\test\Syntax\Node;

use Peast\Syntax\Node;
use Peast\test\TestBase;

class DirectiveTest extends TestBase
{
    public function testDirective()
    {
        $node = new Node\Directive;
        $string = new Node\StringLiteral;
        $string->setValue("test");
        $node->setExpression($string);

        $this->assertEquals("test", $node->getDirective());

        $node->setDirective("changed");
        $this->assertEquals("changed", $node->getDirective());
        $this->assertEquals("changed", $node->getExpression()->getValue());
        $this->assertEquals('"changed"', $node->getExpression()->getRaw());
    }

    public function testDirectiveIsRawValue()
    {
        $node = new Node\Directive;
        $string = new Node\StringLiteral;
        $string->setRaw("'use\\x20strict'");
        $node->setExpression($string);

        $this->assertEquals("use\\x20strict", $node->getDirective());
        $this->assertEquals("use strict", $string->getValue());

        $node->setDirective("a\\nb");
        $this->assertEquals("a\\nb", $node->getDirective());
        $this->assertEquals("a\nb", $string->getValue());
        $this->assertEquals("'a\\nb'", $string->getRaw());
    }

    public function testDirectiveWithoutStringLiteral()
    {
        $node = new Node\Directive;
        $this->assertEquals("", $node->getDirective());
        $node->setDirective("test");
        $this->assertEquals("", $node->getDirective());

        $identifier = new Node\Identifier;
        $identifier->setName("test");
        $node->setExpression($identifier);
        $this->assertEquals("", $node->getDirective());
        $node->setDirective("changed");
        $this->assertEquals("test", $identifier->getName());
        $this->assertArrayHasKey("directive", $node->jsonSerialize());
    }

    public function testEscapedUseStrictDoesNotEnableStrictMode()
    {
        $tree = \Peast\Peast::latest('"use\\x20strict"; with (a) {}')->parse();
        $body = $tree->getBody();
        $this->assertInstanceOf("Peast\\Syntax\\Node\\Directive", $body[0]);
        $this->assertEquals("use\\x20strict", $body[0]->getDirective());
        $this->assertEquals("WithStatement", $body[1]->getType());

        $tree = \Peast\Peast::latest('function f() {"use\\\nstrict"; with (a) {}}')->parse();
        $this->assertEquals(
            "WithStatement",
            $tree->getBody()[0]->getBody()->getBody()[1]->getType()
        );
    }

    public function testUseStrictEnablesStrictMode()
    {
        $this->expectException('Peast\Syntax\Exception');
        \Peast\Peast::latest("'use strict'; with (a) {}")->parse();
    }
}
