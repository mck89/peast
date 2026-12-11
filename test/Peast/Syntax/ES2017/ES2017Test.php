<?php
namespace Peast\test\Syntax\ES2017;

class ES2017Test extends \Peast\test\Syntax\ES2016\ES2016Test
{
    protected $parser = "ES2017";

    protected function getTestVersions()
    {
        return array("ES2015", "ES2016", "ES2017");
    }

    protected function getExcludedTests()
    {
        return array(
            "CallExpression/Invalid6.js",
            "Functions/InvalidArguments.js",
            "ArrowFunction/Invalid5.js"
        );
    }

    public function keywordIdentifierProvider()
    {
        return array_merge(
            parent::keywordIdentifierProvider(),
            array(
                array("var await = 1", true, true),
                array("a.await", true, true),
                array("var async = 1", true, true),
                array("a.async", true, true),
                array("async function test(await){}", false, false),
                array("async function test(){var await}", false, false)
            )
        );
    }

    public function newTargetAndSuperProvider()
    {
        return array_merge(
            parent::newTargetAndSuperProvider(),
            array(
                array("({ async f() { super.q; } });", true)
            )
        );
    }

    public function arrowFunctionParametersProvider()
    {
        return array_merge(
            parent::arrowFunctionParametersProvider(),
            array(
                array("(a,) => 1;", true),
                array("async (a, b) => a;", true),
                array("async () => {};", true),
                array("async (...a) => a;", true),
                array("async (a,) => 1;", true),
                array("async(...a, b);", true),
                array("async(a,);", true),
                array("async => 1;", true),
                array("async x => x;", true),
                array("x = async () => {}\n(1);", true),
                array("async function f(){ (a = async () => await b) => 1; }", true),
                array("async (...a, b) => 1;", false),
                array("async (...a,) => 1;", false),
                array("async (a.b) => 1;", false),
                array("async ((a)) => 1;", false),
                array("async function f(){ async (a = await b) => 1; }", false),
                array("async function f(){ (a = await b) => 1; }", false),
                array("async(a)(b) => 1;", false),
                array("new async(a) => 1;", false),
                array("!async (a) => 1;", false),
                array("async\n(a) => 1;", false),
                array("async (a)\n=> 1;", false),
                array("async x\n=> 1;", false),
            )
        );
    }

    public function nestedArrowFunctionCandidatesProvider()
    {
        $n = 18;
        return array_merge(
            parent::nestedArrowFunctionCandidatesProvider(),
            array(
                array(
                    str_repeat("async(a=", $n) . "b" . str_repeat(")", $n),
                    array(
                        "AssignmentExpression" => $n,
                        "CallExpression" => $n,
                        "ExpressionStatement" => 1,
                        //async callee, assignment target and b
                        "Identifier" => $n * 2 + 1,
                        "Program" => 1
                    )
                ),
                array(
                    str_repeat("async(a=", $n) . "b" . str_repeat(")=>1", $n),
                    array(
                        "ArrowFunctionExpression" => $n,
                        "AssignmentPattern" => $n,
                        "ExpressionStatement" => 1,
                        "Identifier" => $n + 1,
                        "Literal" => $n,
                        "Program" => 1
                    )
                ),
            )
        );
    }
}
