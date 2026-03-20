<?php

declare (strict_types=1);
/**
 * This file is part of FPDI
 *
 * @package   setasign\Fpdi
 * @copyright Copyright (c) 2026 Setasign GmbH & Co. KG (https://www.setasign.com)
 * @license   http://opensource.org/licenses/mit-license The MIT License
 */
namespace setasign\Fpdi\Pdf_Parser\Filter;

use setasign\Fpdi\Pdf_Parser\Pdf_Parser_Exception;
/**
 * Exception for filters
 */
class Filter_Exception extends Pdf_Parser_Exception
{
    public const UNSUPPORTED_FILTER = 0x201;
    public const NOT_IMPLEMENTED = 0x202;
}