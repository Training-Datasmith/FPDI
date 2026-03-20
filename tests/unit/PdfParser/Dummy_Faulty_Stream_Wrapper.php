<?php

declare(strict_types=1);

namespace setasign\Fpdi\unit\PdfParser;

/**
 * This stream wrapper is created to simulate a stream wrapper that is not seekable (while its metadata report that
 * it is seekable).
 */
class DummyFaultyStreamWrapper
{
    public $context;

    public function stream_open($path, $mode, $options, &$opened_path)
    {
        return true;
    }

    public function stream_read($count)
    {
        return '';
    }

    public function stream_write($data)
    {
        return 0;
    }

    public function stream_tell()
    {
        return 0;
    }

    public function stream_eof()
    {
        return false;
    }

    public function stream_seek($offset, $whence)
    {
        return false;
    }

    public function stream_metadata($path, $option, $var)
    {
        return true;
    }

    public function stream_stat()
    {
        return [];
    }
}
