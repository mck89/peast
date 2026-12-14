<?php
namespace Peast\test\Syntax\Node;

use Peast\Syntax\Node;
use Peast\test\TestBase;

class NodeTest extends TestBase
{
    public function testGetType()
    {
        // Each assertion is repeated to check that the value computed once
        // for a class is not returned for other classes
        $nodes = array(
            "Identifier" => new Node\Identifier,
            "CallExpression" => new Node\CallExpression,
            "JSXElement" => new Node\JSX\JSXElement,
            "Literal" => new Node\StringLiteral,
            "RegExpLiteral" => new Node\RegExpLiteral,
            "Property" => new Node\AssignmentProperty,
            "Program" => new Node\Program,
        );
        for ($i = 0; $i < 2; $i++) {
            foreach ($nodes as $type => $node) {
                $this->assertSame($type, $node->getType());
            }
        }
    }

    public function testGetTypeInJson()
    {
        $ast = \Peast\Peast::latest("a(b)")->parse();
        $json = json_decode(json_encode($ast), true);
        $this->assertSame("Program", $json["type"]);
        $expr = $json["body"][0]["expression"];
        $this->assertSame("CallExpression", $expr["type"]);
        $this->assertSame("Identifier", $expr["callee"]["type"]);
    }
}
