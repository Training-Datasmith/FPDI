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
use setasign\Fpdi\Pdf_Parser\Type\Pdf_Token;
use setasign\Fpdi\Pdf_Parser\Type\Pdf_Type_Exception;
/**
 * Abstract class for cross-reference reader classes.
 */
abstract class Abstract_Reader
{
    /**
     * @var PdfParser
     */
    protected $parser;
    /**
     * @var PdfDictionary
     */
    protected $trailer;
    /**
     * AbstractReader constructor.
     *
     * @throws CrossReferenceException
     */
    public function __construct(Pdf_Parser $parser)
    {
        $this->parser = $parser;
        $this->read_trailer();
    }
    /**
     * Get the trailer dictionary.
     *
     * @return PdfDictionary
     */
    public function get_trailer()
    {
        return $this->trailer;
    }
    /**
     * Read the trailer dictionary.
     *
     * @throws CrossReferenceException
     */
    protected function read_trailer()
    {
        try {
            $trailer_keyword = $this->parser->read_value(null, Pdf_Token::class);
            if ($trailer_keyword->value !== 'trailer') {
                throw new Cross_Reference_Exception(\sprintf('Unexpected end of cross reference. "trailer"-keyword expected, got: %s.', $trailer_keyword->value), Cross_Reference_Exception::UNEXPECTED_END);
            }
        } catch (Pdf_Type_Exception $e) {
            throw new Cross_Reference_Exception('Unexpected end of cross reference. "trailer"-keyword expected, got an invalid object type.', Cross_Reference_Exception::UNEXPECTED_END, $e);
        }
        try {
            $trailer = $this->parser->read_value(null, Pdf_Dictionary::class);
        } catch (Pdf_Type_Exception $e) {
            throw new Cross_Reference_Exception('Unexpected end of cross reference. Trailer not found.', Cross_Reference_Exception::UNEXPECTED_END, $e);
        }
        $this->trailer = $trailer;
    }
}