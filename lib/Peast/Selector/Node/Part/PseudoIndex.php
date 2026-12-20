<?php
/**
 * This file is part of the Peast package
 *
 * (c) Marco Marchiò <marco.mm89@gmail.com>
 *
 * For the full copyright and license information refer to the LICENSE file
 * distributed with this source code
 */
namespace Peast\Selector\Node\Part;

use Peast\Syntax\Node\Node;
use Peast\Syntax\Utils;

/**
 * Selector part index pseudo class
 *
 * @author Marco Marchiò <marco.mm89@gmail.com>
 */
class PseudoIndex extends Pseudo
{
    /**
     * Priority
     *
     * @var int
     */
    protected $priority = 2;

    /**
     * Step
     *
     * @var int
     */
    protected $step = 0;

    /**
     * Offset
     *
     * @var int
     */
    protected $offset = 0;

    /**
     * Sets the step
     *
     * @param int $step Step
     *
     * @return $this
     */
    public function setStep($step)
    {
        $this->step = $step;
        return $this;
    }

    /**
     * Sets the offset
     *
     * @param int $offset Offset
     *
     * @return $this
     */
    public function setOffset($offset)
    {
        $this->offset = $offset;
        return $this;
    }

    /**
     * Returns true if the selector part matches the given node,
     * false otherwise
     *
     * @param Node $node    Node
     * @param Node $parent  Parent node
     *
     * @return bool
     */
    public function check(Node $node, $parent = null)
    {
        //The root node has no parent, so it isn't a child of any node.
        //If step and offset are both 0 the only selected index is 0, but
        //indices start from 1, so nothing can match
        if (!$parent || (!$this->step && !$this->offset)) {
            return false;
        }
        $props = Utils::getExpandedNodeProperties($parent);
        $index = array_search($node, $props, true);
        if ($index === false) {
            return false;
        }
        //1-based position of the node, counted from the end for
        //nth-last-child
        $pos = $this->name === "nth-last-child" ? count($props) - $index : $index + 1;
        //The node matches if its position is equal to step * n + offset
        //for an integer n >= 0
        $diff = $pos - $this->offset;
        if (!$this->step) {
            return $diff === 0;
        }
        return $diff % $this->step === 0 && ($diff === 0 || ($diff > 0) === ($this->step > 0));
    }
}