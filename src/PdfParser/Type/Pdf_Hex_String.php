<?php

declare (strict_types=1);
/**
 * This file is part of FPDI
 *
 * @package   setasign\Fpdi
 * @copyright Copyright (c) 2026 Setasign GmbH & Co. KG (https://www.setasign.com)
 * @license   http://opensource.org/licenses/mit-license The MIT License
 */
namespace setasign\Fpdi\Pdf_Parser\Type;

use setasign\Fpdi\Pdf_Parser\Stream_Reader;
/**
 * Class representing a hexadecimal encoded PDF string object
 */
class Pdf_Hex_String extends Pdf_Type
{
    /**
     * Parses a hexadecimal string object from the stream reader.
     *
     * @return false|self
     */
    public static function parse(Stream_Reader $stream_reader)
    {
        $buffer_offset = $stream_reader->get_offset();
        while (true) {
            $buffer = $stream_reader->get_buffer(false);
            $pos = \strpos($buffer, '>', $buffer_offset);
            if ($pos === false) {
                if (!$stream_reader->increase_length()) {
                    return false;
                }
                continue;
            }
            break;
        }
        $result = \substr($buffer, $buffer_offset, $pos - $buffer_offset);
        $stream_reader->set_offset($pos + 1);
        $v = new self();
        $v->value = $result;
        return $v;
    }
    /**
     * Helper method to create an instance.
     *
     * @param string $string The hex encoded string.
     */
    public static function create($string): self
    {
        $v = new self();
        $v->value = $string;
        return $v;
    }
    /**
     * Ensures that the passed value is a PdfHexString instance.
     *
     * @param mixed $hexString
     * @return self
     * @throws PdfTypeException
     */
    public static function ensure($hex_string)
    {
        return Pdf_Type::ensure_type(self::class, $hex_string, 'Hex string value expected.');
    }
}