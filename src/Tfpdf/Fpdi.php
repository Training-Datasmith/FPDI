<?php

declare (strict_types=1);
/**
 * This file is part of FPDI
 *
 * @package   setasign\Fpdi
 * @copyright Copyright (c) 2026 Setasign GmbH & Co. KG (https://www.setasign.com)
 * @license   http://opensource.org/licenses/mit-license The MIT License
 */
namespace setasign\Fpdi\Tfpdf;

use setasign\Fpdi\Fpdf_Trait;
use setasign\Fpdi\Fpdi_Trait;
/**
 * Class Fpdi
 *
 * This class let you import pages of existing PDF documents into a reusable structure for tFPDF.
 */
class Fpdi extends Fpdf_Tpl
{
    use Fpdi_Trait;
    use Fpdf_Trait;
    /**
     * FPDI version
     *
     * @string
     */
    public const VERSION = '2.6.6';
}