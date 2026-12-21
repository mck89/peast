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
 * Utilities class.
 *
 * @author Marco Marchiò <marco.mm89@gmail.com>
 */
class Utils
{
    /**
     * Converts a string to an array of UTF-8 characters
     *
     * @param string $str            String to convert
     * @param bool   $strictEncoding If false and the string contains invalid
     *                               UTF-8 characters, it will replace those
     *                               characters with the one defined in the
     *                               mbstring.substitute_character setting
     *
     * @return array
     *
     * @throws EncodingException
     */
    static public function stringToUTF8Array($str, $strictEncoding = true)
    {
        if ($str === "") {
            return array();
        }
        $ret = preg_split('//u', $str, -1, PREG_SPLIT_NO_EMPTY);
        if (preg_last_error() === PREG_BAD_UTF8_ERROR) {
            if (!$strictEncoding) {
                $str = mb_convert_encoding($str, 'UTF-8', 'UTF-8');
                $ret = self::stringToUTF8Array($str, false);
            } else {
                throw new EncodingException("String contains invalid UTF-8");
            }
        } elseif ($ret === false) {
            //PCRE runtime errors, for example when its limits are reached
            throw new EncodingException(
                "Unable to split the string (PCRE error code: " .
                preg_last_error() . ")"
            );
        }
        return $ret;
    }

    /**
     * Converts a string to UTF-8
     *
     * @param string $str      String to convert
     * @param string $encoding Encoding of the string
     *
     * @return string
     *
     * @throws EncodingException
     */
    static public function convertToUTF8($str, $encoding)
    {
        try {
            return mb_convert_encoding($str, "UTF-8", $encoding);
        } catch (\ValueError $e) {
            //Thrown by PHP 8+ if the encoding is invalid, previous versions
            //emit a warning
            throw new EncodingException($e->getMessage());
        }
    }

    /**
     * Converts a binary, octal or hexadecimal string to a number, like bindec,
     * octdec and hexdec do, but without triggering the deprecation emitted
     * by newer PHP versions when the result is larger than PHP_INT_MAX: in
     * that case the result is a float. Invalid characters are ignored.
     *
     * @param string $digits Digits to convert
     * @param int    $base   Base: 2, 8 or 16
     *
     * @return int|float
     */
    static public function baseToNumber($digits, $base)
    {
        $digits = strtolower($digits);
        $len = strlen($digits);
        //Fast path: the number fits in an integer, so the native function
        //can be used
        $bits = $base === 16 ? 4 : ($base === 8 ? 3 : 1);
        if ($len * $bits < PHP_INT_SIZE * 8) {
            if ($base === 16) {
                return hexdec($digits);
            } elseif ($base === 8) {
                return octdec($digits);
            }
            return bindec($digits);
        }
        //Same algorithm used by PHP: accumulate in an integer until it
        //overflows, then continue with a float
        $cutoff = (PHP_INT_MAX - PHP_INT_MAX % $base) / $base;
        $cutlim = PHP_INT_MAX % $base;
        $value = 0;
        $isInt = true;
        for ($i = 0; $i < $len; $i++) {
            $c = strpos("0123456789abcdef", $digits[$i]);
            if ($c === false || $c >= $base) {
                continue;
            }
            if ($isInt && ($value > $cutoff || ($value === $cutoff && $c > $cutlim))) {
                $isInt = false;
                $value = (float) $value;
            }
            $value = $value * $base + $c;
        }
        return $value;
    }

    /**
     * Converts a non-negative integer number to a binary, octal or
     * hexadecimal string, like decbin, decoct and dechex do, but it also
     * accepts integer values stored in a float, even if they are larger than
     * PHP_INT_MAX
     *
     * @param int|float $number Number to convert
     * @param int       $base   Base: 2, 8 or 16
     *
     * @return string
     */
    static public function numberToBase($number, $base)
    {
        //Fast path: native functions are correct for non-negative integers,
        //but they accept only integers and throw a TypeError on PHP 8 when
        //they receive a float
        if (is_int($number)) {
            if ($base === 16) {
                return dechex($number);
            } elseif ($base === 8) {
                return decoct($number);
            }
            return decbin($number);
        }
        //Floats, also those larger than PHP_INT_MAX, are converted with the
        //repeated division algorithm: at each step the remainder of the
        //division by the base is the least significant digit, then the
        //digit is removed and the number is divided by the base, until
        //nothing remains. Floating point operations are usually inexact,
        //but here the base is a power of 2, so for every integer value
        //stored in a float fmod is exact, the subtraction gives an integer
        //that can still be represented and the division only changes the
        //exponent of the float, without rounding
        $digits = "";
        do {
            //Remainder of the division by the base, from 0 to $base - 1,
            //converted to the corresponding digit character
            $digit = fmod($number, $base);
            $digits = $digits . substr("0123456789abcdef", (int) $digit, 1);
            //Remove the digit just computed and move to the next one
            $number = ($number - $digit) / $base;
        } while ($number >= 1);
        //Digits are computed from the least significant one, so they are
        //collected in reverse order
        return strrev($digits);
    }

    /**
     * Converts a binary, octal or hexadecimal string to a string of decimal
     * digits. Unlike baseToNumber, the conversion is exact for numbers of
     * any size, since it never uses integers or floats to store the whole
     * number. Invalid characters are ignored.
     *
     * @param string $digits Digits to convert
     * @param int    $base   Base: 2, 8 or 16
     *
     * @return string
     */
    static public function baseToDecimalString($digits, $base)
    {
        $digits = strtolower($digits);
        $len = strlen($digits);
        //The decimal number is stored in an array of chunks of 4 decimal
        //digits each (values from 0 to 9999), starting from the least
        //significant one. Every operation on a chunk produces at most
        //9999 * 16 + 9999, so it always fits in a 32-bit integer
        $chunks = array(0);
        for ($i = 0; $i < $len; $i++) {
            $c = strpos("0123456789abcdef", $digits[$i]);
            if ($c === false || $c >= $base) {
                continue;
            }
            //Multiply the number by the base and add the new digit: the
            //digit is the initial carry, then each chunk is multiplied, the
            //last 4 decimal digits stay in the chunk and the rest is carried
            //to the next chunk
            $carry = $c;
            foreach ($chunks as $k => $chunk) {
                $product = $chunk * $base + $carry;
                $chunks[$k] = $product % 10000;
                $carry = (int) ($product / 10000);
            }
            //Carry left after the most significant chunk becomes a new chunk
            if ($carry) {
                $chunks[] = $carry;
            }
        }
        //Join the chunks starting from the most significant one: it is
        //written as it is, while the others are padded with zeros to 4
        //digits, because their leading zeros are part of the number
        $result = (string) array_pop($chunks);
        while ($chunks) {
            $result .= str_pad(array_pop($chunks), 4, "0", STR_PAD_LEFT);
        }
        return $result;
    }

    /**
     * Returns true if the given value is a number or a numeric string, that is
     * a decimal number without whitespaces, with optional sign, fractional
     * part and exponent. Strings are checked with a regex instead of
     * is_numeric, whose result depends on the PHP version for hexadecimal
     * strings (numeric only on PHP 5) and trailing whitespaces (numeric only
     * since PHP 8)
     *
     * @param mixed $value Value
     *
     * @return bool
     */
    static public function isNumeric($value)
    {
        if (is_int($value) || is_float($value)) {
            return true;
        }
        return is_string($value) && preg_match(
            "/^[+-]?(?:\\d+\\.?\\d*|\\.\\d+)(?:[eE][+-]?\\d+)?$/D", $value
        ) === 1;
    }

    /**
     * Converts a float to an integer if it has no fractional part and it is
     * inside the integer range, otherwise returns it unchanged. Infinite, NaN
     * and out of range values are never cast, since on PHP 8.5+ that cast
     * emits a warning and the result is meaningless anyway
     *
     * @param float $value Value
     *
     * @return int|float
     */
    static public function floatToInt($value)
    {
        //The range check requires PHP_INT_MIN, that is not available on
        //PHP 5, where the cast does not emit warnings and its result is
        //simply discarded by the following comparison when it's not exact.
        //PHP_INT_MIN is a power of 2, so its negation is exactly
        //representable as a float and it is the first value above the
        //integer range: the range is checked as [PHP_INT_MIN, -PHP_INT_MIN).
        //NaN fails both comparisons and infinite values fail one of them
        $checkInt = true;
        if (defined("PHP_INT_MIN")) {
            $checkInt = $value >= PHP_INT_MIN && $value < -(float) PHP_INT_MIN;
        }
        if ($checkInt) {
            $intValue = (int) $value;
            if ($value == $intValue) {
                return $intValue;
            }
        }
        return $value;
    }

    /**
     * Converts an unicode code point to UTF-8. Lone surrogates
     * (U+D800-U+DFFF) are converted to the replacement character U+FFFD
     *
     * @param int $num Unicode code point
     *
     * @return string
     *
     * @codeCoverageIgnore
     */
    static public function unicodeToUtf8($num)
    {
        //From: http://stackoverflow.com/questions/1805802/php-convert-unicode-codepoint-to-utf-8#answer-7153133
        if ($num >= 0xD800 && $num <= 0xDFFF) {
            //Lone surrogates (e.g. "\uD800") cannot be encoded in UTF-8, so
            //they are replaced with U+FFFD to always produce valid UTF-8
            return "\xEF\xBF\xBD";
        } elseif ($num <= 0x7F) {
            return chr($num);
        } elseif ($num <= 0x7FF) {
            return chr(($num >> 6) + 192) .
                   chr(($num & 63) + 128);
        } elseif ($num <= 0xFFFF) {
            return chr(($num >> 12) + 224) .
                   chr((($num >> 6) & 63) + 128) .
                   chr(($num & 63) + 128);
        } elseif ($num <= 0x1FFFFF) {
            return chr(($num >> 18) + 240) .
                   chr((($num >> 12) & 63) + 128) .
                   chr((($num >> 6) & 63) + 128) .
                   chr(($num & 63) + 128);
        }
        return '';
    }

    /**
     * Decodes the unicode escape sequences in an identifier name as it appears
     * in the source code (e.g. "\u0076ar" becomes "var")
     *
     * @param string $name Identifier name
     *
     * @return string
     */
    static public function decodeIdentifierName($name)
    {
        if (strpos($name, "\\") === false) {
            return $name;
        }
        return preg_replace_callback(
            "#\\\\u(?:\{([a-fA-F0-9]+)\}|([a-fA-F0-9]{4}))#",
            function ($match) {
                return Utils::unicodeToUtf8(
                    Utils::baseToNumber($match[1] ? : $match[2], 16)
                );
            },
            $name
        );
    }

    /**
     * Compiled line terminators cache
     *
     * @var array
     */
    protected static $lineTerminatorsCache;

    /**
     * Returns line terminators array
     *
     * @return array
     */
    protected static function getLineTerminators()
    {
        if (!self::$lineTerminatorsCache) {
            self::$lineTerminatorsCache = array();
            foreach (Scanner::$lineTerminatorsChars as $char) {
                self::$lineTerminatorsCache[] = is_int($char) ?
                                                self::unicodeToUtf8($char) :
                                                $char;
            }
        }
        return self::$lineTerminatorsCache;
    }

    /**
     * Converts a surrogate pair of Unicode code points to UTF-8
     *
     * @param string $first  First Unicode code point
     * @param string $second Second Unicode code point
     *
     * @return string
     *
     * @codeCoverageIgnore
     */
    static public function surrogatePairToUtf8($first, $second)
    {
        //From: https://stackoverflow.com/questions/39226593/how-to-convert-utf16-surrogate-pairs-to-equivalent-hex-codepoint-in-php
        $value = ((hexdec($first) & 0x3ff) << 10) | (hexdec($second) & 0x3ff);
        return self::unicodeToUtf8($value + 0x10000);
    }

    /**
     * This function takes a string as it appears in the source code and returns
     * an unquoted version of it
     *
     * @param string $str      The string to unquote
     * @param bool   $template True if the string is the raw value of a
     *                         template element
     *
     * @return string
     */
    static public function unquoteLiteralString($str, $template = false)
    {
        //Remove quotes
        $str = substr($str, 1, -1);

        //Return immediately if the escape character is missing
        if (strpos($str, "\\") === false) {
            return $str;
        }

        $lineTerminators = self::getLineTerminators();

        //Surrogate pairs regex
        $surrogatePairsReg = sprintf(
            'u(?:%1$s|\{%1$s\})\\\\u(?:%2$s|\{%2$s\})',
            "[dD][89abAB][0-9a-fA-F]{2}", "[dD][c-fC-F][0-9a-fA-F]{2}"
        );

        //Handle escapes
        $patterns = array(
            $surrogatePairsReg,
            "u\{[a-fA-F0-9]+\}",
            "u[a-fA-F0-9]{4}",
            "x[a-fA-F0-9]{2}"
        );
        if ($template) {
            //Templates don't allow legacy octal sequences: only \0 not
            //followed by a digit is valid, other digit sequences are invalid
            //and they are kept as they are
            $patterns[] = "0(?![0-9])";
            $patterns[] = "[0-9]+";
        } else {
            //Legacy octal sequences: the regex is greedy, so it takes the
            //longest sequence allowed by the grammar (\377 but \40 + "0")
            $patterns[] = "[0-3][0-7]{0,2}";
            $patterns[] = "[4-7][0-7]?";
        }
        //Line continuations: CRLF is a single line terminator, while LS and PS
        //are multibyte, so they must be matched explicitly because "."
        //matches a single byte
        $patterns[] = "\r\n";
        $patterns = array_merge($patterns, $lineTerminators, array("."));
        $reg = "/\\\\(" . implode("|", $patterns) . ")/s";
        $simpleSequence = array(
            "n" => "\n",
            "f" => "\f",
            "r" => "\r",
            "t" => "\t",
            "v" => "\v",
            "b" => "\x8"
        );
        $replacement = function ($m) use (
            $simpleSequence, $lineTerminators, $template
        ) {
            $type = $m[1][0];
            if (isset($simpleSequence[$type])) {
                // \n, \r, \t ...
                return $simpleSequence[$type];
            } elseif ($type === "u" || $type === "x") {
                //Invalid unicode or hexadecimal sequences
                if (strlen($m[1]) === 1) {
                    return "\\$type";
                }
                // Surrogate pair
                if ($type === "u" && strpos($m[1], "\\") !== false) {
                    $points = explode("\\", $m[1]);
                    return Utils::surrogatePairToUtf8(
                        str_replace(array("{", "}", "u"), "", $points[0]),
                        str_replace(array("{", "}", "u"), "", $points[1])
                    );
                }
                // \uFFFF, \u{FFFF}, \xFF
                $code = substr($m[1], 1);
                $code = str_replace(array("{", "}"), "", $code);
                return Utils::unicodeToUtf8(Utils::baseToNumber($code, 16));
            } elseif ($template && $type >= "0" && $type <= "9") {
                //Invalid digit sequences in templates
                if ($m[1] !== "0") {
                    return "\\" . $m[1];
                }
                // \0
                return "\0";
            } elseif ($type >= "0" && $type <= "7") {
                // \0, \1, \12, \123
                return Utils::unicodeToUtf8(octdec($m[1]));
            } elseif ($m[1] === "\r\n" || in_array($m[1], $lineTerminators)) {
                // Escaped line terminators
                return "";
            } else {
                // Escaped characters
                return $m[1];
            }
        };
        return preg_replace_callback($reg, $replacement, $str);
    }

    /**
     * This function converts a string to a quoted javascript string
     *
     * @param string $str   String to quote
     * @param string $quote Quote character
     *
     * @return string
     */
    static public function quoteLiteralString($str, $quote)
    {
        //Line terminators are not allowed in string literals and an escaped
        //line terminator would be a line continuation, so they are converted
        //to escape sequences. NUL is converted to \x00 because \0 followed
        //by a digit would be a legacy octal sequence
        $map = array(
            "\\" => "\\\\",
            $quote => "\\$quote",
            "\n" => "\\n",
            "\r" => "\\r",
            "\xE2\x80\xA8" => "\\u2028",
            "\xE2\x80\xA9" => "\\u2029",
            "\0" => "\\x00"
        );
        return $quote . strtr($str, $map) . $quote;
    }

    /**
     * This function decodes the HTML entities in JSX strings and texts
     *
     * @param string $str String to decode
     *
     * @return string
     */
    static public function decodeJSXEntities($str)
    {
        //JSX decodes XHTML named entities and numeric entities, leaving unknown
        //and invalid entities unchanged: html_entity_decode with the XHTML
        //table has the same behaviour
        return html_entity_decode($str, ENT_QUOTES | ENT_XHTML, "UTF-8");
    }

    /**
     * This function converts a string to the raw value of a JSX string or text,
     * without delimiters
     *
     * @param string $str   String to encode
     * @param string $chars Characters to encode in addition to "&"
     *
     * @return string
     */
    static public function encodeJSXEntities($str, $chars)
    {
        //JSX strings and texts have no escape sequences, so characters that
        //are not allowed or that would be decoded as entities are converted to
        //entities. "&" is always encoded, otherwise text like "&amp;" would be
        //decoded when parsed again
        $entities = array(
            '"' => "&quot;",
            "'" => "&apos;",
            "<" => "&lt;",
            ">" => "&gt;",
            "{" => "&#123;",
            "}" => "&#125;"
        );
        $map = array("&" => "&amp;");
        for ($i = 0, $l = strlen($chars); $i < $l; $i++) {
            $map[$chars[$i]] = $entities[$chars[$i]];
        }
        return strtr((string) $str, $map);
    }

    /**
     * This function converts a string to the raw value of a template element,
     * without delimiters
     *
     * @param string $str String to escape
     *
     * @return string
     */
    static public function escapeTemplateString($str)
    {
        //Backslashes, backticks and "${" must be escaped to avoid ending the
        //template or starting a substitution. Line terminators are allowed in
        //templates, so they are kept as they are (an escaped line terminator
        //would be a line continuation), except for CR that would be
        //normalized to LF in the cooked value
        return preg_replace_callback(
            "/\\\\|`|\\$\{|\r/",
            function ($m) {
                return $m[0] === "\r" ? "\\r" : "\\" . $m[0];
            },
            $str
        );
    }

    /**
     * Returns the properties map for the given node
     *
     * @param mixed $node Node or class to consider
     *
     * @return array
     */
    static protected function getPropertiesMap($node)
    {
        static $cache = array();

        if ($node instanceof \ReflectionClass) {
            $className = $node->getName();
        } else {
            $className = get_class($node);
        }

        if (!isset($cache[$className])) {
            $class = new \ReflectionClass($className);
            $parent = $class->getParentClass();
            $props = $parent ? self::getPropertiesMap($parent) : array();
            $defaults = $class->getDefaultProperties();
            if (isset($defaults["propertiesMap"])) {
                $props = array_merge($props, $defaults["propertiesMap"]);
            }
            $cache[$className] = $props;
        }
        return $cache[$className];
    }

    /**
     * Returns the properties list for the given node
     *
     * @param Node\Node $node        Node to consider
     * @param bool      $traversable If true it returns only traversable properties
     *
     * @return array
     */
    static public function getNodeProperties(Node\Node $node, $traversable = false)
    {
        static $cache = array();

        $className = get_class($node);
        $key = $traversable ? 1 : 0;
        if (!isset($cache[$className][$key])) {
            $props = self::getPropertiesMap($node);
            $cache[$className][$key] = array_map(
                function ($prop) {
                    $ucProp = ucfirst($prop);
                    return array(
                        "name" => $prop,
                        "getter" => "get$ucProp",
                        "setter" => "set$ucProp"
                    );
                },
                array_keys($traversable ? array_filter($props) : $props)
            );
        }
        return $cache[$className][$key];
    }

    /**
     * Returns the name of the getter method of the given node property,
     * or null if the node does not have that property
     *
     * @param Node\Node $node Node to consider
     * @param string    $name Property name
     *
     * @return string|null
     */
    static public function getNodePropertyGetter(Node\Node $node, $name)
    {
        $props = self::getPropertiesMap($node);
        return array_key_exists($name, $props) ? "get" . ucfirst($name) : null;
    }

    /**
     * Returns an expanded version of the traversable node properties.
     * The return of the function is an array of node properties
     * values with arrays flattened. Missing children (null properties)
     * are excluded, while null elements inside arrays, such as holes in
     * array literals, are kept because they are real positions
     *
     * @param Node\Node $node Node
     *
     * @return array
     */
    static public function getExpandedNodeProperties(Node\Node $node)
    {
        $ret = array();
        $props = self::getNodeProperties($node, true);
        foreach ($props as $prop) {
            $val = $node->{$prop["getter"]}();
            if (is_array($val)) {
                $ret = array_merge($ret, $val);
            } elseif ($val !== null) {
                $ret[] = $val;
            }
        }
        return $ret;
    }

    /**
     * Delete an array element by value
     *
     * @param array $array Array
     * @param mixed $val   Value to remove
     *
     * @return void
     */
    static public function removeArrayValue(&$array, $val)
    {
        $index = array_search($val, $array, true);
        if ($index !== false) {
            array_splice($array, $index, 1);
        }
    }

    /**
     * Returns a string that identifies the given object while it exists.
     * spl_object_id is used when available (PHP >= 7.2), otherwise it falls
     * back to spl_object_hash
     *
     * @param object $obj Object
     *
     * @return string
     */
    static public function getObjectId($obj)
    {
        if (function_exists("spl_object_id")) {
            return (string) spl_object_id($obj);
        }
        return spl_object_hash($obj);
    }
}
