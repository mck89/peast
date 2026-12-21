<?php
namespace Peast\test\Syntax\ES2015;

use Peast\Syntax\Utils;

class ES2015Test extends \Peast\test\TestParser
{
    protected $parser = "ES2015";

    protected function getTestVersions()
    {
        return array("ES2015");
    }

    public function testParseEmptySource()
    {
        $tree = \Peast\Peast::{$this->parser}("")->parse();
        $this->assertTrue($tree->getType() === "Program");
        $this->assertSame(0, count($tree->getBody()));
    }

    public function testTokenizeEmptySource()
    {
        $tree = \Peast\Peast::{$this->parser}("")->tokenize();
        $this->assertSame(0, count($tree));
    }

    public function keywordIdentifierProvider()
    {
        return array(
            array("try{}catch(yield){}", true, false),
            array("yield:while(true){continue yield}", true, false),
            array("yield:while(true){break yield}", true, false),
            array("function yield(){}", true, false),
            array("class yield{}", false, false),
            array("var yield", true, false),
            array("let yield", true, false),
            array("export {interface as yield} from 'source'", true, true),
            array("export {interface as yield}", false, false),
            array("import yield from 'source'", false, false),
            array("[a, ...yield] = b", true, false),
            array("var a = {yield:1, if:2, true:3}", true, true),
            array("a.yield.true.if", true, true),
            array("yield.abc", true, false),
            array("var true", false, false),
            array("for (let in {}) { }", true, false),
            array("for (let of {}) { }", false, false),
            array("let = 2", true, false),
            array("const = 2", false, false),
            array("import {if as a} from 'source'", true, true),
            array("import {if} from 'source'", false, false),
            array("import * as yield from 'source'", false, false),
            array("export {a as if};", true, true),
            array("function *test(){var yield;}", false, false),
            array("var eval", true, false),
            array("let arguments", true, false),
            array("function eval(){}", true, false),
            array("function f(arguments){}", true, false),
            array("try{}catch(eval){}", true, false),
            array("var {eval} = a", true, false),
            array("var [...arguments] = a", true, false),
            array("var {eval: a} = b", true, true),
            array("eval: 1", true, true),
            array("f(eval, arguments)", true, true),
            array("class eval{}", false, false),
            array("import eval from 'source'", false, false),
            array("import {eval} from 'source'", false, false),
            array("import * as arguments from 'source'", false, false),
            array("import {eval as a} from 'source'", true, true),
            array("var await = 1", true, true),
            array("function await(){}", true, true),
            array("await: while(true){break await}", true, true),
            array("try{}catch(await){}", true, true),
            array("import await from 'source'", false, false),
            array("import {await} from 'source'", false, false),
            array("import * as await from 'source'", false, false),
            array("import {await as a} from 'source'", true, true),
            array("export {a as await}", true, true),
            array("export var a = b.await || {await: 1}", true, true),
            array("export {await}", false, false),
            array("export {await} from 'source'", true, true),
            array("export {yield as y}", false, false),
            array("export {enum, static} from 'source'", true, true),
            array("export {eval, arguments, async, of, let as l}", false, false),
            array("export {eval, arguments, async, of}", true, true)
        );
    }

    /**
     * @dataProvider keywordIdentifierProvider
     */
    public function testKeywordIdentifier($code, $valid, $validStrictMode)
    {
        $options = array(
            "sourceType" => preg_match("#import|export#", $code) ?
                            \Peast\Peast::SOURCE_TYPE_MODULE :
                            \Peast\Peast::SOURCE_TYPE_SCRIPT
        );
        foreach (array($valid, $validStrictMode) as $strict => $isValid) {
            $exCode = ($strict ? '"use strict";' : '') . $code;
            $validResult = true;
            try {
                \Peast\Peast::{$this->parser}($exCode, $options)->parse();
            } catch (\Exception $ex) {
                $validResult = false;
            }
            $this->assertSame($isValid, $validResult);
        }
    }

    public function stringCharsProvider()
    {
        return array(
            array("\\x", false),
            array("\\x1", false),
            array("\\x1G", false),
            array("\\u", false),
            array("\\u1", false),
            array("\\u11", false),
            array("\\u111", false),
            array("\\uG", false),
            array("\\u1G", false),
            array("\\u11G", false),
            array("\\u111G", false),
            array("\\u{}", false),
            array("\\u{", false),
            array("\\u{12", false),
            array("\\u{G}", false),
            array("\\u{1G}", false),
            array("\\u{1G1}", false),
            array("\\u{G1}", false),
            array("\\u{{", false),
            array("\n", false),
            array("\r", false),
            array(\Peast\Syntax\Utils::unicodeToUtf8(0x2028), false),
            array(\Peast\Syntax\Utils::unicodeToUtf8(0x2029), false),
            array("\\\n", true),
            array("\\\r", true),
            array("\\\r\n", true),
            array("\\" . \Peast\Syntax\Utils::unicodeToUtf8(0x2028), true),
            array("\\" . \Peast\Syntax\Utils::unicodeToUtf8(0x2029), true)
        );
    }

    /**
     * @dataProvider stringCharsProvider
     */
    public function testStringsParsing($chars, $valid)
    {
        $code = "'$chars'";
        $validResult = true;
        try {
            \Peast\Peast::{$this->parser}($code)->parse();
        } catch (\Exception $ex) {
            $validResult = false;
        }
        $this->assertSame($valid, $validResult);
    }

    public function surrogatePairsProvider()
    {
        $tests = array();
        foreach (array('"', "'", "`") as $char) {
            for ($i = 0; $i <= 1; $i++) {
                for ($c = 0; $c <= 1; $c++) {
                    $tests[] = array($char, $i, $c);
                }
            }
        }
        return $tests;
    }

    /**
     * @dataProvider surrogatePairsProvider
     */
    public function testSurrogatePairs($char, $firstBraces, $secondBraces)
    {
        $test = $char;
        foreach (array("D83D" => $firstBraces, "DE00" => $secondBraces) as $point => $braces) {
            $test .= '\u' . ($braces ? "{" : "") . $point . ($braces ? "}" : "");
        }
        $test .= $char;
        $check = Utils::unicodeToUtf8(hexdec("1F600"));

        $body = \Peast\Peast::{$this->parser}($test)->parse()->getBody();
        if ($char === "`") {
            $testVal = $body[0]->getExpression()->getQuasis()[0]->getValue();
        } else {
            $testVal = $body[0]->getExpression()->getValue();
        }

        $this->assertSame($testVal, $check);
    }

    public function numbersProvider()
    {
        return array(
            array("42", true),
            array("3.14", true),
            array(".5", true),
            array("5.", true),
            array("07", true),
            array("1e6", true),
            array("2e-7", true),
            array("3.1e4", true),
            array("2.5e-3", true),
            array("0xFF", true),
            array("0xdd", true),
            array("0xdE", true),
            array("0xZ", false),
            array("0o755", true),
            array("0o8", false),
            array("0b1010", true),
            array("0b3", false),
            array("3in[];", false),
            array("1.toString();", false),
            array("0b12;", false),
            array("1a;", false),
            array("1..toString();", true),
            array("1.5.toFixed();", true),
            array("a = 3 in b;", true),
            array("x = /3in/;", true),
            array("y = a /3/ b;", true),
        );
    }

    /**
     * @dataProvider numbersProvider
     */
    public function testNumbersParsing($code, $valid)
    {
        $validResult = true;
        try {
            \Peast\Peast::{$this->parser}($code)->parse();
        } catch (\Exception $ex) {
            $validResult = false;
        }
        $this->assertSame($valid, $validResult);
    }

    public function assignmentUpdateProvider()
    {
        return array(
            array('1 = 2;', false),
            array('this = 1;', false),
            array('({a}) = 1;', false),
            array('([a]) = 1;', false),
            array('a + b = c;', false),
            array('1++;', false),
            array('++f();', false),
            array('f()++;', false),
            array('[1] = c;', false),
            array('[a += 1] = b;', false),
            array('[...a, b] = c;', false),
            array('[...a,] = b;', false),
            array('[...a = 1] = b;', false),
            array('"use strict"; eval = 1;', false),
            array('"use strict"; arguments++;', false),
            array('({a}) += 1;', false),
            array('[a] += 1;', false),
            array('(a) = 1;', true),
            array('(a.b) = 1;', true),
            array('((a)) = 1;', true),
            array('a.b.c = 1;', true),
            array('a[b] = 1;', true),
            array('[a, , b] = c;', true),
            array('[a.b = 1] = c;', true),
            array('[(a)] = b;', true),
            array('[...[a, b]] = c;', true),
            array('[{a} = {}] = b;', true),
            array('({a: [b]} = c);', true),
            array('({a = 1} = b);', true),
            array('for (x.y of z);', true),
            array('for ([a, b] of x);', true),
            array('for ({a} in x);', true),
            array('sloppy: eval = 1; arguments++;', true),
            array('a++; --a; (a)++; ++(a.b);', true),
        );
    }

    /**
     * @dataProvider assignmentUpdateProvider
     */
    public function testAssignmentUpdateParsing($code, $valid)
    {
        $validResult = true;
        try {
            \Peast\Peast::{$this->parser}($code)->parse();
        } catch (\Exception $ex) {
            $validResult = false;
        }
        $this->assertSame($valid, $validResult);
    }

    public function newTargetAndSuperProvider()
    {
        return array(
            array("super.x;", false),
            array("super();", false),
            array("new.target;", false),
            array("function f() { super.x; }", false),
            array("function f() { super(); }", false),
            array("class A { constructor() { super(); } }", false),
            array("class A extends B { m() { super(); } }", false),
            array("class A extends B { static constructor() { super(); } }", false),
            array("class A extends B { constructor() { function f() { super(); } } }", false),
            array("class A extends B { constructor() { class C { m() { super(); } } } }", false),
            array("({ constructor() { super(); } });", false),
            array("() => super.x;", false),
            array("() => new.target;", false),
            array("function f() { new.target; }", true),
            array("(function () { new.target; });", true),
            array("function f(a = new.target) {}", true),
            array("function f() { return () => new.target; }", true),
            array("class A { m() { return super.x; } }", true),
            array("class A { static m() { return super.x; } }", true),
            array("class A { get a() { return super.x; } set a(v) { super.x = v; } }", true),
            array("class A { set a(v = super.x) {} }", true),
            array("class A extends B { constructor() { super(); super.x; } }", true),
            array("class A extends B { constructor(a = super.x) { super(); } }", true),
            array("class A extends B { constructor() { (() => { super(); })(); } }", true),
            array("class A extends B { constructor() { () => super(); } }", true),
            array("({ m() { return super.x; }, get a() { return super.y; }, *g() { super.z; } });", true),
        );
    }

    /**
     * @dataProvider newTargetAndSuperProvider
     */
    public function testNewTargetAndSuperProvider($code, $valid)
    {
        $validResult = true;
        try {
            \Peast\Peast::{$this->parser}($code)->parse();
        } catch (\Exception $ex) {
            $validResult = false;
        }
        $this->assertSame($valid, $validResult);
    }

    public function arrowFunctionParametersProvider()
    {
        return array(
            array("(a, b) => a;", true),
            array("() => {};", true),
            array("(...a) => a;", true),
            array("(a, ...[b, c]) => 1;", true),
            array("({a = 1}, [b] = []) => 1;", true),
            array("([a] = [1], {b: {c}} = {}) => 1;", true),
            array("(a = (b), c = (d, e)) => 1;", true),
            array("(a = (b) => 1) => 2;", true),
            array("a ? (b) => c : (d) => e;", true),
            array("x = () => {}\n(1);", true),
            array("x = () => {}\n+1;", true),
            array("((a)) = 1; (a) => 1;", true),
            array("(eval) => 1;", true),
            array("\"use strict\"; ([a = eval]) => 1;", true),
            array("function* g(){ (a = function*(){ yield 1; }) => 1; }", true),
            array("((a)) => 1;", false),
            array("([(a)]) => 1;", false),
            array("([(a)] = []) => 1;", false),
            array("({a: (b)}) => 1;", false),
            array("(a.b) => 1;", false),
            array("([a.b] = []) => 1;", false),
            array("(a()) => 1;", false),
            array("(a += 1) => 1;", false),
            array("(1) => 1;", false),
            array("(...a,) => 1;", false),
            array("(...a = 1) => 1;", false),
            array("(a, ...b, c) => 1;", false),
            array("({...a,}) => 1;", false),
            array("([...a,]) => 1;", false),
            array("(...a);", false),
            array("();", false),
            array("(a, ...b);", false),
            array("\"use strict\"; (eval) => 1;", false),
            array("\"use strict\"; ({a: [arguments]}) => 1;", false),
            array("function* g(){ (a = yield) => 1; }", false),
            array("function* g(){ (a = [yield]) => 1; }", false),
            array("!(a) => 1;", false),
            array("a + (b) => 1;", false),
            array("new (a) => 1;", false),
            array("() => {} + 1;", false),
            array("() => {}();", false),
            array("x = () => {}\n? 1 : 2;", false),
            array("(a)\n=> 1;", false),
            array("x\n=> 1;", false),
        );
    }

    /**
     * @dataProvider arrowFunctionParametersProvider
     */
    public function testArrowFunctionParameters($code, $valid)
    {
        $validResult = true;
        try {
            \Peast\Peast::{$this->parser}($code)->parse();
        } catch (\Exception $ex) {
            $validResult = false;
        }
        $this->assertSame($valid, $validResult);
    }

    public function nestedArrowFunctionCandidatesProvider()
    {
        //Each level was parsed twice, as arrow function parameters and as an
        //expression, so 18 levels took several seconds. Every level must
        //produce exactly one node of each type of its construct
        $n = 18;
        return array(
            array(
                str_repeat("(a=", $n) . "b" . str_repeat(")", $n),
                array(
                    "AssignmentExpression" => $n,
                    "ExpressionStatement" => 1,
                    "Identifier" => $n + 1,
                    "ParenthesizedExpression" => $n,
                    "Program" => 1
                )
            ),
            array(
                str_repeat("([a=", $n) . "b" . str_repeat("])", $n),
                array(
                    "ArrayExpression" => $n,
                    "AssignmentExpression" => $n,
                    "ExpressionStatement" => 1,
                    "Identifier" => $n + 1,
                    "ParenthesizedExpression" => $n,
                    "Program" => 1
                )
            ),
            array(
                str_repeat("(a=", $n) . "b" . str_repeat(")=>1", $n),
                array(
                    "ArrowFunctionExpression" => $n,
                    "AssignmentPattern" => $n,
                    "ExpressionStatement" => 1,
                    "Identifier" => $n + 1,
                    "Literal" => $n,
                    "Program" => 1
                )
            ),
            array(
                str_repeat("({a=", $n) . "b" . str_repeat("})=>1", $n),
                array(
                    "ArrowFunctionExpression" => $n,
                    "AssignmentPattern" => $n,
                    "ExpressionStatement" => 1,
                    //Shorthand properties have both the key and the pattern
                    "Identifier" => $n * 2 + 1,
                    "Literal" => $n,
                    "ObjectPattern" => $n,
                    "Program" => 1,
                    "Property" => $n
                )
            ),
        );
    }

    /**
     * @dataProvider nestedArrowFunctionCandidatesProvider
     */
    public function testNestedArrowFunctionCandidates($code, $expected)
    {
        $counts = array();
        \Peast\Peast::{$this->parser}($code)->parse()->traverse(
            function ($node) use (&$counts) {
                $type = $node->getType();
                $counts[$type] = isset($counts[$type]) ? $counts[$type] + 1 : 1;
            }
        );
        ksort($counts);
        $this->assertSame($expected, $counts);
    }

    public function nestedComputedNamesProvider()
    {
        //Computed names that contain objects or classes with the same
        //computed names: the name used to be parsed again at each level, so
        //the time doubled with every nesting level
        $n = 40;
        return array(
            array(
                "x=" . str_repeat("({[", $n) . "1" . str_repeat("](){}})", $n),
                "Property"
            ),
            array(
                "x=" . str_repeat("class{static [", $n) . "1" . str_repeat("](){}}", $n),
                "MethodDefinition"
            ),
        );
    }

    /**
     * @dataProvider nestedComputedNamesProvider
     */
    public function testNestedComputedNames($code, $type)
    {
        $ast = \Peast\Peast::{$this->parser}($code)->parse();
        $this->assertSame(40, $ast->query($type . "[computed=true]")->count());
    }

    public function longArraysWithHolesProvider()
    {
        //Long lists of elements alternated with holes, in array literals,
        //assignment patterns, binding patterns and arrow parameters
        $n = 500;
        $list = str_repeat("a,,", $n);
        return array(
            array("x = [" . $list . "]", "ArrayExpression"),
            array("[" . $list . "] = x", "ArrayPattern"),
            array("let [" . $list . "] = x", "ArrayPattern"),
            array("([" . $list . "]) => 1", "ArrayPattern"),
        );
    }

    /**
     * @dataProvider longArraysWithHolesProvider
     */
    public function testLongArraysWithHoles($code, $type)
    {
        $n = 500;
        $arrays = array();
        \Peast\Peast::{$this->parser}($code)->parse()->traverse(
            function ($node) use (&$arrays, $type) {
                if ($node->getType() === $type) {
                    $arrays[] = $node;
                }
            }
        );
        $this->assertCount(1, $arrays);
        $elements = $arrays[0]->getElements();
        //"a,," produces an element followed by a hole
        $this->assertCount($n * 2, $elements);
        foreach ($elements as $i => $element) {
            if ($i % 2) {
                $this->assertNull($element);
            } else {
                $this->assertSame("a", $element->getName());
            }
        }
    }

    public function longLexicalPatternsProvider()
    {
        //"let" can't be bound by a lexical declaration, even if it's the last
        //of many names in a pattern
        $n = 500;
        $list = str_repeat("a,", $n);
        return array(
            array("let [" . $list . "] = x", true),
            array("let [" . $list . "let] = x", false),
            array("let {" . $list . "} = x", true),
            array("let {" . $list . "b: [c, {let}]} = x", false),
        );
    }

    /**
     * @dataProvider longLexicalPatternsProvider
     */
    public function testLongLexicalPatterns($code, $valid)
    {
        $validResult = true;
        try {
            \Peast\Peast::{$this->parser}($code)->parse();
        } catch (\Peast\Syntax\Exception $e) {
            $validResult = false;
        }
        $this->assertSame($valid, $validResult);
    }

    public function testLongBinaryChain()
    {
        //"a0 - a1 * b1 - a2 * b2 - ...": subtractions are left-associative
        //and every multiplication is the right operand of a subtraction
        $n = 1000;
        $code = "a0";
        for ($i = 1; $i <= $n; $i++) {
            $code .= " - a$i * b$i";
        }
        $node = \Peast\Peast::{$this->parser}($code)->parse()
                ->getBody()[0]->getExpression();
        for ($i = $n; $i >= 1; $i--) {
            $this->assertSame("BinaryExpression", $node->getType());
            $this->assertSame("-", $node->getOperator());
            $right = $node->getRight();
            $this->assertSame("*", $right->getOperator());
            $this->assertSame("a$i", $right->getLeft()->getName());
            $this->assertSame("b$i", $right->getRight()->getName());
            $this->assertSame(0, $node->location->start->getIndex());
            $this->assertSame(
                $right->location->end->getIndex(),
                $node->location->end->getIndex()
            );
            $node = $node->getLeft();
        }
        $this->assertSame("a0", $node->getName());
    }

    public function nestedForHeadsProvider()
    {
        //Heads of for statements that contain functions with the same for
        //statements: the head used to be parsed again at each level, so the
        //time doubled with every nesting level
        $n = 40;
        return array(
            array(
                str_repeat("for(f(function(){", $n) . str_repeat("}).x of y);", $n),
                "ForOfStatement"
            ),
            array(
                str_repeat("for(f(function(){", $n) . str_repeat("}).x in y);", $n),
                "ForInStatement"
            ),
            array(
                str_repeat("for(var {a=function(){", $n) . str_repeat("}} of y);", $n),
                "ForOfStatement"
            ),
            array(
                str_repeat("for(let {a=function(){", $n) . str_repeat("}}=1;;);", $n),
                "ForStatement"
            ),
        );
    }

    /**
     * @dataProvider nestedForHeadsProvider
     */
    public function testNestedForHeads($code, $type)
    {
        $ast = \Peast\Peast::{$this->parser}($code)->parse();
        $this->assertSame(40, $ast->query($type)->count());
        $this->assertSame(40, $ast->query("FunctionExpression")->count());
    }
}
