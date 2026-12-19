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
use Peast\Selector\Exception;

/**
 * Selector part attribute class
 *
 * @author Marco Marchiò <marco.mm89@gmail.com>
 */
class Attribute extends Part
{
    /**
     * Priority
     *
     * @var int
     */
    protected $priority = 4;

    /**
     * Attribute names
     *
     * @var array
     */
    protected $names = array();

    /**
     * Attribute match operator
     *
     * @var array
     */
    protected $operator = null;

    /**
     * Attribute value
     *
     * @var mixed
     */
    protected $value = null;

    /**
     * Case insensitive flag
     *
     * @var bool
     */
    protected $caseInsensitive = false;

    /**
     * Regex flag
     *
     * @var bool
     */
    protected $regex = false;

    /**
     * Adds a name
     *
     * @param string $name Name
     *
     * @return $this
     */
    public function addName($name)
    {
        $this->names[] = $name;
        return $this;
    }

    /**
     * Sets the operator
     *
     * @param string $operator Operator
     *
     * @return $this
     */
    public function setOperator($operator)
    {
        $this->operator = $operator;
        return $this;
    }

    /**
     * Sets the value
     *
     * @param mixed $value Value
     *
     * @return $this
     */
    public function setValue($value)
    {
        $this->value = $value;
        return $this;
    }

    /**
     * Sets the case insensitive flag
     *
     * @param bool $caseInsensitive Case insensitive flag
     *
     * @return $this
     */
    public function setCaseInsensitive($caseInsensitive)
    {
        $this->caseInsensitive = $caseInsensitive;
        return $this;
    }

    /**
     * Sets the regex flag
     *
     * @param bool $regex Regex flag
     *
     * @return $this
     */
    public function setRegex($regex)
    {
        $this->regex = $regex;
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
     *
     * @throws Exception
     */
    public function check(Node $node, $parent = null)
    {
        $attr = $node;
        foreach ($this->names as $name) {
            if (!($attr instanceof Node)) {
                return false;
            }
            $getter = Utils::getNodePropertyGetter($attr, $name);
            if ($getter === null) {
                return false;
            }
            $attr = $attr->$getter();
        }
        $bothStrings = is_string($attr) && is_string($this->value);
        switch ($this->operator) {
            case "=":
                if ($bothStrings) {
                    if ($this->regex) {
                        $match = preg_match($this->value, $attr);
                        if ($match === false) {
                            throw new Exception(
                                "Error executing attribute regex " .
                                $this->value . " (preg error code " .
                                preg_last_error() . ")"
                            );
                        }
                        return $match === 1;
                    }
                    return $this->compareStr(
                        $this->value, $attr, $this->caseInsensitive, true, true
                    );
                }
                if (is_int($attr) && is_float($this->value)) {
                    return (float) $attr === $this->value;
                }
                return $attr === $this->value;
            case "<":
            case ">":
            case "<=":
            case ">=":
                $cmp = $this->compareOrder($attr, $this->value);
                if ($cmp === null) {
                    return false;
                }
                switch ($this->operator) {
                    case "<":
                        return $cmp < 0;
                    case ">":
                        return $cmp > 0;
                    case "<=":
                        return $cmp <= 0;
                    default:
                        return $cmp >= 0;
                }
            case "^=":
            case "$=":
            case "*=":
                return $this->compareStr(
                    $this->value, $attr, $this->caseInsensitive,
                    $this->operator === "^=",
                    $this->operator === "$="
                );
            default:
                return true;
        }
    }

    /**
     * Compares two values for ordering operators. Numbers and numeric strings
     * are compared as numbers, while other strings are compared byte by byte
     * with strings. Any other combination cannot be compared
     *
     * @param mixed $v1 Attribute value
     * @param mixed $v2 Selector value
     *
     * @return int|null Negative, zero or positive number if the first value is
     *                  lower, equal or greater than the second one, or null if
     *                  the values cannot be compared
     */
    protected function compareOrder($v1, $v2)
    {
        if (Utils::isNumeric($v1) && Utils::isNumeric($v2)) {
            // Adding zero converts numeric strings to int or float
            $v1 += 0;
            $v2 += 0;
            return $v1 < $v2 ? -1 : ($v1 > $v2 ? 1 : 0);
        } elseif (is_string($v1) && is_string($v2)) {
            return strcmp($v1, $v2);
        }
        return null;
    }

    /**
     * Compares two strings. Values that are not strings are compared
     * using their string representation, while arrays and objects never
     * match
     *
     * @param mixed $v1                 Search value
     * @param mixed $v2                 Compare value
     * @param bool  $caseInsensitive    True if the search must be case insensitive
     * @param bool  $matchStart         True if the search must be executed from the
     *                                  beginning of the string
     * @param bool  $matchEnd           True if the search must be executed from the
     *                                  end of the string
     *
     * @return bool
     */
    protected function compareStr($v1, $v2, $caseInsensitive, $matchStart, $matchEnd)
    {
        if (is_array($v2) || is_object($v2)) {
            return false;
        }
        $v1 = (string) $v1;
        $v2 = (string) $v2;
        // String functions fold only ASCII letters, while Unicode case folding
        // can also match ASCII letters with other characters (for example "k"
        // and the Kelvin sign), so non ASCII strings are compared with a regex
        if ($caseInsensitive &&
            (!mb_check_encoding($v1, "ASCII") || !mb_check_encoding($v2, "ASCII"))
        ) {
            return $this->compareStrUnicode($v1, $v2, $matchStart, $matchEnd);
        }
        $len1 = strlen($v1);
        $len2 = strlen($v2);
        if ($matchStart && $matchEnd) {
            if ($len1 !== $len2) {
                return false;
            }
            return $caseInsensitive ? strcasecmp($v1, $v2) === 0 : $v1 === $v2;
        }
        // Empty search values are handled here because substr_compare and
        // strpos do not accept them on older PHP versions
        if ($len1 === 0) {
            return true;
        } elseif ($len1 > $len2) {
            return false;
        } elseif ($matchStart) {
            return substr_compare($v2, $v1, 0, $len1, $caseInsensitive) === 0;
        } elseif ($matchEnd) {
            return substr_compare($v2, $v1, -$len1, $len1, $caseInsensitive) === 0;
        }
        $pos = $caseInsensitive ? stripos($v2, $v1) : strpos($v2, $v1);
        return $pos !== false;
    }

    /**
     * Compares two strings using Unicode case insensitive matching
     *
     * @param string $v1            Search value
     * @param string $v2            Compare value
     * @param bool   $matchStart    True if the search must be executed from the
     *                              beginning of the string
     * @param bool   $matchEnd      True if the search must be executed from the
     *                              end of the string
     *
     * @return bool
     */
    protected function compareStrUnicode($v1, $v2, $matchStart, $matchEnd)
    {
        // The D modifier prevents $ from matching before a final newline
        $regex = "#" .
                 ($matchStart ? "^" : "") .
                 preg_quote($v1, "#") .
                 ($matchEnd ? "$" : "") .
                 "#uiD";
        return preg_match($regex, $v2) === 1;
    }
}