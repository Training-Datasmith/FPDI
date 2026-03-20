<?php

declare (strict_types=1);
/**
 * This file is part of FPDI
 *
 * @package   setasign\Fpdi
 * @copyright Copyright (c) 2026 Setasign GmbH & Co. KG (https://www.setasign.com)
 * @license   http://opensource.org/licenses/mit-license The MIT License
 */
namespace setasign\Fpdi\Pdf_Parser;

use setasign\Fpdi\Pdf_Parser\Cross_Reference\Cross_Reference;
use setasign\Fpdi\Pdf_Parser\Cross_Reference\Cross_Reference_Exception;
use setasign\Fpdi\Pdf_Parser\Type\Pdf_Array;
use setasign\Fpdi\Pdf_Parser\Type\Pdf_Boolean;
use setasign\Fpdi\Pdf_Parser\Type\Pdf_Dictionary;
use setasign\Fpdi\Pdf_Parser\Type\Pdf_Hex_String;
use setasign\Fpdi\Pdf_Parser\Type\Pdf_Indirect_Object;
use setasign\Fpdi\Pdf_Parser\Type\Pdf_Indirect_Object_Reference;
use setasign\Fpdi\Pdf_Parser\Type\Pdf_Name;
use setasign\Fpdi\Pdf_Parser\Type\Pdf_Null;
use setasign\Fpdi\Pdf_Parser\Type\Pdf_Numeric;
use setasign\Fpdi\Pdf_Parser\Type\Pdf_Stream;
use setasign\Fpdi\Pdf_Parser\Type\Pdf_String;
use setasign\Fpdi\Pdf_Parser\Type\Pdf_Token;
use setasign\Fpdi\Pdf_Parser\Type\Pdf_Type;
use setasign\Fpdi\Pdf_Parser\Type\Pdf_Type_Exception;
/**
 * A PDF parser class
 */
class Pdf_Parser
{
    /**
     * @var StreamReader
     */
    protected $stream_reader;
    /**
     * @var Tokenizer
     */
    protected $tokenizer;
    /**
     * The file header.
     *
     * @var string
     */
    protected $file_header;
    /**
     * The offset to the file header.
     *
     * @var int
     */
    protected $file_header_offset;
    /**
     * @var CrossReference|null
     */
    protected $xref;
    /**
     * All read objects.
     *
     * @var array
     */
    protected $objects = [];
    /**
     * PdfParser constructor.
     */
    public function __construct(Stream_Reader $stream_reader)
    {
        $this->stream_reader = $stream_reader;
        $this->tokenizer = new Tokenizer($stream_reader);
    }
    /**
     * Removes cycled references.
     *
     * @internal
     */
    public function clean_up(): void
    {
        $this->xref = null;
    }
    /**
     * Get the stream reader instance.
     *
     * @return StreamReader
     */
    public function get_stream_reader()
    {
        return $this->stream_reader;
    }
    /**
     * Get the tokenizer instance.
     *
     * @return Tokenizer
     */
    public function get_tokenizer()
    {
        return $this->tokenizer;
    }
    /**
     * Resolves the file header.
     *
     * @throws PdfParserException
     * @return int
     */
    protected function resolve_file_header()
    {
        if ($this->file_header) {
            return $this->file_header_offset;
        }
        $this->stream_reader->reset(0);
        $max_iterations = 1000;
        while (true) {
            $buffer = $this->stream_reader->get_buffer(false);
            $offset = \strpos($buffer, '%PDF-');
            if ($offset === false) {
                if (!$this->stream_reader->increase_length(100) || --$max_iterations === 0) {
                    throw new Pdf_Parser_Exception('Unable to find PDF file header.', Pdf_Parser_Exception::FILE_HEADER_NOT_FOUND);
                }
                continue;
            }
            break;
        }
        $this->file_header_offset = $offset;
        $this->stream_reader->set_offset($offset);
        $this->file_header = \trim($this->stream_reader->read_line());
        return $this->file_header_offset;
    }
    /**
     * Get the cross-reference instance.
     *
     * @return CrossReference
     * @throws CrossReferenceException
     * @throws PdfParserException
     */
    public function get_cross_reference()
    {
        if ($this->xref === null) {
            $this->xref = new Cross_Reference($this, $this->resolve_file_header());
        }
        return $this->xref;
    }
    /**
     * Get the PDF version.
     *
     * @return int[] An array of major and minor version.
     * @throws PdfParserException
     */
    public function get_pdf_version(): array
    {
        $this->resolve_file_header();
        if (\preg_match('/%PDF-(\d)\.(\d)/', $this->file_header, $result) === 0) {
            throw new Pdf_Parser_Exception('Unable to extract PDF version from file header.', Pdf_Parser_Exception::PDF_VERSION_NOT_FOUND);
        }
        [, $major, $minor] = $result;
        $catalog = $this->get_catalog();
        if (isset($catalog->value['Version'])) {
            $version_parts = \explode('.', Pdf_Name::unescape(Pdf_Type::resolve($catalog->value['Version'], $this)->value));
            if (count($version_parts) === 2) {
                [$major, $minor] = $version_parts;
            }
        }
        return [(int) $major, (int) $minor];
    }
    /**
     * Get the catalog dictionary.
     *
     * @return PdfDictionary
     * @throws Type\PdfTypeException
     * @throws CrossReferenceException
     * @throws PdfParserException
     */
    public function get_catalog()
    {
        $trailer = $this->get_cross_reference()->get_trailer();
        $catalog = Pdf_Type::resolve(Pdf_Dictionary::get($trailer, 'Root'), $this);
        return Pdf_Dictionary::ensure($catalog);
    }
    /**
     * Get an indirect object by its object number.
     *
     * @param int $objectNumber
     * @param bool $cache
     * @return PdfIndirectObject
     * @throws CrossReferenceException
     * @throws PdfParserException
     */
    public function get_indirect_object($object_number, $cache = false)
    {
        $object_number = (int) $object_number;
        if (isset($this->objects[$object_number])) {
            return $this->objects[$object_number];
        }
        $object = $this->get_cross_reference()->get_indirect_object($object_number);
        if ($cache) {
            $this->objects[$object_number] = $object;
        }
        return $object;
    }
    /**
     * Read a PDF value.
     *
     * @param null|bool|string $token
     * @param null|string $expectedType
     * @return false|PdfArray|PdfBoolean|PdfDictionary|PdfHexString|PdfIndirectObject|PdfIndirectObjectReference|PdfName|PdfNull|PdfNumeric|PdfStream|PdfString|PdfToken
     * @throws Type\PdfTypeException
     */
    public function read_value($token = null, $expected_type = null)
    {
        if ($token === null) {
            $token = $this->tokenizer->get_next_token();
        }
        if ($token === false) {
            if ($expected_type !== null) {
                throw new Type\Pdf_Type_Exception('Got unexpected token type.', Type\Pdf_Type_Exception::INVALID_DATA_TYPE);
            }
            return false;
        }
        switch ($token) {
            case '(':
                $this->ensure_expected_type($token, $expected_type);
                return $this->parse_pdf_string();
            case '<':
                if ($this->stream_reader->get_byte() === '<') {
                    $this->ensure_expected_type('<<', $expected_type);
                    $this->stream_reader->add_offset(1);
                    return $this->parse_pdf_dictionary();
                }
                $this->ensure_expected_type($token, $expected_type);
                return $this->parse_pdf_hex_string();
            case '/':
                $this->ensure_expected_type($token, $expected_type);
                return $this->parse_pdf_name();
            case '[':
                $this->ensure_expected_type($token, $expected_type);
                return $this->parse_pdf_array();
            default:
                if (\is_numeric($token)) {
                    $token2 = $this->tokenizer->get_next_token();
                    if ($token2 !== false) {
                        if (\is_numeric($token2)) {
                            $token3 = $this->tokenizer->get_next_token();
                            if ($token3 === 'obj') {
                                if ($expected_type !== null && $expected_type !== Pdf_Indirect_Object::class) {
                                    throw new Type\Pdf_Type_Exception('Got unexpected token type.', Type\Pdf_Type_Exception::INVALID_DATA_TYPE);
                                }
                                return $this->parse_pdf_indirect_object((int) $token, (int) $token2);
                            }
                            if ($token3 === 'R') {
                                if ($expected_type !== null && $expected_type !== Pdf_Indirect_Object_Reference::class) {
                                    throw new Type\Pdf_Type_Exception('Got unexpected token type.', Type\Pdf_Type_Exception::INVALID_DATA_TYPE);
                                }
                                return Pdf_Indirect_Object_Reference::create((int) $token, (int) $token2);
                            }
                            if ($token3 !== false) {
                                $this->tokenizer->push_stack($token3);
                            }
                        }
                        $this->tokenizer->push_stack($token2);
                    }
                    if ($expected_type !== null && $expected_type !== Pdf_Numeric::class) {
                        throw new Type\Pdf_Type_Exception('Got unexpected token type.', Type\Pdf_Type_Exception::INVALID_DATA_TYPE);
                    }
                    return Pdf_Numeric::create($token + 0);
                }
                if ($token === 'true' || $token === 'false') {
                    $this->ensure_expected_type($token, $expected_type);
                    return Pdf_Boolean::create($token === 'true');
                }
                if ($token === 'null') {
                    $this->ensure_expected_type($token, $expected_type);
                    return new Pdf_Null();
                }
                if ($expected_type !== null && $expected_type !== Pdf_Token::class) {
                    throw new Type\Pdf_Type_Exception('Got unexpected token type.', Type\Pdf_Type_Exception::INVALID_DATA_TYPE);
                }
                $v = new Pdf_Token();
                $v->value = $token;
                return $v;
        }
    }
    /**
     * @return PdfString
     */
    protected function parse_pdf_string()
    {
        return Pdf_String::parse($this->stream_reader);
    }
    /**
     * @return false|PdfHexString
     */
    protected function parse_pdf_hex_string()
    {
        return Pdf_Hex_String::parse($this->stream_reader);
    }
    /**
     * @return bool|PdfDictionary
     * @throws PdfTypeException
     */
    protected function parse_pdf_dictionary()
    {
        return Pdf_Dictionary::parse($this->tokenizer, $this->stream_reader, $this);
    }
    /**
     * @return PdfName
     */
    protected function parse_pdf_name()
    {
        return Pdf_Name::parse($this->tokenizer, $this->stream_reader);
    }
    /**
     * @return false|PdfArray
     * @throws PdfTypeException
     */
    protected function parse_pdf_array()
    {
        return Pdf_Array::parse($this->tokenizer, $this);
    }
    /**
     * @param int $objectNumber
     * @param int $generationNumber
     * @return false|PdfIndirectObject
     * @throws Type\PdfTypeException
     */
    protected function parse_pdf_indirect_object($object_number, $generation_number)
    {
        return Pdf_Indirect_Object::parse($object_number, $generation_number, $this, $this->tokenizer, $this->stream_reader);
    }
    /**
     * Ensures that the token will evaluate to an expected object type (or not).
     *
     * @param string $token
     * @param string|null $expectedType
     * @throws Type\PdfTypeException
     */
    protected function ensure_expected_type($token, $expected_type): bool
    {
        static $mapping = ['(' => Pdf_String::class, '<' => Pdf_Hex_String::class, '<<' => Pdf_Dictionary::class, '/' => Pdf_Name::class, '[' => Pdf_Array::class, 'true' => Pdf_Boolean::class, 'false' => Pdf_Boolean::class, 'null' => Pdf_Null::class];
        if ($expected_type === null || $mapping[$token] === $expected_type) {
            return true;
        }
        throw new Type\Pdf_Type_Exception('Got unexpected token type.', Type\Pdf_Type_Exception::INVALID_DATA_TYPE);
    }
}