<?php
namespace Peast\test\Syntax\ES2016;

class ES2016Test extends \Peast\test\Syntax\ES2015\ES2015Test
{
    protected $parser = "ES2016";

    protected function getTestVersions()
    {
        return array("ES2015", "ES2016");
    }

    public function testLongExponentiationChain()
    {
        //"a0 ** a1 ** ... ** an * b": exponentiations are right-associative
        //and the whole chain is the left operand of the multiplication
        $n = 1000;
        $code = "a0";
        for ($i = 1; $i <= $n; $i++) {
            $code .= " ** a$i";
        }
        $code .= " * b";
        $expr = \Peast\Peast::{$this->parser}($code)->parse()
                ->getBody()[0]->getExpression();
        $this->assertSame("*", $expr->getOperator());
        $this->assertSame("b", $expr->getRight()->getName());
        $node = $expr->getLeft();
        for ($i = 0; $i < $n; $i++) {
            $this->assertSame("BinaryExpression", $node->getType());
            $this->assertSame("**", $node->getOperator());
            $this->assertSame("a$i", $node->getLeft()->getName());
            $this->assertSame(
                $node->getLeft()->location->start->getIndex(),
                $node->location->start->getIndex()
            );
            $node = $node->getRight();
        }
        $this->assertSame("a$n", $node->getName());
    }
}
