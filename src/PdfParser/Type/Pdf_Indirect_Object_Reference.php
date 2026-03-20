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

/**
 * Class representing an indirect object reference
 */
class Pdf_Indirect_Object_Reference extends Pdf_Type
{
    /**
     * Helper method to create an instance.
     *
     * @param int $objectNumber
     * @param int $generationNumber
     */
    public static function create($object_number, $generation_number): self
    {
        $v = new self();
        $v->value = (int) $object_number;
        $v->generation_number = (int) $generation_number;
        return $v;
    }
    /**
     * Ensures that the passed value is a PdfIndirectObject instance.
     *
     * @param mixed $value
     * @return self
     * @throws PdfTypeException
     */
    public static function ensure($value)
    {
        return Pdf_Type::ensure_type(self::class, $value, 'Indirect reference value expected.');
    }
    /**
     * The generation number.
     *
     * @var int
     */
    public $generation_number;
}