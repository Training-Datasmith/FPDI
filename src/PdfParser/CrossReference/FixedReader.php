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
 * Class FixedReader
 *
 * This reader allows a very less overhead parsing of single entries of the cross-reference, because the main entries
 * are only read when needed and not in a single run.
 */
class Fixed_Reader extends Abstract_Reader implements Reader_Interface
{
    /**
     * @var StreamReader
     */
    protected $reader;
    /**
     * Data of subsections.
     *
     * @var array
     */
    protected $sub_sections;
    /**
     * FixedReader constructor.
     *
     * @throws CrossReferenceException
     */
    public function __construct(Pdf_Parser $parser)
    {
        $this->reader = $parser->get_stream_reader();
        $this->read();
        parent::__construct($parser);
    }
    /**
     * Get all subsection data.
     *
     * @return array
     */
    public function get_sub_sections()
    {
        return $this->sub_sections;
    }
    /**
     * @inheritdoc
     * @return int|false
     */
    public function get_offset_for($object_number)
    {
        foreach ($this->sub_sections as $offset => [$start_object, $object_count]) {
            /**
             * @var int $startObject
             * @var int $objectCount
             */
            if ($object_number >= $start_object && $object_number < $start_object + $object_count) {
                $position = $offset + 20 * ($object_number - $start_object);
                $this->reader->ensure($position, 20);
                $line = $this->reader->read_bytes(20);
                if ($line === false || $line[17] === 'f') {
                    return false;
                }
                return (int) \substr($line, 0, 10);
            }
        }
        return false;
    }
    /**
     * Read the cross-reference.
     *
     * This reader will only read the subsections in this method. The offsets were resolved individually by this
     * information.
     *
     * @throws CrossReferenceException
     */
    protected function read()
    {
        $sub_sections = [];
        $start_object = $entry_count = $last_line_start = null;
        $validity_checked = false;
        while (($line = $this->reader->read_line(20)) !== false) {
            if (\strpos($line, 'trailer') !== false) {
                $this->reader->reset($last_line_start);
                break;
            }
            // jump over if line content doesn't match the expected string
            if (\sscanf($line, '%d %d', $start_object, $entry_count) !== 2) {
                continue;
            }
            $old_position = $this->reader->get_position();
            $position = $old_position + $this->reader->get_offset();
            if (!$validity_checked && $entry_count > 0) {
                $next_line = $this->reader->read_bytes(21);
                /* Check the next line for maximum of 20 bytes and not longer
                 * By catching 21 bytes and trimming the length should be still 21.
                 */
                if (\strlen(\trim($next_line)) !== 21) {
                    throw new Cross_Reference_Exception('Cross-reference entries are larger than 20 bytes.', Cross_Reference_Exception::ENTRIES_TOO_LARGE);
                }
                /* Check for less than 20 bytes: cut the line to 20 bytes and trim; have to result in exactly 18 bytes.
                 * If it would have less bytes the substring would get the first bytes of the next line which would
                 * evaluate to a 20 bytes long string after trimming.
                 */
                if (\strlen(\trim(\substr($next_line, 0, 20))) !== 18) {
                    throw new Cross_Reference_Exception('Cross-reference entries are less than 20 bytes.', Cross_Reference_Exception::ENTRIES_TOO_SHORT);
                }
                $validity_checked = true;
            }
            $sub_sections[$position] = [$start_object, $entry_count];
            $last_line_start = $position + $entry_count * 20;
            $this->reader->reset($last_line_start);
        }
        // reset after the last correct parsed line
        $this->reader->reset($last_line_start);
        if (\count($sub_sections) === 0) {
            throw new Cross_Reference_Exception('No entries found in cross-reference.', Cross_Reference_Exception::NO_ENTRIES);
        }
        $this->sub_sections = $sub_sections;
    }
    /**
     * Fixes an invalid object number shift.
     *
     * This method can be used to repair documents with an invalid subsection header:
     *
     * <code>
     * xref
     * 1 7
     * 0000000000 65535 f
     * 0000000009 00000 n
     * 0000412075 00000 n
     * 0000412172 00000 n
     * 0000412359 00000 n
     * 0000412417 00000 n
     * 0000412468 00000 n
     * </code>
     *
     * It shall only be called on the first table.
     */
    public function fix_faulty_sub_section_shift(): bool
    {
        $sub_sections = $this->get_sub_sections();
        if (\count($sub_sections) > 1) {
            return false;
        }
        $sub_section = \current($sub_sections);
        if ($sub_section[0] != 1) {
            return false;
        }
        if ($this->get_offset_for(1) === false) {
            foreach ($sub_sections as $offset => [$start_object, $object_count]) {
                $this->sub_sections[$offset] = [$start_object - 1, $object_count];
            }
            return true;
        }
        return false;
    }
}