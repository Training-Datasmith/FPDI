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
 * A stream reader class
 */
class Stream_Reader
{
    /**
     * Creates a stream reader instance by a string value.
     *
     * @param string $content
     * @param int $maxMemory
     */
    public static function create_by_string($content, $max_memory = 2097152): self
    {
        $h = \fopen('php://temp/maxmemory:' . (int) $max_memory, 'r+b');
        \fwrite($h, $content);
        \rewind($h);
        return new self($h, true);
    }
    /**
     * Creates a stream reader instance by a filename.
     *
     * @param string $filename
     */
    public static function create_by_file($filename): self
    {
        $h = \fopen($filename, 'rb');
        return new self($h, true);
    }
    /**
     * Defines whether the stream should be closed when the stream reader instance is deconstructed or not.
     *
     * @var bool
     */
    protected $close_stream;
    /**
     * The stream resource.
     *
     * @var resource
     */
    protected $stream;
    /**
     * The byte-offset position in the stream.
     *
     * @var int
     */
    protected $position;
    /**
     * The byte-offset position in the buffer.
     *
     * @var int
     */
    protected $offset;
    /**
     * The buffer length.
     *
     * @var int
     */
    protected $buffer_length;
    /**
     * The total length of the stream.
     *
     * @var int
     */
    protected $total_length;
    /**
     * The buffer.
     *
     * @var string
     */
    protected $buffer;
    /**
     * StreamReader constructor.
     *
     * @param resource $stream
     * @param bool $closeStream Defines whether to close the stream resource if the instance is destructed or not.
     */
    public function __construct($stream, $close_stream = false)
    {
        if (!\is_resource($stream)) {
            throw new \InvalidArgumentException('No stream given.');
        }
        $meta_data = \stream_get_meta_data($stream);
        if (!$meta_data['seekable']) {
            throw new \InvalidArgumentException('Given stream is not seekable!');
        }
        if (fseek($stream, 0) === -1) {
            throw new \InvalidArgumentException('Given stream is not seekable!');
        }
        $this->stream = $stream;
        $this->close_stream = $close_stream;
        $this->reset();
    }
    /**
     * The destructor.
     */
    public function __destruct()
    {
        $this->clean_up();
    }
    /**
     * Closes the file handle.
     */
    public function clean_up(): void
    {
        if ($this->close_stream && is_resource($this->stream)) {
            \fclose($this->stream);
        }
    }
    /**
     * Returns the byte length of the buffer.
     *
     * @param bool $atOffset
     * @return int
     */
    public function get_buffer_length($at_offset = false)
    {
        if ($at_offset === false) {
            return $this->buffer_length;
        }
        return $this->buffer_length - $this->offset;
    }
    /**
     * Get the current position in the stream.
     *
     * @return int
     */
    public function get_position()
    {
        return $this->position;
    }
    /**
     * Returns the current buffer.
     *
     * @param bool $atOffset
     * @return string
     */
    public function get_buffer($at_offset = true)
    {
        if ($at_offset === false) {
            return $this->buffer;
        }
        return \substr($this->buffer, $this->offset);
    }
    /**
     * Gets a byte at a specific position in the buffer.
     *
     * If the position is invalid the method will return false.
     *
     * If the $position parameter is set to null the value of $this->offset will be used.
     *
     * @param int|null $position
     * @return string|bool
     */
    public function get_byte($position = null)
    {
        $position = (int) ($position ?? $this->offset);
        if ($position >= $this->buffer_length && (!$this->increase_length() || $position >= $this->buffer_length)) {
            return false;
        }
        return $this->buffer[$position];
    }
    /**
     * Returns a byte at a specific position, and set the offset to the next byte position.
     *
     * If the position is invalid the method will return false.
     *
     * If the $position parameter is set to null the value of $this->offset will be used.
     *
     * @param int|null $position
     * @return string|bool
     */
    public function read_byte($position = null)
    {
        if ($position !== null) {
            $position = (int) $position;
            // check if needed bytes are available in the current buffer
            if (!($position >= $this->position && $position < $this->position + $this->buffer_length)) {
                $this->reset($position);
                $offset = $this->offset;
            } else {
                $offset = $position - $this->position;
            }
        } else {
            $offset = $this->offset;
        }
        if ($offset >= $this->buffer_length && (!$this->increase_length() || $offset >= $this->buffer_length)) {
            return false;
        }
        $this->offset = $offset + 1;
        return $this->buffer[$offset];
    }
    /**
     * Read bytes from the current or a specific offset position and set the internal pointer to the next byte.
     *
     * If the position is invalid the method will return false.
     *
     * If the $position parameter is set to null the value of $this->offset will be used.
     *
     * @param int $length
     * @param int|null $position
     * @return string|false
     */
    public function read_bytes($length, $position = null)
    {
        $length = (int) $length;
        if ($position !== null) {
            // check if needed bytes are available in the current buffer
            if (!($position >= $this->position && $position < $this->position + $this->buffer_length)) {
                $this->reset($position, $length);
                $offset = $this->offset;
            } else {
                $offset = $position - $this->position;
            }
        } else {
            $offset = $this->offset;
        }
        if ($offset + $length > $this->buffer_length && (!$this->increase_length($length) || $offset + $length > $this->buffer_length)) {
            return false;
        }
        $bytes = \substr($this->buffer, $offset, $length);
        $this->offset = $offset + $length;
        return $bytes;
    }
    /**
     * Read a line from the current position.
     *
     * @param int $length
     * @return string|bool
     */
    public function read_line($length = 1024)
    {
        if ($this->ensure_content() === false) {
            return false;
        }
        $line = '';
        while ($this->ensure_content()) {
            $char = $this->read_byte();
            if ($char === "\n") {
                break;
            }
            if ($char === "\r") {
                if ($this->get_byte() === "\n") {
                    $this->add_offset(1);
                }
                break;
            }
            $line .= $char;
            if (\strlen($line) >= $length) {
                break;
            }
        }
        return $line;
    }
    /**
     * Set the offset position in the current buffer.
     *
     * @param int $offset
     */
    public function set_offset($offset): void
    {
        if ($offset > $this->buffer_length || $offset < 0) {
            throw new \OutOfRangeException(\sprintf('Offset (%s) out of range (length: %s)', $offset, $this->buffer_length));
        }
        $this->offset = (int) $offset;
    }
    /**
     * Returns the current offset in the current buffer.
     *
     * @return int
     */
    public function get_offset()
    {
        return $this->offset;
    }
    /**
     * Add an offset to the current offset.
     *
     * @param int $offset
     */
    public function add_offset($offset): void
    {
        $this->set_offset($this->offset + $offset);
    }
    /**
     * Make sure that there is at least one character beyond the current offset in the buffer.
     */
    public function ensure_content(): bool
    {
        while ($this->offset >= $this->buffer_length) {
            if (!$this->increase_length()) {
                return false;
            }
        }
        return true;
    }
    /**
     * Returns the stream.
     *
     * @return resource
     */
    public function get_stream()
    {
        return $this->stream;
    }
    /**
     * Gets the total available length.
     *
     * @return int
     */
    public function get_total_length()
    {
        if ($this->total_length === null) {
            $stat = \fstat($this->stream);
            $this->total_length = $stat['size'];
        }
        return $this->total_length;
    }
    /**
     * Resets the buffer to a position and re-read the buffer with the given length.
     *
     * If the $pos parameter is negative the start buffer position will be the $pos'th position from
     * the end of the file.
     *
     * If the $pos parameter is negative and the absolute value is bigger then the totalLength of
     * the file $pos will set to zero.
     *
     * @param int|null $pos Start position of the new buffer
     * @param int $length Length of the new buffer. Mustn't be negative
     */
    public function reset($pos = 0, $length = 200): void
    {
        if ($pos === null) {
            $pos = $this->position + $this->offset;
        } elseif ($pos < 0) {
            $pos = \max(0, $this->get_total_length() + $pos);
        }
        \fseek($this->stream, $pos);
        $this->position = $pos;
        $this->offset = 0;
        if ($length > 0) {
            $this->buffer = (string) \fread($this->stream, $length);
        } else {
            $this->buffer = '';
        }
        $this->buffer_length = \strlen($this->buffer);
        // If a stream wrapper is in use it is possible that
        // length values > 8096 will be ignored, so use the
        // increaseLength()-method to correct that behavior
        if ($this->buffer_length < $length && $this->increase_length($length - $this->buffer_length)) {
            // increaseLength parameter is $minLength, so cut to have only the required bytes in the buffer
            $this->buffer = (string) \substr($this->buffer, 0, $length);
            $this->buffer_length = \strlen($this->buffer);
        }
    }
    /**
     * Ensures bytes in the buffer with a specific length and location in the file.
     *
     * @param int $pos
     * @param int $length
     * @see reset()
     */
    public function ensure($pos, $length): void
    {
        if ($pos >= $this->position && $pos < $this->position + $this->buffer_length && $this->position + $this->buffer_length >= $pos + $length) {
            $this->offset = $pos - $this->position;
        } else {
            $this->reset($pos, $length);
        }
    }
    /**
     * Forcefully read more data into the buffer.
     *
     * @param int $minLength
     * @return bool Returns false if the stream reaches the end
     */
    public function increase_length($min_length = 100): bool
    {
        $length = \max($min_length, 100);
        if (\feof($this->stream) || $this->get_total_length() === $this->position + $this->buffer_length) {
            return false;
        }
        $new_length = $this->buffer_length + $length;
        do {
            $this->buffer .= \fread($this->stream, $new_length - $this->buffer_length);
            $this->buffer_length = \strlen($this->buffer);
        } while ($this->buffer_length !== $new_length && !\feof($this->stream));
        return true;
    }
}