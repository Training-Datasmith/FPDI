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
 * Class representing PDF token object
 */
class Pdf_Token extends Pdf_Type
{
    /**
     * Helper method to create an instance.
     *
     * @param string $token
     */
    public static function create($token): self
    {
        $v = new self();
        $v->value = $token;
        return $v;
    }
    /**
     * Ensures that the passed value is a PdfToken instance.
     *
     * @param mixed $token
     * @return self
     * @throws PdfTypeException
     */
    public static function ensure($token)
    {
        return Pdf_Type::ensure_type(self::class, $token, 'Token value expected.');
    }
}