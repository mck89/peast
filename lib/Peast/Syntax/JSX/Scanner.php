<?php
/**
 * This file is part of the Peast package
 *
 * (c) Marco Marchiò <marco.mm89@gmail.com>
 *
 * For the full copyright and license information refer to the LICENSE file
 * distributed with this source code
 */
namespace Peast\Syntax\JSX;

use Peast\Syntax\Token;

/**
 * JSX scanner trait
 *
 * @author Marco Marchiò <marco.mm89@gmail.com>
 */
trait Scanner
{
    /**
     * Tries to reconsume the current token as a jsx text if possible
     *
     * @return Token|null
     */
    public function reconsumeCurrentTokenAsJSXText()
    {
        //Current and next tokens must be reset and the open brackets count must be correct
        //like they were never scanned
        foreach (array($this->currentToken, $this->nextToken) as $token) {
            if ($token && isset($this->brackets[$token->value])) {
                if ($refBracket = $this->brackets[$token->value]) {
                    $this->openBrackets[$refBracket]++;
                } else {
                    $this->openBrackets[$token->value]--;
                }
            }
        }
        $this->nextToken = null;
        $this->currentToken = null;

        $startPosition = $this->getPosition();
        $this->setScanPosition($startPosition);
        //Characters ">" and "}" are not allowed in jsx text, they must be written
        //as expressions (e.g. {">"}) or html entities, so they are stop characters
        //too and an error is thrown if one of them is found
        $result = $this->consumeUntil(array("{", "<", ">", "}"), false, false);
        $char = $this->source->charAt($this->index);
        if ($char === ">" || $char === "}") {
            $this->error();
        }
        //"<!" cannot start a jsx child, and it must be rejected here because
        //in scripts the scan of the next token would skip "<!--" as an html
        //comment, hiding the rest of the line
        if ($char === "<" && $this->source->charAt($this->index + 1) === "!") {
            $this->index++;
            $this->column++;
            $this->error();
        }
        if ($result) {
            $this->currentToken = new Token(Token::TYPE_JSX_TEXT, $result[0]);
            $this->currentToken->location->start = $startPosition;
            $this->currentToken->location->end = $this->getPosition(true);
        }
        return $this->currentToken;
    }

    /**
     * Reconsumes the current token in jsx mode
     *
     * @return Token|null
     */
    public function reconsumeCurrentTokenInJSXMode()
    {
        $this->jsx = true;
        $this->nextToken = null;
        $this->currentToken = null;
        $startPosition = $this->getPosition();
        $this->setScanPosition($startPosition);
        $token = $this->getToken();
        $this->jsx = false;
        return $token;
    }

    /**
     * String scanning method in jsx mode
     *
     * @return Token|null
     */
    public function scanJSXString()
    {
        //JSX strings have no escape sequences and can contain line
        //terminators, so they end only at the closing quote
        $char = $this->source->charAt($this->index);
        if ($char === "'" || $char === '"') {
            $this->index++;
            $this->column++;
            $buffer = $this->consumeUntil(array($char), false);
            if ($buffer === null) {
                $this->error("Unterminated string");
            }
            return new Token(Token::TYPE_STRING_LITERAL, $char . $buffer[0]);
        }
        return null;
    }

    /**
     * String punctuator method in jsx mode
     *
     * @return Token|null
     */
    public function scanJSXPunctuator()
    {
        //The ">" character in jsx mode must be emitted in its own token
        //without matching longer sequences like ">>"
        $char = $this->source->charAt($this->index);
        if ($char === ">") {
            $this->index++;
            $this->column++;
            return new Token(Token::TYPE_PUNCTUATOR, $char);
        }
        return $this->scanPunctuator();
    }

    /**
     * Identifier scanning method in jsx mode
     *
     * @return Token|null
     */
    public function scanJSXIdentifier()
    {
        $buffer = "";
        $char = $this->source->charAt($this->index);
        if ($char !== null && $this->isIdentifierChar($char)) {

            do {
                $buffer .= $char;
                $this->index++;
                $this->column++;
                $char = $this->source->charAt($this->index);
            } while (
                $char !== null &&
                ($this->isIdentifierChar($char, false) || $char === "-")
            );
        }

        return $buffer === "" ? null : new Token(Token::TYPE_JSX_IDENTIFIER, $buffer);
    }
}
