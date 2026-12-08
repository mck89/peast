<?php
/**
 * This file is part of the Peast package
 *
 * (c) Marco Marchiò <marco.mm89@gmail.com>
 *
 * For the full copyright and license information refer to the LICENSE file
 * distributed with this source code
 */
namespace Peast\Syntax\Node;

/**
 * A node that represents a directive.
 * For example: "use strict"
 *
 * @author Marco Marchiò <marco.mm89@gmail.com>
 */
class Directive extends ExpressionStatement
{
    /**
     * Map of node properties
     *
     * @var array
     */
    protected $propertiesMap = array(
        "directive" => false
    );

    /**
     * Returns the directive's value: the raw source of the string literal
     * without the surrounding quotes, as defined by the ESTree spec. If the
     * wrapped expression is not a string literal, an empty string is returned
     *
     * @return string
     */
    public function getDirective()
    {
        if (!($this->expression instanceof StringLiteral)) {
            return "";
        }
        return (string) substr($this->expression->getRaw(), 1, -1);
    }

    /**
     * Sets the directive's value
     *
     * @param string $directive Directive's raw value without quotes
     *
     * @return $this
     */
    public function setDirective($directive)
    {
        if ($this->expression instanceof StringLiteral) {
            $quote = $this->expression->getFormat() === StringLiteral::SINGLE_QUOTED ? "'" : '"';
            $this->expression->setRaw($quote . $directive . $quote);
        }
        return $this;
    }
}