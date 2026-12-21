<?php
/**
 * This file is part of the Peast package
 *
 * (c) Marco Marchiò <marco.mm89@gmail.com>
 *
 * For the full copyright and license information refer to the LICENSE file
 * distributed with this source code
 */
namespace Peast\Syntax;

/**
 * Comments registry class. Internal class used to manage comments
 *
 * @author Marco Marchiò <marco.mm89@gmail.com>
 */
class CommentsRegistry
{
    /**
     * Map of the indices where nodes start
     *
     * @var int
     */
    protected $nodesStartMap = array();

    /**
     * Map of the indices where nodes end
     *
     * @var int
     */
    protected $nodesEndMap = array();

    /**
     * Comments buffer
     *
     * @var array
     */
    protected $buffer = null;

    /**
     * Last token index
     *
     * @var int
     */
    protected $lastTokenIndex = null;

    /**
     * Comments registry
     *
     * @var array
     */
    protected $registry = array();

    /**
     * Class constructor
     *
     * @param Parser    $parser     Parser
     */
    public function __construct(Parser $parser)
    {
        $parser->getEventsEmitter()
               ->addListener("NodeCompleted", array($this, "onNodeCompleted"))
               ->addListener("NodeDiscarded", array($this, "onNodeDiscarded"))
               ->addListener("EndParsing", array($this, "onEndParsing"));

        $parser->getScanner()->getEventsEmitter()
               ->addListener("TokenConsumed", array($this, "onTokenConsumed"))
               ->addListener("EndReached", array($this, "onTokenConsumed"))
               ->addListener("FreezeState", array($this, "onScannerFreezeState"))
               ->addListener("ResetState", array($this, "onScannerResetState"));
    }

    /**
     * Listener called every time the scanner compose the array that represents
     * its current state
     *
     * @param array   $state   State
     *
     * @return void
     */
    public function onScannerFreezeState(&$state)
    {
        //Register the current last token index
        $state["commentsLastTokenIndex"] = $this->lastTokenIndex;
    }

    /**
     * Listener called every time the scanner reset its state using the given
     * array
     *
     * @param array   $state   State
     *
     * @return void
     */
    public function onScannerResetState(&$state)
    {
        //Reset the last token index and delete it from the state array
        $this->lastTokenIndex = $state["commentsLastTokenIndex"];
        unset($state["commentsLastTokenIndex"]);
    }

    /**
     * Listener called every time a token is consumed and when the scanner
     * reaches the end of the source
     *
     * @param Token|null   $token   Consumed token or null if the end has
     *                              been reached
     *
     * @return void
     */
    public function onTokenConsumed($token = null)
    {
        //Check if it's a comment
        if ($token && $token->type === Token::TYPE_COMMENT) {
            //If there is not an open comments buffer, create it
            if (!$this->buffer) {
                $this->buffer = array(
                    "prev" => $this->lastTokenIndex,
                    "next" => null,
                    "comments" => array()
                );
            }
            //Add the comment token to the buffer
            $this->buffer["comments"][] = $token;
        } else {

            if ($token) {
                $loc = $token->location;
                //Store the token end position
                $this->lastTokenIndex = $loc->end->getIndex();
                if ($this->buffer) {
                    //Fill the "next" key on the comments buffer with the token
                    //start position
                    $this->buffer["next"] = $loc->start->getIndex();
                }
            }

            //If there is an open comment buffer, close it and move it to the
            //registry
            if ($buffer = $this->buffer) {
                //Use the location as key to add the group of comments to the
                //registry, in this way if comments are reprocessed they won't
                //be duplicated
                $key = implode("-", array(
                    $buffer["prev"] !== null ? $buffer["prev"] : "",
                    $buffer["next"] !== null ? $buffer["next"] : ""
                ));
                $this->registry[$key] = $this->buffer;
                $this->buffer = null;
            }

        }
    }

    /**
     * Listener called every time a node is completed by the parser
     *
     * @param Node\Node   $node     Completed node
     *
     * @return void
     */
    public function onNodeCompleted(Node\Node $node)
    {
        //Template elements are not registered, so comments can't be
        //associated to them: they would be rendered inside the template
        //text. Comments are associated to the surrounding expressions or to
        //the template literal instead
        if ($node instanceof Node\TemplateElement) {
            return;
        }
        //Every time a node is completed, register its start and end indices
        //in the relative properties
        $loc = $node->location;
        foreach (array("Start", "End") as $pos) {
            $val = $loc->{"get$pos"}()->getIndex();
            $map = &$this->{"nodes{$pos}Map"};
            if (!isset($map[$val])) {
                $map[$val] = array();
            }
            $map[$val][] = $node;
        }
    }

    /**
     * Listener called when the parser discards a completed node. The node is
     * removed from the maps, otherwise comments could be associated to it
     * and they would be lost
     *
     * @param Node\Node   $node     Discarded node
     *
     * @return void
     */
    public function onNodeDiscarded(Node\Node $node)
    {
        $loc = $node->location;
        foreach (array("Start", "End") as $pos) {
            $val = $loc->{"get$pos"}()->getIndex();
            $map = &$this->{"nodes{$pos}Map"};
            if (isset($map[$val])) {
                $key = array_search($node, $map[$val], true);
                if ($key !== false) {
                    array_splice($map[$val], $key, 1);
                    if (!$map[$val]) {
                        unset($map[$val]);
                    }
                }
            }
            unset($map);
        }
    }

    /**
     * Listener called when parsing process ends
     *
     * @return void
     */
    public function onEndParsing()
    {
        //Return if there are no comments to process
        if ($this->registry) {

            //Make sure nodes start indices map is sorted
            ksort($this->nodesStartMap);

            //Find the candidate nodes for all the inner comments groups
            $innerCandidates = $this->findInnerCandidates($this->registry);

            //Loop all comment groups in the registry
            foreach ($this->registry as $key => $group) {
                $this->findNodeForCommentsGroup(
                    $group,
                    isset($innerCandidates[$key]) ? $innerCandidates[$key] : null
                );
            }
        }

        //Free the memory now
        $this->nodesStartMap = $this->nodesEndMap = $this->registry = array();
        $this->buffer = null;
    }

    /**
     * Checks if the given comments group is not immediately before or after
     * a node, so it must be associated to a node that wraps it
     *
     * @param array    $group   Comments group
     *
     * @return bool
     */
    protected function isInnerGroup($group)
    {
        return !($group["next"] !== null && isset($this->nodesStartMap[$group["next"]])) &&
               !($group["prev"] !== null && isset($this->nodesEndMap[$group["prev"]]));
    }

    /**
     * Finds, for every inner comments group, the nodes that wrap it. The
     * nodes start indices map must be sorted.
     *
     * @param array    $groups  Comments groups
     *
     * @return array Array of candidate nodes for each inner group, indexed
     *               by the group key
     */
    protected function findInnerCandidates($groups)
    {
        //Calculate inner comments groups boundaries
        $starts = $ends = array();
        foreach ($groups as $key => $group) {
            if ($this->isInnerGroup($group)) {
                $comments = $group["comments"];
                $starts[$key] = $comments[0]->location->start->getIndex();
                $ends[$key] = $comments[count($comments) - 1]->location->end->getIndex();
            }
        }
        if (!$starts) {
            return array();
        }

        //Process groups in source order, so that nodes can be scanned once.
        //Groups can share the start index only if the same comments are
        //scanned again after a backtracking: their order doesn't matter,
        //because the candidates of each group depend only on its boundaries
        asort($starts, SORT_NUMERIC);

        //The stack contains the nodes that start before the current group,
        //in the same order as the start indices map. Nodes that end before
        //the current group are removed from the top: they can't wrap it nor
        //the next groups, so the candidates are the same that would be found
        //scanning the whole map, but the stack only contains open nodes
        $stack = array();
        $candidates = array();
        $indices = array_keys($this->nodesStartMap);
        $count = count($indices);
        $i = 0;
        foreach ($starts as $key => $start) {
            for (; $i < $count && $indices[$i] <= $start; $i++) {
                foreach ($this->nodesStartMap[$indices[$i]] as $node) {
                    $this->popClosedNodes($stack, $indices[$i]);
                    $stack[] = $node;
                }
            }
            $this->popClosedNodes($stack, $start);

            //Collect the nodes that contain the whole group
            $end = $ends[$key];
            $nodes = array();
            foreach ($stack as $node) {
                if ($node->location->end->getIndex() >= $end) {
                    $nodes[] = $node;
                }
            }
            $candidates[$key] = $nodes;
        }
        return $candidates;
    }

    /**
     * Removes from the top of the stack the nodes that end before the given
     * index
     *
     * @param array    $stack   Nodes stack
     * @param int      $index   Index
     *
     * @return void
     */
    protected function popClosedNodes(&$stack, $index)
    {
        while ($stack &&
            $stack[count($stack) - 1]->location->end->getIndex() < $index
        ) {
            array_pop($stack);
        }
    }

    /**
     * Finds the node to attach the given comments group
     *
     * @param array      $group             Comments group
     * @param array|null $innerCandidates   Nodes that wrap the group, if it
     *                                      has already been calculated
     *
     * @return void
     */
    public function findNodeForCommentsGroup($group, $innerCandidates = null)
    {
        $next = $group["next"];
        $prev = $group["prev"];
        $comments = $group["comments"];
        $leading = true;

        //If the group of comments has a next token index that appears
        //in the map of start node indices, add the group to the
        //corresponding node's leading comments. This associates
        //comments that appear immediately before a node.
        //For example: /*comment*/ for (;;){}
        if ($next !== null && isset($this->nodesStartMap[$next])) {
            $nodes = $this->nodesStartMap[$next];
        }
        //If the group of comments has a previous token index that appears
        //in the map of end node indices, add the group to the
        //corresponding node's trailing comments. This associates
        //comments that appear immediately after a node.
        //For example: for (;;){} /*comment*/
        elseif ($prev !== null && isset($this->nodesEndMap[$prev])) {
            $nodes = $this->nodesEndMap[$prev];
            $leading = false;
        }
        //Otherwise, find a node that wraps the comments position.
        //This associates inner comments:
        //For example: for /*comment*/ (;;){}
        else {
            if ($innerCandidates === null) {
                $innerCandidates = $this->findInnerCandidates(array($group));
                $innerCandidates = $innerCandidates[0];
            }
            $nodes = $innerCandidates;

            //If comments can't be associated with any node, associate it as
            //leading comments of the program, this happens when the source is
            //empty
            if (!$nodes) {
                $firstNode = array_values($this->nodesStartMap);
                $nodes = array($firstNode[0][0]);
            }
        }

        //If there are multiple possible nodes to associate the comments to,
        //find the shortest one. When nodes have the same length the last one
        //wins (e.g. the statement that wraps an expression, since it's
        //completed later). A linear search is used instead of usort because
        //compareNodesLength never returns 0, so the result of usort on nodes
        //with the same length would depend on the PHP sorting algorithm
        $node = $nodes[0];
        for ($i = 1, $count = count($nodes); $i < $count; $i++) {
            if ($this->compareNodesLength($node, $nodes[$i]) > 0) {
                $node = $nodes[$i];
            }
        }
        $this->associateComments($node, $comments, $leading);
    }

    /**
     * Compares node length
     *
     * @param Node\Node  $node1     First node
     * @param Node\Node  $node2     Second node
     *
     * @return int
     *
     * @codeCoverageIgnore
     */
    public function compareNodesLength($node1, $node2)
    {
        $loc1 = $node1->location;
        $length1 = $loc1->end->getIndex() - $loc1->start->getIndex();
        $loc2 = $node2->location;
        $length2 = $loc2->end->getIndex() - $loc2->start->getIndex();
        //If the nodes have the same length make sure to choose nodes
        //different from Program nodes
        if ($length1 === $length2) {
            if ($node1 instanceof Node\Program) {
                $length1 += 1000;
            } elseif ($node2 instanceof Node\Program) {
                $length2 += 1000;
            }
        }
        return $length1 < $length2 ? -1 : 1;
    }

    /**
     * Adds comments to the given node
     *
     * @param Node\Node     $node       Node
     * @param array         $comments   Array of comments to add
     * @param bool          $leading    True to add comments as leading comments
     *                                  or false to add them as trailing comments
     *
     * @return void
     */
    public function associateComments($node, $comments, $leading)
    {
        $fn = ($leading ? "Leading" : "Trailing") . "Comments";
        $currentComments = $node->{"get$fn"}();
        foreach ($comments as $comment) {
            $loc = $comment->location;
            $commentNode = new Node\Comment;
            $commentNode->location->start = $loc->start;
            $commentNode->location->end = $loc->end;
            $commentNode->setRawText($comment->value);
            $currentComments[] = $commentNode;
        }
        $node->{"set$fn"}($currentComments);
    }
}