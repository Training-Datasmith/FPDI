<?php

declare (strict_types=1);
/**
 * This file is part of FPDI
 *
 * @package   setasign\Fpdi
 * @copyright Copyright (c) 2026 Setasign GmbH & Co. KG (https://www.setasign.com)
 * @license   http://opensource.org/licenses/mit-license The MIT License
 */
namespace setasign\Fpdi;

use setasign\Fpdi\Math\Matrix;
use setasign\Fpdi\Math\Vector;
/**
 * A simple graphic state class which holds the current transformation matrix.
 */
class Graphics_State
{
    /**
     * @var Matrix
     */
    protected $ctm;
    public function __construct(?Matrix $ctm = null)
    {
        if ($ctm === null) {
            $ctm = new Matrix();
        }
        $this->ctm = $ctm;
    }
    /**
     * @return $this
     */
    public function add(Matrix $matrix): self
    {
        $this->ctm = $matrix->multiply($this->ctm);
        return $this;
    }
    /**
     * @param int|float $x
     * @param int|float $y
     * @param int|float $angle
     * @return $this
     */
    public function rotate($x, $y, $angle)
    {
        if (\abs($angle) < 1.0E-5) {
            return $this;
        }
        $angle = \deg2rad($angle);
        $c = \cos($angle);
        $s = \sin($angle);
        $this->add(new Matrix($c, $s, -$s, $c, $x, $y));
        return $this->translate(-$x, -$y);
    }
    /**
     * @param int|float $shiftX
     * @param int|float $shiftY
     * @return $this
     */
    public function translate($shift_x, $shift_y)
    {
        return $this->add(new Matrix(1, 0, 0, 1, $shift_x, $shift_y));
    }
    /**
     * @param int|float $scaleX
     * @param int|float $scaleY
     * @return $this
     */
    public function scale($scale_x, $scale_y)
    {
        return $this->add(new Matrix($scale_x, 0, 0, $scale_y, 0, 0));
    }
    /**
     * @return Vector
     */
    public function to_user_space(Vector $vector)
    {
        return $vector->multiply_with_matrix($this->ctm);
    }
}