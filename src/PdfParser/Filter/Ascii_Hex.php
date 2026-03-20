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
 * Class for handling ASCII hexadecimal encoded data
 */
class Ascii_Hex implements Filter_Interface
{
    /**
     * Converts an ASCII hexadecimal encoded string into its binary representation.
     *
     * @param string $data The input string
     */
    public function decode($data): string
    {
        $data = \preg_replace('/[^0-9A-Fa-f]/', '', \rtrim($data, '>'));
        if (\strlen($data) % 2 === 1) {
            $data .= '0';
        }
        return \pack('H*', $data);
    }
    /**
     * Converts a string into ASCII hexadecimal representation.
     *
     * @param string $data The input string
     * @param boolean $leaveEOD
     */
    public function encode($data, $leave_eod = false): string
    {
        $t = \unpack('H*', $data);
        return \current($t) . ($leave_eod ? '' : '>');
    }
}