<?php

declare (strict_types=1);
/**
 * This file is part of FPDI
 *
 * @package   setasign\Fpdi
 * @copyright Copyright (c) 2026 Setasign GmbH & Co. KG (https://www.setasign.com)
 * @license   http://opensource.org/licenses/mit-license The MIT License
 */
namespace setasign\Fpdi\Pdf_Parser\Filter;

/**
 * Class for handling LZW encoded data
 */
class Lzw implements Filter_Interface
{
    /**
     * @var null|string
     */
    protected $data;
    /**
     * @var array
     */
    protected $s_table = [];
    /**
     * @var int
     */
    protected $data_length = 0;
    /**
     * @var int
     */
    protected $t_idx;
    /**
     * @var int
     */
    protected $bits_to_get = 9;
    /**
     * @var int
     */
    protected $byte_pointer;
    /**
     * @var int
     */
    protected $next_data = 0;
    /**
     * @var int
     */
    protected $next_bits = 0;
    /**
     * @var array
     */
    protected $and_table = [511, 1023, 2047, 4095];
    /**
     * Method to decode LZW compressed data.
     *
     * @param string $data The compressed data
     * @return string The uncompressed data
     * @throws LzwException
     */
    public function decode($data): string
    {
        if ($data[0] === "\x00" && $data[1] === "\x01") {
            throw new Lzw_Exception('LZW flavour not supported.', Lzw_Exception::LZW_FLAVOUR_NOT_SUPPORTED);
        }
        $this->inits_table();
        $this->data = $data;
        $this->data_length = \strlen($data);
        // Initialize pointers
        $this->byte_pointer = 0;
        $this->next_data = 0;
        $this->next_bits = 0;
        $prev_code = 0;
        $uncomp_data = '';
        while (($code = $this->get_next_code()) !== 257) {
            if ($code === 256) {
                $this->inits_table();
            } elseif ($prev_code === 256) {
                $uncomp_data .= $this->s_table[$code];
            } elseif ($code < $this->t_idx) {
                $string = $this->s_table[$code];
                $uncomp_data .= $string;
                $this->add_string_to_table($this->s_table[$prev_code], $string[0]);
            } else {
                $string = $this->s_table[$prev_code];
                $string .= $string[0];
                $uncomp_data .= $string;
                $this->add_string_to_table($string);
            }
            $prev_code = $code;
        }
        return $uncomp_data;
    }
    /**
     * Initialize the string table.
     */
    protected function inits_table()
    {
        $this->s_table = [];
        for ($i = 0; $i < 256; $i++) {
            $this->s_table[$i] = \chr($i);
        }
        $this->t_idx = 258;
        $this->bits_to_get = 9;
    }
    /**
     * Add a new string to the string table.
     */
    protected function add_string_to_table(string $old_string, string $new_string = '')
    {
        $string = $old_string . $new_string;
        // Add this new String to the table
        $this->s_table[$this->t_idx++] = $string;
        if ($this->t_idx === 511) {
            $this->bits_to_get = 10;
        } elseif ($this->t_idx === 1023) {
            $this->bits_to_get = 11;
        } elseif ($this->t_idx === 2047) {
            $this->bits_to_get = 12;
        }
    }
    /**
     * Returns the next 9, 10, 11 or 12 bits.
     */
    protected function get_next_code(): int
    {
        if ($this->byte_pointer === $this->data_length) {
            return 257;
        }
        $this->next_data = $this->next_data << 8 | \ord($this->data[$this->byte_pointer++]) & 0xff;
        $this->next_bits += 8;
        if ($this->next_bits < $this->bits_to_get) {
            $this->next_data = $this->next_data << 8 | \ord($this->data[$this->byte_pointer++]) & 0xff;
            $this->next_bits += 8;
        }
        $code = $this->next_data >> $this->next_bits - $this->bits_to_get & $this->and_table[$this->bits_to_get - 9];
        $this->next_bits -= $this->bits_to_get;
        return $code;
    }
}