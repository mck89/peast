<?php
namespace Peast\test\Syntax\Node;

use Peast\Syntax\Node;
use Peast\Syntax\Utils;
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

    public function testGetNodeProperties()
    {
        // Each assertion is repeated, alternating the traversable flag, to
        // check that the list computed once for a class and flag is not
        // returned for other classes or for the other flag
        $common = array("type", "location", "leadingComments", "trailingComments");
        $cases = array(
            array(
                new Node\CallExpression,
                array_merge($common, array("optional", "callee", "arguments")),
                array("callee", "arguments")
            ),
            array(
                new Node\Identifier,
                array_merge($common, array("name", "rawName")),
                array()
            ),
            array(
                new Node\Property,
                array_merge($common, array("key", "value", "kind", "method", "shorthand", "computed")),
                array("key", "value")
            ),
        );
        for ($i = 0; $i < 2; $i++) {
            foreach ($cases as $case) {
                list($node, $all, $traversable) = $case;
                foreach (array(true, false) as $flag) {
                    $props = Utils::getNodeProperties($node, $flag);
                    $names = array();
                    foreach ($props as $prop) {
                        $names[] = $prop["name"];
                        $ucName = ucfirst($prop["name"]);
                        $this->assertSame("get$ucName", $prop["getter"]);
                        $this->assertSame("set$ucName", $prop["setter"]);
                    }
                    $this->assertSame($flag ? $traversable : $all, $names);
                }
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
