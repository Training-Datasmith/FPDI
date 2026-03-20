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

/**
 * Exception for flate filter class
 */
class Flate_Exception extends Filter_Exception
{
    /**
     * @var integer
     */
    public const NO_ZLIB = 0x401;
    /**
     * @var integer
     */
    public const DECOMPRESS_ERROR = 0x402;
}