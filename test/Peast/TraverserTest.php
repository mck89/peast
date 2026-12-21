<?php
namespace Peast\test;

use Peast\Traverser;
use Peast\Syntax\Node;

class TraverserTest extends TestBase
{
    public function testModifyNodes()
    {
        $source = "var a = 1, b = 'c', d = false, e = [], f = /foo/;";
        $tree = \Peast\Peast::latest($source)
                ->parse()
                ->traverse(function($node) {
                    if ($node->getType() === "Literal") {
                        if ($node instanceof Node\NumericLiteral) {
                            $node->setValue(2);
                        } elseif ($node instanceof Node\StringLiteral) {
                            $node->setValue("test");
                        } elseif ($node instanceof Node\BooleanLiteral) {
                            $node->setValue(true);
                        }
                    } elseif ($node->getType() === "ArrayExpression") {
                        $literal = new Node\NumericLiteral();
                        $literal->setValue(1);
                        $node->setElements(array($literal));
                    } elseif ($node->getType() === "RegExpLiteral") {
                        $node->setValue("/bar/");
                    }
                });
        $body = $tree->getBody();
        $declarations = $body[0]->getDeclarations();
        $this->assertEquals(2, $declarations[0]->getInit()->getValue());
        $this->assertEquals("test", $declarations[1]->getInit()->getValue());
        $this->assertEquals(true, $declarations[2]->getInit()->getValue());
        $this->assertEquals(1, count($declarations[3]->getInit()->getElements()));
        $this->assertEquals("/bar/", $declarations[4]->getInit()->getValue());
    }

    public function testRemoveNodesAndActions()
    {
        $source = "var a = 1, b = [2, [2], 3, 2], c = 1;";
        $tree = \Peast\Peast::latest($source)
                ->parse()
                ->traverse(function($node) {
                    if ($node->getType() === "Literal") {
                        $value = $node->getValue();
                        if ($value <= 2) {
                            return Traverser::REMOVE_NODE;
                        } else {
                            return Traverser::REMOVE_NODE | Traverser::STOP_TRAVERSING;
                        }
                    } elseif ($node->getType() === "ArrayExpression") {
                        if (count($node->getElements()) === 1) {
                            return Traverser::DONT_TRAVERSE_CHILD_NODES;
                        }
                    }
                });
        $body = $tree->getBody();
        $declarations = $body[0]->getDeclarations();
        $this->assertEquals(null, $declarations[0]->getInit());
        $arrayElements = $declarations[1]->getInit()->getElements();
        $this->assertEquals(2, count($arrayElements));
        $this->assertEquals(1, count($arrayElements[0]->getElements()));
        $this->assertEquals(1, $declarations[2]->getInit()->getValue());
    }

    public function testReplaceNodesAndActions()
    {
        $source = "var a, b = 1, c = [2], d = 3, e = 4;";
        $tree = \Peast\Peast::latest($source)
                ->parse()
                ->traverse(function($node) {
                    if ($node->getType() === "Literal") {
                        $value = $node->getValue();
                        if ($value <= 2) {
                            return new \Peast\Syntax\Node\ArrayExpression;
                        } else {
                            return array(
                                new \Peast\Syntax\Node\ArrayExpression,
                                Traverser::STOP_TRAVERSING
                            );
                        }
                    } elseif ($node->getType() === "ArrayExpression") {
                        $replacement = new \Peast\Syntax\Node\ArrayExpression;
                        $replacement->setElements($node->getElements());
                        return array(
                            $replacement,
                            Traverser::DONT_TRAVERSE_CHILD_NODES
                        );
                    }
                });
        $body = $tree->getBody();
        $declarations = $body[0]->getDeclarations();
        $this->assertEquals(null, $declarations[0]->getInit());
        $this->assertEquals("ArrayExpression", $declarations[1]->getInit()->getType());
        $this->assertEquals("ArrayExpression", $declarations[2]->getInit()->getType());
        $arrayElements = $declarations[2]->getInit()->getElements();
        $this->assertEquals(1, count($arrayElements));
        $this->assertEquals("Literal", $arrayElements[0]->getType());
        $this->assertEquals("ArrayExpression", $declarations[3]->getInit()->getType());
        $this->assertEquals("Literal", $declarations[4]->getInit()->getType());
    }

    public function testArrayWithNullElements()
    {
        $source = "var a = [b,,c,,d,]";
        $names = array();
        \Peast\Peast::latest($source)
            ->parse()
            ->traverse(function($node) use (&$names) {
                if ($node->getType() === "Identifier") {
                    $names[] = $node->getName();
                }
            });
        $this->assertEquals(array("a", "b", "c", "d"), $names);
    }

    public function testTraverseTemplate()
    {
        $source = '`foo${exp()}bar`';
        $types = array();
        \Peast\Peast::latest($source)
            ->parse()
            ->traverse(function($node) use (&$types) {
                $type = $node->getType();
                $types[] = $type;
            });
        $this->assertEquals(
            array(
                "Program", "ExpressionStatement", "TemplateLiteral",
                "TemplateElement", "CallExpression", "Identifier",
                "TemplateElement"
            ),
            $types
        );
    }

    public function testOptions()
    {
        $source = '1';
        $types = array();
        $hasProgram = false;
        $options = array(
            "skipStartingNode" => true,
            "passParentNode" => true
        );
        \Peast\Peast::latest($source)
            ->parse()
            ->traverse(function($node, $parent) use (&$types, &$hasProgram) {
                if ($node->getType() === "Program") {
                    $hasProgram = true;
                }
                $types[] = $parent ? $parent->getType() : null;
            }, $options);
        $this->assertFalse($hasProgram);
        $this->assertEquals(
            array(
                "Program", "ExpressionStatement"
            ),
            $types
        );
    }

    public function testSettersCalledOnlyForChangedChildren()
    {
        // Children changed by the functions through the parent's setters must
        // not be overwritten by the traverser when no child is replaced
        $source = "a + b; [c, d];";
        $replacement = new Node\Identifier;
        $replacement->setName("x");
        $tree = \Peast\Peast::latest($source)
            ->parse()
            ->traverse(function($node, $parent) use ($replacement) {
                if ($node->getType() !== "Identifier") {
                    return;
                }
                if ($node->getName() === "a") {
                    $parent->setLeft($replacement);
                } elseif ($node->getName() === "c") {
                    $parent->setElements(array($replacement));
                }
            }, array("passParentNode" => true));
        $body = $tree->getBody();
        $this->assertSame($replacement, $body[0]->getExpression()->getLeft());
        $this->assertSame(
            array($replacement),
            $body[1]->getExpression()->getElements()
        );
    }

    public function testRemoveRequiredChild()
    {
        if (version_compare(phpversion(), "7", "<")) {
            $this->markTestSkipped("TypeError is available from PHP 7");
        }
        $this->expectException("TypeError");
        \Peast\Peast::latest("a + b")
            ->parse()
            ->traverse(function($node) {
                if ($node->getType() === "Identifier" && $node->getName() === "a") {
                    return Traverser::REMOVE_NODE;
                }
            });
    }

    public function testReplaceStartingNode()
    {
        $tree = \Peast\Peast::latest("a")->parse();
        $replacement = \Peast\Peast::latest("b")->parse();
        $names = array();
        $traverser = new Traverser;
        $ret = $traverser->addFunction(function($node) use ($tree, $replacement, &$names) {
            if ($node === $tree) {
                return $replacement;
            } elseif ($node->getType() === "Identifier") {
                $names[] = $node->getName();
            }
        })->traverse($tree);
        $this->assertSame($replacement, $ret);
        // The children of the replacement node are traversed
        $this->assertEquals(array("b"), $names);

        $traverser = new Traverser;
        $ret = $traverser->addFunction(function($node) use ($tree, $replacement) {
            if ($node === $tree) {
                return array($replacement, Traverser::DONT_TRAVERSE_CHILD_NODES);
            }
        })->traverse($tree);
        $this->assertSame($replacement, $ret);
    }

    public function testRemoveStartingNode()
    {
        $tree = \Peast\Peast::latest("a")->parse();
        $traverser = new Traverser;
        $ret = $traverser->addFunction(function($node) {
            return Traverser::REMOVE_NODE;
        })->traverse($tree);
        $this->assertNull($ret);
    }

    public function testStartingNodeReturned()
    {
        $tree = \Peast\Peast::latest("a")->parse();
        $traverser = new Traverser;
        $this->assertSame($tree, $traverser->addFunction(function() {})->traverse($tree));

        // With skipStartingNode the functions are not called on the starting
        // node, so it is always returned
        $traverser = new Traverser(array("skipStartingNode" => true));
        $ret = $traverser->addFunction(function() {
            return Traverser::REMOVE_NODE;
        })->traverse($tree);
        $this->assertSame($tree, $ret);
        $this->assertEquals(array(), $tree->getBody());

        // The shortcut method always returns the node on which it is called
        $tree = \Peast\Peast::latest("a")->parse();
        $ret = $tree->traverse(function() {
            return Traverser::REMOVE_NODE;
        });
        $this->assertSame($tree, $ret);
    }

    public function testTraverseJSXNamespacedName()
    {
        $source = '<ns:el a:b="1"></ns:el>;';
        $tree = \Peast\Peast::latest($source, array("jsx" => true))->parse();
        $names = array();
        $tree->traverse(function($node) use (&$names) {
            if ($node->getType() === "JSXIdentifier") {
                $names[] = $node->getName();
                // Namespace and name identifiers can be replaced
                if ($node->getName() === "b") {
                    $replacement = new Node\JSX\JSXIdentifier();
                    $replacement->setName("c");
                    return $replacement;
                }
            }
        });
        $this->assertEquals(array("ns", "el", "a", "b", "ns", "el"), $names);
        $renderer = new \Peast\Renderer();
        $renderer->setFormatter(new \Peast\Formatter\Compact());
        $this->assertEquals('<ns:el a:c="1"></ns:el>;', $renderer->render($tree));
    }
}
