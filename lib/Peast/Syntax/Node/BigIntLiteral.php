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

use Peast\Syntax\Utils;

/**
 * A node that represents a BigInt literal.
 *
 * @author Marco Marchiò <marco.mm89@gmail.com>
 */
class BigIntLiteral extends Literal
{
    /**
     * Map of node properties
     *
     * @var array
     */
    protected $propertiesMap = array(
        "bigint" => false
    );

    /**
     * Node's value
     *
     * @var mixed
     */
    protected $bigint;

    /**
     * Numeric forms of BigInt literals: base and regex that validates the
     * digits after the prefix, with numeric separators allowed only between
     * two digits
     *
     * @var array
     */
    protected $forms = array(
        "b" => array("base" => 2, "check" => "/^[01](?:_?[01])*$/"),
        "o" => array("base" => 8, "check" => "/^[0-7](?:_?[0-7])*$/"),
        "x" => array("base" => 16, "check" => "/^[0-9a-f](?:_?[0-9a-f])*$/i"),
    );

    /**
     * Sets node's value. Value and raw value are the same, that is the
     * BigInt literal as it appears in the code, including the "n" suffix
     *
     * @param string $value Value
     *
     * @return $this
     *
     * @throws \Exception
     */
    public function setValue($value)
    {
        return $this->setRaw($value);
    }

    /**
     * Sets node's raw value and calculates the bigint value, that is the
     * number as a string of decimal digits, without "n" suffix and numeric
     * separators
     *
     * @param mixed $raw Raw value
     *
     * @return $this
     *
     * @throws \Exception
     */
    public function setRaw($raw)
    {
        $raw = (string) $raw;
        //The literal must end with the "n" suffix, that is removed to get
        //the digits
        $len = strlen($raw);
        if ($len < 2 || $raw[$len - 1] !== "n") {
            throw new \Exception("Invalid BigInt value");
        }
        $digits = substr($raw, 0, -1);
        $form = $digits[0] === "0" && isset($digits[1]) ?
                strtolower($digits[1]) :
                null;
        if ($form !== null && isset($this->forms[$form])) {
            //Binary, octal or hexadecimal: validate the digits after the
            //prefix, then convert them to decimal without precision loss,
            //since BigInt values can be larger than PHP_INT_MAX
            $formDef = $this->forms[$form];
            $digits = substr($digits, 2);
            if (!preg_match($formDef["check"], $digits)) {
                throw new \Exception("Invalid BigInt value");
            }
            $bigint = Utils::baseToDecimalString(
                str_replace("_", "", $digits), $formDef["base"]
            );
        } elseif (preg_match("/^(?:0|[1-9](?:_?\d)*)$/", $digits)) {
            //Decimal: leading zeros are not allowed, so it's enough to
            //remove numeric separators
            $bigint = str_replace("_", "", $digits);
        } else {
            throw new \Exception("Invalid BigInt value");
        }
        $this->value = $this->raw = $raw;
        $this->bigint = $bigint;
        return $this;
    }

    /**
     * Returns node's bigint value, that is the number as a string of decimal
     * digits, without "n" suffix and numeric separators
     *
     * @return string
     */
    public function getBigint()
    {
        return $this->bigint;
    }

    /**
     * Sets node's bigint value. It accepts an integer or a string in any of
     * the forms allowed for BigInt literals, with or without the "n" suffix:
     * the raw value becomes the given number followed by "n", while the
     * bigint value is converted to decimal digits
     *
     * @param int|string $bigint Value
     *
     * @return $this
     *
     * @throws \Exception
     */
    public function setBigint($bigint)
    {
        $bigint = (string) $bigint;
        if (substr($bigint, -1) !== "n") {
            $bigint .= "n";
        }
        return $this->setRaw($bigint);
    }
}
