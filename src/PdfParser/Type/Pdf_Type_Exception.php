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

use setasign\Fpdi\Pdf_Parser\Pdf_Parser_Exception;
/**
 * Exception class for pdf type classes
 */
class Pdf_Type_Exception extends Pdf_Parser_Exception
{
    /**
     * @var int
     */
    public const NO_NEWLINE_AFTER_STREAM_KEYWORD = 0x601;
}