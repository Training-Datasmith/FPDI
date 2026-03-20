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
use setasign\Fpdi\Pdf_Parser\Type\Pdf_Dictionary;
use setasign\Fpdi\Pdf_Parser\Type\Pdf_Indirect_Object;
use setasign\Fpdi\Pdf_Parser\Type\Pdf_Numeric;
use setasign\Fpdi\Pdf_Parser\Type\Pdf_Stream;
use setasign\Fpdi\Pdf_Parser\Type\Pdf_Token;
use setasign\Fpdi\Pdf_Parser\Type\Pdf_Type_Exception;
/**
 * Class CrossReference
 *
 * This class processes the standard cross reference of a PDF document.
 */
class Cross_Reference
{
    /**
     * The byte length in which the "startxref" keyword should be searched.
     *
     * @var int
     */
    public static $trailer_search_length = 5500;
    /**
     * @var int
     */
    protected $file_header_offset = 0;
    /**
     * @var PdfParser
     */
    protected $parser;
    /**
     * @var ReaderInterface[]
     */
    protected $readers = [];
    /**
     * CrossReference constructor.
     *
     * @throws CrossReferenceException
     * @throws PdfTypeException
     */
    public function __construct(Pdf_Parser $parser, $file_header_offset = 0)
    {
        // clear the token stack, if the parser instance is re-used
        $parser->get_tokenizer()->clear_stack();
        $this->parser = $parser;
        $this->file_header_offset = $file_header_offset;
        $offset = $this->find_start_xref();
        $reader = null;
        /** @noinspection TypeUnsafeComparisonInspection */
        while ($offset != false) {
            // By doing an unsafe comparsion we ignore faulty references to byte offset 0
            try {
                $reader = $this->read_xref($offset + $this->file_header_offset);
            } catch (Cross_Reference_Exception $e) {
                // sometimes the file header offset is part of the byte offsets, so let's retry by resetting it to zero.
                if ($e->get_code() === Cross_Reference_Exception::INVALID_DATA && $this->file_header_offset !== 0) {
                    $this->file_header_offset = 0;
                    $reader = $this->read_xref($offset);
                } else {
                    throw $e;
                }
            }
            $trailer = $reader->get_trailer();
            $this->check_for_encryption($trailer);
            $this->readers[] = $reader;
            if (isset($trailer->value['Prev'])) {
                $offset = $trailer->value['Prev']->value;
            } else {
                $offset = false;
            }
        }
        // fix faulty sub-section header
        if ($reader instanceof Fixed_Reader) {
            /**
             * @var FixedReader $reader
             */
            $reader->fix_faulty_sub_section_shift();
        }
        if ($reader === null) {
            throw new Cross_Reference_Exception('No cross-reference found.', Cross_Reference_Exception::NO_XREF_FOUND);
        }
    }
    /**
     * Get the size of the cross reference.
     *
     * @return integer
     */
    public function get_size()
    {
        return $this->get_trailer()->value['Size']->value;
    }
    /**
     * Get the trailer dictionary.
     *
     * @return PdfDictionary
     */
    public function get_trailer()
    {
        return $this->readers[0]->get_trailer();
    }
    /**
     * Get the cross reference readser instances.
     *
     * @return ReaderInterface[]
     */
    public function get_readers()
    {
        return $this->readers;
    }
    /**
     * Get the offset by an object number.
     *
     * @param int $objectNumber
     * @return integer|bool
     */
    public function get_offset_for($object_number)
    {
        foreach ($this->get_readers() as $reader) {
            $offset = $reader->get_offset_for($object_number);
            if ($offset !== false) {
                return $offset;
            }
        }
        return false;
    }
    /**
     * Get an indirect object by its object number.
     *
     * @param int $objectNumber
     * @return PdfIndirectObject
     * @throws CrossReferenceException
     */
    public function get_indirect_object($object_number)
    {
        $offset = $this->get_offset_for($object_number);
        if ($offset === false) {
            throw new Cross_Reference_Exception(\sprintf('Object (id:%s) not found.', $object_number), Cross_Reference_Exception::OBJECT_NOT_FOUND);
        }
        $parser = $this->parser;
        $parser->get_tokenizer()->clear_stack();
        $parser->get_stream_reader()->reset($offset + $this->file_header_offset);
        try {
            /** @var PdfIndirectObject $object */
            $object = $parser->read_value(null, Pdf_Indirect_Object::class);
        } catch (Pdf_Type_Exception $e) {
            throw new Cross_Reference_Exception(\sprintf('Object (id:%s) not found at location (%s).', $object_number, $offset), Cross_Reference_Exception::OBJECT_NOT_FOUND, $e);
        }
        if ($object->object_number !== $object_number) {
            throw new Cross_Reference_Exception(\sprintf('Wrong object found, got %s while %s was expected.', $object->object_number, $object_number), Cross_Reference_Exception::OBJECT_NOT_FOUND);
        }
        return $object;
    }
    /**
     * Read the cross-reference table at a given offset.
     *
     * Internally the method will try to evaluate the best reader for this cross-reference.
     *
     * @param int $offset
     * @return ReaderInterface
     * @throws CrossReferenceException
     * @throws PdfTypeException
     */
    protected function read_xref($offset)
    {
        $this->parser->get_stream_reader()->reset($offset);
        $this->parser->get_tokenizer()->clear_stack();
        $init_value = $this->parser->read_value();
        return $this->init_reader_instance($init_value);
    }
    /**
     * Get a cross-reference reader instance.
     *
     * @param PdfToken|PdfIndirectObject $initValue
     * @return ReaderInterface|bool
     * @throws CrossReferenceException
     * @throws PdfTypeException
     */
    protected function init_reader_instance($init_value)
    {
        $position = $this->parser->get_stream_reader()->get_position() + $this->parser->get_stream_reader()->get_offset() + $this->file_header_offset;
        if ($init_value instanceof Pdf_Token && $init_value->value === 'xref') {
            try {
                return new Fixed_Reader($this->parser);
            } catch (Cross_Reference_Exception $e) {
                $this->parser->get_stream_reader()->reset($position);
                $this->parser->get_tokenizer()->clear_stack();
                return new Line_Reader($this->parser);
            }
        }
        if ($init_value instanceof Pdf_Indirect_Object) {
            try {
                $stream = Pdf_Stream::ensure($init_value->value);
            } catch (Pdf_Type_Exception $e) {
                throw new Cross_Reference_Exception('Invalid object type at xref reference offset.', Cross_Reference_Exception::INVALID_DATA, $e);
            }
            $type = Pdf_Dictionary::get($stream->value, 'Type');
            if ($type->value !== 'XRef') {
                throw new Cross_Reference_Exception('The xref position points to an incorrect object type.', Cross_Reference_Exception::INVALID_DATA);
            }
            $this->check_for_encryption($stream->value);
            throw new Cross_Reference_Exception('This PDF document probably uses a compression technique which is not supported by the ' . 'free parser shipped with FPDI. (See https://www.setasign.com/fpdi-pdf-parser for more details)', Cross_Reference_Exception::COMPRESSED_XREF);
        }
        throw new Cross_Reference_Exception('The xref position points to an incorrect object type.', Cross_Reference_Exception::INVALID_DATA);
    }
    /**
     * Check for encryption.
     *
     * @throws CrossReferenceException
     */
    protected function check_for_encryption(Pdf_Dictionary $dictionary)
    {
        if (isset($dictionary->value['Encrypt'])) {
            throw new Cross_Reference_Exception('This PDF document is encrypted and cannot be processed with FPDI.', Cross_Reference_Exception::ENCRYPTED);
        }
    }
    /**
     * Find the start position for the first cross-reference.
     *
     * @return int The byte-offset position of the first cross-reference.
     * @throws CrossReferenceException
     */
    protected function find_start_xref()
    {
        $reader = $this->parser->get_stream_reader();
        $reader->reset(-self::$trailer_search_length, self::$trailer_search_length);
        $buffer = $reader->get_buffer(false);
        $pos = \strrpos($buffer, 'startxref');
        $add_offset = 9;
        if ($pos === false) {
            // Some corrupted documents uses startref, instead of startxref
            $pos = \strrpos($buffer, 'startref');
            if ($pos === false) {
                throw new Cross_Reference_Exception('Unable to find pointer to xref table', Cross_Reference_Exception::NO_STARTXREF_FOUND);
            }
            $add_offset = 8;
        }
        $reader->set_offset($pos + $add_offset);
        try {
            $value = $this->parser->read_value(null, Pdf_Numeric::class);
        } catch (Pdf_Type_Exception $e) {
            throw new Cross_Reference_Exception('Invalid data after startxref keyword.', Cross_Reference_Exception::INVALID_DATA, $e);
        }
        return $value->value;
    }
}