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

use setasign\Fpdi\Pdf_Parser\Cross_Reference\Cross_Reference_Exception;
use setasign\Fpdi\Pdf_Parser\Filter\Ascii85;
use setasign\Fpdi\Pdf_Parser\Filter\Ascii_Hex;
use setasign\Fpdi\Pdf_Parser\Filter\Filter_Exception;
use setasign\Fpdi\Pdf_Parser\Filter\Flate;
use setasign\Fpdi\Pdf_Parser\Filter\Lzw;
use setasign\Fpdi\Pdf_Parser\Pdf_Parser;
use setasign\Fpdi\Pdf_Parser\Pdf_Parser_Exception;
use setasign\Fpdi\Pdf_Parser\Stream_Reader;
use setasign\Fpdi_Pdf_Parser\Pdf_Parser\Filter\Predictor;
/**
 * Class representing a PDF stream object
 */
class Pdf_Stream extends Pdf_Type
{
    /**
     * Parses a stream from a stream reader.
     *
     * @param PdfParser|null $parser Optional to keep backwards compatibility
     * @throws PdfTypeException
     */
    public static function parse(Pdf_Dictionary $dictionary, Stream_Reader $reader, ?Pdf_Parser $parser = null): self
    {
        $v = new self();
        $v->value = $dictionary;
        $v->reader = $reader;
        $v->parser = $parser;
        $offset = $reader->get_offset();
        // Find the first "newline"
        while (($first_byte = $reader->get_byte($offset)) !== false) {
            $offset++;
            if ($first_byte === "\n" || $first_byte === "\r") {
                break;
            }
        }
        if ($first_byte === false) {
            throw new Pdf_Type_Exception('Unable to parse stream data. No newline after the stream keyword found.', Pdf_Type_Exception::NO_NEWLINE_AFTER_STREAM_KEYWORD);
        }
        $snd_byte = $reader->get_byte($offset);
        if ($snd_byte === "\n" && $first_byte !== "\n") {
            $offset++;
        }
        $reader->set_offset($offset);
        // let's only save the byte-offset and read the stream only when needed
        $v->stream = $reader->get_position() + $reader->get_offset();
        return $v;
    }
    /**
     * Helper method to create an instance.
     *
     * @param string $stream
     */
    public static function create(Pdf_Dictionary $dictionary, $stream): self
    {
        $v = new self();
        $v->value = $dictionary;
        $v->stream = (string) $stream;
        return $v;
    }
    /**
     * Ensures that the passed value is a PdfStream instance.
     *
     * @param mixed $stream
     * @return self
     * @throws PdfTypeException
     */
    public static function ensure($stream)
    {
        return Pdf_Type::ensure_type(self::class, $stream, 'Stream value expected.');
    }
    /**
     * The stream or its byte-offset position.
     *
     * @var int|string
     */
    protected $stream;
    /**
     * The stream reader instance.
     *
     * @var StreamReader|null
     */
    protected $reader;
    /**
     * The PDF parser instance.
     *
     * @var PdfParser
     */
    protected $parser;
    /**
     * Get the stream data.
     *
     * @param bool $cache Whether cache the stream data or not.
     * @return bool|string
     * @throws PdfTypeException
     * @throws CrossReferenceException
     * @throws PdfParserException
     */
    public function get_stream($cache = false)
    {
        if (\is_int($this->stream)) {
            $length = Pdf_Dictionary::get($this->value, 'Length');
            if ($this->parser !== null) {
                $length = Pdf_Type::resolve($length, $this->parser);
            }
            if (!$length instanceof Pdf_Numeric || $length->value === 0) {
                $this->reader->reset($this->stream, 100000);
                $buffer = $this->extract_stream();
            } else {
                $this->reader->reset($this->stream, $length->value);
                $buffer = $this->reader->get_buffer(false);
                if ($this->parser !== null) {
                    $this->reader->reset($this->stream + strlen($buffer));
                    $this->parser->get_tokenizer()->clear_stack();
                    $token = $this->parser->read_value();
                    if (!$token instanceof Pdf_Token || $token->value !== 'endstream') {
                        $this->reader->reset($this->stream, 100000);
                        $buffer = $this->extract_stream();
                        $this->reader->reset($this->stream + strlen($buffer));
                    }
                }
            }
            if ($cache === false) {
                return $buffer;
            }
            $this->stream = $buffer;
            $this->reader = null;
        }
        return $this->stream;
    }
    /**
     * Extract the stream "manually".
     *
     * @throws PdfTypeException
     */
    protected function extract_stream(): string
    {
        while (true) {
            $buffer = $this->reader->get_buffer(false);
            $length = \strpos($buffer, 'endstream');
            if ($length === false) {
                if (!$this->reader->increase_length(100000)) {
                    throw new Pdf_Type_Exception('Cannot extract stream.');
                }
                continue;
            }
            break;
        }
        $buffer = \substr($buffer, 0, $length);
        $last_byte = \substr($buffer, -1);
        /* Check for EOL marker =
         *   CARRIAGE RETURN (\r) and a LINE FEED (\n) or just a LINE FEED (\n},
         *   and not by a CARRIAGE RETURN (\r) alone
         */
        if ($last_byte === "\n") {
            $buffer = \substr($buffer, 0, -1);
            $last_byte = \substr($buffer, -1);
            if ($last_byte === "\r") {
                $buffer = \substr($buffer, 0, -1);
            }
        }
        // There are streams in the wild, which have only white signs in them but need to be parsed manually due
        // to a problem encountered before (e.g. Length === 0). We should set them to empty streams to avoid problems
        // in further processing (e.g. applying of filters).
        if (\trim($buffer) === '') {
            return '';
        }
        return $buffer;
    }
    /**
     * Get all filters defined for this stream.
     *
     * @return PdfType[]
     * @throws PdfTypeException
     */
    public function get_filters()
    {
        $filters = Pdf_Dictionary::get($this->value, 'Filter');
        if ($filters instanceof Pdf_Null) {
            return [];
        }
        if ($filters instanceof Pdf_Array) {
            return $filters->value;
        }
        return [$filters];
    }
    /**
     * Get the unfiltered stream data.
     *
     * @return string
     * @throws FilterException
     * @throws PdfParserException
     */
    public function get_unfiltered_stream()
    {
        $stream = $this->get_stream();
        $filters = $this->get_filters();
        if ($filters === []) {
            return $stream;
        }
        $decode_params = Pdf_Dictionary::get($this->value, 'DecodeParms');
        if ($decode_params instanceof Pdf_Array) {
            $decode_params = $decode_params->value;
        } else {
            $decode_params = [$decode_params];
        }
        foreach ($filters as $key => $filter) {
            if (!$filter instanceof Pdf_Name) {
                continue;
            }
            $decode_param = null;
            if (isset($decode_params[$key])) {
                $decode_param = $decode_params[$key] instanceof Pdf_Dictionary ? $decode_params[$key] : null;
            }
            switch ($filter->value) {
                case 'FlateDecode':
                case 'Fl':
                case 'LZWDecode':
                case 'LZW':
                    if (\strpos($filter->value, 'LZW') === 0) {
                        $filter_object = new Lzw();
                    } else {
                        $filter_object = new Flate();
                    }
                    $stream = $filter_object->decode($stream);
                    if ($decode_param instanceof Pdf_Dictionary) {
                        $predictor = Pdf_Dictionary::get($decode_param, 'Predictor', Pdf_Numeric::create(1));
                        if ($predictor->value !== 1) {
                            if (!\class_exists(Predictor::class)) {
                                throw new Pdf_Parser_Exception('This PDF document makes use of features which are only implemented in the ' . 'commercial "FPDI PDF-Parser" add-on (see https://www.setasign.com/fpdi-pdf-' . 'parser).', Pdf_Parser_Exception::IMPLEMENTED_IN_FPDI_PDF_PARSER);
                            }
                            $colors = Pdf_Dictionary::get($decode_param, 'Colors', Pdf_Numeric::create(1));
                            $bits_per_component = Pdf_Dictionary::get($decode_param, 'BitsPerComponent', Pdf_Numeric::create(8));
                            $columns = Pdf_Dictionary::get($decode_param, 'Columns', Pdf_Numeric::create(1));
                            $filter_object = new Predictor($predictor->value, $colors->value, $bits_per_component->value, $columns->value);
                            $stream = $filter_object->decode($stream);
                        }
                    }
                    break;
                case 'ASCII85Decode':
                case 'A85':
                    $filter_object = new Ascii85();
                    $stream = $filter_object->decode($stream);
                    break;
                case 'ASCIIHexDecode':
                case 'AHx':
                    $filter_object = new Ascii_Hex();
                    $stream = $filter_object->decode($stream);
                    break;
                case 'Crypt':
                    if (!$decode_param instanceof Pdf_Dictionary) {
                        break;
                    }
                    // Filter is "Identity"
                    $name = Pdf_Dictionary::get($decode_param, 'Name');
                    if (!$name instanceof Pdf_Name || $name->value !== 'Identity') {
                        break;
                    }
                    throw new Filter_Exception('Support for Crypt filters other than "Identity" is not implemented.', Filter_Exception::UNSUPPORTED_FILTER);
                default:
                    throw new Filter_Exception(\sprintf('Unsupported filter "%s".', $filter->value), Filter_Exception::UNSUPPORTED_FILTER);
            }
        }
        return $stream;
    }
}