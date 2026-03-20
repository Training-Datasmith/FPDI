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

use setasign\Fpdi\Pdf_Parser\Pdf_Parser;
use setasign\Fpdi\Pdf_Parser\Stream_Reader;
/**
 * Class LineReader
 *
 * This reader class read all cross-reference entries in a single run.
 * It supports reading cross-references with e.g. invalid data (e.g. entries with a length < or > 20 bytes).
 */
class Line_Reader extends Abstract_Reader implements Reader_Interface
{
    /**
     * The object offsets.
     *
     * @var array
     */
    protected $offsets;
    /**
     * LineReader constructor.
     *
     * @throws CrossReferenceException
     */
    public function __construct(Pdf_Parser $parser)
    {
        $this->read($this->extract($parser->get_stream_reader()));
        parent::__construct($parser);
    }
    /**
     * @inheritdoc
     * @return int|false
     */
    public function get_offset_for($object_number)
    {
        if (isset($this->offsets[$object_number])) {
            return $this->offsets[$object_number][0];
        }
        return false;
    }
    /**
     * Get all found offsets.
     *
     * @return array
     */
    public function get_offsets()
    {
        return $this->offsets;
    }
    /**
     * Extracts the cross reference data from the stream reader.
     *
     * @throws CrossReferenceException
     */
    protected function extract(Stream_Reader $reader): string
    {
        $bytes_per_cycle = 100;
        $reader->reset(null, $bytes_per_cycle);
        $cycles = 0;
        do {
            // 6 = length of "trailer" - 1
            $pos = \max($bytes_per_cycle * $cycles - 6, 0);
            $trailer_pos = \strpos($reader->get_buffer(false), 'trailer', $pos);
            $cycles++;
        } while ($trailer_pos === false && $reader->increase_length($bytes_per_cycle) !== false);
        if ($trailer_pos === false) {
            throw new Cross_Reference_Exception('Unexpected end of cross reference. "trailer"-keyword not found.', Cross_Reference_Exception::NO_TRAILER_FOUND);
        }
        $xref_content = \substr($reader->get_buffer(false), 0, $trailer_pos);
        $reader->reset($reader->get_position() + $trailer_pos);
        return $xref_content;
    }
    /**
     * Read the cross-reference entries.
     *
     * @param string $xrefContent
     * @throws CrossReferenceException
     */
    protected function read($xref_content)
    {
        // get eol markers in the first 100 bytes
        \preg_match_all("/(\r\n|\n|\r)/", \substr($xref_content, 0, 100), $m);
        if (\count($m[0]) === 0) {
            throw new Cross_Reference_Exception('No data found in cross-reference.', Cross_Reference_Exception::INVALID_DATA);
        }
        // count(array_count_values()) is faster then count(array_unique())
        // @see https://github.com/symfony/symfony/pull/23731
        // can be reverted for php7.2
        $different_line_endings = \count(\array_count_values($m[0]));
        if ($different_line_endings > 1) {
            $lines = \preg_split("/(\r\n|\n|\r)/", $xref_content, -1, PREG_SPLIT_NO_EMPTY);
        } else {
            $lines = \explode($m[0][0], $xref_content);
        }
        unset($different_line_endings, $m);
        if (!\is_array($lines)) {
            $this->offsets = [];
            return;
        }
        $start = 0;
        $offsets = [];
        // trim all lines and remove empty lines
        $lines = \array_filter(\array_map('\trim', $lines));
        foreach ($lines as $line) {
            $pieces = \explode(' ', $line);
            switch (\count($pieces)) {
                case 2:
                    $start = (int) $pieces[0];
                    break;
                case 3:
                    switch ($pieces[2]) {
                        case 'n':
                            $offsets[$start] = [(int) $pieces[0], (int) $pieces[1]];
                            $start++;
                            break 2;
                        case 'f':
                            $start++;
                            break 2;
                    }
                // fall through if pieces doesn't match
                // no break
                default:
                    throw new Cross_Reference_Exception(\sprintf('Unexpected data in xref table (%s)', \implode(' ', $pieces)), Cross_Reference_Exception::INVALID_DATA);
            }
        }
        $this->offsets = $offsets;
    }
}