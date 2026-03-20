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
use setasign\Fpdi\Pdf_Parser\Tokenizer;
/**
 * Class representing a PDF array object
 *
 * @property array $value The value of the PDF type.
 */
class Pdf_Array extends Pdf_Type
{
    /**
     * Parses an array of the passed tokenizer and parser.
     *
     * @return false|self
     * @throws PdfTypeException
     */
    public static function parse(Tokenizer $tokenizer, Pdf_Parser $parser)
    {
        $result = [];
        // Recurse into this function until we reach the end of the array.
        while (($token = $tokenizer->get_next_token()) !== ']') {
            if ($token === false || ($value = $parser->read_value($token)) === false) {
                return false;
            }
            $result[] = $value;
        }
        $v = new self();
        $v->value = $result;
        return $v;
    }
    /**
     * Helper method to create an instance.
     *
     * @param PdfType[] $values
     */
    public static function create(array $values = []): self
    {
        $v = new self();
        $v->value = $values;
        return $v;
    }
    /**
     * Ensures that the passed array is a PdfArray instance with a (optional) specific size.
     *
     * @param mixed $array
     * @param null|int $size
     * @return self
     * @throws PdfTypeException
     */
    public static function ensure($array, $size = null)
    {
        $result = Pdf_Type::ensure_type(self::class, $array, 'Array value expected.');
        if ($size !== null && \count($array->value) !== $size) {
            throw new Pdf_Type_Exception(\sprintf('Array with %s entries expected.', $size), Pdf_Type_Exception::INVALID_DATA_SIZE);
        }
        return $result;
    }
}