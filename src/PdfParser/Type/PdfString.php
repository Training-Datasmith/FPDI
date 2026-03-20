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
 * Class representing a PDF string object
 */
class Pdf_String extends Pdf_Type
{
    /**
     * Parses a string object from the stream reader.
     */
    public static function parse(Stream_Reader $stream_reader): self
    {
        $pos = $start_pos = $stream_reader->get_offset();
        $open_brackets = 1;
        do {
            $buffer = $stream_reader->get_buffer(false);
            for ($length = \strlen($buffer); $open_brackets !== 0 && $pos < $length; $pos++) {
                switch ($buffer[$pos]) {
                    case '(':
                        $open_brackets++;
                        break;
                    case ')':
                        $open_brackets--;
                        break;
                    case '\\':
                        $pos++;
                }
            }
        } while ($open_brackets !== 0 && $stream_reader->increase_length());
        $result = \substr($buffer, $start_pos, $open_brackets + $pos - $start_pos - 1);
        $stream_reader->set_offset($pos);
        $v = new self();
        $v->value = $result;
        return $v;
    }
    /**
     * Helper method to create an instance.
     *
     * @param string $value The string needs to be escaped accordingly.
     */
    public static function create($value): self
    {
        $v = new self();
        $v->value = $value;
        return $v;
    }
    /**
     * Ensures that the passed value is a PdfString instance.
     *
     * @param mixed $string
     * @return self
     * @throws PdfTypeException
     */
    public static function ensure($string)
    {
        return Pdf_Type::ensure_type(self::class, $string, 'String value expected.');
    }
    /**
     * Escapes sequences in a string according to the PDF specification.
     *
     * @param string $s
     * @return string
     */
    public static function escape($s)
    {
        // Still a bit faster, than direct replacing
        if (\strpos($s, '\\') !== false || \strpos($s, ')') !== false || \strpos($s, '(') !== false || \strpos($s, "\r") !== false || \strpos($s, "\n") !== false || \strpos($s, "\t") !== false || \strpos($s, "\x08") !== false || \strpos($s, "\f") !== false) {
            // is faster than strtr(...)
            return \str_replace(['\\', ')', '(', "\r", "\n", "\t", "\x08", "\f"], ['\\\\', '\)', '\(', '\r', '\n', '\t', '\b', '\f'], $s);
        }
        return $s;
    }
    /**
     * Unescapes escaped sequences in a PDF string according to the PDF specification.
     *
     * @param string $s
     */
    public static function unescape($s): string
    {
        $out = '';
        /** @noinspection ForeachInvariantsInspection */
        for ($count = 0, $n = \strlen($s); $count < $n; $count++) {
            if ($s[$count] !== '\\') {
                $out .= $s[$count];
            } else {
                // A backslash at the end of the string - ignore it
                if ($count === $n - 1) {
                    break;
                }
                switch ($s[++$count]) {
                    case ')':
                    case '(':
                    case '\\':
                        $out .= $s[$count];
                        break;
                    case 'f':
                        $out .= "\f";
                        break;
                    case 'b':
                        $out .= "\x08";
                        break;
                    case 't':
                        $out .= "\t";
                        break;
                    case 'r':
                        $out .= "\r";
                        break;
                    case 'n':
                        $out .= "\n";
                        break;
                    case "\r":
                        if ($count !== $n - 1 && $s[$count + 1] === "\n") {
                            $count++;
                        }
                        break;
                    case "\n":
                        break;
                    default:
                        $actual_char = \ord($s[$count]);
                        // ascii 48 = number 0
                        // ascii 57 = number 9
                        if ($actual_char >= 48 && $actual_char <= 57) {
                            $oct = '' . $s[$count];
                            /** @noinspection NotOptimalIfConditionsInspection */
                            if ($count + 1 < $n && \ord($s[$count + 1]) >= 48 && \ord($s[$count + 1]) <= 57) {
                                $count++;
                                $oct .= $s[$count];
                                /** @noinspection NotOptimalIfConditionsInspection */
                                if ($count + 1 < $n && \ord($s[$count + 1]) >= 48 && \ord($s[$count + 1]) <= 57) {
                                    $oct .= $s[++$count];
                                }
                            }
                            $out .= \chr(\octdec($oct));
                        } else {
                            // If the character is not one of those defined, the backslash is ignored
                            $out .= $s[$count];
                        }
                }
            }
        }
        return $out;
    }
}