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
 * Source code to scan. It decodes the source to UTF-8 and gives access to its
 * characters by index.
 *
 * Splitting the source into an array of characters would use a lot of memory
 * (an element for every character), so the source is kept as a string where
 * every multibyte character is replaced by a single placeholder byte: in this
 * way byte offsets match character indices. The original multibyte characters
 * are stored in a sparse array indexed by position.
 *
 * @author Marco Marchiò <marco.mm89@gmail.com>
 */
class Source
{
    /**
     * Placeholder byte for multibyte characters. It can't appear alone in
     * valid UTF-8 so it can't be confused with other characters
     */
    const MULTIBYTE_PLACEHOLDER = "\x80";

    /**
     * Source length in characters. It must be considered read-only
     *
     * @var int
     */
    public $length;

    /**
     * Source where multibyte characters are replaced by MULTIBYTE_PLACEHOLDER
     *
     * @var string
     */
    protected $source;

    /**
     * Multibyte characters of the source indexed by position
     *
     * @var array
     */
    protected $multibyteChars = array();

    /**
     * Class constructor
     *
     * @param string $source         Source code
     * @param string $encoding       Source encoding, if not given it's
     *                               detected from the BOM or UTF-8 is assumed
     * @param bool   $strictEncoding If false and the source contains invalid
     *                               UTF-8 characters, it will replace those
     *                               characters with the one defined in the
     *                               mbstring.substitute_character setting
     *
     * @throws EncodingException
     */
    function __construct($source, $encoding = null, $strictEncoding = true)
    {
        //Strip BOM characters from the source
        $this->stripBOM($source, $encoding);

        //Convert to UTF8 if needed
        if ($encoding && !preg_match("/UTF-?8/i", $encoding)) {
            $source = Utils::convertToUTF8($source, $encoding);
        }

        if (!preg_match('//u', $source)) {
            if ($strictEncoding) {
                throw new EncodingException("String contains invalid UTF-8");
            }
            $source = mb_convert_encoding($source, "UTF-8", "UTF-8");
        }

        //The idea is to loop all multibyte characters and store them in a parallel array
        //with their index as the key, while in the string they will be replaced by that
        //MULTIBYTE_PLACEHOLDER that is a byte that can't be reached in utf-8 for single
        //byte characters. This allows to keep the source as a string composed only by single
        //byte characters that is faster and more memory efficient. Also for ASCII only strings
        //only the original string will be used.
        $shared = array();
        $offset = $index = 0;
        while (preg_match('/[\x80-\xFF]+/', $source, $match, PREG_OFFSET_CAPTURE, $offset)) {
            list($sequence, $start) = $match[0];
            $index += $start - $offset;
            $offset = $start + strlen($sequence);
            foreach (Utils::stringToUTF8Array($sequence) as $char) {
                //Repeated characters share the same string to save memory
                if (!isset($shared[$char])) {
                    $shared[$char] = $char;
                }
                $this->multibyteChars[$index++] = $shared[$char];
            }
        }
        if ($this->multibyteChars) {
            $source = preg_replace(
                '/[^\x00-\x7F]/u', self::MULTIBYTE_PLACEHOLDER, $source
            );
        }
        $this->source = $source;
        $this->length = strlen($source);
    }

    /**
     * Strips BOM characters from the source and detects source encoding if not
     * given by the user or if the user gave an encoding without byte order
     * (UTF-16 or UTF-32)
     *
     * @param string $source   Source
     * @param string $encoding User specified encoding
     *
     * @return void
     */
    protected function stripBOM(&$source, &$encoding)
    {
        //The UTF-32LE BOM starts with the UTF-16LE one, so it must be checked
        //first
        $boms = array(
            "UTF-8" => "\xEF\xBB\xBF",
            "UTF-32BE" => "\x00\x00\xFE\xFF",
            "UTF-32LE" => "\xFF\xFE\x00\x00",
            "UTF-16BE" => "\xFE\xFF",
            "UTF-16LE" => "\xFF\xFE",
        );
        foreach ($boms as $bomEncoding => $bom) {
            if (strncmp($source, $bom, strlen($bom)) === 0) {
                $source = (string) substr($source, strlen($bom));
                //Without the BOM, mbstring would assume big endian for UTF-16
                //and UTF-32, so the byte order is taken from the BOM
                if (!$encoding || preg_match("/^UTF-?(16|32)$/i", $encoding)) {
                    $encoding = $bomEncoding;
                }
                return;
            }
        }
    }

    /**
     * Returns the character at the given index or null if the index is beyond
     * the end of the source
     *
     * @param int $index Index
     *
     * @return string|null
     */
    public function charAt($index)
    {
        if ($index >= $this->length) {
            return null;
        }
        $char = $this->source[$index];
        //If it's the mutlibyte placeholder character, return the original
        //multibyte character
        return $char === self::MULTIBYTE_PLACEHOLDER ?
               $this->multibyteChars[$index] :
               $char;
    }

    /**
     * Returns the portion of the source that starts at the given index and
     * has the given length in characters
     *
     * @param int $index  Start index
     * @param int $length Length in characters
     *
     * @return string
     */
    public function substr($index, $length)
    {
        if ($length <= 0 || $index >= $this->length) {
            return "";
        }
        $str = substr($this->source, $index, $length);
        if (!$this->multibyteChars ||
            ($pos = strpos($str, self::MULTIBYTE_PLACEHOLDER)) === false
        ) {
            return $str;
        }
        //Restore the original multibyte characters
        $ret = "";
        $offset = 0;
        do {
            $ret .= substr($str, $offset, $pos - $offset) .
                    $this->multibyteChars[$index + $pos];
            $offset = $pos + 1;
        } while (
            ($pos = strpos($str, self::MULTIBYTE_PLACEHOLDER, $offset)) !== false
        );
        return $ret . substr($str, $offset);
    }

    /**
     * Returns the length of the sequence that starts at the given index and
     * is composed only by the given characters. Only single byte characters
     * are supported, so the sequence always stops at multibyte characters
     *
     * @param string $chars Allowed characters
     * @param int    $index Start index
     *
     * @return int
     */
    public function spanOf($chars, $index)
    {
        //The placeholder is never in $chars so multibyte characters stop the
        //sequence
        return $index < $this->length ?
               strspn($this->source, $chars, $index) :
               0;
    }

    /**
     * Returns the index of the first occurrence of the given string starting
     * from the given index, or null if it's not found. Only strings composed
     * by single byte characters are supported
     *
     * @param string $needle String to search
     * @param int    $index  Start index
     *
     * @return int|null
     */
    public function indexOf($needle, $index)
    {
        if ($index >= $this->length) {
            return null;
        }
        $pos = strpos($this->source, $needle, $index);
        return $pos === false ? null : $pos;
    }

    /**
     * Returns the index of the first of the given characters starting from
     * the given index, or null if none of them is found
     *
     * @param array $chars Characters to search
     * @param int   $index Start index
     *
     * @return int|null
     */
    public function indexOfAny($chars, $index)
    {
        //Single byte characters are searched with strcspn. If there are
        //multibyte characters, the search stops at every placeholder too, and
        //it continues if the original character is not one of those searched
        $mask = "";
        $multibyte = array();
        foreach ($chars as $char) {
            if (strlen($char) === 1) {
                $mask .= $char;
            } else {
                $multibyte[$char] = true;
            }
        }
        if ($multibyte && $this->multibyteChars) {
            $mask .= self::MULTIBYTE_PLACEHOLDER;
        } else {
            $multibyte = null;
        }
        while ($index < $this->length) {
            $index += strcspn($this->source, $mask, $index);
            if ($index >= $this->length) {
                break;
            }
            if (!$multibyte ||
                $this->source[$index] !== self::MULTIBYTE_PLACEHOLDER ||
                isset($multibyte[$this->multibyteChars[$index]])
            ) {
                return $index;
            }
            $index++;
        }
        return null;
    }
}
