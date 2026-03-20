<?php

declare (strict_types=1);
/**
 * This file is part of FPDI
 *
 * @package   setasign\Fpdi
 * @copyright Copyright (c) 2026 Setasign GmbH & Co. KG (https://www.setasign.com)
 * @license   http://opensource.org/licenses/mit-license The MIT License
 */
namespace setasign\Fpdi\Pdf_Reader;

use setasign\Fpdi\Fpdi_Exception;
/**
 * Exception for the pdf reader class
 */
class Pdf_Reader_Exception extends Fpdi_Exception
{
    /**
     * @var int
     */
    public const KIDS_EMPTY = 0x101;
    /**
     * @var int
     */
    public const UNEXPECTED_DATA_TYPE = 0x102;
    /**
     * @var int
     */
    public const MISSING_DATA = 0x103;
}