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
 * A node that represents a numeric literal.
 *
 * @author Marco Marchiò <marco.mm89@gmail.com>
 */
class NumericLiteral extends Literal
{
    /**
     * Map of node properties
     *
     * @var array
     */
    protected $propertiesMap = array(
        "format" => false
    );

    //Format constants
    /**
     * Decimal number format
     */
    const DECIMAL = "decimal";

    /**
     * Hexadecimal number format
     */
    const HEXADECIMAL = "hexadecimal";

    /**
     * Octal number format
     */
    const OCTAL = "octal";

    /**
     * Binary number format
     */
    const BINARY = "binary";

    /**
     * Node's numeric format
     *
     * @var string
     */
    protected $format = self::DECIMAL;

    /**
     * Numeric forms conversion rules
     *
     * @var array
     */
    protected $forms = array(
        "b" => array(
            "check" => "/^0b[01]+[01_]*$/i",
            "base" => 2,
            "format" => self::BINARY
        ),
        "o" => array(
            "check" => "/^0o[0-7]+[0-7_]*$/i",
            "base" => 8,
            "format" => self::OCTAL
        ),
        "x" => array(
            "check" => "/^0x[0-9a-f]+[0-9a-f_]*$/i",
            "base" => 16,
            "format" => self::HEXADECIMAL
        ),
    );

    /**
     * Sets node's value
     *
     * @param float $value Value
     *
     * @return $this
     */
    public function setValue($value)
    {
        $this->value = Utils::floatToInt((float) $value);
        //Recalculate the raw value, switching to the decimal format if the
        //new value cannot be represented in the current one
        $raw = $this->computeRaw($this->format);
        if ($raw === null) {
            $this->format = self::DECIMAL;
            $raw = $this->computeRaw($this->format);
        }
        $this->raw = $raw;
        return $this;
    }

    /**
     * Sets node's raw value
     *
     * @param mixed $raw Raw value
     *
     * @return $this
     *
     * @throws \Exception
     */
    public function setRaw($raw)
    {
        $value = $raw;
        $format = self::DECIMAL;
        if (is_string($value) && $value !== "") {
            //Hexadecimal, binary or octal
            $startZero = $value[0] === "0";
            $form = $startZero && isset($value[1]) ? strtolower($value[1]) : null;
            //Numeric separator cannot appear at the beginning or at the end of the number
            if (preg_match("/^_|_$/", $value)) {
                throw new \Exception("Invalid numeric value");
            } elseif (isset($this->forms[$form !== null ? $form : ''])) {
                $formDef = $this->forms[$form];
                if (!preg_match($formDef["check"], $value)) {
                    throw new \Exception("Invalid " . $formDef["format"]);
                }
                $value = str_replace("_", "", $value);
                $value = Utils::baseToNumber(substr($value, 2), $formDef["base"]);
                $format = $formDef["format"];
            } elseif ($startZero && preg_match("/^0[0-7_]+$/", $value)) {
                //Legacy octal form
                $value = str_replace("_", "", $value);
                $value = Utils::baseToNumber($value, 8);
                $format = self::OCTAL;
            } elseif (
                preg_match("/^([\d_]*\.?[\d_]*)(?:e[+\-]?[\d_]+)?$/i", $value, $match) &&
                $match[1] !== "" &&
                $match[1] !== "." &&
                !preg_match("/_e|e[+-]?_|_$/", $value)
            ) {
                $value = str_replace("_", "", $value);
            } else {
                throw new \Exception("Invalid numeric value");
            }
        } elseif (!is_int($value) && !is_float($value)) {
            throw new \Exception("Invalid numeric value");
        }
        $this->format = $format;
        $this->value = Utils::floatToInt((float) $value);
        $this->raw = $raw;
        return $this;
    }

    /**
     * Returns node's numeric format
     *
     * @return string
     */
    public function getFormat()
    {
        return $this->format;
    }

    /**
     * Sets node's numeric format. Binary, octal and hexadecimal formats can
     * be used only for finite integer values.
     *
     * @param string $format Format, one of the format constants
     *
     * @return $this
     *
     * @throws \Exception
     */
    public function setFormat($format)
    {
        $raw = $this->computeRaw($format);
        if ($raw === null) {
            throw new \Exception("Value cannot be represented in $format format");
        }
        $this->format = $format;
        $this->raw = $raw;
        return $this;
    }

    /**
     * Returns the raw value of the node's value in the given format, or null
     * if the value cannot be represented in that format
     *
     * @param string $format Format, one of the format constants
     *
     * @return string|null
     */
    protected function computeRaw($format)
    {
        $value = $this->value;
        //Binary, octal and hexadecimal formats are described by the
        //conversion rules in $this->forms, whose keys are the letters used
        //in the prefix ("b", "o", "x"): search the rule for the requested
        //format to get prefix and base
        foreach ($this->forms as $prefix => $formDef) {
            if ($formDef["format"] === $format) {
                //Values are always integers or floats. Integers can always
                //be converted, while floats can be converted only if they
                //contain an integer value: in JavaScript these formats do
                //not allow a fractional part, an exponent, Infinity or NaN
                if (
                    is_float($value) &&
                    (!is_finite($value) || floor($value) != $value)
                ) {
                    return null;
                }
                //These formats cannot express a sign, so the digits are
                //computed on the absolute value and a minus is written
                //before the prefix, like the unary operator in JavaScript
                //(e.g. -0x1). The absolute value of the smallest integer is
                //a float, that numberToBase can convert as well
                $sign = $value < 0 ? "-" : "";
                return $sign . "0" . $prefix .
                       Utils::numberToBase(abs($value), $formDef["base"]);
            }
        }
        //Decimal format, or a format that is not one of the constants.
        //NaN and infinite values have no numeric literal form in JavaScript,
        //so they are written as the corresponding global identifiers (NaN,
        //Infinity, -Infinity), that keep the same meaning in the rendered
        //code. This also avoids the cast of NaN to string, that emits a
        //warning in PHP 8.5
        if (is_float($value) && is_nan($value)) {
            return "NaN";
        }
        if (is_float($value) && is_infinite($value)) {
            return $value < 0 ? "-Infinity" : "Infinity";
        }
        return (string) $value;
    }

    /**
     * Returns a serializable version of the node
     *
     * @return array
     */
    #[\ReturnTypeWillChange]
    public function jsonSerialize()
    {
        $ret = parent::jsonSerialize();
        //Infinite and NaN values cannot be JSON encoded, so they are
        //serialized as null, like JSON.stringify does, while the raw value
        //still contains the original number
        if (is_float($this->value) && !is_finite($this->value)) {
            $ret["value"] = null;
        }
        return $ret;
    }
}
