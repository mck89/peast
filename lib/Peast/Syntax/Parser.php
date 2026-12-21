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
 * Parser class
 *
 * @author Marco Marchiò <marco.mm89@gmail.com>
 */
class Parser extends ParserAbstract
{
    use JSX\Parser;

    //Identifier parsing mode constants
    /**
     * Everything is allowed as identifier, including keywords, null and booleans
     */
    const ID_ALLOW_ALL = 1;

    /**
     * Keywords, null and booleans are not allowed in any situation
     */
    const ID_ALLOW_NOTHING = 2;

    /**
     * Keywords, null and booleans are not allowed in any situation, future
     * reserved words are allowed if not in strict mode. Keywords that depend on
     * parser context are evaluated only if the parser context allows them.
     */
    const ID_MIXED = 3;

    /**
     * Binding identifier parsing rule
     *
     * @var int
     */
    protected static $bindingIdentifier = self::ID_MIXED;

    /**
     * Labelled identifier parsing rule
     *
     * @var int
     */
    protected static $labelledIdentifier = self::ID_MIXED;

    /**
     * Identifier reference parsing rule
     *
     * @var int
     */
    protected static $identifierReference = self::ID_MIXED;

    /**
     * Identifier name parsing rule
     *
     * @var int
     */
    protected static $identifierName = self::ID_ALLOW_ALL;

    /**
     * Imported binding parsing rule
     *
     * @var int
     */
    protected static $importedBinding = self::ID_ALLOW_NOTHING;

    /**
     * Escape regexs cache
     *
     * @var array
     */
    protected static $escapeRegs = array();

    /**
     * Pattern initialization registry for error detection
     *
     * @var array
     */
    protected $coverInitNames = array();

    /**
     * Assignment operators
     *
     * @var array
     */
    protected $assignmentOperators = array(
        "=", "+=", "-=", "*=", "/=", "%=", "<<=", ">>=", ">>>=", "&=", "^=",
        "|=", "**=", "&&=", "||=", "??="
    );

    /**
     * Logical and binary operators
     *
     * @var array
     */
    protected $logicalBinaryOperators = array(
        "??" => 0,
        "||" => 0,
        "&&" => 1,
        "|" => 2,
        "^" => 3,
        "&" => 4,
        "===" => 5, "!==" => 5, "==" => 5, "!=" => 5,
        "<=" => 6, ">=" => 6, "<" => 6, ">" => 6,
        "instanceof" => 6, "in" => 6,
        ">>>" => 7, "<<" => 7, ">>" => 7,
        "+" => 8, "-" => 8,
        "*" => 9, "/" => 9, "%" => 9,
        "**" => 10
    );

    /**
     * Logical and binary operators without "in", used when the context
     * does not allow it (it's precalculated in postInit so that it's not
     * rebuilt at every call to parseLogicalBinaryExpression)
     *
     * @var array
     */
    protected $logicalBinaryOperatorsNoIn;

    /**
     * Unary operators
     *
     * @var array
     */
    protected $unaryOperators = array(
        "delete", "void", "typeof", "++", "--", "+", "-", "~", "!"
    );

    /**
     * Postfix operators
     *
     * @var array
     */
    protected $postfixOperators = array("--", "++");

    /**
     * Collection of array or objects nodes that ends with a spread operator
     * followed by a comma. This is useful to throw an error in case of
     * [...a,] = b
     *
     * @var array
     */
    protected $restTrailingComma = array();

    /**
     * Collection of identifiers that have been unwrapped from parentheses
     * while converting an expression to a pattern, indexed by their start
     * position. This is useful to throw an error in case of ([(a)]) => b,
     * because parenthesized identifiers are valid assignment targets but not
     * valid binding targets
     *
     * @var array
     */
    protected $parenthesizedTargets = array();

    /**
     * Start index of the assignment expression that is being parsed. A
     * parenthesized expression or an "async(...)" call can be converted to
     * arrow function parameters only if it starts at this index, so that
     * arrow functions are parsed without backtracking (cover grammar)
     *
     * @var int|null
     */
    protected $assignmentStart;

    /**
     * Last yield or await expression parsed outside of nested function
     * bodies. It is used to reject yield and await expressions in arrow
     * function parameters, since they are parsed as expressions
     *
     * @var Node\YieldExpression|Node\AwaitExpression|null
     */
    protected $lastYieldOrAwait;

    /**
     * Array of keywords that depends on a context property
     *
     * @var array
     */
    protected $contextKeywords = array(
        "yield" => "allowYield",
        "await" => "allowAwait"
    );

    /**
     * Initializes parser context
     *
     * @return void
     */
    protected function initContext()
    {
        $context = array(
            "allowReturn" => false,
            "allowIn" => false,
            "allowYield" => false,
            "allowAwait" => false,
            "allowPattern" => false,
            // Not standard
            "allowNewTarget" => false,
            "allowSuperProperty" => false,
            "allowSuperCall" => false,
            "inDerivedClass" => false,
            "inSwitch" => false,
            "inIteration" => false,
            "inBlock" => false,
            "inForLexDeclaration" => false,
            "inFormalParameters" => false,
            "inStaticBlock" => false,
            "inClassInitializer" => false,
            "labels" => array()
        );
        //If async/await is not enabled remove the
        //relative context properties
        if (!$this->features->asyncAwait) {
            unset($context["allowAwait"]);
            unset($this->contextKeywords["await"]);
        }
        $this->context = (object) $context;
    }

    /**
     * Post initialize operations
     *
     * @return void
     */
    protected function postInit()
    {
        //Remove exponentiation operator if the feature
        //is not enabled
        if (!$this->features->exponentiationOperator) {
            Utils::removeArrayValue(
                $this->assignmentOperators,
                "**="
            );
            unset($this->logicalBinaryOperators["**"]);
        }

        //Remove coalescing operator if the feature
        //is not enabled
        if (!$this->features->coalescingOperator) {
            unset($this->logicalBinaryOperators["??"]);
        }

        //Precalculate the operators tables used by
        //parseLogicalBinaryExpression
        $this->logicalBinaryOperatorsNoIn = $this->logicalBinaryOperators;
        unset($this->logicalBinaryOperatorsNoIn["in"]);

        //Remove logical assignment operators if the
        //feature is not enabled
        if (!$this->features->logicalAssignmentOperators) {
            foreach (array("&&=", "||=", "??=") as $op) {
                Utils::removeArrayValue(
                    $this->assignmentOperators,
                    $op
                );
            }
        }
    }

    /**
     * Parses the source
     *
     * @return Node\Program
     */
    public function parse()
    {
        if ($this->sourceType === \Peast\Peast::SOURCE_TYPE_MODULE) {
            $this->scanner->setStrictMode(true);
            $body = $this->parseModuleItemList();
        } else {
            $body = $this->parseStatementList(true);
        }

        $node = $this->createNode(
            "Program", $body ?: $this->scanner->getPosition()
        );
        $node->setSourceType($this->sourceType);
        if ($body) {
            $node->setBody($body);
        }
        $program = $this->completeNode($node);

        if ($this->coverInitNames) {
            $first = reset($this->coverInitNames);
            $this->error("Invalid shorthand property initializer", $first->location->start);
        }

        if ($this->scanner->getToken()) {
            $this->error();
        }

        //Execute scanner end operations
        $this->scanner->consumeEnd();

        //Emit the EndParsing event and pass the resulting program node as
        //event data
        $this->eventsEmitter && $this->eventsEmitter->fire(
            "EndParsing", array($program)
        );

        return $program;
    }

    /**
     * Returns the expression wrapped by the given node, removing any number of
     * enclosing parentheses
     *
     * @param Node\Node $node Node to unwrap
     *
     * @return Node\Node
     */
    protected function unwrapParentheses($node)
    {
        while ($node instanceof Node\ParenthesizedExpression) {
            $node = $node->getExpression();
        }
        return $node;
    }

    /**
     * Checks if the given node is a valid left-hand side for an assignment
     * or an update
     *
     * @param Node\Node $node Node to check
     *
     * @return bool
     */
    protected function isSimpleTarget($node)
    {
        if ($node instanceof Node\ParenthesizedExpression) {
            return $this->isSimpleTarget($node->getExpression());
        }
        if ($node instanceof Node\Identifier) {
            if (!$this->scanner->getStrictMode())
            {
                return true;
            }
            //"eval" and "arguments" are not allowed in strict mode
            $name = $node->getName();
            return $name !== "eval" && $name !== "arguments";
        }
        return $node instanceof Node\MemberExpression;
    }

    /**
     * Throws an error if the given binding identifier is "eval" or "arguments"
     * in strict mode
     *
     * @param Node\Identifier|null $node Identifier to check
     *
     * @return Node\Identifier|null
     *
     * @throws Exception
     */
    protected function checkStrictBindingName($node)
    {
        if ($node && $this->scanner->getStrictMode()) {
            $name = $node->getName();
            if ($name === "eval" || $name === "arguments") {
                $this->error(
                    "Unexpected $name in strict mode", $node->location->start
                );
            }
        }
        return $node;
    }

    /**
     * Parses a binding identifier and checks that its name is allowed in the
     * current strict mode
     *
     * @param string $after If a string is passed in this parameter, the
     *                      identifier is parsed only if precedes this string
     *
     * @return Node\Identifier|null
     */
    protected function parseBindingIdentifier($after = null)
    {
        return $this->checkStrictBindingName(
            $this->parseIdentifier(static::$bindingIdentifier, $after)
        );
    }

    /**
     * Parses an identifier reference. Class field initializers and static
     * blocks can't reference "arguments", also inside arrow functions, since
     * they are not evaluated in the scope of a function
     *
     * @return Node\Identifier|null
     */
    protected function parseIdentifierReference()
    {
        $node = $this->parseIdentifier(static::$identifierReference);
        if ($node &&
            $this->context->inClassInitializer &&
            $node->getName() === "arguments"
        ) {
            $this->error(
                "'arguments' is not allowed in class field initializers and static blocks",
                $node->location->start
            );
        }
        return $node;
    }

    /**
     * Converts an expression node to a pattern node
     *
     * @param Node\Node $node The node to convert
     * @param bool $inObject True if the node is inside and object
     *
     * @return Node\Node
     */
    protected function expressionToPattern($node, $inObject = false)
    {
        if ($node === null) {
            return null;
        }

        if ($node instanceof Node\ArrayExpression) {

            $loc = $node->location;
            $elems = array();
            $source = $node->getElements();
            $last = count($source) - 1;
            foreach ($source as $i => $elem) {
                if ($elem instanceof Node\SpreadElement && (
                    $i !== $last || isset($this->restTrailingComma[$loc->start->getIndex()])
                )) {
                    $this->error("Rest element must be last element", $elem->location->start);
                }
                $elems[] = $this->expressionToPattern($elem);
            }

            $retNode = $this->createNode("ArrayPattern", $loc->start);
            $retNode->setElements($elems);
            $this->completeNode($retNode, $loc->end);

        } elseif ($node instanceof Node\ObjectExpression) {

            $loc = $node->location;
            $props = array();
            $source = $node->getProperties();
            $last = count($source) - 1;
            foreach ($source as $i => $prop) {
                if ($prop instanceof Node\SpreadElement && (
                    $i !== $last || isset($this->restTrailingComma[$loc->start->getIndex()])
                )) {
                    $this->error("Rest element must be last element", $prop->location->start);
                }
                $props[] = $this->expressionToPattern($prop, true);
            }

            $retNode = $this->createNode("ObjectPattern", $loc->start);
            $retNode->setProperties($props);
            $this->completeNode($retNode, $loc->end);

        } elseif ($node instanceof Node\Property) {

            $loc = $node->location;
            $retNode = $this->createNode(
                "AssignmentProperty", $loc->start
            );
            // If it's a shorthand property convert the value to an assignment
            // pattern if necessary
            $value = $node->getValue();
            $key = $node->getKey();
            if ($value && $node->getShorthand() && $key !== $value) {
                $loc = $node->location;
                $valNode = $this->createNode("AssignmentPattern", $loc->start);
                $valNode->setLeft($this->checkStrictBindingName($key));
                $valNode->setRight($value);
                $this->completeNode($valNode, $loc->end);
                unset($this->coverInitNames[$loc->start->getIndex()]);
                $value = $valNode;
            } else {
                $value = $this->expressionToPattern($value);
            }
            $retNode->setValue($value);
            $retNode->setKey($key);
            $retNode->setMethod($node->getMethod());
            $retNode->setShorthand($node->getShorthand());
            $retNode->setComputed($node->getComputed());
            $this->completeNode($retNode, $loc->end);

        } elseif ($node instanceof Node\SpreadElement) {

            $loc = $node->location;
            $arg = $node->getArgument();
            if ($arg instanceof Node\AssignmentExpression) {
                $this->error(
                    "Rest element may not have a default initializer",
                    $arg->location->start
                );
            }
            if ($inObject && (
                $arg instanceof Node\ArrayExpression ||
                $arg instanceof Node\ObjectExpression
            )) {
                $this->error(
                    "Object rest element must be an assignable reference",
                    $arg->location->start
                );
            }
            $retNode = $this->createNode("RestElement", $loc->start);
            $retNode->setArgument($this->expressionToPattern($arg));
            $this->completeNode($retNode, $loc->end);

        } elseif ($node instanceof Node\AssignmentExpression) {

            if ($node->getOperator() !== "=") {
                $this->error(
                    "Invalid destructuring assignment target",
                    $node->location->start
                );
            }
            $loc = $node->location;
            $retNode = $this->createNode("AssignmentPattern", $loc->start);
            $retNode->setLeft($this->expressionToPattern($node->getLeft()));
            $retNode->setRight($node->getRight());
            $this->completeNode($retNode, $loc->end);

        } else {

            $alreadyConverted = $node instanceof Node\ArrayPattern ||
                                $node instanceof Node\ObjectPattern ||
                                $node instanceof Node\AssignmentPattern ||
                                $node instanceof Node\RestElement ||
                                $node instanceof Node\AssignmentProperty;
            if (!$alreadyConverted && !$this->isSimpleTarget($node)) {
                $this->error(
                    "Invalid destructuring assignment target",
                    $node->location->start
                );
            }
            //Unwrap parenthized expressions
            if ($node instanceof Node\ParenthesizedExpression) {
                $node = $this->unwrapParentheses($node);
                //Remember the identifier, because it can't be a binding target
                $this->parenthesizedTargets[$node->location->start->getIndex()] = true;
            }
            $retNode = $node;
        }
        return $retNode;
    }

    /**
     * Parses a statement list
     *
     * @param bool $parseDirectivePrologues True to parse directive prologues
     *
     * @return Node\Node[]|null
     */
    protected function parseStatementList($parseDirectivePrologues = false)
    {
        $items = array();

        $inPrologue = $parseDirectivePrologues;
        if ($parseDirectivePrologues) {
            $oldStrictMode = $this->scanner->getStrictMode();
        }

        while ($item = $this->parseStatementListItem()) {
            if ($inPrologue &&
                $item instanceof Node\ExpressionStatement &&
                $item->getExpression() instanceof Node\StringLiteral) {

                $exp = $item->getExpression();
                $node = $this->createNode("Directive", $exp);
                $node->setExpression($exp);
                $items[] = $this->completeNode($node);
                //Strict mode is enabled only by the exact raw directive,
                //escape sequences and line continuations are not allowed
                if ($node->getDirective() === "use strict" &&
                    !$this->scanner->getStrictMode()) {
                    $this->scanner->setStrictMode(true);
                    //Strict mode applies to the whole prologue, so the
                    //directives that precede this one must be validated too
                    foreach ($items as $directive) {
                        $literal = $directive->getExpression();
                        $this->checkInvalidEscapeSequences(
                            $literal->getRaw(), false, false, false,
                            $literal->location->start
                        );
                    }
                }
            } else {
                $inPrologue = false;
                $items[] = $item;
            }
        }

        if ($parseDirectivePrologues) {
            $this->scanner->setStrictMode($oldStrictMode);
        }
        return count($items) ? $items : null;
    }

    /**
     * Parses a statement list item
     *
     * @return Node\Statement|Node\Declaration|null
     */
    protected function parseStatementListItem()
    {
        if ($declaration = $this->parseDeclaration()) {
            return $declaration;
        } elseif ($statement = $this->parseStatement()) {
            return $statement;
        }
        return null;
    }

    /**
     * Parses a statement
     *
     * @return Node\Statement|null
     */
    protected function parseStatement()
    {
        //Here the token value is checked for performance so that functions won't be
        //called if not necessary
        $token = $this->scanner->getToken();
        if (!$token) {
            return null;
        }
        $val = $token->value;
        if ($val === "{" && $statement = $this->parseBlock()) {
            return $statement;
        } elseif ($val === "var" && $statement = $this->parseVariableStatement()) {
            return $statement;
        } elseif ($val === ";" && $statement = $this->parseEmptyStatement()) {
            return $statement;
        } elseif ($val === "if" && $statement = $this->parseIfStatement()) {
            return $statement;
        } elseif (
            ($val === "for" || $val === "while" || $val === "do" || $val === "switch") &&
            $statement = $this->parseBreakableStatement()
        ) {
            return $statement;
        } elseif ($val == "continue" && $statement = $this->parseContinueStatement()) {
            return $statement;
        } elseif ($val === "break" && $statement = $this->parseBreakStatement()) {
            return $statement;
        } elseif (
            $this->context->allowReturn && $val === "return" &&
            $statement = $this->parseReturnStatement()
        ) {
            return $statement;
        } elseif ($val === "with" && $statement = $this->parseWithStatement()) {
            return $statement;
        } elseif ($val === "throw" && $statement = $this->parseThrowStatement()) {
            return $statement;
        } elseif ($val === "try" && $statement = $this->parseTryStatement()) {
            return $statement;
        } elseif ($val === "debugger" && $statement = $this->parseDebuggerStatement()) {
            return $statement;
        } elseif ($statement = $this->parseLabelledStatement()) {
            return $statement;
        } elseif ($statement = $this->parseExpressionStatement()) {
            return $statement;
        }
        return null;
    }

    /**
     * Parses a declaration
     *
     * @return Node\Declaration|null
     */
    protected function parseDeclaration()
    {
        //Here the token value is checked for performance so that functions won't be
        //called if not necessary
        $token = $this->scanner->getToken();
        if (!$token) {
            return null;
        }
        $val = $token->value;
        if ($declaration = $this->parseFunctionOrGeneratorDeclaration()) {
            return $declaration;
        } elseif ($val === "class" && $declaration = $this->parseClassDeclaration()) {
            return $declaration;
        } elseif (
            ($val === "let" || $val === "const"  || $val === "using"  || $val === "await") &&
            $declaration = $this->isolateContext(
                array("allowIn" => true), "parseLexicalDeclaration"
            )
        ) {
            return $declaration;
        }
        return null;
    }

    /**
     * Parses a breakable statement
     *
     * @return Node\Node|null
     */
    protected function parseBreakableStatement()
    {
        if ($statement = $this->parseIterationStatement()) {
            return $statement;
        } elseif ($statement = $this->parseSwitchStatement()) {
            return $statement;
        }
        return null;
    }

    /**
     * Parses a block statement
     *
     * @return Node\BlockStatement|null
     */
    protected function parseBlock()
    {
        if ($token = $this->scanner->consume("{")) {

            $statements = $this->isolateContext(
                array("inBlock" => true), "parseStatementList"
            );
            if ($this->scanner->consume("}")) {
                $node = $this->createNode("BlockStatement", $token);
                if ($statements) {
                    $node->setBody($statements);
                }
                return $this->completeNode($node);
            }
            $this->error();
        }
        return null;
    }

    /**
     * Parses a module item list
     *
     * @return Node\Node[]|null
     */
    protected function parseModuleItemList()
    {
        $items = array();
        while ($item = $this->parseModuleItem()) {
            $items[] = $item;
        }
        return count($items) ? $items : null;
    }

    /**
     * Parses an empty statement
     *
     * @return Node\EmptyStatement|null
     */
    protected function parseEmptyStatement()
    {
        if ($token = $this->scanner->consume(";")) {
            $node = $this->createNode("EmptyStatement", $token);
            return $this->completeNode($node);
        }
        return null;
    }

    /**
     * Parses a debugger statement
     *
     * @return Node\DebuggerStatement|null
     */
    protected function parseDebuggerStatement()
    {
        if ($token = $this->scanner->consume("debugger")) {
            $node = $this->createNode("DebuggerStatement", $token);
            $this->assertEndOfStatement();
            return $this->completeNode($node);
        }
        return null;
    }

    /**
     * Parses an if statement
     *
     * @return Node\IfStatement|null
     */
    protected function parseIfStatement()
    {
        if ($token = $this->scanner->consume("if")) {

            if ($this->scanner->consume("(") &&
                ($test = $this->isolateContext(
                    array("allowIn" => true), "parseExpression"
                )) &&
                $this->scanner->consume(")") &&
                (
                    ($consequent = $this->parseStatement()) ||
                    (!$this->scanner->getStrictMode() &&
                    $consequent = $this->parseFunctionOrGeneratorDeclaration(
                        false, false, false
                    ))
                )
            ) {

                $node = $this->createNode("IfStatement", $token);
                $node->setTest($test);
                $node->setConsequent($consequent);

                if ($this->scanner->consume("else")) {
                    if (($alternate = $this->parseStatement()) ||
                        (!$this->scanner->getStrictMode() &&
                        $alternate = $this->parseFunctionOrGeneratorDeclaration(
                            false, false, false
                        ))
                    ) {
                        $node->setAlternate($alternate);
                        return $this->completeNode($node);
                    }
                } else {
                    return $this->completeNode($node);
                }
            }

            $this->error();
        }
        return null;
    }

    /**
     * Parses a try-catch statement
     *
     * @return Node\TryStatement|null
     */
    protected function parseTryStatement()
    {
        if ($token = $this->scanner->consume("try")) {

            if ($block = $this->parseBlock()) {

                $node = $this->createNode("TryStatement", $token);
                $node->setBlock($block);

                if ($handler = $this->parseCatch()) {
                    $node->setHandler($handler);
                }

                if ($finalizer = $this->parseFinally()) {
                    $node->setFinalizer($finalizer);
                }

                if ($handler || $finalizer) {
                    return $this->completeNode($node);
                }
            }

            $this->error();
        }
        return null;
    }

    /**
     * Parses the catch block of a try-catch statement
     *
     * @return Node\CatchClause|null
     */
    protected function parseCatch()
    {
        if ($token = $this->scanner->consume("catch")) {

            $node = $this->createNode("CatchClause", $token);

            if ($this->scanner->consume("(")) {
                if (!($param = $this->parseCatchParameter()) ||
                    !$this->scanner->consume(")")) {
                    $this->error();
                }
                $node->setParam($param);
            } elseif (!$this->features->optionalCatchBinding) {
                $this->error();
            }

            if (!($body = $this->parseBlock())) {
                $this->error();
            }

            $node->setBody($body);

            return $this->completeNode($node);
        }
        return null;
    }

    /**
     * Parses the catch parameter of a catch block in a try-catch statement
     *
     * @return Node\Node|null
     */
    protected function parseCatchParameter()
    {
        if ($param = $this->parseBindingIdentifier()) {
            return $param;
        } elseif ($param = $this->parseBindingPattern()) {
            return $param;
        }
        return null;
    }

    /**
     * Parses a finally block in a try-catch statement
     *
     * @return Node\BlockStatement|null
     */
    protected function parseFinally()
    {
        if ($this->scanner->consume("finally")) {

            if ($block = $this->parseBlock()) {
                return $block;
            }

            $this->error();
        }
        return null;
    }

    /**
     * Parses a continue statement
     *
     * @return Node\ContinueStatement|null
     */
    protected function parseContinueStatement()
    {
        if ($token = $this->scanner->consume("continue")) {

            if (!$this->context->inIteration) {
                $this->error("Illegal continue statement");
            }

            $node = $this->createNode("ContinueStatement", $token);

            if ($this->scanner->noLineTerminators() &&
                ($label = $this->parseIdentifier(static::$labelledIdentifier))
            ) {
                if (!in_array($label->getName(), $this->context->labels)) {
                    $this->error("Undefined label '" . $label->getName() . "'", $label->location->start);
                }
                $node->setLabel($label);
            }
            $this->assertEndOfStatement();

            return $this->completeNode($node);
        }
        return null;
    }

    /**
     * Parses a break statement
     *
     * @return Node\BreakStatement|null
     */
    protected function parseBreakStatement()
    {
        if ($token = $this->scanner->consume("break")) {

            $node = $this->createNode("BreakStatement", $token);

            if ($this->scanner->noLineTerminators() &&
                ($label = $this->parseIdentifier(static::$labelledIdentifier))) {
                if (!in_array($label->getName(), $this->context->labels)) {
                    $this->error("Undefined label '" . $label->getName() . "'", $label->location->start);
                }
                $node->setLabel($label);
            } elseif (!$this->context->inIteration &&
                !$this->context->inSwitch) {
                $this->error("Illegal break statement");
            }
            $this->assertEndOfStatement();

            return $this->completeNode($node);
        }
        return null;
    }

    /**
     * Parses a return statement
     *
     * @return Node\ReturnStatement|null
     */
    protected function parseReturnStatement()
    {
        if ($token = $this->scanner->consume("return")) {

            $node = $this->createNode("ReturnStatement", $token);

            if ($this->scanner->noLineTerminators()) {
                $argument = $this->isolateContext(
                    array("allowIn" => true), "parseExpression"
                );
                if ($argument) {
                    $node->setArgument($argument);
                }
            }

            $this->assertEndOfStatement();

            return $this->completeNode($node);
        }
        return null;
    }

    /**
     * Parses a labelled statement
     *
     * @return Node\LabeledStatement|null
     */
    protected function parseLabelledStatement()
    {
        if ($label = $this->parseIdentifier(static::$labelledIdentifier, ":")) {

            $this->scanner->consume(":");

            $name = $label->getName();
            if (in_array($name, $this->context->labels)) {
                $this->error("Label '$name' has already been declared", $label->location->start);
            }
            $labels = $this->context->labels;
            $labels[] = $name;
            //Only plain function declarations (no generators or async
            //functions) are allowed as labelled items
            if (($body = $this->isolateContext(array("labels" => $labels), "parseStatement")) ||
                ($body = $this->parseFunctionOrGeneratorDeclaration(false, false, false))) {

                //Labelled functions are not allowed in strict mode
                if ($body instanceof Node\FunctionDeclaration &&
                    $this->scanner->getStrictMode()) {
                    $this->error(
                        "Labelled functions are not allowed in strict mode"
                    );
                }

                $node = $this->createNode("LabeledStatement", $label);
                $node->setLabel($label);
                $node->setBody($body);
                return $this->completeNode($node);

            }

            $this->error();
        }
        return null;
    }

    /**
     * Parses a throw statement
     *
     * @return Node\ThrowStatement|null
     */
    protected function parseThrowStatement()
    {
        if ($token = $this->scanner->consume("throw")) {

            if ($this->scanner->noLineTerminators() &&
                ($argument = $this->isolateContext(
                    array("allowIn" => true), "parseExpression"
                ))
            ) {

                $this->assertEndOfStatement();
                $node = $this->createNode("ThrowStatement", $token);
                $node->setArgument($argument);
                return $this->completeNode($node);
            }

            $this->error();
        }
        return null;
    }

    /**
     * Parses a with statement
     *
     * @return Node\WithStatement|null
     */
    protected function parseWithStatement()
    {
        if ($token = $this->scanner->consume("with")) {

            //With statements are not allowed in strict mode, that includes
            //modules, class bodies and functions with "use strict"
            if ($this->scanner->getStrictMode()) {
                $this->error("With statement is not allowed in strict mode");
            }

            if ($this->scanner->consume("(") &&
                ($object = $this->isolateContext(
                    array("allowIn" => true), "parseExpression"
                )) &&
                $this->scanner->consume(")") &&
                $body = $this->parseStatement()
            ) {

                $node = $this->createNode("WithStatement", $token);
                $node->setObject($object);
                $node->setBody($body);
                return $this->completeNode($node);
            }

            $this->error();
        }
        return null;
    }

    /**
     * Parses a switch statement
     *
     * @return Node\SwitchStatement|null
     */
    protected function parseSwitchStatement()
    {
        if ($token = $this->scanner->consume("switch")) {

            if ($this->scanner->consume("(") &&
                ($discriminant = $this->isolateContext(
                    array("allowIn" => true), "parseExpression"
                )) &&
                $this->scanner->consume(")") &&
                ($cases = $this->isolateContext(
                    array("inSwitch" => true), "parseCaseBlock"
                )) !== null
            ) {

                $node = $this->createNode("SwitchStatement", $token);
                $node->setDiscriminant($discriminant);
                $node->setCases($cases);
                return $this->completeNode($node);
            }

            $this->error();
        }
        return null;
    }

    /**
     * Parses the content of a switch statement
     *
     * @return Node\SwitchCase[]|null
     */
    protected function parseCaseBlock()
    {
        if ($this->scanner->consume("{")) {

            $parsedCasesAll = array(
                $this->parseCaseClauses(),
                $this->parseDefaultClause(),
                $this->parseCaseClauses()
            );

            if ($this->scanner->consume("}")) {
                $cases = array();
                foreach ($parsedCasesAll as $parsedCases) {
                    if ($parsedCases) {
                        if (is_array($parsedCases)) {
                            $cases = array_merge($cases, $parsedCases);
                        } else {
                            $cases[] = $parsedCases;
                        }
                    }
                }
                return $cases;
            } elseif ($this->parseDefaultClause()) {
                $this->error(
                    "Multiple default clause in switch statement"
                );
            } else {
                $this->error();
            }
        }
        return null;
    }

    /**
     * Parses cases in a switch statement
     *
     * @return Node\SwitchCase[]|null
     */
    protected function parseCaseClauses()
    {
        $cases = array();
        while ($case = $this->parseCaseClause()) {
            $cases[] = $case;
        }
        return count($cases) ? $cases : null;
    }

    /**
     * Parses a case in a switch statement
     *
     * @return Node\SwitchCase|null
     */
    protected function parseCaseClause()
    {
        if ($token = $this->scanner->consume("case")) {

            if (($test = $this->isolateContext(
                    array("allowIn" => true), "parseExpression"
                )) &&
                $this->scanner->consume(":")
            ) {

                $node = $this->createNode("SwitchCase", $token);
                $node->setTest($test);

                if ($consequent = $this->parseSwitchClauseStatementList()) {
                    $node->setConsequent($consequent);
                }

                return $this->completeNode($node);
            }

            $this->error();
        }
        return null;
    }

    /**
     * Parses the statements of a case or default clause in a switch statement
     *
     * @return Node\Node[]|null
     */
    protected function parseSwitchClauseStatementList()
    {
        $statements = $this->parseStatementList();
        if ($statements) {
            //Using declarations cannot appear directly in case and default
            //clauses, but they are allowed inside blocks in those clauses
            foreach ($statements as $statement) {
                if ($statement instanceof Node\VariableDeclaration && (
                    $statement->getKind() === $statement::KIND_USING ||
                    $statement->getKind() === $statement::KIND_AWAIT_USING
                )) {
                    $this->error(
                        "A using declaration cannot appear directly in a case or default clause",
                        $statement->location->start
                    );
                }
            }
        }
        return $statements;
    }

    /**
     * Parses default case in a switch statement
     *
     * @return Node\SwitchCase|null
     */
    protected function parseDefaultClause()
    {
        if ($token = $this->scanner->consume("default")) {

            if ($this->scanner->consume(":")) {

                $node = $this->createNode("SwitchCase", $token);

                if ($consequent = $this->parseSwitchClauseStatementList()) {
                    $node->setConsequent($consequent);
                }

                return $this->completeNode($node);
            }

            $this->error();
        }
        return null;
    }

    /**
     * Parses an expression statement
     *
     * @return Node\ExpressionStatement|null
     */
    protected function parseExpressionStatement()
    {
        $lookaheadTokens = array("{", "function", "class", array("let", "["));
        if ($this->features->asyncAwait) {
            //The specification excludes only "async" followed by "function"
            //on the same line, any other "async" (arrow functions, calls,
            //identifiers) can start an expression statement
            $lookaheadTokens[] = array("async", "function");
        }
        if ((!$this->scanner->isBefore($lookaheadTokens, true) ||
            ($this->scanner->getToken()->value === "async" &&
            !$this->scanner->noLineTerminators(true))) &&
            $expression = $this->isolateContext(
                array("allowIn" => true), "parseExpression"
            )
        ) {

            $this->assertEndOfStatement();
            $node = $this->createNode("ExpressionStatement", $expression);
            $node->setExpression($expression);
            return $this->completeNode($node);
        }
        return null;
    }

    /**
     * Parses a do-while statement
     *
     * @return Node\DoWhileStatement|null
     */
    protected function parseDoWhileStatement()
    {
        if ($token = $this->scanner->consume("do")) {

            if (($body = $this->isolateContext(
                    array("inIteration" => true), "parseStatement"
                )) &&
                $this->scanner->consume("while") &&
                $this->scanner->consume("(") &&
                ($test = $this->isolateContext(
                    array("allowIn" => true), "parseExpression"
                )) &&
                $this->scanner->consume(")")
            ) {

                $node = $this->createNode("DoWhileStatement", $token);
                $node->setBody($body);
                $node->setTest($test);
                //The optional ";" that follows the statement is part of it
                $this->scanner->consume(";");
                return $this->completeNode($node);
            }

            $this->error();
        }
        return null;
    }

    /**
     * Parses a while statement
     *
     * @return Node\WhileStatement|null
     */
    protected function parseWhileStatement()
    {
        if ($token = $this->scanner->consume("while")) {

            if ($this->scanner->consume("(") &&
                ($test = $this->isolateContext(
                    array("allowIn" => true), "parseExpression"
                )) &&
                $this->scanner->consume(")") &&
                $body = $this->isolateContext(
                    array("inIteration" => true), "parseStatement"
                )
            ) {

                $node = $this->createNode("WhileStatement", $token);
                $node->setTest($test);
                $node->setBody($body);
                return $this->completeNode($node);
            }

            $this->error();
        }
        return null;
    }

    /**
     * Parses a for(var ...) statement
     *
     * @param Token $forToken Token that corresponds to the "for" keyword
     * @param bool  $hasAwait True if "for" is followed by "await"
     *
     * @return Node\Node|null
     */
    protected function parseForVarStatement($forToken, $hasAwait)
    {
        if (!($varToken = $this->scanner->consume("var"))) {
            return null;
        }

        //The declarations are parsed only once and the statement type is
        //decided by the token that follows them. Without "in" in the context
        //the initializers stop before "in", that the specification excludes
        //from for-in initializers too
        $decl = $this->isolateContext(
            array("allowIn" => false, "allowPattern" => true),
            "parseForDeclarationList"
        );
        if (!$decl) {
            $this->error();
        }

        $declaration = $this->createNode("VariableDeclaration", $varToken);
        $declaration->setKind($declaration::KIND_VAR);
        $declaration->setDeclarations($decl);
        $declaration = $this->completeNode($declaration);

        if ($this->isForInOfDeclaration($decl)) {

            //Only for-in statements allow an initializer, if the feature is
            //enabled and the binding is an identifier
            $init = $decl[0]->getInit();
            if (!$hasAwait && $this->scanner->consume("in")) {

                if ($init && (
                    !$this->features->forInInitializer ||
                    $decl[0]->getId()->getType() !== "Identifier"
                )) {
                    $this->error(
                        "Invalid for-in variable initializer",
                        $init->location->start
                    );
                }

                if ($init && $this->scanner->getStrictMode()) {
                    $this->error(
                        "For-in variable initializer not allowed in " .
                        "strict mode"
                    );
                }

                if (($right = $this->isolateContext(
                        array("allowIn" => true), "parseExpression"
                    )) &&
                    $this->scanner->consume(")") &&
                    $body = $this->isolateContext(
                        array("inIteration" => true), "parseStatement"
                    )
                ) {

                    $node = $this->createNode(
                        "ForInStatement", $forToken
                    );
                    $node->setLeft($declaration);
                    $node->setRight($right);
                    $node->setBody($body);
                    return $this->completeNode($node);
                }
            } elseif (!$init && $this->scanner->consume("of")) {

                if (($right = $this->isolateContext(
                        array("allowIn" => true), "parseAssignmentExpression"
                    )) &&
                    $this->scanner->consume(")") &&
                    $body = $this->isolateContext(
                        array("inIteration" => true), "parseStatement"
                    )
                ) {

                    $node = $this->createNode(
                        "ForOfStatement", $forToken
                    );
                    $node->setLeft($declaration);
                    $node->setRight($right);
                    $node->setBody($body);
                    return $this->completeNode($node);
                }
            }
        } elseif (!$hasAwait && $this->scanner->consume(";")) {

            $test = $this->isolateContext(
                array("allowIn" => true), "parseExpression"
            );

            if ($this->scanner->consume(";")) {

                $update = $this->isolateContext(
                    array("allowIn" => true), "parseExpression"
                );

                if ($this->scanner->consume(")") &&
                    $body = $this->isolateContext(
                        array("inIteration" => true), "parseStatement"
                    )
                ) {

                    $node = $this->createNode("ForStatement", $forToken);
                    $node->setInit($declaration);
                    $node->setTest($test);
                    $node->setUpdate($update);
                    $node->setBody($body);
                    return $this->completeNode($node);
                }
            }
        }

        $this->error();
    }

    /**
     * Parses a for(let ...) or for(const ...) statement
     *
     * @param Token $forToken Token that corresponds to the "for" keyword
     * @param bool  $hasAwait True if "for" is followed by "await"
     *
     * @return Node\Node|null
     */
    protected function parseForWithForDeclarationStatement($forToken, $hasAwait)
    {
        //The specification forbids a ForDeclaration that starts with "using of"
        //in for-of and for-in statements, so in that case "using" is the left
        //side expression (e.g. "for (using of x)"). Only a lexical declaration
        //is allowed, and it requires an initializer (e.g. "for (using of = x;;)").
        if ($this->scanner->isBefore(array(array("using", "of")), true)) {
            $state = $this->scanner->getState();
            $this->scanner->consumeToken();
            $this->scanner->consumeToken();
            $isDeclaration = $this->scanner->isBefore(array("="));
            $this->scanner->setState($state);
            if (!$isDeclaration) {
                return null;
            }
        }

        $init = $this->isolateContext(
            array("allowIn" => false, "inForLexDeclaration" => true),
            "parseLexicalDeclaration", array(true)
        );
        if (!$init) {
            return null;
        }

        $declarations = $init->getDeclarations();
        if ($this->isForInOfDeclaration($declarations)) {

            //Lexical declarations in for-in and for-of statements can't have
            //an initializer
            if ($declarations[0]->getInit()) {
                $this->error();
            }

            if (!$hasAwait && $this->scanner->consume("in")) {

                //Using declarations are not allowed in for-in statements
                $initKind = $init->getKind();
                if ($initKind === $init::KIND_USING || $initKind === $init::KIND_AWAIT_USING) {
                    $this->error(
                        "Using declarations are not allowed in for-in statements",
                        $init->location->start
                    );
                }

                if (($right = $this->isolateContext(
                        array("allowIn" => true), "parseExpression"
                    )) &&
                    $this->scanner->consume(")") &&
                    $body = $this->isolateContext(
                        array("inIteration" => true), "parseStatement"
                    )
                ) {

                    $node = $this->createNode("ForInStatement", $forToken);
                    $node->setLeft($init);
                    $node->setRight($right);
                    $node->setBody($body);
                    return $this->completeNode($node);
                }
            } elseif ($this->scanner->consume("of")) {
                if (($right = $this->isolateContext(
                        array("allowIn" => true), "parseAssignmentExpression"
                    )) &&
                    $this->scanner->consume(")") &&
                    $body = $this->isolateContext(
                        array("inIteration" => true), "parseStatement"
                    )
                ) {

                    $node = $this->createNode("ForOfStatement", $forToken);
                    $node->setLeft($init);
                    $node->setRight($right);
                    $node->setBody($body);
                    return $this->completeNode($node);
                }
            }
        } elseif (!$hasAwait) {

            $test = $this->isolateContext(
                array("allowIn" => true), "parseExpression"
            );
            if ($this->scanner->consume(";")) {

                $update = $this->isolateContext(
                    array("allowIn" => true), "parseExpression"
                );

                if ($this->scanner->consume(")") &&
                    $body = $this->isolateContext(
                        array("inIteration" => true), "parseStatement"
                    )
                ) {

                    $node = $this->createNode("ForStatement", $forToken);
                    $node->setInit($init);
                    $node->setTest($test);
                    $node->setUpdate($update);
                    $node->setBody($body);
                    return $this->completeNode($node);
                }
            }
        }

        $this->error();
    }

    /**
     * Parses a for statement that does not start with a declaration
     *
     * @param Token $forToken Token that corresponds to the "for" keyword
     * @param bool  $hasAwait True if "for" is followed by "await"
     *
     * @return Node\Node|null
     */
    protected function parseForNoDeclarationStatement($forToken, $hasAwait)
    {
        $notBeforeSB = !$this->scanner->isBefore(array(array("let", "[")), true);
        //for-of can't start with "let" or "async of", for-await-of excludes
        //only "let"
        $forbiddenOfStart = $hasAwait ? array("let") : array("let", array("async", "of"));
        $beforeForbiddenOfStart = $this->scanner->isBefore($forbiddenOfStart, true);

        //The head is parsed only once as an expression: if it's followed by
        //";" it's the init of a for(;;) statement, otherwise it must be the
        //left side of a for-in or for-of statement. Without "in" in the
        //context the expression stops before "in" and "of", that can't be
        //part of a left-hand side expression
        $init = null;
        if (!$hasAwait && $notBeforeSB) {
            $init = $this->isolateContext(
                array("allowIn" => false), "parseExpression"
            );

            if ($this->scanner->consume(";")) {

                $test = $this->isolateContext(
                    array("allowIn" => true), "parseExpression"
                );

                if ($this->scanner->consume(";")) {

                    $update = $this->isolateContext(
                        array("allowIn" => true), "parseExpression"
                    );

                    if ($this->scanner->consume(")") &&
                        $body = $this->isolateContext(
                            array("inIteration" => true), "parseStatement"
                        )
                    ) {

                        $node = $this->createNode("ForStatement", $forToken);
                        $node->setInit($init);
                        $node->setTest($test);
                        $node->setUpdate($update);
                        $node->setBody($body);
                        return $this->completeNode($node);
                    }
                }

                $this->error();
            }
        }

        if (!$init || $this->scanner->isBefore(array("in", "of"))) {

            //expressionToPattern accepts only patterns and simple targets, but
            //it converts assignments to patterns with a default value, so they
            //must be rejected here
            if ($init instanceof Node\AssignmentExpression) {
                $this->error(
                    "Invalid left-hand side in for-in or for-of statement",
                    $init->location->start
                );
            }

            $left = $init ?: $this->parseLeftHandSideExpression();
            if (!$left) {
                $this->error();
            }

            if ($left->getType() === "ChainExpression") {
                $this->error(
                    "Optional chain can't appear in left-hand side"
                );
            }

            $left = $this->expressionToPattern($left);

            if (!$hasAwait && $notBeforeSB && $this->scanner->consume("in")) {

                if (($right = $this->isolateContext(
                        array("allowIn" => true), "parseExpression"
                    )) &&
                    $this->scanner->consume(")") &&
                    $body = $this->isolateContext(
                        array("inIteration" => true), "parseStatement"
                    )
                ) {

                    $node = $this->createNode("ForInStatement", $forToken);
                    $node->setLeft($left);
                    $node->setRight($right);
                    $node->setBody($body);
                    return $this->completeNode($node);
                }
            } elseif (!$beforeForbiddenOfStart && $this->scanner->consume("of")) {

                if (($right = $this->isolateContext(
                        array("allowIn" => true),
                        "parseAssignmentExpression"
                    )) &&
                    $this->scanner->consume(")") &&
                    $body = $this->isolateContext(
                        array("inIteration" => true), "parseStatement"
                    )
                ) {

                    $node = $this->createNode("ForOfStatement", $forToken);
                    $node->setLeft($left);
                    $node->setRight($right);
                    $node->setBody($body);
                    return $this->completeNode($node);
                }
            }
        }

        $this->error();
    }

    /**
     * Parses do-while, while, for, for-in and for-of statements
     *
     * @return Node\Node|null
     */
    protected function parseIterationStatement()
    {
        if ($node = $this->parseWhileStatement()) {
            return $node;
        } elseif ($node = $this->parseDoWhileStatement()) {
            return $node;
        } elseif ($startForToken = $this->scanner->consume("for")) {

            $forAwait = false;
            if ($this->features->asyncIterationGenerators &&
                $this->context->allowAwait &&
                $this->scanner->consume("await")
            ) {
                $forAwait = true;
            }

            if ($this->scanner->consume("(") && (
                ($node = $this->parseForVarStatement($startForToken, $forAwait)) ||
                ($node = $this->parseForWithForDeclarationStatement($startForToken, $forAwait)) ||
                ($node = $this->parseForNoDeclarationStatement($startForToken, $forAwait)))
            ) {
                if ($forAwait) {
                    if (!$node instanceof Node\ForOfStatement) {
                        $this->error(
                            "Async iteration is allowed only with for-of statements",
                            $startForToken->location->start
                        );
                    }
                    $node->setAwait(true);
                }
                return $node;
            }

            $this->error();
        }

        return null;
    }

    /**
     * Checks if an async function can start from the current position. Returns
     * the async token or null if not found
     *
     * @param bool $checkFn If false it won't check if the async keyword is
     *                      followed by "function"
     *
     * @return Token
     */
    protected function checkAsyncFunctionStart($checkFn = true)
    {
        return ($asyncToken = $this->scanner->getToken()) &&
        $asyncToken->value === "async" &&
        (
            !$checkFn ||
            (($nextToken = $this->scanner->getNextToken()) &&
                $nextToken->value === "function")
        ) &&
        $this->scanner->noLineTerminators(true) ?
            $asyncToken :
            null;
    }

    /**
     * Parses function or generator declaration
     *
     * @param bool $default        Default mode
     * @param bool $allowGenerator True to allow parsing of generators
     * @param bool $allowAsync     True to allow parsing of async functions
     *
     * @return Node\FunctionDeclaration|null
     */
    protected function parseFunctionOrGeneratorDeclaration(
        $default = false, $allowGenerator = true, $allowAsync = true
    ) {
        $async = null;
        if ($allowAsync && $this->features->asyncAwait &&
            ($async = $this->checkAsyncFunctionStart())) {
            $this->scanner->consumeToken();
            if (!$this->features->asyncIterationGenerators) {
                $allowGenerator = false;
            }
        }
        if ($token = $this->scanner->consume("function")) {

            $generator = $allowGenerator && $this->scanner->consume("*");
            $id = $this->parseBindingIdentifier();

            $flags = array(null, "allowNewTarget" => true);
            if ($generator) {
                $flags["allowYield"] = true;
            }
            if ($async) {
                $flags["allowAwait"] = true;
            }

            if (($default || $id) &&
                $this->scanner->consume("(") &&
                ($params = $this->isolateContext(
                    $flags,
                    "parseFormalParameterList"
                )) !== null &&
                $this->scanner->consume(")") &&
                ($tokenBodyStart = $this->scanner->consume("{")) &&
                (($body = $this->isolateContext(
                        $flags,
                        "parseFunctionBody"
                    )) || true) &&
                $this->scanner->consume("}")
            ) {

                $body->location->start = $tokenBodyStart->location->start;
                $body->location->end = $this->scanner->getPosition();
                $node = $this->createNode(
                    "FunctionDeclaration",
                    $async ?: $token
                );
                if ($id) {
                    $node->setId($id);
                }
                $node->setParams($params);
                $node->setBody($body);
                $node->setGenerator($generator);
                $node->setAsync((bool) $async);
                return $this->completeNode($node);
            }

            $this->error();
        }
        return null;
    }

    /**
     * Parses function or generator expression
     *
     * @return Node\FunctionExpression|null
     */
    protected function parseFunctionOrGeneratorExpression()
    {
        $allowGenerator = true;
        $async = false;
        if ($this->features->asyncAwait &&
            ($async = $this->checkAsyncFunctionStart())) {
            $this->scanner->consumeToken();
            if (!$this->features->asyncIterationGenerators) {
                $allowGenerator = false;
            }
        }
        if ($token = $this->scanner->consume("function")) {

            $generator = $allowGenerator && $this->scanner->consume("*");

            $flags = array(null, "allowNewTarget" => true);
            if ($generator) {
                $flags["allowYield"] = true;
            }
            if ($async) {
                $flags["allowAwait"] = true;
            }

            $id = $this->isolateContext($flags, "parseBindingIdentifier");

            if ($this->scanner->consume("(") &&
                ($params = $this->isolateContext(
                    $flags,
                    "parseFormalParameterList"
                )) !== null &&
                $this->scanner->consume(")") &&
                ($tokenBodyStart = $this->scanner->consume("{")) &&
                (($body = $this->isolateContext(
                        $flags,
                        "parseFunctionBody"
                    )) || true) &&
                $this->scanner->consume("}")
            ) {

                $body->location->start = $tokenBodyStart->location->start;
                $body->location->end = $this->scanner->getPosition();
                $node = $this->createNode(
                    "FunctionExpression",
                    $async ?: $token
                );
                $node->setId($id);
                $node->setParams($params);
                $node->setBody($body);
                $node->setGenerator($generator);
                $node->setAsync((bool) $async);
                return $this->completeNode($node);
            }

            $this->error();
        }
        return null;
    }

    /**
     * Parses yield statement
     *
     * @return Node\YieldExpression|null
     */
    protected function parseYieldExpression()
    {
        if ($token = $this->scanner->consume("yield")) {

            //Generator parameters can't contain yield expressions
            if ($this->context->inFormalParameters) {
                $this->error(
                    "Yield expressions are not allowed in formal parameters",
                    $token->location->start
                );
            }

            $node = $this->createNode("YieldExpression", $token);
            $this->lastYieldOrAwait = $node;
            if ($this->scanner->noLineTerminators()) {

                $delegate = $this->scanner->consume("*");
                $argument = $this->isolateContext(
                    array("allowYield" => true), "parseAssignmentExpression"
                );
                if ($argument) {
                    $node->setArgument($argument);
                    $node->setDelegate($delegate);
                } elseif ($delegate) {
                    //A delegating yield requires an argument
                    $this->error();
                }
            }

            return $this->completeNode($node);
        }
        return null;
    }

    /**
     * Parses a parameter list
     *
     * @return Node\Node[]|null
     */
    protected function parseFormalParameterList()
    {
        $hasComma = false;
        $list = array();
        //Parameters are parsed in a context that marks them as formal
        //parameters, so that yield and await expressions can be rejected
        $flags = array("inFormalParameters" => true);
        while (
            ($param = $this->isolateContext($flags, "parseBindingRestElement")) ||
            $param = $this->isolateContext($flags, "parseBindingElement")
        ) {
            $hasComma = false;
            $list[] = $param;
            if ($param->getType() === "RestElement") {
                break;
            } elseif ($this->scanner->consume(",")) {
                $hasComma = true;
            } else {
                break;
            }
        }
        //Check if it ends with a comma, then check if the comma is a trailing comma,
        //in that case throw an error if the trailing comma feature is not enabled
        if ($hasComma &&
            !$this->features->trailingCommaFunctionCallDeclaration) {
            $token = $this->scanner->getToken();
            if ($token && $token->value === ")") {
                $this->error();
            }
        }
        return $list;
    }

    /**
     * Parses a function body
     *
     * @return Node\BlockStatement[]|null
     */
    protected function parseFunctionBody()
    {
        //Yield and await expressions in the body don't belong to the
        //parameters of an enclosing arrow function
        $prevYieldOrAwait = $this->lastYieldOrAwait;
        $body = $this->isolateContext(
            array(
                "allowReturn" => true,
                "inSwitch" => false,
                "inIteration" => false,
                "inBlock" => true
            ),
            "parseStatementList",
            array(true)
        );
        $this->lastYieldOrAwait = $prevYieldOrAwait;
        $node = $this->createNode(
            "BlockStatement", $body ?: $this->scanner->getPosition()
        );
        if ($body) {
            $node->setBody($body);
        }
        return $this->completeNode($node);
    }

    /**
     * Parses a class declaration
     *
     * @param bool $default Default mode
     *
     * @return Node\ClassDeclaration|null
     */
    protected function parseClassDeclaration($default = false)
    {
        if ($token = $this->scanner->consume("class")) {

            //Class declarations are strict mode by default
            $prevStrict = $this->scanner->getStrictMode();
            $this->scanner->setStrictMode(true);

            $id = $this->parseBindingIdentifier();
            if (($default || $id) &&
                $tail = $this->parseClassTail()
            ) {

                $node = $this->createNode("ClassDeclaration", $token);
                if ($id) {
                    $node->setId($id);
                }
                if ($tail[0]) {
                    $node->setSuperClass($tail[0]);
                }
                $node->setBody($tail[1]);
                $this->scanner->setStrictMode($prevStrict);
                return $this->completeNode($node);
            }

            $this->error();
        }
        return null;
    }

    /**
     * Parses a class expression
     *
     * @return Node\ClassExpression|null
     */
    protected function parseClassExpression()
    {
        if ($token = $this->scanner->consume("class")) {

            //Class expressions are strict mode by default
            $prevStrict = $this->scanner->getStrictMode();
            $this->scanner->setStrictMode(true);

            $id = $this->parseBindingIdentifier();
            $tail = $this->parseClassTail();
            $node = $this->createNode("ClassExpression", $token);
            if ($id) {
                $node->setId($id);
            }
            if ($tail[0]) {
                $node->setSuperClass($tail[0]);
            }
            $node->setBody($tail[1]);
            $this->scanner->setStrictMode($prevStrict);
            return $this->completeNode($node);
        }
        return null;
    }

    /**
     * Parses the code that comes after the class keyword and class name. The
     * return value is an array where the first item is the extended class, if
     * any, and the second value is the class body
     *
     * @return array|null
     */
    protected function parseClassTail()
    {
        $heritage = $this->parseClassHeritage();
        if ($token = $this->scanner->consume("{")) {

            //InDerivedClass flag will be true if the class extends something
            $body = $this->isolateContext(
                array("inDerivedClass" => $heritage != null), "parseClassBody"
            );
            if ($this->scanner->consume("}")) {
                $body->location->start = $token->location->start;
                $body->location->end = $this->scanner->getPosition();
                return array($heritage, $body);
            }
        }
        $this->error();
    }

    /**
     * Parses the class extends part
     *
     * @return Node\Node|null
     */
    protected function parseClassHeritage()
    {
        if ($this->scanner->consume("extends")) {

            if ($superClass = $this->parseLeftHandSideExpression()) {
                return $superClass;
            }

            $this->error();
        }
        return null;
    }

    /**
     * Parses the class body
     *
     * @return Node\ClassBody|null
     */
    protected function parseClassBody()
    {
        $body = $this->parseClassElementList();
        $node = $this->createNode(
            "ClassBody", $body ?: $this->scanner->getPosition()
        );
        if ($body) {
            $node->setBody($body);
        }
        return $this->completeNode($node);
    }

    /**
     * Parses class elements list
     *
     * @return Node\MethodDefinition[]|null
     */
    protected function parseClassElementList()
    {
        $items = array();
        $hasConstructor = false;
        while ($item = $this->parseClassElement()) {
            if ($item !== true) {
                //A class can't define more than one constructor
                if ($item instanceof Node\MethodDefinition &&
                    $item->getKind() === Node\MethodDefinition::KIND_CONSTRUCTOR
                ) {
                    if ($hasConstructor) {
                        $this->error(
                            "A class may only have one constructor",
                            $item->location->start
                        );
                    }
                    $hasConstructor = true;
                }
                $items[] = $item;
            }
        }
        return count($items) ? $items : null;
    }

    /**
     * Parses a class elements
     *
     * @return Node\MethodDefinition|Node\PropertyDefinition|Node\StaticBlock|bool|null
     */
    protected function parseClassElement()
    {
        if ($this->scanner->consume(";")) {
            return true;
        }
        if ($this->features->classStaticBlock &&
            $this->scanner->isBefore(array(array("static", "{")), true)
        ) {
            return $this->parseClassStaticBlock();
        }
        $staticToken = null;
        $state = $this->scanner->getState();
        //This code handles the case where "static" is the method name
        if (!$this->scanner->isBefore(array(array("static", "(")), true)) {
            $staticToken = $this->scanner->consume("static");
        }
        $static = $staticToken !== null;
        //If the element is not a method, parseMethodDefinition returns the
        //name it has already parsed, if any, that becomes the field name
        $def = $this->parseMethodDefinition(true, $static, $name);
        if (!$def && $this->features->classFields) {
            if (!($def = $this->parseFieldDefinition($static, $name)) && $staticToken) {
                //Handle the case when "static" is the field name
                $this->scanner->setState($state);
                return $this->parseFieldDefinition();
            }
        } elseif (!$def && $name) {
            //A name that does not start a method, without class fields
            $this->error();
        }

        if ($def && $staticToken) {
            $def->setStatic(true);
            $def->location->start = $staticToken->location->start;
        } elseif ($staticToken) {
            $this->error();
        }
        return $def;
    }

    /**
     * Throws an error if at least one of the given declarations has no
     * initalizer
     *
     * @param Node\VariableDeclarator[]  $declarations  Declarations to check
     * @param string  $varType  Variable type to include in the error message
     */
    protected function checkMandatoryInitializers($declarations, $varType)
    {
        foreach ($declarations as $dec) {
            if (!$dec->getInit()) {
                $this->error("Missing initializer in $varType declaration");
            }
        }
    }

    /**
     * Returns the identifiers bound by a binding identifier or a binding
     * pattern (BoundNames in the specification). Default values and computed
     * keys are not visited since they do not bind names.
     *
     * @param Node\Node|null $node   Binding identifier or pattern
     * @param bool           $assert If true, throws an error if the node is
     *                               not a valid binding target, for patterns
     *                               converted from expressions (e.g. arrow
     *                               function parameters)
     *
     * @return Node\Identifier[]
     *
     * @throws Exception
     */
    protected function getBoundIdentifiers($node, $assert = false)
    {
        $ids = array();
        $this->collectBoundIdentifiers($node, $assert, $ids);
        return $ids;
    }

    /**
     * Appends to the given array the identifiers bound by a binding
     * identifier or pattern. The array is passed by reference, so that
     * patterns with many elements don't copy it for every element.
     *
     * @param Node\Node|null    $node   Binding identifier or pattern
     * @param bool              $assert See getBoundIdentifiers
     * @param Node\Identifier[] $ids    Array of identifiers to fill
     *
     * @throws Exception
     */
    protected function collectBoundIdentifiers($node, $assert, &$ids)
    {
        if ($node instanceof Node\Identifier) {
            if ($assert) {
                if (isset($this->parenthesizedTargets[$node->location->start->getIndex()])) {
                    $this->error("Invalid binding target", $node->location->start);
                }
                $this->checkStrictBindingName($node);
            }
            $ids[] = $node;
            return;
        }
        $children = array();
        if ($node instanceof Node\ArrayPattern) {
            $children = $node->getElements();
        } elseif ($node instanceof Node\ObjectPattern) {
            foreach ($node->getProperties() as $prop) {
                $children[] = $prop instanceof Node\Property ? $prop->getValue() : $prop;
            }
        } elseif ($node instanceof Node\AssignmentPattern) {
            $children[] = $node->getLeft();
        } elseif ($node instanceof Node\RestElement) {
            $children[] = $node->getArgument();
        } elseif ($assert && $node) {
            //Member expressions are valid assignment targets but not valid
            //binding targets
            $this->error("Invalid binding target", $node->location->start);
        }
        foreach ($children as $child) {
            $this->collectBoundIdentifiers($child, $assert, $ids);
        }
    }

    /**
     * Throws an error if one of the given lexical declarations binds the
     * name "let"
     *
     * @param Node\VariableDeclarator[]  $declarations  Declarations to check
     */
    protected function checkLexicallyBoundNames($declarations)
    {
        foreach ($declarations as $dec) {
            foreach ($this->getBoundIdentifiers($dec->getId()) as $id) {
                // "let" is a valid identifier in non-strict mode, but it can
                // never be bound by let, const and using declarations
                if ($id->getName() === "let") {
                    $this->error(
                        "let is disallowed as a lexically bound name",
                        $id->location->start
                    );
                }
            }
        }
    }

    /**
     * Checks if the declarations parsed in the head of a for statement are
     * the left side of a for-in or for-of statement, that is a single
     * declaration followed by "in" or "of"
     *
     * @param Node\VariableDeclarator[] $declarations Declarations
     *
     * @return bool
     */
    protected function isForInOfDeclaration($declarations)
    {
        return count($declarations) === 1 &&
            $this->scanner->isBefore(array("in", "of"));
    }

    /**
     * Parses a let or const declaration
     *
     * @param bool $inForInit True if the declaration is the initialization
     *                        of a for statement
     *
     * @return Node\VariableDeclaration|null
     */
    protected function parseLexicalDeclaration($inForInit = false)
    {
        $state = $this->scanner->getState();
        if ($token = $this->scanner->consumeOneOf(array("let", "const"))) {

            $next = $this->scanner->getToken();
            $declarations = $this->isolateContext(
                array("allowPattern" => true),
                $inForInit ? "parseForDeclarationList" : "parseVariableDeclarationList"
            );

            if ($declarations) {
                $this->checkLexicallyBoundNames($declarations);

                //In the head of a for statement a single declaration followed
                //by "in" or "of" is the left side of a for-in or for-of
                //statement: the caller checks it
                if ($inForInit && $this->isForInOfDeclaration($declarations)) {
                    $node = $this->createNode("VariableDeclaration", $token);
                    $node->setKind($token->value);
                    $node->setDeclarations($declarations);
                    return $this->completeNode($node);
                }

                // "const" requires that all declarations have an initializer
                if ($token->value === "const") {
                    $this->checkMandatoryInitializers($declarations, "const");
                }

                //In the head of a for statement the ";" is not part of the declaration
                $endPos = $inForInit ? $this->scanner->getPosition() : null;
                $this->assertEndOfStatement($inForInit);
                $node = $this->createNode("VariableDeclaration", $token);
                $node->setKind($token->value);
                $node->setDeclarations($declarations);
                return $this->completeNode($node, $endPos);
            }

            // "let" can be used as variable name in non-strict mode, but not
            // if it's followed by "yield" or "await", that are always parsed
            // as binding identifiers, even where they are reserved, or by "{"
            // or "[", that can only start a binding pattern: in these cases
            // this is an invalid declaration and not a "let" expression
            // statement terminated by automatic semicolon insertion
            if ($this->scanner->getStrictMode() || $token->value !== "let" ||
                ($next && (
                    isset($this->contextKeywords[$next->value]) ||
                    ($next->type === Token::TYPE_PUNCTUATOR &&
                    ($next->value === "{" || $next->value === "["))
                ))
            ) {
                $this->error();
            } else {
                $this->scanner->setState($state);
            }
        } elseif ($declaration = $this->parseUsingOrAwaitUsingDeclaration($inForInit)) {
            return $declaration;
        }
        return null;
    }

    /**
     * Parses a "using" or "await using" declaration
     *
     * @param bool $inForInit True if the declaration is the initialization
     *                        of a for statement
     *
     * @return Node\VariableDeclaration|null
     */
    protected function parseUsingOrAwaitUsingDeclaration($inForInit = false)
    {
        $state = $this->scanner->getState();
        $token = $this->scanner->getToken();
        if ($this->features->explicitResourceManagement &&
            $token &&
            ($token->value == "using" || ($this->context->allowAwait && $token->value == "await"))) {

            $this->scanner->consumeToken();
            if ($this->scanner->noLineTerminators() &&
                ($token->value == "using" || ($this->scanner->consume("using") && $this->scanner->noLineTerminators()))) {

                $declarations = $this->isolateContext(
                    array("allowPattern" => false),
                    $inForInit ? "parseForDeclarationList" : "parseVariableDeclarationList"
                );

                if ($declarations) {
                    $this->checkLexicallyBoundNames($declarations);
                    $kind = $token->value == "using" ? Node\VariableDeclaration::KIND_USING : Node\VariableDeclaration::KIND_AWAIT_USING;

                    //Left side of a for-in or for-of statement, see
                    //parseLexicalDeclaration
                    if ($inForInit && $this->isForInOfDeclaration($declarations)) {
                        $node = $this->createNode("VariableDeclaration", $token);
                        $node->setKind($kind);
                        $node->setDeclarations($declarations);
                        return $this->completeNode($node);
                    }

                    $this->checkMandatoryInitializers($declarations, "using");

                    if ($this->sourceType === \Peast\Peast::SOURCE_TYPE_SCRIPT &&
                        !$this->context->inBlock &&
                        !$this->context->inForLexDeclaration) {
                        $this->error("A using declaration can appear only inside blocks in script code");
                    }

                    //In the head of a for statement the ";" is not part of the declaration
                    $endPos = $inForInit ? $this->scanner->getPosition() : null;
                    $this->assertEndOfStatement($inForInit);
                    $node = $this->createNode("VariableDeclaration", $token);
                    $node->setKind($kind);
                    $node->setDeclarations($declarations);
                    return $this->completeNode($node, $endPos);
                }
            }
            $this->scanner->setState($state);
        }
        return null;
    }

    /**
     * Parses a var declaration
     *
     * @return Node\VariableDeclaration|null
     */
    protected function parseVariableStatement()
    {
        if ($token = $this->scanner->consume("var")) {

            $declarations = $this->isolateContext(
                array("allowIn" => true, "allowPattern" => true), "parseVariableDeclarationList"
            );
            if ($declarations) {
                $this->assertEndOfStatement();
                $node = $this->createNode("VariableDeclaration", $token);
                $node->setKind($node::KIND_VAR);
                $node->setDeclarations($declarations);
                return $this->completeNode($node);
            }

            $this->error();
        }
        return null;
    }

    /**
     * Parses an variable declarations
     *
     * @return Node\VariableDeclarator[]|null
     */
    protected function parseVariableDeclarationList()
    {
        return $this->charSeparatedListOf(
            "parseVariableDeclaration"
        );
    }

    /**
     * Parses the declarations in the head of a for statement. The list is
     * parsed only once for every kind of for statement: a single declaration
     * followed by "in" or "of" is the left side of a for-in or for-of
     * statement, so it can be a pattern without initializer, otherwise the
     * list is the init of a for(;;) statement. The caller checks the rest
     *
     * @return Node\VariableDeclarator[]|null
     */
    protected function parseForDeclarationList()
    {
        if (!($first = $this->parseVariableDeclaration(true))) {
            return null;
        }
        $list = array($first);
        if ($this->scanner->consume(",")) {
            if (!($others = $this->parseVariableDeclarationList())) {
                $this->error();
            }
            $list = array_merge($list, $others);
        }
        //Outside for-in and for-of statements patterns require an initializer
        if (!$first->getInit() &&
            $first->getId()->getType() !== "Identifier" &&
            (count($list) > 1 || !$this->scanner->isBefore(array("in", "of")))
        ) {
            $this->error(
                "Missing initializer in destructuring declaration",
                $first->location->end
            );
        }
        return $list;
    }

    /**
     * Parses a variable declarations
     *
     * @param bool $patternWithoutInit True to accept a binding pattern
     *                                 without initializer, as in the left
     *                                 side of for-in and for-of statements
     *
     * @return Node\VariableDeclarator|null
     */
    protected function parseVariableDeclaration($patternWithoutInit = false)
    {
        if ($id = $this->parseBindingIdentifier()) {

            $node = $this->createNode("VariableDeclarator", $id);
            $node->setId($id);
            if ($init = $this->parseInitializer()) {
                $node->setInit($init);
            }
            return $this->completeNode($node);

        } elseif ($this->context->allowPattern &&
            ($id = $this->parseBindingPattern())) {

            $init = $this->parseInitializer();
            if ($init || $patternWithoutInit) {
                $node = $this->createNode("VariableDeclarator", $id);
                $node->setId($id);
                if ($init) {
                    $node->setInit($init);
                }
                return $this->completeNode($node);
            }

        }
        return null;
    }

    /**
     * Parses a module item
     *
     * @return Node\Node|null
     */
    protected function parseModuleItem()
    {
        if ($item = $this->parseImportDeclaration()) {
            return $item;
        } elseif ($item = $this->parseExportDeclaration()) {
            return $item;
        } elseif (
            $item = $this->isolateContext(
                array(
                    "allowYield" => false,
                    "allowReturn" => false,
                    "allowAwait" => $this->features->topLevelAwait
                ),
                "parseStatementListItem"
            )
        ) {
            return $item;
        }
        return null;
    }

    /**
     * Parses the from keyword and the following string in import and export
     * declarations
     *
     * @return Node\StringLiteral|null
     */
    protected function parseFromClause()
    {
        if ($this->scanner->consume("from")) {
            if ($spec = $this->parseStringLiteral()) {
                return $spec;
            }
            $this->error();
        }
        return null;
    }

    /**
     * Parses an export declaration
     *
     * @return Node\ModuleDeclaration|null
     */
    protected function parseExportDeclaration()
    {
        if ($token = $this->scanner->consume("export")) {

            if ($this->scanner->consume("*")) {

                $exported = null;
                if ($this->features->exportedNameInExportAll &&
                    $this->scanner->consume("as")) {
                    $exported = $this->parseModuleExportName();
                    if (!$exported) {
                        $this->error();
                    }
                }

                if ($source = $this->parseFromClause()) {
                    $node = $this->createNode("ExportAllDeclaration", $token);
                    $node->setSource($source);
                    $node->setExported($exported);
                    if ($this->features->importAttributes &&
                        ($attrs = $this->parseWithClause())) {
                        $node->setAttributes($attrs);
                    }
                    $this->assertEndOfStatement();
                    return $this->completeNode($node);
                }

            } elseif ($this->scanner->consume("default")) {
                $lookaheadTokens = array("function", "class");
                if ($this->features->asyncAwait) {
                    //The specification excludes only "async" followed by
                    //"function" on the same line, any other "async" (arrow
                    //functions, calls, identifiers) can start the expression
                    $lookaheadTokens[] = array("async", "function");
                }
                if (($declaration = $this->isolateContext(
                        array("allowAwait" => $this->features->topLevelAwait),
                        "parseFunctionOrGeneratorDeclaration",
                        array(true)
                    )) ||
                    ($declaration = $this->isolateContext(
                        array("allowAwait" => $this->features->topLevelAwait),
                        "parseClassDeclaration",
                        array(true)
                    ))
                ) {

                    $node = $this->createNode("ExportDefaultDeclaration", $token);
                    $node->setDeclaration($declaration);
                    return $this->completeNode($node);

                } elseif ((!$this->scanner->isBefore(
                        $lookaheadTokens,
                        $this->features->asyncAwait
                    ) || (
                        $this->scanner->getToken()->value === "async" &&
                        !$this->scanner->noLineTerminators(true)
                    )) &&
                    ($declaration = $this->isolateContext(
                        array("allowIn" => true, "allowAwait" => $this->features->topLevelAwait),
                        "parseAssignmentExpression"
                    ))
                ) {

                    $this->assertEndOfStatement();
                    $node = $this->createNode(
                        "ExportDefaultDeclaration", $token
                    );
                    $node->setDeclaration($declaration);
                    return $this->completeNode($node);
                }

            } elseif (($specifiers = $this->parseExportClause()) !== null) {

                $node = $this->createNode("ExportNamedDeclaration", $token);
                $node->setSpecifiers($specifiers);
                if ($source = $this->parseFromClause()) {
                    $node->setSource($source);
                    if ($this->features->importAttributes &&
                        ($attrs = $this->parseWithClause())) {
                        $node->setAttributes($attrs);
                    }
                } else {
                    $this->checkLocalExportNames($specifiers);
                }
                $this->assertEndOfStatement();
                return $this->completeNode($node);

            } else {

                $dec = $this->isolateContext(
                    array("allowAwait" => $this->features->topLevelAwait),
                    "parseVariableStatement"
                );

                if (!$dec && !$this->scanner->isBefore(array("using", "await"))) {
                    $dec = $this->isolateContext(
                        array("allowAwait" => $this->features->topLevelAwait),
                        "parseDeclaration"
                    );
                }

                if ($dec) {
                    $node = $this->createNode("ExportNamedDeclaration", $token);
                    $node->setDeclaration($dec);
                    return $this->completeNode($node);
                }
            }

            $this->error();
        }
        return null;
    }

    /**
     * Checks that the local names of export specifiers without a source are
     * references to bindings: string literals and reserved words, that are
     * valid only when exporting from another module, are not allowed
     *
     * @param Node\ExportSpecifier[] $specifiers Export specifiers
     *
     * @return void
     */
    protected function checkLocalExportNames($specifiers)
    {
        foreach ($specifiers as $spec) {
            $local = $spec->getLocal();
            //Modules are always strict, so the type returned for the name
            //includes strict mode reserved words. Await is not in the list
            //when async/await is enabled, but it's reserved in modules
            if ($local->getType() !== "Identifier" ||
                $local->getName() === "await" ||
                $this->scanner->getIdentifierNameType($local->getName()) !==
                    Token::TYPE_IDENTIFIER
            ) {
                $this->error(
                    "Invalid local export name", $local->location->start
                );
            }
        }
    }

    /**
     * Parses an export clause
     *
     * @return Node\ExportSpecifier[]|null
     */
    protected function parseExportClause()
    {
        if ($this->scanner->consume("{")) {

            $list = array();
            while ($spec = $this->parseExportSpecifier()) {
                $list[] = $spec;
                if (!$this->scanner->consume(",")) {
                    break;
                }
            }

            if ($this->scanner->consume("}")) {
                return $list;
            }

            $this->error();
        }
        return null;
    }

    /**
     * Parses an export specifier
     *
     * @return Node\ExportSpecifier|null
     */
    protected function parseExportSpecifier()
    {
        if ($local = $this->parseModuleExportName()) {

            $node = $this->createNode("ExportSpecifier", $local);
            $node->setLocal($local);

            if ($this->scanner->consume("as")) {

                if ($exported = $this->parseModuleExportName()) {
                    $node->setExported($exported);
                    return $this->completeNode($node);
                }

                $this->error();
            } else {
                $node->setExported($local);
                return $this->completeNode($node);
            }
        }
        return null;
    }

    /**
     * Parses an export name
     *
     * @return Node\Identifier|Node\StringLiteral|null
     */
    protected function parseModuleExportName()
    {
        if ($name = $this->parseIdentifier(static::$identifierName)) {
            return $name;
        } elseif ($this->features->arbitraryModuleNSNames &&
            ($name = $this->parseStringLiteral())
        ) {
            return $name;
        }
        return null;
    }

    /**
     * Parses an import declaration
     *
     * @return Node\ModuleDeclaration|null
     */
    protected function parseImportDeclaration()
    {
        //Delay parsing of dynamic import so that it is handled
        //by the relative method
        if ($this->features->dynamicImport &&
            $this->scanner->isBefore(array(array("import", "(")), true)) {
            return null;
        }
        //Delay parsing of import.meta so that it is handled
        //by the relative method
        if ($this->features->importMeta &&
            $this->scanner->isBefore(array(array("import", ".")), true)) {
            return null;
        }
        if ($token = $this->scanner->consume("import")) {

            if ($source = $this->parseStringLiteral()) {
                $attrs = $this->features->importAttributes ?
                         $this->parseWithClause() : null;
                $this->assertEndOfStatement();
                $node = $this->createNode("ImportDeclaration", $token);
                $node->setSource($source);
                if ($attrs) {
                    $node->setAttributes($attrs);
                }
                return $this->completeNode($node);

            } elseif (($specifiers = $this->parseImportClause()) !== null &&
                $source = $this->parseFromClause()
            ) {
                $attrs = $this->features->importAttributes ?
                         $this->parseWithClause() : null;
                $this->assertEndOfStatement();
                $node = $this->createNode("ImportDeclaration", $token);
                $node->setSpecifiers($specifiers);
                $node->setSource($source);
                if ($attrs) {
                    $node->setAttributes($attrs);
                }
                return $this->completeNode($node);
            }

            $this->error();
        }
        return null;
    }

    /**
     * Parses an import clause
     *
     * @return array|null
     */
    protected function parseImportClause()
    {
        if ($spec = $this->parseNameSpaceImport()) {
            return array($spec);
        } elseif (($specs = $this->parseNamedImports()) !== null) {
            return $specs;
        } elseif ($spec = $this->checkStrictBindingName(
            $this->parseIdentifier(static::$importedBinding)
        )) {

            $node = $this->createNode("ImportDefaultSpecifier", $spec);
            $node->setLocal($spec);
            $ret = array($this->completeNode($node));

            if ($this->scanner->consume(",")) {

                if ($spec = $this->parseNameSpaceImport()) {
                    $ret[] = $spec;
                    return $ret;
                } elseif (($specs = $this->parseNamedImports()) !== null) {
                    return array_merge($ret, $specs);
                }

                $this->error();
            } else {
                return $ret;
            }
        }
        return null;
    }

    /**
     * Parses a namespace import
     *
     * @return Node\ImportNamespaceSpecifier|null
     */
    protected function parseNameSpaceImport()
    {
        if ($token = $this->scanner->consume("*")) {

            if ($this->scanner->consume("as") &&
                $local = $this->checkStrictBindingName(
                    $this->parseIdentifier(static::$identifierReference)
                )
            ) {
                $node = $this->createNode("ImportNamespaceSpecifier", $token);
                $node->setLocal($local);
                return $this->completeNode($node);
            }

            $this->error();
        }
        return null;
    }

    /**
     * Parses a named imports
     *
     * @return Node\ImportSpecifier[]|null
     */
    protected function parseNamedImports()
    {
        if ($this->scanner->consume("{")) {

            $list = array();
            while ($spec = $this->parseImportSpecifier()) {
                $list[] = $spec;
                if (!$this->scanner->consume(",")) {
                    break;
                }
            }

            if ($this->scanner->consume("}")) {
                return $list;
            }

            $this->error();
        }
        return null;
    }

    /**
     * Parses an import specifier
     *
     * @return Node\ImportSpecifier|null
     */
    protected function parseImportSpecifier()
    {
        $requiredAs = false;
        $imported = $this->parseIdentifier(static::$importedBinding);
        if (!$imported) {
            $imported = $this->parseModuleExportName();
            if (!$imported) {
                return null;
            }
            $requiredAs = true;
        }

        $node = $this->createNode("ImportSpecifier", $imported);
        $node->setImported($imported);

        if ($this->scanner->consume("as")) {

            if (!($local = $this->parseIdentifier(static::$importedBinding))) {
                $this->error();
            }

            $node->setLocal($this->checkStrictBindingName($local));

        } elseif ($requiredAs) {
            $this->error();
        } else {
            $node->setLocal($this->checkStrictBindingName($imported));
        }

        return $this->completeNode($node);
    }

    /**
     * Parses a with clause
     *
     * @return array|null
     */
    protected function parseWithClause()
    {
        if ($this->scanner->consume("with")) {
            if (!$this->scanner->consume("{")) {
                $this->error();
            } else {
                $list = array();
                while (true) {
                    $entry = $this->isolateContext(
                        array("inBlock" => true), "parseWithEntries"
                    );
                    if (!$entry) {
                        break;
                    }
                    $list[] = $entry;
                    if (!$this->scanner->consume(",")) {
                        break;
                    }
                }
                if (!$this->scanner->consume("}")) {
                    $this->error();
                }
                return $list;
            }
        }
        return null;
    }

    /**
     * Parses a with entry
     *
     * @return ImportAttribute |null
     */
    protected function parseWithEntries()
    {
        if (($key = $this->parseIdentifier(static::$identifierName)) ||
            ($key = $this->parseStringLiteral())) {
            if ($this->scanner->consume(":") &&
                ($value = $this->parseStringLiteral())) {
                $node = $this->createNode("ImportAttribute", $key);
                $node->setKey($key);
                $node->setValue($value);
                return $this->completeNode($node);
            } else {
                $this->error();
            }
        }
        return null;
    }

    /**
     * Parses a binding pattern
     *
     * @return Node\ArrayPattern|Node\ObjectPattern|null
     */
    protected function parseBindingPattern()
    {
        if ($pattern = $this->parseObjectBindingPattern()) {
            return $pattern;
        } elseif ($pattern = $this->parseArrayBindingPattern()) {
            return $pattern;
        }
        return null;
    }

    /**
     * Parses an elisions sequence. It returns the number of elisions or null
     * if no elision has been found
     *
     * @return int
     */
    protected function parseElision()
    {
        $count = 0;
        while ($this->scanner->consume(",")) {
            $count ++;
        }
        return $count ?: null;
    }

    /**
     * Parses an array binding pattern
     *
     * @return Node\ArrayPattern|null
     */
    protected function parseArrayBindingPattern()
    {
        if ($token = $this->scanner->consume("[")) {

            $elements = array();
            while (true) {
                // Append the holes one by one: merging arrays would copy
                // all the previous elements for every group of holes
                $elision = $this->parseElision();
                for ($i = 0; $i < $elision; $i++) {
                    $elements[] = null;
                }
                if ($element = $this->parseBindingElement()) {
                    $elements[] = $element;
                    if (!$this->scanner->consume(",")) {
                        break;
                    }
                } elseif ($rest = $this->parseBindingRestElement()) {
                    $elements[] = $rest;
                    break;
                } else {
                    break;
                }
            }

            if ($this->scanner->consume("]")) {
                $node = $this->createNode("ArrayPattern", $token);
                $node->setElements($elements);
                return $this->completeNode($node);
            }
        }
        return null;
    }

    /**
     * Parses a rest element
     *
     * @return Node\RestElement|null
     */
    protected function parseBindingRestElement()
    {
        if ($token = $this->scanner->consume("...")) {

            if (($argument = $this->parseBindingIdentifier()) ||
                ($argument = $this->parseBindingPattern())) {
                $node = $this->createNode("RestElement", $token);
                $node->setArgument($argument);
                return $this->completeNode($node);
            }

            $this->error();
        }
        return null;
    }

    /**
     * Parses a binding element
     *
     * @return Node\AssignmentPattern|Node\Identifier|null
     */
    protected function parseBindingElement()
    {
        if ($el = $this->parseSingleNameBinding()) {
            return $el;
        } elseif ($left = $this->parseBindingPattern()) {

            $right = $this->isolateContext(
                array("allowIn" => true), "parseInitializer"
            );
            if ($right) {
                $node = $this->createNode("AssignmentPattern", $left);
                $node->setLeft($left);
                $node->setRight($right);
                return $this->completeNode($node);
            } else {
                return $left;
            }
        }
        return null;
    }

    /**
     * Parses single name binding
     *
     * @return Node\AssignmentPattern|Node\Identifier|null
     */
    protected function parseSingleNameBinding()
    {
        if ($left = $this->parseBindingIdentifier()) {
            $right = $this->isolateContext(
                array("allowIn" => true), "parseInitializer"
            );
            if ($right) {
                $node = $this->createNode("AssignmentPattern", $left);
                $node->setLeft($left);
                $node->setRight($right);
                return $this->completeNode($node);
            } else {
                return $left;
            }
        }
        return null;
    }

    /**
     * Parses a property name. The returned value is an array where there first
     * element is the property name and the second element is a boolean
     * indicating if it's a computed property
     *
     * @return array|null
     */
    protected function parsePropertyName()
    {
        if ($token = $this->scanner->consume("[")) {

            if (($name = $this->isolateContext(
                    array("allowIn" => true), "parseAssignmentExpression"
                )) &&
                $this->scanner->consume("]")
            ) {
                return array($name, true, $token);
            }

            $this->error();
        } elseif ($name = $this->parseIdentifier(static::$identifierName)) {
            return array($name, false);
        } elseif ($name = $this->parseStringLiteral()) {
            return array($name, false);
        } elseif ($name = $this->parseNumericLiteral()) {
            return array($name, false);
        }
        return null;
    }

    /**
     * Parses a property name. The returned value is an array where there first
     * element is the property name and the second element is a boolean
     * indicating if it's a computed property
     *
     * @return array|null
     */
    protected function parseClassElementName()
    {
        if (
            $this->features->privateMethodsAndFields &&
            ($name = $this->parsePrivateIdentifier())
        ) {
            if ($this->getClassElementPropName(array($name, false)) === "#constructor") {
                $this->error(
                    "Classes can't have an element named '#constructor'",
                    $name->location->start
                );
            }
            return array($name, false);
        }
        return $this->parsePropertyName();
    }

    /**
     * Returns the name of a class element as defined by PropName in the
     * specification, or null if the name is computed. Private names are
     * returned with the leading "#".
     *
     * @param array $prop Array returned by parseClassElementName
     *
     * @return string|null
     */
    protected function getClassElementPropName($prop)
    {
        if ($prop[1]) {
            return null;
        }
        $key = $prop[0];
        if ($key instanceof Node\Identifier) {
            return $key->getName();
        } elseif ($key instanceof Node\StringLiteral) {
            return $key->getValue();
        } elseif ($key instanceof Node\PrivateIdentifier) {
            return "#" . Utils::decodeIdentifierName($key->getName());
        }
        return null;
    }

    /**
     * Parses a field definition
     *
     * @return Node\StaticBlock
     */
    protected function parseClassStaticBlock()
    {
        $staticToken = $this->scanner->consume("static");
        $this->scanner->consume("{");
        $statements = $this->isolateContext(
            array(
                //Await expressions are not allowed, but await is still
                //reserved and can't be used as identifier
                "allowAwait" => false,
                "inStaticBlock" => true,
                "inBlock" => true,
                "allowReturn" => false,
                "allowYield" => false,
                "inIteration" => false,
                "inSwitch" => false,
                "allowSuperProperty" => true,
                "allowSuperCall" => false,
                "allowNewTarget" => true,
                "inClassInitializer" => true,
                "labels" => array()
            ), "parseStatementList"
        );
        if ($this->scanner->consume("}")) {
            $node = $this->createNode("StaticBlock", $staticToken);
            if ($statements) {
                $node->setBody($statements);
            }
            return $this->completeNode($node);
        }
        $this->error();
    }

    /**
     * Parses a field definition
     *
     * @param bool       $static True if the field is declared static
     * @param array|null $prop   Field name already parsed by the caller (as
     *                           returned by parseClassElementName)
     *
     * @return Node\PropertyDefinition|null
     */
    protected function parseFieldDefinition($static = false, $prop = null)
    {
        $state = $this->scanner->getState();
        if ($prop || ($prop = $this->parseClassElementName())) {
            //Fields, static ones included, can't be named "constructor"
            $propName = $this->getClassElementPropName($prop);
            if ($propName === "constructor") {
                $this->error(
                    "Classes can't have a field named 'constructor'",
                    $prop[0]->location->start
                );
            }
            //Static fields can't be named "prototype"
            if ($static && $propName === "prototype") {
                $this->error(
                    "Classes can't have a static element named 'prototype'",
                    $prop[0]->location->start
                );
            }
            //The initializer is evaluated as a separate function, so yield
            //and await expressions of the enclosing function are not
            //allowed, while computed names keep the outer context. Await
            //can still be an identifier outside modules, even in a class
            //nested in a static block
            $value = $this->isolateContext(
                array(
                    "allowIn" => true,
                    "allowYield" => false,
                    "allowAwait" => false,
                    "inStaticBlock" => false,
                    "allowSuperProperty" => true,
                    "allowSuperCall" => false,
                    "allowNewTarget" => true,
                    "inClassInitializer" => true
                ),
                "parseInitializer"
            );
            $this->assertEndOfStatement();
            //Computed names start from the opening bracket
            $node = $this->createNode(
                "PropertyDefinition", isset($prop[2]) ? $prop[2] : $prop[0]
            );
            $node->setKey($prop[0]);
            if ($value) {
                $node->setValue($value);
            }
            $node->setComputed($prop[1]);
            return $this->completeNode($node);
        }
        $this->scanner->setState($state);
        return null;
    }

    /**
     * Parses a method definition
     *
     * @param bool       inClass True if the parser is currently inside a class
     * @param bool       static  True if the method is declared static
     * @param array|null name    If the element starts with a name without
     *                           modifiers that is not followed by "(", it's
     *                           not a method: the name is left consumed and
     *                           returned in this parameter (as returned by
     *                           parsePropertyName or parseClassElementName),
     *                           so that the caller can use it as property or
     *                           field name without parsing it again
     *
     * @return Node\MethodDefinition|null
     */
    protected function parseMethodDefinition($inClass = false, $static = false, &$name = null)
    {
        $state = $this->scanner->getState();
        $generator = $error = $async = false;
        $position = null;
        $name = null;
        $kind = Node\MethodDefinition::KIND_METHOD;
        if ($token = $this->scanner->consume("get")) {
            $position = $token;
            $kind = Node\MethodDefinition::KIND_GET;
        } elseif ($token = $this->scanner->consume("set")) {
            $position = $token;
            $kind = Node\MethodDefinition::KIND_SET;
        } elseif ($token = $this->scanner->consume("*")) {
            $position = $token;
            $error = true;
            $generator = true;
        } elseif ($this->features->asyncAwait &&
                 ($token = $this->checkAsyncFunctionStart(false))) {
            $this->scanner->consumeToken();
            $position = $token;
            $error = true;
            $async = true;
            if ($this->features->asyncIterationGenerators &&
                ($this->scanner->consume("*"))) {
                $generator = true;
            }
        }

        //Handle the case where get, set and async are methods name and not the
        //definition of a getter/setter or the start of an async function
        if (($kind !== Node\MethodDefinition::KIND_METHOD || ($async && !$generator)) &&
            $this->scanner->consume("(")
        ) {
            $this->scanner->setState($state);
            $kind = Node\MethodDefinition::KIND_METHOD;
            $error = $async = false;
        }

        //Private names are allowed only in classes, object methods can only
        //have property names
        $prop = $inClass ? $this->parseClassElementName() : $this->parsePropertyName();
        if ($prop) {

            //A line terminator after get and set does not end the element, so
            //when they are followed by a property name they always start a
            //getter or a setter and they can't be fields
            if ($kind !== Node\MethodDefinition::KIND_METHOD) {
                $error = true;
            }

            if (!$position) {
                $position = isset($prop[2]) ? $prop[2] : $prop[0];
            }
            if ($tokenFn = $this->scanner->consume("(")) {

                //A non-static class method named "constructor" (also as
                //string or with escapes) is the class constructor and it
                //can't be a getter, a setter, a generator or async
                $isConstructor = (
                    $inClass && !$static &&
                    $this->getClassElementPropName($prop) === "constructor"
                );
                if ($isConstructor && (
                    $kind !== Node\MethodDefinition::KIND_METHOD ||
                    $generator || $async
                )) {
                    $this->error(
                        "Class constructor can't be a getter, a setter, a generator or async",
                        $prop[0]->location->start
                    );
                }
                //Static methods, getters and setters can't be named
                //"prototype", otherwise they would clash with the class
                //prototype property
                if ($inClass && $static &&
                    $this->getClassElementPropName($prop) === "prototype"
                ) {
                    $this->error(
                        "Classes can't have a static element named 'prototype'",
                        $prop[0]->location->start
                    );
                }
                //Only the constructor a of derived class can call super
                $flags = array(
                    null,
                    "allowSuperProperty" => true,
                    "allowNewTarget" => true,
                    "allowSuperCall" => $isConstructor && $this->context->inDerivedClass
                );
                if ($generator) {
                    $flags["allowYield"] = true;
                }
                if ($async) {
                    $flags["allowAwait"] = true;
                }

                $error = true;
                $params = array();
                if ($kind === Node\MethodDefinition::KIND_SET) {
                    $params = $this->isolateContext(
                        $flags, "parseBindingElement"
                    );
                    if ($params) {
                        $params = array($params);
                    }
                } elseif ($kind === Node\MethodDefinition::KIND_METHOD) {
                    $params = $this->isolateContext(
                        $flags, "parseFormalParameterList"
                    );
                }

                if ($params !== null &&
                    $this->scanner->consume(")") &&
                    ($tokenBodyStart = $this->scanner->consume("{")) &&
                    (($body = $this->isolateContext(
                        $flags, "parseFunctionBody"
                    )) || true) &&
                    $this->scanner->consume("}")
                ) {

                    if ($isConstructor) {
                        $kind = Node\MethodDefinition::KIND_CONSTRUCTOR;
                    }

                    $body->location->start = $tokenBodyStart->location->start;
                    $body->location->end = $this->scanner->getPosition();

                    $nodeFn = $this->createNode("FunctionExpression", $tokenFn);
                    $nodeFn->setParams($params);
                    $nodeFn->setBody($body);
                    $nodeFn->setGenerator($generator);
                    $nodeFn->setAsync($async);

                    $node = $this->createNode("MethodDefinition", $position);
                    $node->setKey($prop[0]);
                    $node->setValue($this->completeNode($nodeFn));
                    $node->setKind($kind);
                    $node->setComputed($prop[1]);
                    return $this->completeNode($node);
                }
            }
        }
        //Handle the case where "async" is a shorthand property name in an
        //object literal or a class field name
        elseif ((!$inClass || $this->features->classFields) &&
                $async && !$generator) {
            $this->scanner->setState($state);
            $error = $async = false;
        }

        if ($error) {
            $this->error();
        } elseif ($prop) {
            //A name without modifiers not followed by "(": return it instead
            //of restoring the state, since parsing it again would double the
            //time spent on computed names at each nesting level
            $name = $prop;
        } else {
            $this->scanner->setState($state);
        }
        return null;
    }

    /**
     * Parses the body of an arrow function. The returned value is an array
     * where the first element is the function body and the second element is
     * a boolean indicating if the body is wrapped in curly braces
     *
     * @param bool  $async  Async body mode
     *
     * @return array|null
     */
    protected function parseConciseBody($async = false)
    {
        if ($token = $this->scanner->consume("{")) {

            $flags = array(
                null,
                "allowSuperProperty" => $this->context->allowSuperProperty,
                "allowSuperCall" => $this->context->allowSuperCall,
                "allowNewTarget" => $this->context->allowNewTarget,
                //Arrow functions don't have their own arguments
                "inClassInitializer" => $this->context->inClassInitializer
            );
            if ($async) {
                $flags["allowAwait"] = true;
            }

            if (($body = $this->isolateContext($flags, "parseFunctionBody")) &&
                $this->scanner->consume("}")
            ) {
                $body->location->start = $token->location->start;
                $body->location->end = $this->scanner->getPosition();
                return array($body, false);
            }

            $this->error();
        } elseif (!$this->scanner->isBefore(array("{"))) {
            //The body is not part of the parameters, even if the arrow
            //function is defined inside a parameter's default value
            $prevYieldOrAwait = $this->lastYieldOrAwait;
            $body = $this->isolateContext(
                $this->features->asyncAwait ?
                array(
                    "allowYield" => false,
                    "allowAwait" => $async,
                    "inFormalParameters" => false,
                    "inStaticBlock" => false
                ) :
                array("allowYield" => false, "inFormalParameters" => false),
                "parseAssignmentExpression"
            );
            $this->lastYieldOrAwait = $prevYieldOrAwait;
            if ($body) {
                return array($body, true);
            }
        }
        return null;
    }

    /**
     * Parses an arrow function whose parameter is a single identifier, such as
     * "a => b" or "async a => b". Parameters wrapped in round brackets are
     * parsed by parsePrimaryExpression and parseLeftHandSideExpression.
     *
     * @return Node\ArrowFunctionExpression|null
     */
    protected function parseArrowFunction()
    {
        $async = $state = null;
        //In "async => 1" async is the name of the parameter, not a modifier,
        //and "async(...) =>" is handled by parseLeftHandSideExpression
        if ($this->features->asyncAwait &&
            ($async = $this->checkAsyncFunctionStart(false))) {
            $next = $this->scanner->getNextToken()->value;
            if ($next === "=>" || $next === "(") {
                $async = null;
            } else {
                //The state is saved only in this case, since if the next
                //tokens are not an identifier followed by "=>", async must be
                //parsed as an identifier
                $state = $this->scanner->getState();
                $this->scanner->consumeToken();
            }
        }
        if ($param = $this->parseBindingIdentifier("=>")) {
            if (!$this->scanner->noLineTerminators()) {
                $this->error();
            }
            $this->scanner->consume("=>");
            return $this->parseArrowFunctionBody(
                array($param), $async ?: $param, (bool) $async
            );
        }
        if ($state) {
            $this->scanner->setState($state);
        }
        return null;
    }

    /**
     * Parses the body of an arrow function, after "=>", and returns the arrow
     * function node
     *
     * @param Node\Node[]           $params Parameters
     * @param Node\Node|Token       $start  Start node or token
     * @param bool                  $async  Async mode
     *
     * @return Node\ArrowFunctionExpression
     *
     * @throws Exception
     */
    protected function parseArrowFunctionBody($params, $start, $async)
    {
        if (!($body = $this->parseConciseBody($async))) {
            $this->error();
        }
        $node = $this->createNode("ArrowFunctionExpression", $start);
        $node->setParams($params);
        $node->setBody($body[0]);
        $node->setExpression($body[1]);
        $node->setAsync($async);
        return $this->completeNode($node);
    }

    /**
     * Converts the expressions of a parenthesized expression or the arguments
     * of an "async(...)" call to the parameters of an arrow function (cover
     * grammar)
     *
     * @param Node\Node[]    $list             Expressions
     * @param bool           $trailingComma    True if the list ends with a
     *                                         comma
     * @param Node\Node|null $lastYieldOrAwait Value of lastYieldOrAwait
     *                                         before parsing the expressions
     *
     * @return Node\Node[]
     *
     * @throws Exception
     */
    protected function expressionsToArrowParameters(
        $list, $trailingComma, $lastYieldOrAwait
    ) {
        //Parameters have been parsed as expressions, so yield and await
        //expressions must be rejected here
        $node = $this->lastYieldOrAwait;
        if ($node !== $lastYieldOrAwait) {
            $this->error(
                ($node instanceof Node\YieldExpression ? "Yield" : "Await") .
                " expressions are not allowed in formal parameters",
                $node->location->start
            );
        }
        $params = array();
        $last = count($list) - 1;
        foreach ($list as $i => $item) {
            if ($item instanceof Node\SpreadElement &&
                ($i !== $last || $trailingComma)
            ) {
                $this->error(
                    "Rest parameter must be last formal parameter",
                    $item->location->start
                );
            }
            $param = $this->expressionToPattern($item);
            $this->getBoundIdentifiers($param, true);
            $params[] = $param;
        }
        return $params;
    }

    /**
     * Parses an object literal
     *
     * @return Node\ObjectExpression|null
     */
    protected function parseObjectLiteral()
    {
        if ($token = $this->scanner->consume("{")) {

            $properties = array();
            $restComma = false;
            while ($prop = $this->parsePropertyDefinition()) {
                $properties[] = $prop;
                $restComma = false;
                if (!$this->scanner->consume(",")) {
                    break;
                }
                $restComma = $prop instanceof Node\SpreadElement;
            }

            if ($this->scanner->consume("}")) {

                $node = $this->createNode("ObjectExpression", $token);
                if ($properties) {
                    $node->setProperties($properties);
                }
                $node = $this->completeNode($node);
                if ($restComma) {
                    $this->restTrailingComma[$node->location->start->getIndex()] = true;
                }
                return $node;
            }

            $this->error();
        }
        return null;
    }

    /**
     * Parses a property in an object literal
     *
     * @return Node\Property|null
     */
    protected function parsePropertyDefinition()
    {
        if ($this->features->restSpreadProperties &&
            ($prop = $this->parseSpreadElement())) {
            return $prop;
        }

        $state = $this->scanner->getState();
        //Methods are parsed first: if the property is not a method,
        //parseMethodDefinition returns the name it has already parsed, if any,
        //so that it's not parsed again
        if ($property = $this->parseMethodDefinition(false, false, $name)) {

            $node = $this->createNode("Property", $property);
            $node->setKey($property->getKey());
            $node->setValue($property->getValue());
            $node->setComputed($property->getComputed());
            $kind = $property->getKind();
            if ($kind !== Node\MethodDefinition::KIND_GET &&
                $kind !== Node\MethodDefinition::KIND_SET
            ) {
                $node->setMethod(true);
                $node->setKind(Node\Property::KIND_INIT);
            } else {
                $node->setKind($kind);
            }
            return $this->completeNode($node);

        }

        //A modifier (get, set, async) not followed by a name is the property
        //name: parseMethodDefinition has restored the state, so it's read
        //again, but it's a single token
        if (!$name) {
            $name = $this->parsePropertyName();
        }
        if ($name && $this->scanner->consume(":")) {
            $value = $this->isolateContext(
                array("allowIn" => true), "parseAssignmentExpression"
            );
            if ($value) {
                $startPos = isset($name[2]) ? $name[2] : $name[0];
                $node = $this->createNode("Property", $startPos);
                $node->setKey($name[0]);
                $node->setValue($value);
                $node->setComputed($name[1]);
                return $this->completeNode($node);
            }

            $this->error();
        } elseif ($name && $name[1]) {
            //Computed names can only be followed by ":" or "("
            $this->error();
        }

        //Shorthand property: the name, a single token, is read again as an
        //identifier reference
        $this->scanner->setState($state);
        if ($key = $this->parseIdentifierReference()) {

            $node = $this->createNode("Property", $key);
            $node->setShorthand(true);
            $node->setKey($key);
            $value = $this->isolateContext(
                array("allowIn" => true), "parseInitializer"
            );
            $node->setValue($value ?: $key);
            if ($value) {
                $this->coverInitNames[$node->location->start->getIndex()] = $node;
            }
            return $this->completeNode($node);

        }
        return null;
    }

    /**
     * Parses an initializer
     *
     * @return Node\Node|null
     */
    protected function parseInitializer()
    {
        if ($this->scanner->consume("=")) {

            if ($value = $this->parseAssignmentExpression()) {
                return $value;
            }

            $this->error();
        }
        return null;
    }

    /**
     * Parses an object binding pattern
     *
     * @return Node\ObjectPattern|null
     */
    protected function parseObjectBindingPattern()
    {
        $state = $this->scanner->getState();
        if ($token = $this->scanner->consume("{")) {

            $properties = array();
            while ($prop = $this->parseBindingProperty()) {
                $properties[] = $prop;
                if (!$this->scanner->consume(",")) {
                    break;
                }
            }

            if ($this->features->restSpreadProperties &&
                ($rest = $this->parseRestProperty())) {
                $properties[] = $rest;
            }

            if ($this->scanner->consume("}")) {
                $node = $this->createNode("ObjectPattern", $token);
                if ($properties) {
                    $node->setProperties($properties);
                }
                return $this->completeNode($node);
            }

            $this->scanner->setState($state);
        }
        return null;
    }

    /**
     * Parses a rest property
     *
     * @return Node\RestElement|null
     */
    protected function parseRestProperty()
    {
        $state = $this->scanner->getState();
        if ($token = $this->scanner->consume("...")) {

            if ($argument = $this->parseBindingIdentifier()) {
                $node = $this->createNode("RestElement", $token);
                $node->setArgument($argument);
                return $this->completeNode($node);
            }

            $this->scanner->setState($state);
        }
        return null;
    }

    /**
     * Parses a property in an object binding pattern
     *
     * @return Node\AssignmentProperty|null
     */
    protected function parseBindingProperty()
    {
        $state = $this->scanner->getState();
        if (($key = $this->parsePropertyName()) &&
            $this->scanner->consume(":")
        ) {

            if ($value = $this->parseBindingElement()) {
                $startPos = isset($key[2]) ? $key[2] : $key[0];
                $node = $this->createNode("AssignmentProperty", $startPos);
                $node->setKey($key[0]);
                $node->setComputed($key[1]);
                $node->setValue($value);
                return $this->completeNode($node);
            }

            $this->scanner->setState($state);
            return null;
        }

        $this->scanner->setState($state);
        if ($property = $this->parseSingleNameBinding()) {

            $node = $this->createNode("AssignmentProperty", $property);
            $node->setShorthand(true);
            if ($property instanceof Node\AssignmentPattern) {
                $node->setKey($property->getLeft());
            } else {
                $node->setKey($property);
            }
            $node->setValue($property);
            return $this->completeNode($node);
        }
        return null;
    }

    /**
     * Parses an expression
     *
     * @return Node\Node|null
     */
    protected function parseExpression()
    {
        $list = $this->charSeparatedListOf("parseAssignmentExpression");

        if (!$list) {
            return null;
        } elseif (count($list) === 1) {
            return $list[0];
        } else {
            $node = $this->createNode("SequenceExpression", $list);
            $node->setExpressions($list);
            return $this->completeNode($node);
        }
    }

    /**
     * Parses an assignment expression
     *
     * @return Node\Node|null
     */
    protected function parseAssignmentExpression()
    {
        if ($expr = $this->parseArrowFunction()) {
            return $expr;
        } elseif ($this->context->allowYield && $expr = $this->parseYieldExpression()) {
            return $expr;
        }

        //Store the start of this expression, so that a parenthesized
        //expression or an "async(...)" call that starts here can be converted
        //to arrow function parameters
        $prevStart = $this->assignmentStart;
        $token = $this->scanner->getToken();
        $this->assignmentStart = $token ? $token->location->start->getIndex() : null;
        $expr = $this->parseConditionalExpression();
        $this->assignmentStart = $prevStart;

        if ($expr) {

            //An arrow function can't be followed by an assignment operator
            if ($expr instanceof Node\ArrowFunctionExpression) {
                return $expr;
            }

            if ($operator = $this->scanner->consumeOneOf($this->assignmentOperators)) {

                if ($expr->getType() === "ChainExpression") {
                    $this->error("Optional chain can't appear in left-hand side");
                }

                //Handle patterns if the operator is "="
                $isPattern = $operator->value === "=" && (
                    $expr instanceof Node\ArrayExpression ||
                    $expr instanceof Node\ObjectExpression
                );
                if (!$isPattern && !$this->isSimpleTarget($expr)) {
                    $this->error(
                        "Invalid left-hand side in assignment",
                        $expr->location->start
                    );
                }

                if ($right = $this->parseAssignmentExpression()) {
                    $node = $this->createNode("AssignmentExpression", $expr);
                    $node->setLeft($this->expressionToPattern($expr));
                    $node->setOperator($operator->value);
                    $node->setRight($right);
                    return $this->completeNode($node);
                }
                $this->error();
            }
            return $expr;
        }
        return null;
    }

    /**
     * Parses a conditional expression
     *
     * @return Node\Node|null
     */
    protected function parseConditionalExpression()
    {
        if ($test = $this->parseLogicalBinaryExpression()) {

            //An arrow function can't be the test of a conditional expression
            if (!($test instanceof Node\ArrowFunctionExpression) &&
                $this->scanner->consume("?")
            ) {

                $consequent = $this->isolateContext(
                    array("allowIn" => true), "parseAssignmentExpression"
                );
                if ($consequent && $this->scanner->consume(":") &&
                    $alternate = $this->parseAssignmentExpression()
                ) {

                    $node = $this->createNode("ConditionalExpression", $test);
                    $node->setTest($test);
                    $node->setConsequent($consequent);
                    $node->setAlternate($alternate);
                    return $this->completeNode($node);
                }

                $this->error();
            } else {
                return $test;
            }
        }
        return null;
    }

    /**
     * Parses a logical or a binary expression
     *
     * @return Node\Node|null
     */
    protected function parseLogicalBinaryExpression()
    {
        $operators = $this->context->allowIn ?
                     $this->logicalBinaryOperators :
                     $this->logicalBinaryOperatorsNoIn;

        if (
            !($exp = $this->parseUnaryExpression()) &&
            !($exp = $this->parsePrivateInOperand())
        ) {
            return null;
        }

        //An arrow function can't be an operand
        if ($exp instanceof Node\ArrowFunctionExpression) {
            return $exp;
        }

        //Operands and operators are reduced while reading, using two stacks:
        //before pushing an operator, the operators on the stack with a
        //higher or equal precedence are reduced into nodes, so every
        //operator is processed once. Exponentiation is right-associative,
        //so a "**" on the stack is not reduced when another "**" comes
        $operands = array($exp);
        $ops = array();
        $coalescingFound = $andOrFound = false;
        //Operators are checked with isset on the table keys instead of
        //consumeOneOf, that would require array_keys and in_array at every
        //iteration
        while (
            ($token = $this->scanner->getToken()) &&
            isset($operators[$token->value])
        ) {
            $this->scanner->consumeToken();
            $op = $token->value;
            // Coalescing and logical expressions can't be used together
            if ($op === "??") {
                $coalescingFound = true;
            } elseif ($op === "&&" || $op === "||") {
                $andOrFound = true;
            }
            if ($coalescingFound && $andOrFound) {
                $this->error(
                    "Logical expressions must be wrapped in parentheses when " .
                    "inside coalesce expressions"
                );
            }
            //$exp is still the operand that precedes the operator
            if ($op === "**" && (
                $exp instanceof Node\UnaryExpression ||
                $exp instanceof Node\AwaitExpression
            )) {
                $this->error(
                    "Unary operator used immediately before exponentiation expression. " .
                    "Parenthesis must be used to disambiguate operator precedence"
                );
            }
            $grade = $operators[$op];
            while (
                $ops &&
                ($top = $ops[count($ops) - 1]) &&
                $operators[$top] >= $grade &&
                ($op !== "**" || $top !== "**")
            ) {
                $this->reduceLogicalBinaryExpression($operands, $ops, $operators);
            }
            $ops[] = $op;
            if (
                !($exp = $this->parseUnaryExpression()) &&
                //"#private in x" is a relational expression, so it can be
                //the right operand only of operators with lower precedence
                //than relational ones
                ($grade >= $this->logicalBinaryOperators["in"] ||
                !($exp = $this->parsePrivateInOperand()))
            ) {
                $this->error();
            }
            $operands[] = $exp;
        }

        while ($ops) {
            $this->reduceLogicalBinaryExpression($operands, $ops, $operators);
        }
        return $operands[0];
    }

    /**
     * Replaces the operator on top of the stack and its two operands with
     * the logical or binary expression node that they form
     *
     * @param array $operands  Operands stack
     * @param array $ops       Operators stack
     * @param array $operators Operators precedence table
     *
     * @return void
     */
    protected function reduceLogicalBinaryExpression(&$operands, &$ops, $operators)
    {
        $op = array_pop($ops);
        $right = array_pop($operands);
        $left = array_pop($operands);
        $class = $operators[$op] < 2 ? "LogicalExpression" : "BinaryExpression";
        $node = $this->createNode($class, $left);
        $node->setLeft($left);
        $node->setOperator($op);
        $node->setRight($right);
        $operands[] = $this->completeNode($node, $right->location->end);
    }

    /**
     * Parses the private identifier that is the left operand of an "in"
     * operator ("#private in x")
     *
     * @return Node\PrivateIdentifier|null
     */
    protected function parsePrivateInOperand()
    {
        if (
            !$this->features->classFieldsPrivateIn ||
            !$this->context->allowIn
        ) {
            return null;
        }
        $state = $this->scanner->getState();
        if (
            !($exp = $this->parsePrivateIdentifier()) ||
            !$this->scanner->isBefore(array("in"))
        ) {
            if ($exp) {
                $this->scanner->setState($state);
            }
            return null;
        }
        return $exp;
    }

    /**
     * Parses a unary expression
     *
     * @return Node\Node|null
     */
    protected function parseUnaryExpression()
    {
        $operators = $this->unaryOperators;
        if ($this->features->asyncAwait && $this->context->allowAwait) {
            $operators[] = "await";
        }
        if ($expr = $this->parsePostfixExpression()) {
            return $expr;
        } elseif ($token = $this->scanner->consumeOneOf($operators)) {
            if ($argument = $this->parseUnaryExpression()) {

                $op = $token->value;

                if ($op === "delete") {
                    //The checks on the operand of delete apply also when it
                    //is wrapped in parentheses
                    $target = $this->unwrapParentheses($argument);
                    if ($target instanceof Node\ChainExpression) {
                        $target = $target->getExpression();
                    }
                    //Deleting a variable without accessing its properties is
                    //a syntax error in strict mode
                    if ($target instanceof Node\Identifier &&
                        $this->scanner->getStrictMode()) {
                        $this->error(
                            "Deleting an unqualified identifier is not allowed in strict mode"
                        );
                    }
                    //Private class members can't be deleted
                    if ($target instanceof Node\MemberExpression &&
                        $target->getProperty() instanceof Node\PrivateIdentifier) {
                        $this->error("Private class members can't be deleted");
                    }
                }

                if ($this->features->asyncAwait && $op === "await") {
                    //Async function parameters can't contain await expressions
                    if ($this->context->inFormalParameters) {
                        $this->error(
                            "Await expressions are not allowed in formal parameters",
                            $token->location->start
                        );
                    }
                    $node = $this->createNode("AwaitExpression", $token);
                    $this->lastYieldOrAwait = $node;
                } else {
                    if ($op === "++" || $op === "--") {
                        if ($argument->getType() === "ChainExpression") {
                            $this->error(
                                "Optional chain can't appear in left-hand side"
                            );
                        }
                        if (!$this->isSimpleTarget($argument)) {
                            $this->error(
                                "Invalid left-hand side expression in prefix operation",
                                $argument->location->start
                            );
                        }
                        $node = $this->createNode("UpdateExpression", $token);
                        $node->setPrefix(true);
                    } else {
                        $node = $this->createNode("UnaryExpression", $token);
                    }
                    $node->setOperator($op);
                }
                $node->setArgument($argument);
                return $this->completeNode($node);
            }

            $this->error();
        }
        return null;
    }

    /**
     * Parses a postfix expression
     *
     * @return Node\Node|null
     */
    protected function parsePostfixExpression()
    {
        if ($argument = $this->parseLeftHandSideExpression()) {

            if (!($argument instanceof Node\ArrowFunctionExpression) &&
                $this->scanner->noLineTerminators() &&
                $token = $this->scanner->consumeOneOf($this->postfixOperators)
            ) {

                if ($argument->getType() === "ChainExpression") {
                    $this->error(
                        "Optional chain can't appear in left-hand side"
                    );
                }

                if (!$this->isSimpleTarget($argument)) {
                    $this->error(
                        "Invalid left-hand side expression in postfix operation",
                        $argument->location->start
                    );
                }

                $node = $this->createNode("UpdateExpression", $argument);
                $node->setOperator($token->value);
                $node->setArgument($argument);
                return $this->completeNode($node);
            }

            return $argument;
        }
        return null;
    }

    /**
     * Parses a left hand side expression
     *
     * @return Node\Node|null
     */
    protected function parseLeftHandSideExpression()
    {
        $object = null;
        $newTokens = array();

        //Parse all occurrences of "new"
        if ($this->scanner->isBefore(array("new"))) {
            while ($newToken = $this->scanner->consume("new")) {
                if ($this->scanner->consume(".")) {
                    //new.target
                    if (!$this->scanner->consume("target")) {
                        $this->error();
                    }
                    if (!$this->context->allowNewTarget) {
                        $this->error(
                            "new.target expression is not allowed here",
                            $newToken->location->start
                        );
                    }
                    $node = $this->createNode("MetaProperty", $newToken);
                    $node->setMeta("new");
                    $node->setProperty("target");
                    $object = $this->completeNode($node);
                    break;
                }
                $newTokens[] = $newToken;
            }
        }

        //import.meta, it can also be the operand of "new"
        if (!$object &&
            $this->features->importMeta &&
            $this->sourceType === \Peast\Peast::SOURCE_TYPE_MODULE &&
            $this->scanner->isBefore(array(array("import", ".")), true)
        ) {
            $importToken = $this->scanner->consume("import");
            $this->scanner->consume(".");
            if (!$this->scanner->consume("meta")) {
                $this->error();
            }
            $node = $this->createNode("MetaProperty", $importToken);
            $node->setMeta("import");
            $node->setProperty("meta");
            $object = $this->completeNode($node);
        }

        $newTokensCount = count($newTokens);

        if (!$object &&
            !($object = $this->parseSuperPropertyOrCall()) &&
            !($this->features->dynamicImport &&
                ($object = $this->parseImportCall())
            ) &&
            !($object = $this->parsePrimaryExpression())
        ) {

            if ($newTokensCount) {
                $this->error();
            }
            return null;
        }

        //Import and super calls are call expressions, so they can be the operand
        //of "new" only if they are wrapped in parentheses. At this point a
        //CallExpression can only be a super call
        if ($newTokensCount) {
            if ($object instanceof Node\ImportExpression) {
                $this->error(
                    "Import call can't appear in new expressions",
                    $object->location->start
                );
            } elseif ($object instanceof Node\CallExpression) {
                $this->error(
                    "Super call can't appear in new expressions",
                    $object->location->start
                );
            }
        }

        //Arrow functions with parenthesized parameters are returned by
        //parsePrimaryExpression and they can't be followed by anything else
        if ($object instanceof Node\ArrowFunctionExpression) {
            return $object;
        }

        $valid = true;
        $optionalChain = false;
        $properties = array();

        //"async(...)" at the start of an assignment expression can be the
        //head of an async arrow function: the arguments are parsed only once
        //and they are converted to parameters if "=>" follows (cover grammar)
        $lastYieldOrAwait = $this->lastYieldOrAwait;
        if ($this->features->asyncAwait &&
            !$newTokensCount &&
            $object instanceof Node\Identifier &&
            $object->getRawName() === "async" &&
            $this->assignmentStart === $object->location->start->getIndex() &&
            $this->scanner->noLineTerminators() &&
            ($args = $this->parseArguments($trailingComma)) !== null
        ) {
            if ($this->scanner->noLineTerminators() &&
                $this->scanner->consume("=>")
            ) {
                return $this->parseArrowFunctionBody(
                    $this->expressionsToArrowParameters(
                        $args, $trailingComma, $lastYieldOrAwait
                    ),
                    $object,
                    true
                );
            }
            $properties[] = array(
                "type"=> "args",
                "info" => array($args, $this->scanner->getPosition()),
                "optional" => false
            );
        }

        while (true) {
            $optional = false;
            if ($opToken = $this->scanner->consumeOneOf(array("?.", "."))) {
                $isOptChain = $opToken->value == "?.";
                if ($isOptChain) {
                    $optionalChain = $optional = true;
                }
                if (
                    ($this->features->privateMethodsAndFields && ($property = $this->parsePrivateIdentifier())) ||
                    ($property = $this->parseIdentifier(static::$identifierName))
                ) {
                    $valid = true;
                    $properties[] = array(
                        "type"=> "id",
                        "info" => $property,
                        "optional" => $optional
                    );
                    continue;
                } else {
                    $valid = false;
                    if (!$isOptChain) {
                        break;
                    }
                }
            }
            if ($this->scanner->consume("[")) {
                if (($property = $this->isolateContext(
                        array("allowIn" => true), "parseExpression"
                    )) &&
                    $this->scanner->consume("]")
                ) {
                    $valid = true;
                    $properties[] = array(
                        "type" => "computed",
                        "info" => array(
                            $property, $this->scanner->getPosition()
                        ),
                        "optional" => $optional
                    );
                } else {
                    $valid = false;
                    break;
                }
            } elseif ($property = $this->parseTemplateLiteral(true)) {
                if ($optionalChain) {
                    $this->error(
                        "Optional chain can't appear in tagged template expressions"
                    );
                }
                $valid = true;
                $properties[] = array(
                    "type"=> "template",
                    "info" => $property,
                    "optional" => $optional
                );
            } elseif (($args = $this->parseArguments()) !== null) {
                $valid = true;
                $properties[] = array(
                    "type"=> "args",
                    "info" => array($args, $this->scanner->getPosition()),
                    "optional" => $optional
                );
            } else {
                break;
            }
        }

        $propCount = count($properties);

        if (!$valid) {
            $this->error();
        } elseif (!$propCount && !$newTokensCount) {
            return $object;
        }

        $node = null;
        $endPos = $object->location->end;
        $optionalChainStarted = false;
        foreach ($properties as $i => $property) {
            $lastNode = $node ?: $object;
            if ($property["optional"]) {
                $optionalChainStarted = true;
            }
            if ($property["type"] === "args") {
                if ($newTokensCount) {
                    if ($optionalChainStarted) {
                        $this->error(
                            "Optional chain can't appear in new expressions"
                        );
                    }
                    $node = $this->createNode(
                        "NewExpression", array_pop($newTokens)
                    );
                    $newTokensCount--;
                } else {
                    $node = $this->createNode("CallExpression", $lastNode);
                    $node->setOptional($property["optional"]);
                }
                $node->setCallee($lastNode);
                $node->setArguments($property["info"][0]);
                $endPos = $property["info"][1];
            } elseif ($property["type"] === "id") {
                $node = $this->createNode("MemberExpression", $lastNode);
                $node->setObject($lastNode);
                $node->setOptional($property["optional"]);
                $node->setProperty($property["info"]);
                $endPos = $property["info"]->location->end;
            } elseif ($property["type"] === "computed") {
                $node = $this->createNode("MemberExpression", $lastNode);
                $node->setObject($lastNode);
                $node->setProperty($property["info"][0]);
                $node->setOptional($property["optional"]);
                $node->setComputed(true);
                $endPos = $property["info"][1];
            } elseif ($property["type"] === "template") {
                $node = $this->createNode("TaggedTemplateExpression", $lastNode);
                $node->setTag($lastNode);
                $node->setQuasi($property["info"]);
                $endPos = $property["info"]->location->end;
            }
            $node = $this->completeNode($node, $endPos);
        }

        //Wrap the result in multiple NewExpression if there are "new" tokens
        if ($newTokensCount) {
            //Remaining "new" tokens without arguments would wrap the optional
            //chain too (e.g. "new a?.b"), which is not allowed
            if ($optionalChainStarted) {
                $this->error(
                    "Optional chain can't appear in new expressions"
                );
            }
            for ($i = $newTokensCount - 1; $i >= 0; $i--) {
                $lastNode = $node ?: $object;
                $node = $this->createNode("NewExpression", $newTokens[$i]);
                $node->setCallee($lastNode);
                $node = $this->completeNode($node);
            }
        }

        //Wrap the result in a chain expression if required
        if ($optionalChain) {
            $prevNode = $node;
            $node = $this->createNode("ChainExpression", $prevNode);
            $node->setExpression($prevNode);
            $node = $this->completeNode($node);
        }

        return $node;
    }

    /**
     * Parses a spread element
     *
     * @return Node\SpreadElement|null
     */
    protected function parseSpreadElement()
    {
        if ($token = $this->scanner->consume("...")) {

            $argument = $this->isolateContext(
                array("allowIn" => true), "parseAssignmentExpression"
            );
            if ($argument) {
                $node = $this->createNode("SpreadElement", $token);
                $node->setArgument($argument);
                return $this->completeNode($node);
            }

            $this->error();
        }
        return null;
    }

    /**
     * Parses an array literal
     *
     * @return Node\ArrayExpression|null
     */
    protected function parseArrayLiteral()
    {
        if ($token = $this->scanner->consume("[")) {

            $elements = array();
            $restComma = false;
            while (true) {
                // Append the holes one by one: merging arrays would copy
                // all the previous elements for every group of holes
                $elision = $this->parseElision();
                for ($i = 0; $i < $elision; $i++) {
                    $elements[] = null;
                }
                if (($element = $this->parseSpreadElement()) ||
                    ($element = $this->isolateContext(
                        array("allowIn" => true), "parseAssignmentExpression"
                    ))
                ) {
                    $elements[] = $element;
                    $restComma = false;
                    if (!$this->scanner->consume(",")) {
                        break;
                    }
                    $restComma = $element instanceof Node\SpreadElement;
                } else {
                    break;
                }
            }

            if ($this->scanner->consume("]")) {
                $node = $this->createNode("ArrayExpression", $token);
                $node->setElements($elements);
                $node = $this->completeNode($node);
                if ($restComma) {
                    $this->restTrailingComma[$node->location->start->getIndex()] = true;
                }
                return $node;
            }

            $this->error();
        }
        return null;
    }

    /**
     * Parses an arguments list wrapped in round brackets
     *
     * @param bool $trailingComma If passed, it will be set to true if the
     *                            list ends with a comma
     *
     * @return array|null
     */
    protected function parseArguments(&$trailingComma = null)
    {
        if ($this->scanner->consume("(")) {

            if (($args = $this->parseArgumentList($trailingComma)) !== null &&
                $this->scanner->consume(")")
            ) {
                return $args;
            }

            $this->error();
        }
        return null;
    }

    /**
     * Parses an arguments list
     *
     * @param bool $trailingComma If passed, it will be set to true if the
     *                            list ends with a comma
     *
     * @return array|null
     */
    protected function parseArgumentList(&$trailingComma = null)
    {
        $list = array();
        $hasComma = $trailingComma = false;
        while (true) {
            $spread = $this->scanner->consume("...");
            $exp = $this->isolateContext(
                array("allowIn" => true), "parseAssignmentExpression"
            );

            if (!$exp) {
                //If there's no expression and the spread dots have been found
                //or there is a trailing comma that is not allowed, throw an
                //error
                if ($spread ||
                    ($hasComma &&
                    !$this->features->trailingCommaFunctionCallDeclaration)) {
                    $this->error();
                }
                $trailingComma = $hasComma;
                break;
            }

            if ($spread) {
                $node = $this->createNode("SpreadElement", $spread);
                $node->setArgument($exp);
                $list[] = $this->completeNode($node);
            } else {
                $list[] = $exp;
            }

            if (!$this->scanner->consume(",")) {
                break;
            }
            $hasComma = true;
        }
        return $list;
    }

    /**
     * Parses a super call or a super property
     *
     * @return Node\Node|null
     */
    protected function parseSuperPropertyOrCall()
    {
        if ($token = $this->scanner->consume("super")) {

            $super = $this->completeNode($this->createNode("Super", $token));

            if (($args = $this->parseArguments()) !== null) {
                if (!$this->context->allowSuperCall) {
                    $this->error(
                        "'super' keyword unexpected here",
                        $token->location->start
                    );
                }
                $node = $this->createNode("CallExpression", $token);
                $node->setArguments($args);
                $node->setCallee($super);
                return $this->completeNode($node);
            }

            if (!$this->context->allowSuperProperty) {
                $this->error(
                    "'super' keyword unexpected here",
                    $token->location->start
                );
            }
            $node = $this->createNode("MemberExpression", $token);
            $node->setObject($super);

            if ($this->scanner->consume(".")) {

                if ($property = $this->parseIdentifier(static::$identifierName)) {
                    $node->setProperty($property);
                    return $this->completeNode($node);
                }
            } elseif ($this->scanner->consume("[") &&
                ($property = $this->isolateContext(
                    array("allowIn" => true), "parseExpression"
                )) &&
                $this->scanner->consume("]")
            ) {

                $node->setProperty($property);
                $node->setComputed(true);
                return $this->completeNode($node);
            }

            $this->error();
        }
        return null;
    }

    /**
     * Parses a primary expression
     *
     * @return Node\Node|null
     */
    protected function parsePrimaryExpression()
    {
        if ($token = $this->scanner->consume("this")) {
            $node = $this->createNode("ThisExpression", $token);
            return $this->completeNode($node);
        } elseif ($exp = $this->parseFunctionOrGeneratorExpression()) {
            return $exp;
        } elseif ($exp = $this->parseClassExpression()) {
            return $exp;
        } elseif ($exp = $this->parseIdentifierReference()) {
            return $exp;
        } elseif ($exp = $this->parseLiteral()) {
            return $exp;
        } elseif ($exp = $this->parseArrayLiteral()) {
            return $exp;
        } elseif ($exp = $this->parseObjectLiteral()) {
            return $exp;
        } elseif ($exp = $this->parseRegularExpressionLiteral()) {
            return $exp;
        } elseif ($exp = $this->parseTemplateLiteral()) {
            return $exp;
        } elseif ($this->jsx && ($exp = $this->parseJSXFragment())) {
            return $exp;
        } elseif ($this->jsx && ($exp = $this->parseJSXElement())) {
            return $exp;
        } elseif ($token = $this->scanner->consume("(")) {

            //The content is parsed only once, as a list that can contain also
            //the syntax allowed only in arrow function parameters (rest
            //element, trailing comma, empty list), then it's converted to
            //arrow function parameters if "=>" follows (cover grammar)
            $lastYieldOrAwait = $this->lastYieldOrAwait;
            $list = $this->parseArgumentList($trailingComma);
            $spread = null;
            foreach ($list as $item) {
                if ($item instanceof Node\SpreadElement) {
                    $spread = $item;
                    break;
                }
            }
            $exp = null;
            if ($list && !$trailingComma && !$spread) {
                $exp = $list[0];
                if (count($list) > 1) {
                    $exp = $this->createNode("SequenceExpression", $list);
                    $exp->setExpressions($list);
                    $exp = $this->completeNode($exp);
                }
            }

            if (!($closeToken = $this->scanner->consume(")"))) {
                $this->error();
            }

            //Only a parenthesized expression at the start of an assignment
            //expression can be the parameters list of an arrow function
            if ($this->assignmentStart === $token->location->start->getIndex() &&
                $this->scanner->noLineTerminators() &&
                $this->scanner->consume("=>")
            ) {
                return $this->parseArrowFunctionBody(
                    $this->expressionsToArrowParameters(
                        $list, $trailingComma, $lastYieldOrAwait
                    ),
                    $token,
                    false
                );
            }

            if ($spread) {
                $this->error("Unexpected: ...", $spread->location->start);
            } elseif (!$exp) {
                $this->error("Unexpected: )", $closeToken->location->start);
            }

            $node = $this->createNode("ParenthesizedExpression", $token);
            $node->setExpression($exp);
            return $this->completeNode($node);
        }
        return null;
    }

    /**
     * Parses a private identifier
     *
     * @return Node\PrivateIdentifier|null
     */
    protected function parsePrivateIdentifier()
    {
        $token = $this->scanner->getToken();
        if (!$token || $token->type !== Token::TYPE_PRIVATE_IDENTIFIER) {
            return null;
        }
        $this->scanner->consumeToken();
        $node = $this->createNode("PrivateIdentifier", $token);
        $node->setName(substr($token->value, 1));
        return $this->completeNode($node);
    }

    /**
     * Parses an identifier
     *
     * @param int   $mode       Parsing mode, one of the id parsing mode
     *                          constants
     * @param string $after     If a string is passed in this parameter, the
     *                          identifier is parsed only if precedes this string
     *
     * @return Node\Identifier|null
     */
    protected function parseIdentifier($mode, $after = null)
    {
        $token = $this->scanner->getToken();
        if (!$token) {
            return null;
        }
        $type = $token->type;
        $value = $token->value;
        //Identifiers containing unicode escape sequences must be validated
        //using their decoded name, so that reserved words can't be used as
        //identifiers by escaping some of their characters
        if ($type === Token::TYPE_IDENTIFIER &&
            $mode !== self::ID_ALLOW_ALL &&
            strpos($value, "\\") !== false
        ) {
            $value = Utils::decodeIdentifierName($value);
            $type = $this->scanner->getIdentifierNameType($value);
        }
        switch ($type) {
            case Token::TYPE_BOOLEAN_LITERAL:
            case Token::TYPE_NULL_LITERAL:
                if ($mode !== self::ID_ALLOW_ALL) {
                    return null;
                }
            break;
            case Token::TYPE_KEYWORD:
                if ($mode === self::ID_ALLOW_NOTHING) {
                    return null;
                } elseif ($mode === self::ID_MIXED &&
                    $this->scanner->isStrictModeKeyword($token)
                ) {
                    return null;
                }
            break;
            default:
                if ($type !== Token::TYPE_IDENTIFIER) {
                    return null;
                }
            break;
        }

        //Await is always reserved in modules, in every binding and reference
        if ($value === "await" && $mode !== self::ID_ALLOW_ALL &&
            $this->sourceType === \Peast\Peast::SOURCE_TYPE_MODULE
        ) {
            return null;
        }

        //Exclude keywords that depend on parser context. Await is
        //reserved also in class static blocks, where await expressions
        //are not allowed
        if ($mode === self::ID_MIXED &&
            isset($this->contextKeywords[$value]) &&
            ($this->context->{$this->contextKeywords[$value]} ||
            ($value === "await" && $this->context->inStaticBlock))
        ) {
            return null;
        }

        if ($after !== null) {
            $next = $this->scanner->getNextToken();
            if (!$next || $next->value !== $after) {
                return null;
            }
        }

        $this->scanner->consumeToken();
        $node = $this->createNode("Identifier", $token);
        $node->setRawName($token->value);
        return $this->completeNode($node);
    }

    /**
     * Parses a literal
     *
     * @return Node\Literal|null
     */
    protected function parseLiteral()
    {
        if ($token = $this->scanner->getToken()) {
            if ($token->type === Token::TYPE_NULL_LITERAL) {
                $this->scanner->consumeToken();
                $node = $this->createNode("NullLiteral", $token);
                return $this->completeNode($node);
            } elseif ($token->type === Token::TYPE_BOOLEAN_LITERAL) {
                $this->scanner->consumeToken();
                $node = $this->createNode("BooleanLiteral", $token);
                $node->setRaw($token->value);
                return $this->completeNode($node);
            } elseif ($literal = $this->parseStringLiteral()) {
                return $literal;
            } elseif ($literal = $this->parseNumericLiteral()) {
                return $literal;
            }
        }
        return null;
    }

    /**
     * Parses a string literal
     *
     * @return Node\StringLiteral|null
     */
    protected function parseStringLiteral()
    {
        $token = $this->scanner->getToken();
        if ($token && $token->type === Token::TYPE_STRING_LITERAL) {
            $val = $token->value;
            $this->checkInvalidEscapeSequences($val);
            $this->scanner->consumeToken();
            $node = $this->createNode("StringLiteral", $token);
            $node->setRaw($val);
            return $this->completeNode($node);
        }
        return null;
    }

    /**
     * Parses a numeric literal
     *
     * @return Node\NumericLiteral|Node\BigIntLiteral|null
     */
    protected function parseNumericLiteral()
    {
        $token = $this->scanner->getToken();
        if ($token && $token->type === Token::TYPE_NUMERIC_LITERAL) {
            $val = $token->value;
            $this->checkInvalidEscapeSequences($val, true);
            $this->scanner->consumeToken();
            $node = $this->createNode("NumericLiteral", $token);
            $node->setRaw($val);
            return $this->completeNode($node);
        } elseif ($token && $token->type === Token::TYPE_BIGINT_LITERAL) {
            $val = $token->value;
            $this->checkInvalidEscapeSequences($val, true);
            $this->scanner->consumeToken();
            $node = $this->createNode("BigIntLiteral", $token);
            $node->setRaw($val);
            return $this->completeNode($node);
        }
        return null;
    }

    /**
     * Parses a template literal
     *
     * @param bool $tagged True if the template is tagged
     *
     * @return Node\Literal|null
     */
    protected function parseTemplateLiteral($tagged = false)
    {
        $token = $this->scanner->getToken();

        if (!$token || $token->type !== Token::TYPE_TEMPLATE) {
            return null;
        }

        //Do not parse templates parts
        $val = $token->value;
        if ($val[0] !== "`") {
            return null;
        }

        $quasis = $expressions = array();
        $valid = false;
        do {
            $this->scanner->consumeToken();
            $val = $token->value;
            $this->checkInvalidEscapeSequences($val, false, true, $tagged);
            $lastChar = substr($val, -1);

            $quasi = $this->createNode("TemplateElement", $token);
            $quasi->setRawValue($val);
            if ($lastChar === "`") {
                $quasi->setTail(true);
                $quasis[] = $this->completeNode($quasi);
                $valid = true;
                break;
            } else {
                $quasis[] = $this->completeNode($quasi);
                $exp = $this->isolateContext(
                    array("allowIn" => true), "parseExpression"
                );
                if ($exp) {
                    $expressions[] = $exp;
                } else {
                    $valid = false;
                    break;
                }
            }

            $token = $this->scanner->getToken();
        } while ($token && $token->type === Token::TYPE_TEMPLATE);

        if ($valid) {
            $node = $this->createNode("TemplateLiteral", $quasis[0]);
            $node->setQuasis($quasis);
            $node->setExpressions($expressions);
            return $this->completeNode($node);
        }

        $this->error();
    }

    /**
     * Parses a regular expression literal
     *
     * @return Node\Literal|null
     */
    protected function parseRegularExpressionLiteral()
    {
        if ($token = $this->scanner->reconsumeCurrentTokenAsRegexp()) {
            $this->scanner->consumeToken();
            $node = $this->createNode("RegExpLiteral", $token);
            $node->setRaw($token->value);
            return $this->completeNode($node);
        }
        return null;
    }

    /**
     * Parses an import call
     *
     * @return Node\Node|null
     */
    protected function parseImportCall()
    {
        if ($token = $this->scanner->consume("import")) {
            //Import declarations and import.meta are handled before reaching
            //this point, so here "import" must be followed by a parenthesis
            if (!$this->scanner->consume("(")) {
                $this->error();
            }
            $source = $this->isolateContext(
                array("allowIn" => true), "parseAssignmentExpression"
            );
            if ($source) {
                $options = null;
                if ($this->features->importAttributes &&
                    $this->scanner->consume(",")) {
                    $options = $this->isolateContext(
                        array("allowIn" => true), "parseAssignmentExpression"
                    );
                    if ($options) {
                        $this->scanner->consume(",");
                    }
                }
                if ($this->scanner->consume(")")) {
                    $node = $this->createNode("ImportExpression", $token);
                    $node->setSource($source);
                    $node->setOptions($options);
                    return $this->completeNode($node);
                }
            }
            $this->error();
        }
        return null;
    }

    /**
     * Checks if the given string or number contains invalid escape sequences
     *
     * @param string   $val                      Value to check
     * @param bool     $number                   True if the value is a number
     * @param bool     $forceLegacyOctalCheck    True to force legacy octal
     *                                           form check
     * @param bool     $taggedTemplate           True if the value is a tagged
     *                                           template
     * @param Position $position                 Error position, by default the
     *                                           current scanner position
     *
     * @return void
     */
    protected function checkInvalidEscapeSequences(
        $val, $number = false, $forceLegacyOctalCheck = false,
        $taggedTemplate = false, $position = null
    ) {
        if ($this->features->skipEscapeSeqCheckInTaggedTemplates &&
            $taggedTemplate) {
            return;
        }
        $checkLegacyOctal = $forceLegacyOctalCheck || $this->scanner->getStrictMode();
        if ($number) {
            //Integer parts with a leading zero followed by other digits
            //(07, 09, 09.5, 08e1) are legacy forms, not allowed in strict
            //mode and never allowed with separators
            if ($val && $val[0] === "0" && preg_match("#^0[0-9_]#", $val)) {
                if ($checkLegacyOctal) {
                    $this->error(
                        "Octal literals are not allowed in strict mode",
                        $position
                    );
                }
                if ($this->features->numericLiteralSeparator &&
                    strpos($val, '_') !== false
                ) {
                    $this->error(
                        "Numeric separators are not allowed in legacy octal numbers",
                        $position
                    );
                }
            }
        } elseif (strpos($val, "\\") !== false) {
            $key = (int) $checkLegacyOctal;
            if (!isset(self::$escapeRegs[$key])) {
                $hex = "0-9a-fA-F";
                //Each alternative matches only the character that identifies
                //the escape and uses lookaheads for the rest, so the
                //characters that follow (including the backslash of the next
                //escape) are never consumed and there is no nested quantifier
                $invalid = array(
                    "x(?![$hex]{2})",
                    "u(?![$hex]{4}|\{[$hex]++\})"
                );
                if ($checkLegacyOctal) {
                    $invalid[] = "[1-9]";
                    $invalid[] = "0(?=\d)";
                }
                //Escaped backslashes are skipped in pairs, so every match
                //starts with a backslash that really begins an escape
                self::$escapeRegs[$key] = "#\\\\(?:\\\\(*SKIP)(*F)|(" .
                                          implode("|", $invalid) . "))#";
            }
            $res = preg_match(self::$escapeRegs[$key], $val, $match);
            if ($res === false) {
                $this->error("Invalid escape sequence", $position);
            } elseif ($res) {
                $first = $match[1][0];
                if ($first === "u") {
                    $err = "Malformed unicode escape sequence";
                } elseif ($first === "x") {
                    $err = "Malformed hexadecimal escape sequence";
                } else {
                    $err = "Octal literals are not allowed in strict mode";
                }
                $this->error($err, $position);
            }
            // Range dei code point
            if (preg_match_all('#(\\\\+)u\{([0-9a-fA-F]+)\}#', $val, $m, PREG_SET_ORDER)) {
                foreach ($m as $match) {
                    if (strlen($match[1]) % 2 && Utils::baseToNumber($match[2], 16) > 0x10FFFF) {
                        $this->error("Undefined Unicode code-point", $position);
                    }
                }
            }
        }
    }
}