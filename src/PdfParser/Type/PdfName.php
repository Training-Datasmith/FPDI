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
use setasign\Fpdi\Pdf_Parser\Tokenizer;
/**
 * Class representing a PDF name object
 */
class Pdf_Name extends Pdf_Type
{
    /**
     * Parses a name object from the passed tokenizer and stream-reader.
     */
    public static function parse(Tokenizer $tokenizer, Stream_Reader $stream_reader): self
    {
        $v = new self();
        if (\strspn($stream_reader->get_byte(), "\x00\t\n\f\r ()<>[]{}/%") === 0) {
            $v->value = (string) $tokenizer->get_next_token();
            return $v;
        }
        $v->value = '';
        return $v;
    }
    /**
     * Unescapes a name string.
     *
     * @param string $value
     * @return string
     */
    public static function unescape($value)
    {
        if (\strpos($value, '#') === false) {
            return $value;
        }
        return \preg_replace_callback('/#([a-fA-F\d]{2})/', function ($matches): string {
            return \chr(\hexdec($matches[1]));
        }, $value);
    }
    /**
     * Helper method to create an instance.
     *
     * @param string $string
     */
    public static function create($string): self
    {
        $v = new self();
        $v->value = $string;
        return $v;
    }
    /**
     * Ensures that the passed value is a PdfName instance.
     *
     * @param mixed $name
     * @return self
     * @throws PdfTypeException
     */
    public static function ensure($name)
    {
        return Pdf_Type::ensure_type(self::class, $name, 'Name value expected.');
    }
}