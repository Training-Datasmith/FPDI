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

use setasign\Fpdi\Pdf_Parser\Pdf_Parser;
use setasign\Fpdi\Pdf_Parser\Stream_Reader;
use setasign\Fpdi\Pdf_Parser\Tokenizer;
/**
 * Class representing a PDF dictionary object
 */
class Pdf_Dictionary extends Pdf_Type
{
    /**
     * Parses a dictionary of the passed tokenizer, stream-reader and parser.
     *
     * @return bool|self
     * @throws PdfTypeException
     */
    public static function parse(Tokenizer $tokenizer, Stream_Reader $stream_reader, Pdf_Parser $parser)
    {
        $entries = [];
        while (true) {
            $token = $tokenizer->get_next_token();
            if ($token === '>' && $stream_reader->get_byte() === '>') {
                $stream_reader->add_offset(1);
                break;
            }
            $key = $parser->read_value($token);
            if ($key === false) {
                return false;
            }
            // ensure the first value to be a Name object
            if (!$key instanceof Pdf_Name) {
                $last_token = null;
                // ignore all other entries and search for the closing brackets
                while (($token = $tokenizer->get_next_token()) !== '>' || $last_token !== '>') {
                    if ($token === false) {
                        return false;
                    }
                    $last_token = $token;
                }
                break;
            }
            $value = $parser->read_value();
            if ($value === false) {
                return false;
            }
            if ($value instanceof Pdf_Null) {
                continue;
            }
            // catch missing value
            if ($value instanceof Pdf_Token && $value->value === '>' && $stream_reader->get_byte() === '>') {
                $stream_reader->add_offset(1);
                break;
            }
            $entries[$key->value] = $value;
        }
        $v = new self();
        $v->value = $entries;
        return $v;
    }
    /**
     * Helper method to create an instance.
     *
     * @param PdfType[] $entries The keys are the name entries of the dictionary.
     */
    public static function create(array $entries = []): self
    {
        $v = new self();
        $v->value = $entries;
        return $v;
    }
    /**
     * Get a value by its key from a dictionary or a default value.
     *
     * @param mixed $dictionary
     * @param string $key
     * @return PdfNull|PdfType
     * @throws PdfTypeException
     */
    public static function get($dictionary, $key, ?Pdf_Type $default = null)
    {
        $dictionary = self::ensure($dictionary);
        return $dictionary->value[$key] ?? $default ?? new Pdf_Null();
    }
    /**
     * Ensures that the passed value is a PdfDictionary instance.
     *
     * @param mixed $dictionary
     * @return self
     * @throws PdfTypeException
     */
    public static function ensure($dictionary)
    {
        return Pdf_Type::ensure_type(self::class, $dictionary, 'Dictionary value expected.');
    }
}