<?php
namespace Peast\test\Syntax\ES2022;

class ES2022Test extends \Peast\test\Syntax\ES2021\ES2021Test
{
    protected $parser = "ES2022";

    protected function getTestVersions()
    {
        return array("ES2015", "ES2016", "ES2017", "ES2018", "ES2019", "ES2020", "ES2021", "ES2022");
    }

    protected function getExcludedTests()
    {
        $excluded = parent::getExcludedTests();
        return array_merge(
            $excluded,
            array(
                "AsyncAwait/InvalidAsync3.js"
            )
        );
    }

    public function nestedComputedNamesProvider()
    {
        //Fields with computed names, also static, that contain classes with
        //the same fields
        $n = 40;
        return array_merge(
            parent::nestedComputedNamesProvider(),
            array(
                array(
                    "x=" . str_repeat("class{[", $n) . "1" . str_repeat("]=1}", $n),
                    "PropertyDefinition"
                ),
                array(
                    "x=" . str_repeat("class{static [", $n) . "1" . str_repeat("]=1}", $n),
                    "PropertyDefinition"
                ),
            )
        );
    }

    public function newTargetAndSuperProvider()
    {
        return array_merge(
            parent::newTargetAndSuperProvider(),
            array(
                array("class A { x = super(); }", false),
                array("class A { static { super(); } }", false),
                array("class A { x = super.y; static z = new.target; }", true),
                array("class A { static { super.w; new.target; } }", true),
                array("class A { x = () => super.y; }", true),
            )
        );
    }
}