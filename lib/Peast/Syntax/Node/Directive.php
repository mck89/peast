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
     * Directive's value
     *
     * @var string
     */
    protected $directive;

    /**
     * Returns the directive's value
     *
     * @return string
     */
    public function getDirective()
    {
        return $this->expression ? (string)$this->expression->getValue() : "";
    }

    /**
     * Sets the directive's value
     *
     * @param string $directive Directive flag
     *
     * @return $this
     *
     * @codeCoverageIgnore
     */
    public function setDirective($directive)
    {
        if ($this->expression)
        {
            $this->expression->setValue($directive);
        }
        return $this;
    }
}