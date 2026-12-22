<?php
namespace Peast\test;

class RendererTest extends TestBase
{
    protected function getTestVersions()
    {
        return array(
            "ES2015", "ES2016", "ES2017", "ES2018", "ES2019",
            "ES2020", "ES2021", "ES2022", "ES2023", "ES2024",
            "ES2025", "ES2026", "ES2027"
        );
    }

    public function jsParserTestFilesProvider()
    {
        return parent::getJsTestFiles(self::JS_RENDERER);
    }

    /**
     * @dataProvider jsParserTestFilesProvider
     */
    public function testRenderer($sourceFile, $compareFile)
    {
        $module = strpos($sourceFile, "modules") !== false;
        $jsx = strpos($sourceFile, "JSX") !== false;
        $options = array(
            "sourceType" => $module ?
                            \Peast\Peast::SOURCE_TYPE_MODULE :
                            \Peast\Peast::SOURCE_TYPE_SCRIPT,
            "jsx" => $jsx
        );
        $source = file_get_contents($sourceFile);
        $tree = \Peast\Peast::latest($source, $options)->parse();
        $renderer = new \Peast\Renderer;
        $pp = $renderer->setFormatter(new \Peast\Formatter\PrettyPrint)->render($tree);
        $cm = $renderer->setFormatter(new \Peast\Formatter\Compact)->render($tree);
        $ex = $renderer->setFormatter(new \Peast\Formatter\Expanded)->render($tree);

        list($ppTest, $cmTest, $exTest) = preg_split(
            "#\s+/\*{50}/\s+#",
            file_get_contents($compareFile)
        );

        $this->assertEquals($ppTest, $pp);
        $this->assertEquals($cmTest, $cm);
        $this->assertEquals($exTest, $ex);
    }

    public function testExceptionOnMissingFormatter()
    {
        $this->expectException('Exception');

        $tree = \Peast\Peast::latest("")->parse();
        $renderer = new \Peast\Renderer;
        $this->assertEquals(null, $renderer->getFormatter());
        $renderer->render($tree);
    }

    public function testSemicolonAfterLabelledStatement()
    {
        $source = "label:var test;";
        $tree = \Peast\Peast::latest($source)->parse();
        $res = $tree->render(new \Peast\Formatter\Compact);
        $this->assertEquals($source, $res);
    }

    public function exportDeclarationSemicolonProvider()
    {
        return array(
            array("export function f(){}export{f};"),
            array("export async function f(){}export class A{}"),
            array("export function*f(){}export var a=1;"),
            array("export let a=1,b;export const c=2;"),
            array("export default function(){}export class A{}")
        );
    }

    /**
     * @dataProvider exportDeclarationSemicolonProvider
     */
    public function testExportDeclarationSemicolon($source)
    {
        $options = array("sourceType" => \Peast\Peast::SOURCE_TYPE_MODULE);
        $tree = \Peast\Peast::latest($source, $options)->parse();
        $res = $tree->render(new \Peast\Formatter\Compact);
        $this->assertEquals($source, $res);
        // Rendering the output again must not add other semicolons
        $tree = \Peast\Peast::latest($res, $options)->parse();
        $this->assertEquals($source, $tree->render(new \Peast\Formatter\Compact));
    }

    public function dontTrustComputedOnMemberExpressionsProvider()
    {
        return array(
            array("a[b]", "a.b"),
            array("a[1]", "a[1]"),
            array("a['b']", "a['b']"),
            array("a[b+c]", "a[b+c]")
        );
    }

    /**
     * @dataProvider dontTrustComputedOnMemberExpressionsProvider
     */
    public function testDontTrustComputedOnMemberExpressions($source, $result)
    {
        $tree = \Peast\Peast::latest($source)->parse();
        $tree->getBody()[0]->getExpression()->setComputed(false);
        $res = $tree->render(new \Peast\Formatter\Compact);
        $this->assertEquals($result . ";", $res);
    }

    public function shorthandPropertyChangedProvider()
    {
        return array(
            array("x={a,b}", "setValue", "x={a:c,b};"),
            array("x={a,b}", "setKey", "x={c:a,b};"),
            array("({a=1}=b)", "setValue", "({a:c}=b);"),
            array("({a=1}=b)", "setKey", "({c:a=1}=b);")
        );
    }

    /**
     * @dataProvider shorthandPropertyChangedProvider
     */
    public function testShorthandPropertyChanged($source, $method, $result)
    {
        $tree = \Peast\Peast::latest($source)->parse();
        $query = $tree->query("Property");
        $identifier = new \Peast\Syntax\Node\Identifier;
        $identifier->setName("c");
        $query->get(0)->$method($identifier);
        $res = $tree->render(new \Peast\Formatter\Compact);
        $this->assertEquals($result, $res);
    }

    public function testDeeplyNestedPatternsWithDefaults()
    {
        $levels = 40;
        $source = "(" . str_repeat("{a:", $levels) . "a=1" .
                  str_repeat("}=1", $levels - 1) . "}=x);";
        $tree = \Peast\Peast::latest($source)->parse();
        $res = $tree->render(new \Peast\Formatter\Compact);
        $expected = "(" . str_repeat("{a:", $levels - 1) . "{a=1}" .
                    str_repeat("=1}", $levels - 1) . "=x);";
        $this->assertEquals($expected, $res);
    }

    public function statementBracketsProvider()
    {
        return array(
            array("if (a) { class A {} }", "if(a){class A{}}"),
            array("if (a) { function f(){} }", "if(a){function f(){}}"),
            array("if (a) { l: function f(){} }", "if(a){l:function f(){}}"),
            array("while (a) { let x = 1 }", "while(a){let x=1;}"),
            array("if (a) { for (let i;;) x }", "if(a)for(let i;;)x;"),
            array("if (a) { l: if (b) c } else d", "if(a){l:if(b)c;}else d;"),
            array("if (a) { l: m: if (b) c } else d", "if(a){l:m:if(b)c;}else d;"),
            array("if (a) { while (x) if (b) c } else d", "if(a){while(x)if(b)c;}else d;"),
            array("if (a) { do if (b) c; while (x) } else d", "if(a)do if(b)c;while(x);else d;"),
            array("if (a) { l: if (b) c }", "if(a)l:if(b)c;"),
            array("switch (a) { case 1: let x = 1; case 2: x }", "switch(a){case 1:let x=1;case 2:x;}"),
            array("switch (a) { case 1: class A {} }", "switch(a){case 1:class A{}}"),
            array("switch (a) { case 1: { let x = 1 } case 2: { x } }", "switch(a){case 1:{let x=1;}case 2:x;}"),
            array("{ let x = 1 }", "{let x=1;}"),
            array("{ using x = y }", "{using x=y;}"),
            array("{ 'use strict'; a }", "{'use strict';a;}"),
            array("{}", "{}")
        );
    }

    /**
     * @dataProvider statementBracketsProvider
     */
    public function testStatementBrackets($source, $result)
    {
        $tree = \Peast\Peast::latest($source)->parse();
        $res = $tree->render(new \Peast\Formatter\Compact);
        $this->assertEquals($result, $res);
        $reparsed = \Peast\Peast::latest($res)->parse();
        $this->assertEquals($res, $reparsed->render(new \Peast\Formatter\Compact));
    }

    public function testFlattenElseIf()
    {
        $source = "if (a) b; else if (c) d; else e;";
        $tree = \Peast\Peast::latest($source)->parse();

        $formatter = new \Peast\Formatter\PrettyPrint;
        $this->assertTrue($formatter->getFlattenElseIf());
        $expected = "if (a) {\n\tb;\n} else if (c) {\n\td;\n} else {\n\te;\n}";
        $this->assertEquals($expected, $tree->render($formatter));

        $this->assertSame($formatter, $formatter->setFlattenElseIf(false));
        $this->assertFalse($formatter->getFlattenElseIf());
        $expected = "if (a) {\n\tb;\n} else {\n\tif (c) {\n\t\td;\n\t} else {\n\t\te;\n\t}\n}";
        $this->assertEquals($expected, $tree->render($formatter));
    }

    public function flattenElseIfWithoutBracketsProvider()
    {
        return array(
            array("if (a) b; else if (c) d; else e;", "if(a)b;else if(c)d;else e;"),
            array("if (a) b; else if (c) d; else if (e) f;", "if(a)b;else if(c)d;else{if(e)f;}"),
            array("if (a) { if (b) c; else if (d) e; } else f;", "if(a)if(b)c;else{if(d)e;}else f;"),
            array("if (a) { if (b) c; else if (d) e; else g; } else f;", "if(a)if(b)c;else if(d)e;else g;else f;"),
            array("if (a) { if (b) c; else if (d) { if (e) f; } } else g;", "if(a)if(b)c;else{if(d)if(e)f;}else g;")
        );
    }

    /**
     * @dataProvider flattenElseIfWithoutBracketsProvider
     */
    public function testFlattenElseIfWithoutBrackets($source, $result)
    {
        $tree = \Peast\Peast::latest($source)->parse();
        $res = $tree->render(new \Peast\Formatter\Compact);
        $this->assertEquals($result, $res);
        $reparsed = \Peast\Peast::latest($res)->parse();
        $this->assertEquals($res, $reparsed->render(new \Peast\Formatter\Compact));
    }

    public function testFlattenElseIfComments()
    {
        $source = "if (a) b;\nelse /* c */ if (d) e; /* f */\nelse g;";
        $tree = \Peast\Peast::latest($source, array("comments" => true))->parse();
        $res = $tree->render(new \Peast\Formatter\PrettyPrint(true));
        $expected = "if (a) {\n\tb;\n} else /* c */if (d) {\n\te;/* f */\n} else {\n\tg;\n}";
        $this->assertEquals($expected, $res);
    }

    public function adjacentOperatorsProvider()
    {
        return array(
            array("- -a", "- -a;", "- -a;"),
            array("+ +a", "+ +a;", "+ +a;"),
            array("- --a", "- --a;", "- --a;"),
            array("+ ++a", "+ ++a;", "+ ++a;"),
            array("-(-a)", "-(-a);", "-(-a);"),
            array("-a - -b", "-a- -b;", "-a - -b;"),
            array("!--a", "!--a;", "!--a;"),
            array("x = y <\n!--z", "x=y< !--z;", "x = y < !--z;"),
            array("x = y << !--z", "x=y<<!--z;", "x = y << !--z;")
        );
    }

    /**
     * @dataProvider adjacentOperatorsProvider
     */
    public function testAdjacentOperators($source, $compact, $pretty)
    {
        $tree = \Peast\Peast::latest($source)->parse();
        $this->assertEquals($compact, $tree->render(new \Peast\Formatter\Compact));
        $this->assertEquals($pretty, $tree->render(new \Peast\Formatter\PrettyPrint));
        $reparsed = \Peast\Peast::latest($compact)->parse();
        $this->assertEquals($pretty, $reparsed->render(new \Peast\Formatter\PrettyPrint));
    }

    public function memberOfIntegerProvider()
    {
        return array(
            array("1 .a", "1 .a;"),
            array("1_0 .a.b", "1_0 .a.b;"),
            array("08 .a", "08 .a;"),
            array("07 .a", "07.a;"),
            array("1..a", "1..a;"),
            array("1e3.a", "1e3.a;"),
            array("0x1.a", "0x1.a;"),
            array("1 ?.a", "1?.a;"),
            array("1 ['a']", "1['a'];")
        );
    }

    /**
     * @dataProvider memberOfIntegerProvider
     */
    public function testMemberOfInteger($source, $result)
    {
        $tree = \Peast\Peast::latest($source)->parse();
        $res = $tree->render(new \Peast\Formatter\Compact);
        $this->assertEquals($result, $res);
        $reparsed = \Peast\Peast::latest($res)->parse();
        $this->assertEquals($res, $reparsed->render(new \Peast\Formatter\Compact));
    }

    public function arrayTrailingHolesProvider()
    {
        return array(
            array("x = [,]", "x=[,];", 1),
            array("x = [a,,]", "x=[a,,];", 2),
            array("x = [a,]", "x=[a];", 1),
            array("x = []", "x=[];", 0),
            array("[a,,] = y", "[a,,]=y;", 2),
            array("[,] = y", "[,]=y;", 1)
        );
    }

    /**
     * @dataProvider arrayTrailingHolesProvider
     */
    public function testArrayTrailingHoles($source, $result, $length)
    {
        $tree = \Peast\Peast::latest($source)->parse();
        $res = $tree->render(new \Peast\Formatter\Compact);
        $this->assertEquals($result, $res);
        $expr = \Peast\Peast::latest($res)->parse()->getBody();
        $expr = $expr[0]->getExpression();
        $array = $expr->getLeft() instanceof \Peast\Syntax\Node\ArrayPattern ?
                 $expr->getLeft() :
                 $expr->getRight();
        $this->assertCount($length, $array->getElements());
    }

    public function restoredParenthesesProvider()
    {
        return array(
            array("for((async) of y);", "for((async) of y);"),
            array("for(((async)) of y);", "for((async) of y);"),
            array("async function f(){for await((async) of y);}", "async function f(){for await(async of y);}"),
            array("for((async) in y);", "for(async in y);"),
            array("for(async.x of y);", "for(async.x of y);"),
            array("for((let) of y);", "for((let) of y);"),
            array("for((let.a) of y);", "for((let.a) of y);"),
            array("for((let[a]) of y);", "for((let[a]) of y);"),
            array("for((letter) of y);", "for(letter of y);"),
            array("for((let$) of y);", "for(let$ of y);"),
            array("for((let) in y);", "for(let in y);"),
            array("for((let.a) in y);", "for(let.a in y);"),
            array("for((let[a]) in y);", "for((let[a]) in y);"),
            array("(let[a])=1", "(let[a])=1;"),
            array("(let[a])+=1", "(let[a])+=1;"),
            array("(let[a])&&=1, b", "(let[a])&&=1,b;"),
            array("label:(let[a])=1", "label:(let[a])=1;"),
            array("for((let[a])=1;;);", "for((let[a])=1;;);"),
            array("(let)=1", "let=1;"),
            array("(let.a)=1", "let.a=1;"),
            array("(letter[a])=1", "letter[a]=1;")
        );
    }

    /**
     * @dataProvider restoredParenthesesProvider
     */
    public function testRestoredParentheses($source, $result)
    {
        $tree = \Peast\Peast::latest($source)->parse();
        $res = $tree->render(new \Peast\Formatter\Compact);
        $this->assertEquals($result, $res);
        $reparsed = \Peast\Peast::latest($res)->parse();
        $this->assertEquals($res, $reparsed->render(new \Peast\Formatter\Compact));
    }

    public function testArrayTrailingHoleBuiltManually()
    {
        $array = new \Peast\Syntax\Node\ArrayExpression;
        $id = new \Peast\Syntax\Node\Identifier;
        $id->setName("a");
        $array->setElements(array($id, null));
        $renderer = new \Peast\Renderer;
        $renderer->setFormatter(new \Peast\Formatter\Compact);
        $this->assertEquals("[a,,]", $renderer->render($array));
    }

    public function methodCommentsProvider()
    {
        return array(
            array("o={a/*(*/(){}}", "o = {a /*(*/() {}};"),
            array("o={get a/*(*/(){}}", "o = {get a /*(*/() {}};"),
            array("o={async *a/*(*/(){}}", "o = {async * a /*(*/() {}};"),
            array("class C{m/*(*/(){}}", "class C {m /*(*/() {}}"),
            array("class C{static set m/*(*/(v){}}", "class C {static set m /*(*/(v) {}}")
        );
    }

    /**
     * @dataProvider methodCommentsProvider
     */
    public function testMethodComments($source, $result)
    {
        $tree = \Peast\Peast::latest($source, array("comments" => true))->parse();
        $res = $tree->render(new \Peast\Formatter\PrettyPrint(true));
        $this->assertEquals($result, preg_replace("/\s*\n\s*/", "", $res));
        \Peast\Peast::latest($res)->parse();
    }

    public function commentsPositionProvider()
    {
        return array(
            //Comments that would separate return, throw and yield from their
            //argument are moved after the argument
            array(
                "function f(){return call(// c\n);}",
                "function f () {\n\treturn call() // c\n\t;\n}",
                "function f(){return call();}"
            ),
            array(
                "function f(){throw new Error(/* a\nb */);}",
                "function f () {\n\tthrow new Error() /* a\nb */\n\t;\n}",
                "function f(){throw new Error();}"
            ),
            array(
                "function* g(){yield call(// c\n);}",
                "function * g () {\n\tyield call() // c\n\t;\n}",
                "function*g(){yield call();}"
            ),
            array(
                "function* g(){yield* call(// c\n);}",
                "function * g () {\n\tyield * call() // c\n\t;\n}",
                "function*g(){yield * call();}"
            ),
            array(
                "function* g(){return yield call(// c\n);}",
                "function * g () {\n\treturn yield call() // c\n\t;\n}",
                "function*g(){return yield call();}"
            ),
            array(
                "function* g(){f(yield call(// c\n), b);}",
                "function * g () {\n\tf(yield call() // c\n\t, b);\n}",
                "function*g(){f(yield call(),b);}"
            ),
            array(
                "function f(){return call(\n/* a\n*/\n--> c\n);}",
                "function f () {\n\treturn call() /* a\n*/\n\t--> c\n\t;\n}",
                "function f(){return call();}"
            ),
            array(
                "function f(){return /* c */ call();}",
                "function f () {\n\treturn /* c */call();\n}",
                "function f(){return call();}"
            ),
            //Comments inside and after templates
            array(
                "x = `\${a/* c */}b`;",
                "x = `\${a/* c */}b`;",
                "x=`\${a}b`;"
            ),
            array(
                "x = `\${a// c\n}b`;",
                "x = `\${a\n// c\n}b`;",
                "x=`\${a}b`;"
            ),
            array(
                "x = `a\${b}c` // c\n;",
                "x = `a\${b}c`\n// c\n;",
                "x=`a\${b}c`;"
            ),
            //HTML close comments that are not at the beginning of a line
            array(
                "x =\n--> c\nb",
                "x = // c\nb;",
                "x=b;"
            ),
            array(
                "f(\n--> c\na)",
                "f(// c\na);",
                "f(a);"
            )
        );
    }

    /**
     * @dataProvider commentsPositionProvider
     */
    public function testCommentsPosition($source, $result, $compact)
    {
        $tree = \Peast\Peast::latest($source, array("comments" => true))->parse();
        $res = $tree->render(new \Peast\Formatter\PrettyPrint(true));
        $this->assertEquals($result, $res);
        $reparsed = \Peast\Peast::latest($res)->parse();
        $this->assertEquals($compact, $reparsed->render(new \Peast\Formatter\Compact));
    }

    public function commentsWithoutBracketsProvider()
    {
        return array(
            array("if (a) b; else c;", "if (a) b; else c;"),
            array("if (a) b; // c\nelse d;", "if (a) b;\n\t// c\nelse d;"),
            array("if (a) { b; // c\n} else d;", "if (a) b;\n\t// c\nelse d;"),
            array("if (a) b; // c\n// d\nelse e;", "if (a) b;\n\t// c\n\t// d\nelse e;"),
            array("if (a) b; <!-- c\nelse d;", "if (a) b;\n\t<!-- c\nelse d;"),
            array("if (a) b\n--> c\nelse d;", "if (a) b;\n\t--> c\nelse d;"),
            array("if (a) b; /* c */ else d;", "if (a) b;/* c */ else d;"),
            array(
                "if (a) b; // c\nelse if (d) e; // f\nelse g;",
                "if (a) b;\n\t// c\nelse if (d) e;\n\t// f\nelse g;"
            ),
            array(
                "if (a) while (b) c; // d\nelse e;",
                "if (a) while (b) c;\n\t\t// d\nelse e;"
            ),
            array("do x; // c\nwhile (y);", "do x;\n\t// c\nwhile (y);"),
            array("do x; /* c */ while (y);", "do x;/* c */ while (y);"),
            array(
                "{ if (a) do b; // c\nwhile (d); // e\nelse f; }",
                "{\n\tif (a) do b;\n\t\t\t// c\n\t\twhile (d);\n\t\t// e\n\telse f;\n}"
            ),
            array("while (a) b; // c\nd;", "while (a) b;\n// c\nd;")
        );
    }

    /**
     * @dataProvider commentsWithoutBracketsProvider
     */
    public function testCommentsWithoutBrackets($source, $result)
    {
        $options = array("comments" => true);
        $tree = \Peast\Peast::latest($source, $options)->parse();
        $res = $tree->render(new NoBracketsFormatter(true));
        $this->assertEquals($result, $res);
        $reparsed = \Peast\Peast::latest($res, $options)->parse();
        $compact = new \Peast\Formatter\Compact;
        $this->assertEquals($tree->render($compact), $reparsed->render($compact));
    }

    public function commentsRenderingProvider()
    {
        return array(
            array(
                array(
                    "//test",
                    "/*test*/"
                ),
                array(
                    "//test",
                    "/*test*/"
                ),
            ),
            array(
                array(
                    "function test () {",
                    "//test",
                    "/*test*/",
                    "}"
                ),
                array(
                    "function test () {",
                    "//test",
                    "/*test*/",
                    "}"
                ),
            ),
            array(
                array(
                    "function test () {",
                    "/*1*/",
                    "for /*2*/(/*3*/var/*4*/i/*5*/=/*6*/0;/*7*/i/*8*/</*9*/10/*10*/;/*11*/i++/*12*/) {/*13*/",
                    "/*14*/",
                    "test(/*15*/i)/*16*/;/*17*/",
                    "/*18*/",
                    "}",
                    "/*19*/",
                    "}",
                    "/*20*/"
                ),
                array(
                    "function test () {",
                    "/*1*/",
                    "/*2*/",
                    "for (/*3*/var /*4*/i/*5*/ = /*6*/0; /*7*/i/*8*/ < /*9*/10/*10*/; /*11*/i++/*12*/) {",
                    "/*13*/",
                    "/*14*/",
                    "test(/*15*/i)/*16*/;/*17*/",
                    "/*18*/",
                    "/*19*/",
                    "}",
                    "}",
                    "/*20*/"
                )
            ),
            array(
                array(
                    "//comment",
                    "var test = 1;",
                    "switch(test) {",
                    "//case 1",
                    "case 1:",
                    "call(1);",
                    "break;",
                    "//case 2",
                    "case 2:",
                    "call(2);",
                    "break;",
                    "//case default",
                    "default:",
                    "/*This is called with null*/",
                    "call(null);",
                    "break;",
                    "}"
                ),
                array(
                    "//comment",
                    "var test = 1;",
                    "switch (test) {",
                    "//case 1",
                    "case 1:",
                    "call(1);",
                    "break;",
                    "//case 2",
                    "case 2:",
                    "call(2);",
                    "break;",
                    "//case default",
                    "default:",
                    "/*This is called with null*/",
                    "call(null);",
                    "break;",
                    "}"
                )
            ),
            array(
                array(
                    "var arr = [",
                    "1/*one*/,",
                    "2/*two*/,",
                    "3/*three*/",
                    "];",
                ),
                array(
                    "var arr = [1/*one*/, 2/*two*/, 3/*three*/];"
                )
            ),
            array(
                array(
                    "/*",
                    "* Class",
                    "*/",
                    "class test {",
                    "/*",
                    "* Class method",
                    "*/",
                    "method () {",
                    "//Method body",
                    "}",
                    "}"
                    ),
                array(
                    "/*",
                    "* Class",
                    "*/",
                    "class test {",
                    "/*",
                    "* Class method",
                    "*/",
                    "method () {",
                    "//Method body",
                    "}",
                    "}"
                )
            ),
            array(
                array(
                    "<!-- start",
                    "var test = 1;",
                    "--> end",
                ),
                array(
                    "<!-- start",
                    "var test = 1;",
                    "--> end",
                )
            ),
            array(
                array(
                    "#!hashbang",
                    "var test = 1;"
                ),
                array(
                    "#!hashbang",
                    "var test = 1;"
                )
            ),
            array(
                array(
                    "#!hashbang"
                ),
                array(
                    "#!hashbang"
                )
            )
        );
    }

    /**
     * @dataProvider commentsRenderingProvider
     */
    public function testCommentsRenderingProvider($source, $result)
    {
        $source = implode("\n", $source);
        $tree = \Peast\Peast::latest($source, array("comments" => true))->parse();
        $res = $tree->render(new \Peast\Formatter\PrettyPrint(true));
        $compare = array();
        foreach (explode("\n", trim($res)) as $line) {
            $compare[] = trim($line);
        }
        $this->assertEquals($result, $compare);
    }
}

class NoBracketsFormatter extends \Peast\Formatter\Base
{
    protected $alwaysWrapBlocks = false;
}
