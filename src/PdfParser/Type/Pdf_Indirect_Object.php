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
 * Class representing an indirect object
 */
class Pdf_Indirect_Object extends Pdf_Type
{
    /**
     * Parses an indirect object from a tokenizer, parser and stream-reader.
     *
     * @param int $objectNumber
     * @param int $objectGenerationNumber
     * @return self|false
     * @throws PdfTypeException
     */
    public static function parse($object_number, $object_generation_number, Pdf_Parser $parser, Tokenizer $tokenizer, Stream_Reader $reader)
    {
        $value = $parser->read_value();
        if ($value === false) {
            return false;
        }
        $next_token = $tokenizer->get_next_token();
        if ($next_token === 'stream') {
            $value = Pdf_Stream::parse($value, $reader, $parser);
        } elseif ($next_token !== false) {
            $tokenizer->push_stack($next_token);
        }
        $v = new self();
        $v->object_number = (int) $object_number;
        $v->generation_number = (int) $object_generation_number;
        $v->value = $value;
        return $v;
    }
    /**
     * Helper method to create an instance.
     *
     * @param int $objectNumber
     * @param int $generationNumber
     */
    public static function create($object_number, $generation_number, Pdf_Type $value): self
    {
        $v = new self();
        $v->object_number = (int) $object_number;
        $v->generation_number = (int) $generation_number;
        $v->value = $value;
        return $v;
    }
    /**
     * Ensures that the passed value is a PdfIndirectObject instance.
     *
     * @param mixed $indirectObject
     * @return self
     * @throws PdfTypeException
     */
    public static function ensure($indirect_object)
    {
        return Pdf_Type::ensure_type(self::class, $indirect_object, 'Indirect object expected.');
    }
    /**
     * The object number.
     *
     * @var int
     */
    public $object_number;
    /**
     * The generation number.
     *
     * @var int
     */
    public $generation_number;
}