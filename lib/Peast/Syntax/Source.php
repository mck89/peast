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
            $source = mb_convert_encoding($source, "UTF-8", $encoding);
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
     * given by the user
     *
     * @param string $source   Source
     * @param string $encoding User specified encoding
     *
     * @return void
     */
    protected function stripBOM(&$source, &$encoding)
    {
        $boms = array(
            "\xEF" => array(array("\xBB", "\xBF"), "UTF-8"),
            "\xFE" => array(array("\xFF"), "UTF-16BE"),
            "\xFF" => array(array("\xFE"), "UTF-16LE"),
        );
        if (!isset($source[0]) || !isset($boms[$source[0]])) {
            return;
        }
        $bom = $boms[$source[0]];
        $l = count($bom[0]);
        for ($i = 0; $i < $l; $i++) {
            if (!isset($source[$i + 1]) || $source[$i + 1] !== $bom[0][$i]) {
                return;
            }
        }
        $source = substr($source, $l + 1);
        if (!$encoding) {
            $encoding = $bom[1];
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
}
