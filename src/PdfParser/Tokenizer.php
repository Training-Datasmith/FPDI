<?php

declare (strict_types=1);
/**
 * This file is part of FPDI
 *
 * @package   setasign\Fpdi
 * @copyright Copyright (c) 2026 Setasign GmbH & Co. KG (https://www.setasign.com)
 * @license   http://opensource.org/licenses/mit-license The MIT License
 */
namespace setasign\Fpdi\Pdf_Parser;

/**
 * A tokenizer class.
 */
class Tokenizer
{
    /**
     * @var StreamReader
     */
    protected $stream_reader;
    /**
     * A token stack.
     *
     * @var string[]
     */
    protected $stack = [];
    /**
     * Tokenizer constructor.
     */
    public function __construct(Stream_Reader $stream_reader)
    {
        $this->stream_reader = $stream_reader;
    }
    /**
     * Get the stream reader instance.
     *
     * @return StreamReader
     */
    public function get_stream_reader()
    {
        return $this->stream_reader;
    }
    /**
     * Clear the token stack.
     */
    public function clear_stack(): void
    {
        $this->stack = [];
    }
    /**
     * Push a token onto the stack.
     *
     * @param string $token
     */
    public function push_stack($token): void
    {
        $this->stack[] = $token;
    }
    /**
     * Get next token.
     *
     * @return false|string
     */
    public function get_next_token()
    {
        $token = \array_pop($this->stack);
        if ($token !== null) {
            return $token;
        }
        if (($byte = $this->stream_reader->read_byte()) === false) {
            return false;
        }
        if (\in_array($byte, [" ", "\n", "\r", "\f", "\t", "\x00"], true)) {
            if ($this->leap_white_spaces() === false) {
                return false;
            }
            $byte = $this->stream_reader->read_byte();
        }
        switch ($byte) {
            case '/':
            case '[':
            case ']':
            case '(':
            case ')':
            case '{':
            case '}':
            case '<':
            case '>':
                return $byte;
            case '%':
                $this->stream_reader->read_line();
                return $this->get_next_token();
        }
        /* This way is faster than checking single bytes.
         */
        $buffer_offset = $this->stream_reader->get_offset();
        do {
            $last_buffer = $this->stream_reader->get_buffer(false);
            $pos = \strcspn($last_buffer, "\x00\t\n\f\r ()<>[]{}/%", $buffer_offset);
        } while ($buffer_offset + $pos === \strlen($last_buffer) && $this->stream_reader->increase_length());
        $result = \substr($last_buffer, $buffer_offset - 1, $pos + 1);
        $this->stream_reader->set_offset($buffer_offset + $pos);
        return $result;
    }
    /**
     * Leap white spaces.
     */
    public function leap_white_spaces(): bool
    {
        do {
            if (!$this->stream_reader->ensure_content()) {
                return false;
            }
            $buffer = $this->stream_reader->get_buffer(false);
            $matches = \strspn($buffer, " \n\f\r\t\x00", $this->stream_reader->get_offset());
            if ($matches > 0) {
                $this->stream_reader->add_offset($matches);
            }
        } while ($this->stream_reader->get_offset() >= $this->stream_reader->get_buffer_length());
        return true;
    }
}