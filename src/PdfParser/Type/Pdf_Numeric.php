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
 * Class representing a numeric PDF object
 */
class Pdf_Numeric extends Pdf_Type
{
    /**
     * Helper method to create an instance.
     *
     * @param int|float $value
     */
    public static function create($value): self
    {
        $v = new self();
        $v->value = $value + 0;
        return $v;
    }
    /**
     * Ensures that the passed value is a PdfNumeric instance.
     *
     * @param mixed $value
     * @return self
     * @throws PdfTypeException
     */
    public static function ensure($value)
    {
        return Pdf_Type::ensure_type(self::class, $value, 'Numeric value expected.');
    }
}