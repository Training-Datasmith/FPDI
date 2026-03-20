<?php

declare (strict_types=1);
/**
 * This file is part of FPDI
 *
 * @package   setasign\Fpdi
 * @copyright Copyright (c) 2026 Setasign GmbH & Co. KG (https://www.setasign.com)
 * @license   http://opensource.org/licenses/mit-license The MIT License
 */
namespace setasign\Fpdi\Pdf_Reader\Data_Structure;

use setasign\Fpdi\Math\Vector;
use setasign\Fpdi\Pdf_Parser\Cross_Reference\Cross_Reference_Exception;
use setasign\Fpdi\Pdf_Parser\Pdf_Parser;
use setasign\Fpdi\Pdf_Parser\Pdf_Parser_Exception;
use setasign\Fpdi\Pdf_Parser\Type\Pdf_Array;
use setasign\Fpdi\Pdf_Parser\Type\Pdf_Numeric;
use setasign\Fpdi\Pdf_Parser\Type\Pdf_Type;
use setasign\Fpdi\Pdf_Parser\Type\Pdf_Type_Exception;
/**
 * Class representing a rectangle
 */
class Rectangle
{
    /**
     * @var int|float
     */
    protected $llx;
    /**
     * @var int|float
     */
    protected $lly;
    /**
     * @var int|float
     */
    protected $urx;
    /**
     * @var int|float
     */
    protected $ury;
    /**
     * Create a rectangle instance by a PdfArray.
     *
     * @param PdfArray|mixed $array
     * @throws PdfTypeException
     * @throws CrossReferenceException
     * @throws PdfParserException
     */
    public static function by_pdf_array(array $array, Pdf_Parser $parser): self
    {
        $array = Pdf_Array::ensure(Pdf_Type::resolve($array, $parser), 4)->value;
        $ax = Pdf_Numeric::ensure(Pdf_Type::resolve($array[0], $parser))->value;
        $ay = Pdf_Numeric::ensure(Pdf_Type::resolve($array[1], $parser))->value;
        $bx = Pdf_Numeric::ensure(Pdf_Type::resolve($array[2], $parser))->value;
        $by = Pdf_Numeric::ensure(Pdf_Type::resolve($array[3], $parser))->value;
        return new self($ax, $ay, $bx, $by);
    }
    public static function by_vectors(Vector $ll, Vector $ur): self
    {
        return new self($ll->get_x(), $ll->get_y(), $ur->get_x(), $ur->get_y());
    }
    /**
     * Rectangle constructor.
     *
     * @param float|int $ax
     * @param float|int $ay
     * @param float|int $bx
     * @param float|int $by
     */
    public function __construct($ax, $ay, $bx, $by)
    {
        $this->llx = \min($ax, $bx);
        $this->lly = \min($ay, $by);
        $this->urx = \max($ax, $bx);
        $this->ury = \max($ay, $by);
    }
    /**
     * Get the width of the rectangle.
     *
     * @return float|int
     */
    public function get_width()
    {
        return $this->urx - $this->llx;
    }
    /**
     * Get the height of the rectangle.
     *
     * @return float|int
     */
    public function get_height()
    {
        return $this->ury - $this->lly;
    }
    /**
     * Get the lower left abscissa.
     *
     * @return float|int
     */
    public function get_llx()
    {
        return $this->llx;
    }
    /**
     * Get the lower left ordinate.
     *
     * @return float|int
     */
    public function get_lly()
    {
        return $this->lly;
    }
    /**
     * Get the upper right abscissa.
     *
     * @return float|int
     */
    public function get_urx()
    {
        return $this->urx;
    }
    /**
     * Get the upper right ordinate.
     *
     * @return float|int
     */
    public function get_ury()
    {
        return $this->ury;
    }
    /**
     * Get the rectangle as an array.
     */
    public function to_array(): array
    {
        return [$this->llx, $this->lly, $this->urx, $this->ury];
    }
    /**
     * Get the rectangle as a PdfArray.
     */
    public function to_pdf_array(): \setasign\Fpdi\Pdf_Parser\Type\Pdf_Array
    {
        $array = new Pdf_Array();
        $array->value[] = Pdf_Numeric::create($this->llx);
        $array->value[] = Pdf_Numeric::create($this->lly);
        $array->value[] = Pdf_Numeric::create($this->urx);
        $array->value[] = Pdf_Numeric::create($this->ury);
        return $array;
    }
}