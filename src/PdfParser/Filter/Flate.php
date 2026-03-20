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
 * Class for handling zlib/deflate encoded data
 */
class Flate implements Filter_Interface
{
    /**
     * Checks whether the zlib extension is loaded.
     *
     * Used for testing purpose.
     *
     * @internal
     */
    protected function extension_loaded(): bool
    {
        return \extension_loaded('zlib');
    }
    /**
     * Decodes a flate compressed string.
     *
     * @param string|false $data The input string
     * @throws FlateException
     */
    public function decode($data): string
    {
        if ($this->extension_loaded()) {
            $o_data = $data;
            $data = $data !== '' ? @\gzuncompress($data) : '';
            if ($data === false) {
                // let's try if the checksum is CRC32
                $fh = fopen('php://temp', 'w+b');
                fwrite($fh, "\x1f\x8b\x08\x00\x00\x00\x00\x00" . $o_data);
                // "window" == 31 -> 16 + (8 to 15): Uses the low 4 bits of the value as the window size logarithm.
                //                   The input must include a gzip header and trailer (via 16).
                stream_filter_append($fh, 'zlib.inflate', STREAM_FILTER_READ, ['window' => 31]);
                fseek($fh, 0);
                $data = @stream_get_contents($fh);
                fclose($fh);
                if ($data) {
                    return $data;
                }
                // Try this fallback (remove the zlib stream header)
                $data = @gzinflate(substr($o_data, 2));
                if ($data === false) {
                    throw new Flate_Exception('Error while decompressing stream.', Flate_Exception::DECOMPRESS_ERROR);
                }
            }
        } else {
            throw new Flate_Exception('To handle FlateDecode filter, enable zlib support in PHP.', Flate_Exception::NO_ZLIB);
        }
        return $data;
    }
}