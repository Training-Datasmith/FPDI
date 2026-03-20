<?php

declare (strict_types=1);
/**
 * This file is part of FPDI
 *
 * @package   setasign\Fpdi
 * @copyright Copyright (c) 2026 Setasign GmbH & Co. KG (https://www.setasign.com)
 * @license   http://opensource.org/licenses/mit-license The MIT License
 */
namespace setasign\Fpdi\Pdf_Parser\Cross_Reference;

use setasign\Fpdi\Pdf_Parser\Pdf_Parser_Exception;
/**
 * Exception used by the CrossReference and Reader classes.
 */
class Cross_Reference_Exception extends Pdf_Parser_Exception
{
    /**
     * @var int
     */
    public const INVALID_DATA = 0x101;
    /**
     * @var int
     */
    public const XREF_MISSING = 0x102;
    /**
     * @var int
     */
    public const ENTRIES_TOO_LARGE = 0x103;
    /**
     * @var int
     */
    public const ENTRIES_TOO_SHORT = 0x104;
    /**
     * @var int
     */
    public const NO_ENTRIES = 0x105;
    /**
     * @var int
     */
    public const NO_TRAILER_FOUND = 0x106;
    /**
     * @var int
     */
    public const NO_STARTXREF_FOUND = 0x107;
    /**
     * @var int
     */
    public const NO_XREF_FOUND = 0x108;
    /**
     * @var int
     */
    public const UNEXPECTED_END = 0x109;
    /**
     * @var int
     */
    public const OBJECT_NOT_FOUND = 0x10a;
    /**
     * @var int
     */
    public const COMPRESSED_XREF = 0x10b;
    /**
     * @var int
     */
    public const ENCRYPTED = 0x10c;
}