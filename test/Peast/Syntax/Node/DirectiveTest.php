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
    }
}