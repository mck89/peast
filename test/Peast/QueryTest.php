<?php
namespace Peast\test;

use Peast\Syntax\Node\Expression;
use Peast\Syntax\Node\Declaration;
use Peast\Syntax\Node\Pattern;
use Peast\Syntax\Node\Statement;

class QueryTest extends TestBase
{
    protected function getTree()
    {
        $source = "
            var a = 1, b = 2, c = 3;
            var d = 4, e = 5, f = 6;
            
            if (a) {
                if (b) {
                    if (c) {
                        call1(a, b, c);
                    }
                }
            }
            if (d) {
                if (e) {
                    if (f) {
                        call2(d, e, f);
                    }
                }
            }
            var g = 7, h = 8, i = 9;
            
            if (g) {
                if (h) {
                    if (i) {
                        call3(g, h, i);
                    }
                }
            }
            
            function call1(x, xx, xxx) {
                return \"That's a string\";
            }
            function call2(y, yy, yyy) {
                return [-1.2343e+2, 0xFFEF, 0o7766, 0b111101101];
            }
            function call3(z, zz, zzz) {
                return true || false || (true && null);
            }
            
            arr = [
                1, 2, 3, 4, 5, 6, 7, 8, 9, 10,
                11, 12, 13, 14, 15, 16, 17, 18, 19, 20,
                21, 22, 23, 24, 25, 26, 27, 28, 29, 30
            ];
        ";
        return \Peast\Peast::latest($source)->parse();
    }

    public function selectorsProvider()
    {
        return array(
            array(
                "LabeledStatement", 0, "empty result", null
            ),
            array(
                "VariableDeclaration", 3,
                "selector type",
                array(
                    array("VariableDeclaration", "a"),
                    array("VariableDeclaration", "d"),
                    array("VariableDeclaration", "g"),
                )
            ),
            array(
                "VariableDeclaration VariableDeclarator", 9,
                "combinator descendant",
                array(
                    array("VariableDeclarator", "a"),
                    array("VariableDeclarator", "b"),
                    array("VariableDeclarator", "c"),
                    array("VariableDeclarator", "d"),
                    array("VariableDeclarator", "e"),
                    array("VariableDeclarator", "f"),
                    array("VariableDeclarator", "g"),
                    array("VariableDeclarator", "h"),
                    array("VariableDeclarator", "i")
                )
            ),
            array(
                "FunctionDeclaration > Identifier", 12,
                "combinator children",
                array(
                    array("Identifier", "call1"),
                    array("Identifier", "x"),
                    array("Identifier", "xx"),
                    array("Identifier", "xxx"),
                    array("Identifier", "call2"),
                    array("Identifier", "y"),
                    array("Identifier", "yy"),
                    array("Identifier", "yyy"),
                    array("Identifier", "call3"),
                    array("Identifier", "z"),
                    array("Identifier", "zz"),
                    array("Identifier", "zzz")
                )
            ),
            array(
                "FunctionDeclaration, VariableDeclaration, FunctionDeclaration", 6,
                "groups",
                array(
                    array("VariableDeclaration", "a"),
                    array("FunctionDeclaration", "call1"),
                    array("FunctionDeclaration", "call2"),
                    array("FunctionDeclaration", "call3"),
                    array("VariableDeclaration", "d"),
                    array("VariableDeclaration", "g"),
                ),
                true
            ),
            array(
                "Identifier[name='xxx']", 1,
                "selector attr equals",
                array(
                    array("Identifier", "xxx")
                )
            ),
            array(
                "[id.name='call1']", 1,
                "selector multi attr equals",
                array(
                    array("FunctionDeclaration", "call1")
                )
            ),
            array(
                "[id.name='CALL1' i]", 1,
                "selector multi attr equals case insensitive",
                array(
                    array("FunctionDeclaration", "call1")
                )
            ),
            array(
                "FunctionDeclaration[id.name]", 3,
                "selector multi attr exists",
                array(
                    array("FunctionDeclaration", "call1"),
                    array("FunctionDeclaration", "call2"),
                    array("FunctionDeclaration", "call3")
                )
            ),
            array(
                "FunctionDeclaration[id.name^='call']", 3,
                "selector multi attr begins with",
                array(
                    array("FunctionDeclaration", "call1"),
                    array("FunctionDeclaration", "call2"),
                    array("FunctionDeclaration", "call3")
                )
            ),
            array(
                "FunctionDeclaration[id.name^='CALL' i]", 3,
                "selector multi attr begins with case insensitive",
                array(
                    array("FunctionDeclaration", "call1"),
                    array("FunctionDeclaration", "call2"),
                    array("FunctionDeclaration", "call3")
                )
            ),
            array(
                "FunctionDeclaration[id.name*='all']", 3,
                "selector multi attr contains",
                array(
                    array("FunctionDeclaration", "call1"),
                    array("FunctionDeclaration", "call2"),
                    array("FunctionDeclaration", "call3")
                )
            ),
            array(
                "FunctionDeclaration[id.name*='ALL' i]", 3,
                "selector multi attr contains case insensitive",
                array(
                    array("FunctionDeclaration", "call1"),
                    array("FunctionDeclaration", "call2"),
                    array("FunctionDeclaration", "call3")
                )
            ),
            array(
                "FunctionDeclaration[id.name$='ll3']", 1,
                "selector multi attr ends with",
                array(
                    array("FunctionDeclaration", "call3")
                )
            ),
            array(
                "FunctionDeclaration[id.name$='LL3' i]", 1,
                "selector multi attr ends with case insensitive",
                array(
                    array("FunctionDeclaration", "call3")
                )
            ),
            array(
                "FunctionDeclaration[id.name=/call\d+/]", 3,
                "selector multi attr regex",
                array(
                    array("FunctionDeclaration", "call1"),
                    array("FunctionDeclaration", "call2"),
                    array("FunctionDeclaration", "call3")
                )
            ),
            array(
                "FunctionDeclaration[id.name=/CALL\d+/i]", 3,
                "selector multi attr regex case insensitive",
                array(
                    array("FunctionDeclaration", "call1"),
                    array("FunctionDeclaration", "call2"),
                    array("FunctionDeclaration", "call3")
                )
            ),
            array(
                "Literal[value='That\'s a string']", 1,
                "selector attr equals escaped",
                array(
                    array("Literal", "That's a string")
                )
            ),
            array(
                "Literal[value=true]", 2,
                "selector attr boolean type true",
                array(
                    array("Literal", true),
                    array("Literal", true)
                )
            ),
            array(
                "[value=false]Literal", 1,
                "selector attr boolean type false",
                array(
                    array("Literal", false)
                )
            ),
            array(
                "Literal[value=null]", 1,
                "selector attr null",
                array(
                    array("Literal", null)
                )
            ),
            array(
                "Literal[value=20]", 1,
                "selector attr int",
                array(
                    array("Literal", 20)
                )
            ),
            array(
                "UnaryExpression[operator='-'] Literal[value=1.2343e+2]", 1,
                "selector attr float",
                array(
                    array("Literal", 1.2343e+2)
                )
            ),
            array(
                "Literal[value=0xFFEF]", 1,
                "selector attr hex",
                array(
                    array("Literal", 0xFFEF)
                )
            ),
            array(
                "Literal[value=0x1E]", 1,
                "selector attr hex with digits",
                array(
                    array("Literal", 30)
                )
            ),
            array(
                "Literal[value=0X1e]", 1,
                "selector attr hex with digits uppercase prefix",
                array(
                    array("Literal", 30)
                )
            ),
            array(
                "Literal[value=0o7766]", 1,
                "selector attr octal",
                array(
                    array("Literal", 07766)
                )
            ),
            array(
                "Literal[value=0b111101101]", 1,
                "selector attr binary",
                array(
                    array("Literal", bindec("111101101"))
                )
            ),
            array(
                "Literal[value>10][value<20]", 9,
                "selector attr greater/lower",
                array(
                    array("Literal", 11),
                    array("Literal", 12),
                    array("Literal", 13),
                    array("Literal", 14),
                    array("Literal", 15),
                    array("Literal", 16),
                    array("Literal", 17),
                    array("Literal", 18),
                    array("Literal", 19),
                )
            ),
            array(
                "Literal[value>=20][value<=30]", 11,
                "selector attr greater equals/lower equals",
                array(
                    array("Literal", 20),
                    array("Literal", 21),
                    array("Literal", 22),
                    array("Literal", 23),
                    array("Literal", 24),
                    array("Literal", 25),
                    array("Literal", 26),
                    array("Literal", 27),
                    array("Literal", 28),
                    array("Literal", 29),
                    array("Literal", 30),
                )
            ),
            array(
                "VariableDeclaration + VariableDeclaration", 1,
                "combinator adjacent sibling",
                array(
                    array("VariableDeclaration", "d"),
                )
            ),
            array(
                "VariableDeclaration ~ VariableDeclaration", 2,
                "combinator general sibling",
                array(
                    array("VariableDeclaration", "d"),
                    array("VariableDeclaration", "g")
                )
            ),
            array(
                "AssignmentExpression > ArrayExpression > :first-child", 1,
                "selector pseudo first child",
                array(
                    array("Literal", 1)
                )
            ),
            array(
                "AssignmentExpression > ArrayExpression > :last-child", 1,
                "selector pseudo last child",
                array(
                    array("Literal", 30)
                )
            ),
            array(
                "AssignmentExpression > ArrayExpression > :nth-child(even)", 15,
                "selector pseudo nth-child even",
                array(
                    array("Literal", 2),
                    array("Literal", 4),
                    array("Literal", 6),
                    array("Literal", 8),
                    array("Literal", 10),
                    array("Literal", 12),
                    array("Literal", 14),
                    array("Literal", 16),
                    array("Literal", 18),
                    array("Literal", 20),
                    array("Literal", 22),
                    array("Literal", 24),
                    array("Literal", 26),
                    array("Literal", 28),
                    array("Literal", 30),
                )
            ),
            array(
                "AssignmentExpression > ArrayExpression > :nth-child(odd)", 15,
                "selector pseudo nth-child odd",
                array(
                    array("Literal", 1),
                    array("Literal", 3),
                    array("Literal", 5),
                    array("Literal", 7),
                    array("Literal", 9),
                    array("Literal", 11),
                    array("Literal", 13),
                    array("Literal", 15),
                    array("Literal", 17),
                    array("Literal", 19),
                    array("Literal", 21),
                    array("Literal", 23),
                    array("Literal", 25),
                    array("Literal", 27),
                    array("Literal", 29),
                )
            ),
            array(
                "AssignmentExpression > ArrayExpression > :nth-child(3n+4)", 9,
                "selector pseudo nth-child 3n+4",
                array(
                    array("Literal", 4),
                    array("Literal", 7),
                    array("Literal", 10),
                    array("Literal", 13),
                    array("Literal", 16),
                    array("Literal", 19),
                    array("Literal", 22),
                    array("Literal", 25),
                    array("Literal", 28)
                )
            ),
            array(
                "AssignmentExpression > ArrayExpression > :nth-child(5n+6)", 5,
                "selector pseudo nth-child 5n+6",
                array(
                    array("Literal", 6),
                    array("Literal", 11),
                    array("Literal", 16),
                    array("Literal", 21),
                    array("Literal", 26)
                )
            ),
            array(
                "AssignmentExpression > ArrayExpression > :nth-child(4n)", 7,
                "selector pseudo nth-child 4n",
                array(
                    array("Literal", 4),
                    array("Literal", 8),
                    array("Literal", 12),
                    array("Literal", 16),
                    array("Literal", 20),
                    array("Literal", 24),
                    array("Literal", 28)
                )
            ),
            array(
                "AssignmentExpression > ArrayExpression > :nth-child(7)", 1,
                "selector pseudo nth-child 7",
                array(
                    array("Literal", 7)
                )
            ),
            array(
                "AssignmentExpression > ArrayExpression > :nth-child(n)", 30,
                "selector pseudo nth-child n",
                array(
                    array("Literal", 1),
                    array("Literal", 2),
                    array("Literal", 3),
                    array("Literal", 4),
                    array("Literal", 5),
                    array("Literal", 6),
                    array("Literal", 7),
                    array("Literal", 8),
                    array("Literal", 9),
                    array("Literal", 10),
                    array("Literal", 11),
                    array("Literal", 12),
                    array("Literal", 13),
                    array("Literal", 14),
                    array("Literal", 15),
                    array("Literal", 16),
                    array("Literal", 17),
                    array("Literal", 18),
                    array("Literal", 19),
                    array("Literal", 20),
                    array("Literal", 21),
                    array("Literal", 22),
                    array("Literal", 23),
                    array("Literal", 24),
                    array("Literal", 25),
                    array("Literal", 26),
                    array("Literal", 27),
                    array("Literal", 28),
                    array("Literal", 29),
                    array("Literal", 30),
                )
            ),
            array(
                "AssignmentExpression > ArrayExpression > :nth-child(n+20)", 11,
                "selector pseudo nth-child n+20",
                array(
                    array("Literal", 20),
                    array("Literal", 21),
                    array("Literal", 22),
                    array("Literal", 23),
                    array("Literal", 24),
                    array("Literal", 25),
                    array("Literal", 26),
                    array("Literal", 27),
                    array("Literal", 28),
                    array("Literal", 29),
                    array("Literal", 30),
                )
            ),
            array(
                "AssignmentExpression > ArrayExpression > :nth-child(-n+5)", 5,
                "selector pseudo nth-child -n+5",
                array(
                    array("Literal", 1),
                    array("Literal", 2),
                    array("Literal", 3),
                    array("Literal", 4),
                    array("Literal", 5),
                )
            ),
            array(
                "AssignmentExpression > ArrayExpression > :nth-child(-n)", 0,
                "selector pseudo nth-child -n", null
            ),
            array(
                "AssignmentExpression > ArrayExpression > :nth-last-child(even)", 15,
                "selector pseudo nth-last-child even",
                array(
                    array("Literal", 1),
                    array("Literal", 3),
                    array("Literal", 5),
                    array("Literal", 7),
                    array("Literal", 9),
                    array("Literal", 11),
                    array("Literal", 13),
                    array("Literal", 15),
                    array("Literal", 17),
                    array("Literal", 19),
                    array("Literal", 21),
                    array("Literal", 23),
                    array("Literal", 25),
                    array("Literal", 27),
                    array("Literal", 29),
                )
            ),
            array(
                "AssignmentExpression > ArrayExpression > :nth-last-child(odd)", 15,
                "selector pseudo nth-last-child odd",
                array(
                    array("Literal", 2),
                    array("Literal", 4),
                    array("Literal", 6),
                    array("Literal", 8),
                    array("Literal", 10),
                    array("Literal", 12),
                    array("Literal", 14),
                    array("Literal", 16),
                    array("Literal", 18),
                    array("Literal", 20),
                    array("Literal", 22),
                    array("Literal", 24),
                    array("Literal", 26),
                    array("Literal", 28),
                    array("Literal", 30),
                )
            ),
            array(
                "AssignmentExpression > ArrayExpression > :nth-last-child(3n+4)", 9,
                "selector pseudo nth-last-child 3n+4",
                array(
                    array("Literal", 3),
                    array("Literal", 6),
                    array("Literal", 9),
                    array("Literal", 12),
                    array("Literal", 15),
                    array("Literal", 18),
                    array("Literal", 21),
                    array("Literal", 24),
                    array("Literal", 27)
                )
            ),
            array(
                "AssignmentExpression > ArrayExpression > :nth-last-child(5n+6)", 5,
                "selector pseudo nth-last-child 5n+6",
                array(
                    array("Literal", 5),
                    array("Literal", 10),
                    array("Literal", 15),
                    array("Literal", 20),
                    array("Literal", 25)
                )
            ),
            array(
                "AssignmentExpression > ArrayExpression > :nth-last-child(4n)", 7,
                "selector pseudo nth-last-child 4n",
                array(
                    array("Literal", 3),
                    array("Literal", 7),
                    array("Literal", 11),
                    array("Literal", 15),
                    array("Literal", 19),
                    array("Literal", 23),
                    array("Literal", 27)
                )
            ),
            array(
                "AssignmentExpression > ArrayExpression > :nth-last-child(7)", 1,
                "selector pseudo nth-last-child 7",
                array(
                    array("Literal", 24)
                )
            ),
            array(
                "AssignmentExpression > ArrayExpression > :nth-last-child(n)", 30,
                "selector pseudo nth-last-child n",
                array(
                    array("Literal", 1),
                    array("Literal", 2),
                    array("Literal", 3),
                    array("Literal", 4),
                    array("Literal", 5),
                    array("Literal", 6),
                    array("Literal", 7),
                    array("Literal", 8),
                    array("Literal", 9),
                    array("Literal", 10),
                    array("Literal", 11),
                    array("Literal", 12),
                    array("Literal", 13),
                    array("Literal", 14),
                    array("Literal", 15),
                    array("Literal", 16),
                    array("Literal", 17),
                    array("Literal", 18),
                    array("Literal", 19),
                    array("Literal", 20),
                    array("Literal", 21),
                    array("Literal", 22),
                    array("Literal", 23),
                    array("Literal", 24),
                    array("Literal", 25),
                    array("Literal", 26),
                    array("Literal", 27),
                    array("Literal", 28),
                    array("Literal", 29),
                    array("Literal", 30),
                )
            ),
            array(
                "AssignmentExpression > ArrayExpression > :nth-last-child(n+20)", 11,
                "selector pseudo nth-last-child n+20",
                array(
                    array("Literal", 1),
                    array("Literal", 2),
                    array("Literal", 3),
                    array("Literal", 4),
                    array("Literal", 5),
                    array("Literal", 6),
                    array("Literal", 7),
                    array("Literal", 8),
                    array("Literal", 9),
                    array("Literal", 10),
                    array("Literal", 11),
                )
            ),
            array(
                "AssignmentExpression > ArrayExpression > :nth-last-child(-n+5)", 5,
                "selector pseudo nth-last-child -n+5",
                array(
                    array("Literal", 26),
                    array("Literal", 27),
                    array("Literal", 28),
                    array("Literal", 29),
                    array("Literal", 30),
                )
            ),
            array(
                "AssignmentExpression > ArrayExpression > :nth-last-child(-n)", 0,
                "selector pseudo nth-last-child -n", null
            ),
            array(
                "AssignmentExpression > ArrayExpression > :nth-child(0)", 0,
                "selector pseudo nth-child 0", null
            ),
            array(
                "AssignmentExpression > ArrayExpression > :nth-child(0n)", 0,
                "selector pseudo nth-child 0n", null
            ),
            array(
                "AssignmentExpression > ArrayExpression > :nth-child(0n+0)", 0,
                "selector pseudo nth-child 0n+0", null
            ),
            array(
                "AssignmentExpression > ArrayExpression > :nth-last-child(0)", 0,
                "selector pseudo nth-last-child 0", null
            ),
            array(
                "AssignmentExpression > ArrayExpression > :nth-last-child(0n)", 0,
                "selector pseudo nth-last-child 0n", null
            ),
            array(
                "AssignmentExpression > ArrayExpression > :nth-last-child(0n+0)", 0,
                "selector pseudo nth-last-child 0n+0", null
            ),
            array(
                "AssignmentExpression > ArrayExpression > :nth-child(0n+2)", 1,
                "selector pseudo nth-child 0n+2",
                array(
                    array("Literal", 2)
                )
            ),
            array(
                "AssignmentExpression > ArrayExpression > :nth-last-child(0n+2)", 1,
                "selector pseudo nth-last-child 0n+2",
                array(
                    array("Literal", 29)
                )
            ),
            array(
                "AssignmentExpression > ArrayExpression > :not([value<29])", 2,
                "selector pseudo not filter",
                array(
                    array("Literal", 29),
                    array("Literal", 30),
                )
            ),
            array(
                "FunctionDeclaration:not(>[name='call2'],>[name='call3'])", 1,
                "selector pseudo not combinator",
                array(
                    array("FunctionDeclaration", 'call1')
                )
            ),
            array(
                "AssignmentExpression > ArrayExpression > :is([value>=29])", 2,
                "selector pseudo is filter",
                array(
                    array("Literal", 29),
                    array("Literal", 30),
                )
            ),
            array(
                "FunctionDeclaration:is(>[name='call2'],>[name='call3'])", 2,
                "selector pseudo is combinator",
                array(
                    array("FunctionDeclaration", 'call2'),
                    array("FunctionDeclaration", 'call3')
                )
            ),
            array(
                "FunctionDeclaration:has([name='call2'], [name='call3'])", 2,
                "selector pseudo has filter",
                array(
                    array("FunctionDeclaration", 'call2'),
                    array("FunctionDeclaration", 'call3')
                )
            ),
            array(
                "FunctionDeclaration:has(>[name='call1'])", 1,
                "selector pseudo has combinator",
                array(
                    array("FunctionDeclaration", 'call1')
                )
            ),
            array(
                ">FunctionDeclaration ReturnStatement>ArrayExpression>:nth-child(2)", 1,
                "complex selector",
                array(
                    array("Literal", 0xFFEF)
                )
            ),
        );
    }

    /**
     * @dataProvider selectorsProvider
     */
    public function testSelector($selector, $count, $msg, $test, $sort = false)
    {
        $q = $this->getTree()->query($selector);
        $this->assertEquals($count, count($q), "Count $msg");
        if ($count) {
            $checks = array();
            foreach ($q as $node) {
                $type = $node->getType();
                switch ($type) {
                    case "VariableDeclaration":
                        $val = $node->getDeclarations()[0]->getId()->getName();
                        break;
                    case "FunctionDeclaration":
                    case "VariableDeclarator":
                        $val = $node->getId()->getName();
                    break;
                    case "Identifier":
                        $val = $node->getName();
                    break;
                    case "Literal":
                        $val = $node->getValue();
                    break;
                    default:
                        throw new \Exception("Unexpected node $type");
                }
                $checks[] = array($type, $val);
            }
            if ($sort) {
                usort($checks, function ($c1, $c2) {
                    if ($c1[1] === $c2[1]) {
                        return 0;
                    }
                    return $c1[1] < $c2[1] ? -1 : 1;
                });
            }
            $this->assertEquals($test, $checks, "Test $msg");
        }
    }

    public function testPseudoInterface()
    {
        $expected = array(
            "pattern" => 0,
            "statement" => 0,
            "expression" => 0,
            "declaration" => 0
        );
        $this->getTree()->traverse(function ($node) use (&$expected) {
            if ($node instanceof Pattern) {
                $expected["pattern"]++;
            }
            if ($node instanceof Statement) {
                $expected["statement"]++;
            }
            if ($node instanceof Expression) {
                $expected["expression"]++;
            }
            if ($node instanceof Declaration) {
                $expected["declaration"]++;
            }
        });
        foreach ($expected as $selector => $count) {
            $realCount = count($this->getTree()->query(":$selector"));
            $this->assertNotEquals(0, $realCount, "Selector :$selector not 0");
            $this->assertEquals($count, $realCount, "Selector :$selector");
        }
    }

    public function testQueryObjectMethods()
    {
        $q = $this->getTree()->query("AssignmentExpression");
        $q->find("> ArrayExpression > Literal");
        $q->filter("[value>5]");
        $q->filter("[value<8]");
        $this->assertEquals(2, count($q));
        $this->assertEquals(6, $q->get(0)->getValue());
        $this->assertEquals(7, $q->get(1)->getValue());
    }

    public function testEncoding()
    {
        if (function_exists("mb_convert_encoding")) {
            $code = mb_convert_encoding("'à'", "UTF-16", "UTF-8");
            $sel = mb_convert_encoding("[value='à']", "UTF-16", "UTF-8");
            $tree = \Peast\Peast::latest($code, array("sourceEncoding" => "UTF-16"))->parse();
            $q = $tree->query($sel, array("encoding" => "UTF-16"));
            $this->assertEquals(1, count($q));
        }
    }

    public function testExceptionOnInvalidEncoding()
    {
        if (!class_exists("ValueError")) {
            $this->markTestSkipped("Invalid encodings throw only on PHP 8+");
        }
        $tree = \Peast\Peast::latest("a")->parse();
        $this->expectException('Peast\Syntax\EncodingException');
        $tree->query("Identifier", array("encoding" => "INVALID"));
    }

    public function testMatchesUnique()
    {
        $tree = \Peast\Peast::latest("a; b; c")->parse();
        $body = $tree->getBody();
        $a = $body[0]->getExpression();
        $b = $body[1]->getExpression();
        $c = $body[2]->getExpression();

        // unique keeps the first occurrence of each node and the order
        $matches = new \Peast\Selector\Matches(array(
            array($b, $body[1]), array($a, $body[0]), array($b, null),
            array($c, $body[2]), array($a, null)
        ));
        $matches->unique();
        $this->assertSame(
            array(array($b, $body[1]), array($a, $body[0]), array($c, $body[2])),
            $matches->getMatches()
        );

        // map concatenates the results in order and removes duplicates
        $matches = new \Peast\Selector\Matches(array(
            array($body[0], $tree), array($body[1], $tree), array($body[2], $tree)
        ));
        $matches->map(function ($node) use ($a, $b, $c) {
            $exp = $node->getExpression();
            if ($exp === $b) {
                return array();
            }
            return array(array($exp, $node), array($b, $node), array($a, $node));
        });
        $this->assertSame(
            array(array($a, $body[0]), array($b, $body[0]), array($c, $body[2])),
            $matches->getMatches()
        );

        // merge appends the other matches and removes duplicates
        $matches = new \Peast\Selector\Matches(array(array($a, null)));
        $matches->merge(array(
            new \Peast\Selector\Matches(array(array($b, null), array($a, null))),
            new \Peast\Selector\Matches(array(array($c, null), array($b, null)))
        ));
        $this->assertSame(array($a, $b, $c), $matches->getNodes());

        // Selector groups that match the same nodes don't produce duplicates
        $this->assertEquals(3, count($tree->query("Identifier, Identifier, Identifier")));
    }

    public function rootFilterProvider()
    {
        return array(
            array("Program", 1),
            array(":first-child", 0),
            array(":last-child", 0),
            array(":nth-child(1)", 0),
            array(":nth-child(n)", 0),
            array(":nth-last-child(1)", 0),
            array(":nth-last-child(n)", 0),
            array(":not(:first-child)", 1),
            array(":not(:nth-child(1))", 1),
            array(":is(:first-child,Program)", 1),
            array(" Program", 1),
            array("Literal, Program", 1),
            array("Literal,\n\tProgram", 1),
            array("Literal, Identifier", 0),
            array(":is( Program)", 1),
            array(":is(Literal, Program)", 1),
            array(":not( Program)", 0),
            array(":not(Literal, Program)", 0),
            array(":has( Literal)", 1),
            array(":has(DebuggerStatement, Literal)", 1),
            array(" > IfStatement", 1),
            array("Literal, > IfStatement", 1),
            array("Literal, > Literal", 0),
            array("Program ", 1),
            array("Program\n\t", 1),
            array("Literal , Program", 1),
            array(":is(Program )", 1),
            array(":is( Literal , Program ) ", 1),
            array(":not( Program )", 0),
            array(":has( Literal )", 1),
            array(":has( DebuggerStatement )", 0),
            array("Program > IfStatement ", 1),
            array("Program IfStatement ", 1),
            array(":is( Program ) > IfStatement ", 1),
            array(":is( Program ) IfStatement , Literal ", 1)
        );
    }

    /**
     * @dataProvider rootFilterProvider
     */
    public function testFilterOnRoot($selector, $count)
    {
        $query = new \Peast\Query($this->getTree());
        $this->assertSame($count, $query->filter($selector)->count());
    }

    public function missingChildrenProvider()
    {
        return array(
            // Missing children (null properties) are not positions
            array("if(a)b", "ExpressionStatement:last-child", array("b")),
            array("if(a)b;else c", "ExpressionStatement:last-child", array("c")),
            array("(function(a){})", "Identifier:first-child", array("a")),
            array("(function(a){})", "Identifier:nth-child(1)", array("a")),
            array("(function(a){})", "Identifier:nth-child(2)", array()),
            array("(function(a){})", "BlockStatement:nth-last-child(1)", array("{}")),
            array("class A{}", "Identifier + ClassBody", array("")),
            array("class A{}", "ClassBody:nth-child(2)", array("")),
            // Holes in array literals are positions
            array("[a,,b]", "Identifier:nth-child(3)", array("b")),
            array("[a,,b]", "Identifier:nth-child(2)", array()),
            array("[a,,b]", "Identifier + Identifier", array()),
            array("[a,,b]", "Identifier ~ Identifier", array("b")),
            array("[,a]", "Identifier:first-child", array()),
            array("[,a]", "Identifier:nth-child(2)", array("a")),
            array("[a,,]", "Identifier:last-child", array()),
            array("[a,,]", "Identifier:nth-last-child(2)", array("a"))
        );
    }

    /**
     * @dataProvider missingChildrenProvider
     */
    public function testMissingChildren($source, $selector, $expected)
    {
        $query = \Peast\Peast::latest($source)->parse()->query($selector);
        $found = array();
        foreach ($query as $node) {
            $found[] = $node->render(new \Peast\Formatter\Compact);
        }
        $this->assertSame($expected, $found);
    }

    public function anPlusBProvider()
    {
        return array(
            array(":nth-child(2n-1)", array("a1", "a3", "a5", "a7")),
            array(":nth-child(2n + 1)", array("a1", "a3", "a5", "a7")),
            array(":nth-child(3n - 1)", array("a2", "a5")),
            array(":nth-child(+2)", array("a2")),
            array(":nth-child(-2)", array()),
            array(":nth-child(+n)", array("a1", "a2", "a3", "a4", "a5", "a6", "a7")),
            array(":nth-child(+3n+1)", array("a1", "a4", "a7")),
            array(":nth-child(n - 5)", array("a1", "a2", "a3", "a4", "a5", "a6", "a7")),
            array(":nth-child(-n-1)", array()),
            array(":nth-child(-2n+5)", array("a1", "a3", "a5")),
            array(":nth-child(10n-3)", array("a7")),
            array(":nth-last-child(2n-1)", array("a1", "a3", "a5", "a7")),
            array(":nth-last-child(3n - 1)", array("a3", "a6")),
            array(":nth-last-child(+2)", array("a6")),
            array(":nth-last-child(-2)", array()),
            array(":nth-last-child(-n+2)", array("a6", "a7"))
        );
    }

    /**
     * @dataProvider anPlusBProvider
     */
    public function testAnPlusB($selector, $expected)
    {
        $tree = \Peast\Peast::latest("[a1,a2,a3,a4,a5,a6,a7]")->parse();
        $found = array();
        foreach ($tree->query("ArrayExpression > $selector") as $node) {
            $found[] = $node->getName();
        }
        $this->assertSame($expected, $found);
    }

    public function testInvalidIndex()
    {
        $this->expectException('Exception');
        $q = $this->getTree()->query("FunctionDeclaration");
        $q->get(1000);
    }

    public function testStringCompareWithRegexChars()
    {
        $tree = \Peast\Peast::latest('"a#b"; "Ab#c"; "x.y"; "a/b"')->parse();
        $this->assertEquals(1, count($tree->query('[value^="a#b"]')));
        $this->assertEquals(1, count($tree->query('[value$="#c"]')));
        $this->assertEquals(1, count($tree->query('[value*="B#" i]')));
        $this->assertEquals(1, count($tree->query('[value="x.y"]')));
        $this->assertEquals(0, count($tree->query('[value="x?y"]')));
        $this->assertEquals(1, count($tree->query('[value*="/"]')));
    }

    public function testStringCompareCaseInsensitiveUnicode()
    {
        // Values: "ÀBC", "ſ" (long s), "K" (Kelvin sign), "abc"
        $tree = \Peast\Peast::latest('"ÀBC"; "ſ"; "K"; "abc"')->parse();
        $this->assertEquals(1, count($tree->query("[value=\"\xC3\xA0bc\" i]")));
        $this->assertEquals(0, count($tree->query("[value=\"\xC3\xA0bc\"]")));
        $this->assertEquals(1, count($tree->query("[value^=\"\xC3\xA0B\" i]")));
        $this->assertEquals(1, count($tree->query("[value\$=\"\xC3\xA0bC\" i]")));
        $this->assertEquals(1, count($tree->query('[value="S" i]')));
        $this->assertEquals(0, count($tree->query('[value="S"]')));
        $this->assertEquals(1, count($tree->query('[value="k" i]')));
        $this->assertEquals(2, count($tree->query('[value*="b" i]')));
        $this->assertEquals(1, count($tree->query('[value*="b"]')));
        $this->assertEquals(1, count($tree->query('[value="ABC" i]')));
    }

    public function testStringCompareEdgeCases()
    {
        $tree = \Peast\Peast::latest('"abc\n"; x = 12; y = null; f(a)')->parse();
        // The final newline is part of the value
        $this->assertEquals(0, count($tree->query('[value="abc"]')));
        $this->assertEquals(0, count($tree->query('[value$="abc"]')));
        $this->assertEquals(0, count($tree->query('[value$="abc" i]')));
        // Empty search values match every scalar value
        $this->assertEquals(3, count($tree->query('Literal[value^=""]')));
        $this->assertEquals(3, count($tree->query('Literal[value*=""]')));
        $this->assertEquals(3, count($tree->query('Literal[value$=""]')));
        // Numbers are compared using their string representation
        $this->assertEquals(1, count($tree->query('[value^=1]')));
        $this->assertEquals(1, count($tree->query('[value$="2"]')));
        // Nodes and arrays never match
        $this->assertEquals(0, count($tree->query('[callee^="f"]')));
        $this->assertEquals(0, count($tree->query('[arguments*="a"]')));
        // Longer search values do not match
        $this->assertEquals(0, count($tree->query('[name^="aa"]')));
        $this->assertEquals(0, count($tree->query('[name$="aa" i]')));
    }

    public function testOrderCompareTypes()
    {
        $tree = \Peast\Peast::latest(
            'x = ["abc", 5, 1, "7", "", true, null, 2.5, "10", "0x1A", "5 "]'
        )->parse();
        // Numbers are compared only with numbers and numeric strings
        $this->assertEquals(4, count($tree->query('Literal[value>2]')));
        $this->assertEquals(1, count($tree->query('Literal[value<2]')));
        $this->assertEquals(3, count($tree->query('Literal[value>=5]')));
        $this->assertEquals(2, count($tree->query('Literal[value<=2.5]')));
        // Hexadecimal strings and strings with whitespaces are not numeric
        $this->assertEquals(0, count($tree->query('Literal[value>20]')));
        $this->assertEquals(1, count($tree->query('Literal[value>=5][value<=5]')));
        // Raw values are strings, so only the numeric ones are compared with
        // numbers
        $this->assertEquals(2, count($tree->query('Literal[raw>2]')));
        // Numeric strings are compared as numbers, other strings byte by byte
        $this->assertEquals(6, count($tree->query('Literal[value<="b"]')));
        $this->assertEquals(3, count($tree->query('Literal[value>"6"]')));
        // Booleans, null, nodes and arrays cannot be compared
        $this->assertEquals(0, count($tree->query('Literal[value>=true]')));
        $this->assertEquals(0, count($tree->query('Literal[value<=false]')));
        $this->assertEquals(0, count($tree->query('Literal[value<=null]')));
        $this->assertEquals(0, count($tree->query('[elements>1]')));
        $this->assertEquals(0, count($tree->query('[left<"z"]')));
    }

    public function testZeroAttributeValue()
    {
        $tree = \Peast\Peast::latest('x = [0, 1, 2, "0"]')->parse();
        // "=" requires the same type, order operators compare numeric strings
        // as numbers
        $this->assertEquals(1, count($tree->query('Literal[value=0]')));
        $this->assertEquals(1, count($tree->query('Literal[value="0"]')));
        $this->assertEquals(2, count($tree->query('Literal[value>0]')));
        $this->assertEquals(4, count($tree->query('Literal[value>=0]')));
        $this->assertEquals(0, count($tree->query('Literal[value<0]')));
        $this->assertEquals(1, count($tree->query('Literal[raw="0"]')));
    }

    public function testRegexRuntimeError()
    {
        // Force a PCRE runtime error with a low backtrack limit and without
        // JIT, that has its own limits
        $tree = \Peast\Peast::latest('"aaaaaaaaaaaaaaaaaaaab"')->parse();
        $backtrackLimit = ini_get("pcre.backtrack_limit");
        $jit = ini_get("pcre.jit");
        ini_set("pcre.backtrack_limit", "10");
        ini_set("pcre.jit", "0");
        $exception = null;
        try {
            $tree->query("Literal[value=/(a+)+$/]");
        } catch (\Exception $e) {
            $exception = $e;
        }
        ini_set("pcre.backtrack_limit", $backtrackLimit);
        ini_set("pcre.jit", $jit);
        $this->assertInstanceOf('Peast\Selector\Exception', $exception);
    }

    public function invalidSelectorsProvider()
    {
        return array(
            array(""),
            array(">"),
            array("Literal>"),
            array("FunctionDeclaration>>Literal"),
            array("&"),
            array("[value"),
            array("[]"),
            array("[value.]"),
            array("[value=]"),
            array("[value+=1]"),
            array("[value^^1]"),
            array("[value='val]"),
            array("[value=/val]"),
            array("[value$=/val/]"),
            array("[value=/[/]"),
            array("[value=/val/z]"),
            array("[value=invalid]"),
            array("[value=1 i]"),
            array(":first-child()"),
            array(":nth-child"),
            array(":nth-child("),
            array(":nth-child(even"),
            array(":nth-child()"),
            array(":nth-child(abc)"),
            array(":nth-child(+ 2)"),
            array(":nth-child(- n)"),
            array(":nth-child(2 n)"),
            array(":nth-child(2n+)"),
            array(":nth-child(2n 1)"),
            array(":nth-child(--1)"),
            array(":nth-child(+-n)"),
            array(":not"),
            array(":not("),
            array(":not()"),
            array(":not(Literal>)"),
            array(":invalid"),
            array(" "),
            array("Literal,"),
            array("Literal , "),
            array("Literal , , Literal"),
            array("Literal > "),
            array("Literal > , Literal"),
            array("Literal )"),
            array(":is( )"),
            array(":is(Literal , )"),
            array(":is(Literal > )"),
        );
    }

    /**
     * @dataProvider invalidSelectorsProvider
     */
    public function testInvalidSelectors($selector)
    {
        $this->expectException('Peast\Selector\Exception');
        $this->getTree()->query($selector);
    }

    public function testJSXNamespacedNameChildren()
    {
        $source = '<ns:el a:b="1"></ns:el>;';
        $tree = \Peast\Peast::latest($source, array("jsx" => true))->parse();
        $this->assertEquals(6, count($tree->query("JSXIdentifier")));
        $this->assertEquals(6, count($tree->query("JSXNamespacedName > JSXIdentifier")));
        $this->assertEquals(2, count($tree->query("JSXAttribute JSXIdentifier")));
    }
}
