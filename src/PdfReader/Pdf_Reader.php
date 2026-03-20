<?php

declare (strict_types=1);
/**
 * This file is part of FPDI
 *
 * @package   setasign\Fpdi
 * @copyright Copyright (c) 2026 Setasign GmbH & Co. KG (https://www.setasign.com)
 * @license   http://opensource.org/licenses/mit-license The MIT License
 */
namespace setasign\Fpdi\Pdf_Reader;

use setasign\Fpdi\Pdf_Parser\Cross_Reference\Cross_Reference_Exception;
use setasign\Fpdi\Pdf_Parser\Pdf_Parser;
use setasign\Fpdi\Pdf_Parser\Pdf_Parser_Exception;
use setasign\Fpdi\Pdf_Parser\Type\Pdf_Array;
use setasign\Fpdi\Pdf_Parser\Type\Pdf_Dictionary;
use setasign\Fpdi\Pdf_Parser\Type\Pdf_Indirect_Object;
use setasign\Fpdi\Pdf_Parser\Type\Pdf_Indirect_Object_Reference;
use setasign\Fpdi\Pdf_Parser\Type\Pdf_Numeric;
use setasign\Fpdi\Pdf_Parser\Type\Pdf_Type;
use setasign\Fpdi\Pdf_Parser\Type\Pdf_Type_Exception;
/**
 * A PDF reader class
 */
class Pdf_Reader
{
    /**
     * @var PdfParser
     */
    protected $parser;
    /**
     * @var int
     */
    protected $page_count;
    /**
     * Indirect objects of resolved pages.
     *
     * @var PdfIndirectObjectReference[]|PdfIndirectObject[]
     */
    protected $pages = [];
    /**
     * PdfReader constructor.
     */
    public function __construct(Pdf_Parser $parser)
    {
        $this->parser = $parser;
    }
    /**
     * PdfReader destructor.
     */
    public function __destruct()
    {
        if ($this->parser !== null) {
            $this->parser->clean_up();
        }
    }
    /**
     * Get the pdf parser instance.
     *
     * @return PdfParser
     */
    public function get_parser()
    {
        return $this->parser;
    }
    /**
     * Get the PDF version.
     *
     * @throws PdfParserException
     */
    public function get_pdf_version(): string
    {
        return \implode('.', $this->parser->get_pdf_version());
    }
    /**
     * Get the page count.
     *
     * @return int
     * @throws PdfTypeException
     * @throws CrossReferenceException
     * @throws PdfParserException
     */
    public function get_page_count()
    {
        if ($this->page_count === null) {
            $catalog = $this->parser->get_catalog();
            $pages = Pdf_Type::resolve(Pdf_Dictionary::get($catalog, 'Pages'), $this->parser);
            $count = Pdf_Type::resolve(Pdf_Dictionary::get($pages, 'Count'), $this->parser);
            $this->page_count = Pdf_Numeric::ensure($count)->value;
        }
        return $this->page_count;
    }
    /**
     * Get a page instance.
     *
     * @param int|numeric-string $pageNumber
     * @throws PdfTypeException
     * @throws CrossReferenceException
     * @throws PdfParserException
     * @throws \InvalidArgumentException
     */
    public function get_page($page_number): \setasign\Fpdi\Pdf_Reader\Page
    {
        if (!\is_numeric($page_number)) {
            throw new \InvalidArgumentException('Page number needs to be a number.');
        }
        $page_number = (int) $page_number;
        if ($page_number < 1 || $page_number > $this->get_page_count()) {
            throw new \InvalidArgumentException(\sprintf('Page number "%s" out of available page range (1 - %s)', $page_number, $this->get_page_count()));
        }
        $this->read_pages();
        $page = $this->pages[$page_number - 1];
        if ($page instanceof Pdf_Indirect_Object_Reference) {
            $already_read_kids = [];
            $read_pages = function ($kids) use (&$read_pages, &$already_read_kids) {
                $kids = Pdf_Array::ensure($kids);
                /** @noinspection LoopWhichDoesNotLoopInspection */
                foreach ($kids->value as $reference) {
                    $reference = Pdf_Indirect_Object_Reference::ensure($reference);
                    if (\in_array($reference->value, $already_read_kids, true)) {
                        throw new Pdf_Reader_Exception('Recursive pages dictionary detected.');
                    }
                    $already_read_kids[] = $reference->value;
                    $object = $this->parser->get_indirect_object($reference->value);
                    $type = Pdf_Dictionary::get($object->value, 'Type');
                    if ($type->value === 'Pages') {
                        return $read_pages(Pdf_Dictionary::get($object->value, 'Kids'));
                    }
                    return $object;
                }
                throw new Pdf_Reader_Exception('Kids array cannot be empty.', Pdf_Reader_Exception::KIDS_EMPTY);
            };
            $page = $this->parser->get_indirect_object($page->value);
            $dict = Pdf_Type::resolve($page, $this->parser);
            $type = Pdf_Dictionary::get($dict, 'Type');
            if ($type->value === 'Pages') {
                $kids = Pdf_Type::resolve(Pdf_Dictionary::get($dict, 'Kids'), $this->parser);
                try {
                    $already_read_kids[] = $page->object_number;
                    $page = $this->pages[$page_number - 1] = $read_pages($kids);
                } catch (Pdf_Reader_Exception $e) {
                    if ($e->get_code() !== Pdf_Reader_Exception::KIDS_EMPTY) {
                        throw $e;
                    }
                    // let's reset the pages array and read all page objects
                    $this->pages = [];
                    $this->read_pages(true);
                    // @phpstan-ignore-next-line
                    $page = $this->pages[$page_number - 1];
                }
            } else {
                $this->pages[$page_number - 1] = $page;
            }
        }
        return new Page($page, $this->parser);
    }
    /**
     * Walk the page tree and resolve all indirect objects of all pages.
     *
     * @param bool $readAll
     * @throws CrossReferenceException
     * @throws PdfParserException
     * @throws PdfTypeException
     */
    protected function read_pages($read_all = false)
    {
        if (\count($this->pages) > 0) {
            return;
        }
        $expected_page_count = $this->get_page_count();
        $already_read_kids = [];
        $read_pages = function ($kids, $count) use (&$read_pages, &$already_read_kids, $read_all, $expected_page_count): void {
            $kids = Pdf_Array::ensure($kids);
            $is_leaf = $count->value === \count($kids->value);
            foreach ($kids->value as $reference) {
                $reference = Pdf_Indirect_Object_Reference::ensure($reference);
                if (!$read_all && $is_leaf) {
                    $this->pages[] = $reference;
                    continue;
                }
                if (\in_array($reference->value, $already_read_kids, true)) {
                    throw new Pdf_Reader_Exception('Recursive pages dictionary detected.');
                }
                $already_read_kids[] = $reference->value;
                $object = $this->parser->get_indirect_object($reference->value);
                $type = Pdf_Dictionary::get($object->value, 'Type');
                if ($type->value === 'Pages') {
                    $read_pages(Pdf_Type::resolve(Pdf_Dictionary::get($object->value, 'Kids'), $this->parser), Pdf_Type::resolve(Pdf_Dictionary::get($object->value, 'Count'), $this->parser));
                } else {
                    $this->pages[] = $object;
                }
                // stop if all pages are read - faulty documents exists with additional entries with invalid data.
                if (count($this->pages) === $expected_page_count) {
                    break;
                }
            }
        };
        $catalog = $this->parser->get_catalog();
        $pages = Pdf_Type::resolve(Pdf_Dictionary::get($catalog, 'Pages'), $this->parser);
        $count = Pdf_Type::resolve(Pdf_Dictionary::get($pages, 'Count'), $this->parser);
        $kids = Pdf_Type::resolve(Pdf_Dictionary::get($pages, 'Kids'), $this->parser);
        $read_pages($kids, $count);
    }
}