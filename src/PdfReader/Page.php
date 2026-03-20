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

use setasign\Fpdi\Fpdi_Exception;
use setasign\Fpdi\Graphics_State;
use setasign\Fpdi\Math\Vector;
use setasign\Fpdi\Pdf_Parser\Cross_Reference\Cross_Reference_Exception;
use setasign\Fpdi\Pdf_Parser\Filter\Filter_Exception;
use setasign\Fpdi\Pdf_Parser\Pdf_Parser;
use setasign\Fpdi\Pdf_Parser\Pdf_Parser_Exception;
use setasign\Fpdi\Pdf_Parser\Type\Pdf_Array;
use setasign\Fpdi\Pdf_Parser\Type\Pdf_Dictionary;
use setasign\Fpdi\Pdf_Parser\Type\Pdf_Hex_String;
use setasign\Fpdi\Pdf_Parser\Type\Pdf_Indirect_Object;
use setasign\Fpdi\Pdf_Parser\Type\Pdf_Name;
use setasign\Fpdi\Pdf_Parser\Type\Pdf_Null;
use setasign\Fpdi\Pdf_Parser\Type\Pdf_Numeric;
use setasign\Fpdi\Pdf_Parser\Type\Pdf_Stream;
use setasign\Fpdi\Pdf_Parser\Type\Pdf_String;
use setasign\Fpdi\Pdf_Parser\Type\Pdf_Type;
use setasign\Fpdi\Pdf_Parser\Type\Pdf_Type_Exception;
use setasign\Fpdi\Pdf_Reader\Data_Structure\Rectangle;
/**
 * Class representing a page of a PDF document
 */
class Page
{
    /**
     * @var PdfIndirectObject
     */
    protected $page_object;
    /**
     * @var PdfDictionary
     */
    protected $page_dictionary;
    /**
     * @var PdfParser
     */
    protected $parser;
    /**
     * Inherited attributes
     *
     * @var null|array
     */
    protected $inherited_attributes;
    /**
     * Page constructor.
     */
    public function __construct(Pdf_Indirect_Object $page, Pdf_Parser $parser)
    {
        $this->page_object = $page;
        $this->parser = $parser;
    }
    /**
     * Get the indirect object of this page.
     *
     * @return PdfIndirectObject
     */
    public function get_page_object()
    {
        return $this->page_object;
    }
    /**
     * Get the dictionary of this page.
     *
     * @return PdfDictionary
     * @throws PdfParserException
     * @throws PdfTypeException
     * @throws CrossReferenceException
     */
    public function get_page_dictionary()
    {
        if ($this->page_dictionary === null) {
            $this->page_dictionary = Pdf_Dictionary::ensure(Pdf_Type::resolve($this->get_page_object(), $this->parser));
        }
        return $this->page_dictionary;
    }
    /**
     * Get a page attribute.
     *
     * @param string $name
     * @param bool $inherited
     * @return PdfType|null
     * @throws PdfParserException
     * @throws PdfTypeException
     * @throws CrossReferenceException
     */
    public function get_attribute($name, $inherited = true)
    {
        $dict = $this->get_page_dictionary();
        if (isset($dict->value[$name])) {
            return $dict->value[$name];
        }
        $inherited_keys = ['Resources', 'MediaBox', 'CropBox', 'Rotate'];
        if ($inherited && \in_array($name, $inherited_keys, true)) {
            if ($this->inherited_attributes === null) {
                $this->inherited_attributes = [];
                $inherited_keys = \array_filter($inherited_keys, static function (string $key) use ($dict): bool {
                    return !isset($dict->value[$key]);
                });
                if (\count($inherited_keys) > 0) {
                    $parent_dict = Pdf_Type::resolve(Pdf_Dictionary::get($dict, 'Parent'), $this->parser);
                    while ($parent_dict instanceof Pdf_Dictionary) {
                        foreach ($inherited_keys as $index => $key) {
                            if (isset($parent_dict->value[$key])) {
                                $this->inherited_attributes[$key] = $parent_dict->value[$key];
                                unset($inherited_keys[$index]);
                            }
                        }
                        /** @noinspection NotOptimalIfConditionsInspection */
                        if (isset($parent_dict->value['Parent']) && \count($inherited_keys) > 0) {
                            $parent_dict = Pdf_Type::resolve(Pdf_Dictionary::get($parent_dict, 'Parent'), $this->parser);
                        } else {
                            break;
                        }
                    }
                }
            }
            if (isset($this->inherited_attributes[$name])) {
                return $this->inherited_attributes[$name];
            }
        }
        return null;
    }
    /**
     * Get the rotation value.
     *
     * @throws PdfParserException
     * @throws PdfTypeException
     * @throws CrossReferenceException
     */
    public function get_rotation(): int
    {
        $rotation = $this->get_attribute('Rotate');
        if ($rotation === null) {
            return 0;
        }
        $rotation = Pdf_Numeric::ensure(Pdf_Type::resolve($rotation, $this->parser))->value % 360;
        if ($rotation < 0) {
            $rotation += 360;
        }
        return $rotation;
    }
    /**
     * Get a boundary of this page.
     *
     * @param string $box
     * @param bool $fallback
     * @return bool|Rectangle
     * @throws PdfParserException
     * @throws PdfTypeException
     * @throws CrossReferenceException
     * @see PageBoundaries
     */
    public function get_boundary($box = Page_Boundaries::CROP_BOX, $fallback = true)
    {
        $value = $this->get_attribute($box);
        if ($value !== null) {
            return Rectangle::by_pdf_array($value, $this->parser);
        }
        if ($fallback === false) {
            return false;
        }
        switch ($box) {
            case Page_Boundaries::BLEED_BOX:
            case Page_Boundaries::TRIM_BOX:
            case Page_Boundaries::ART_BOX:
                return $this->get_boundary(Page_Boundaries::CROP_BOX, true);
            case Page_Boundaries::CROP_BOX:
                return $this->get_boundary(Page_Boundaries::MEDIA_BOX, true);
        }
        return false;
    }
    /**
     * Get the width and height of this page.
     *
     * @param string $box
     * @param bool $fallback
     * @return array|bool
     * @throws PdfParserException
     * @throws PdfTypeException
     * @throws CrossReferenceException
     */
    public function get_width_and_height($box = Page_Boundaries::CROP_BOX, $fallback = true)
    {
        $boundary = $this->get_boundary($box, $fallback);
        if ($boundary === false) {
            return false;
        }
        $rotation = $this->get_rotation();
        $interchange = $rotation / 90 % 2;
        return [$interchange ? $boundary->get_height() : $boundary->get_width(), $interchange ? $boundary->get_width() : $boundary->get_height()];
    }
    /**
     * Get the raw content stream.
     *
     * @return string
     * @throws PdfReaderException
     * @throws PdfTypeException
     * @throws FilterException
     * @throws PdfParserException
     */
    public function get_content_stream()
    {
        $dict = $this->get_page_dictionary();
        $contents = Pdf_Type::resolve(Pdf_Dictionary::get($dict, 'Contents'), $this->parser);
        if ($contents instanceof Pdf_Null) {
            return '';
        }
        if ($contents instanceof Pdf_Array) {
            $result = [];
            foreach ($contents->value as $content) {
                $content = Pdf_Type::resolve($content, $this->parser);
                if (!$content instanceof Pdf_Stream) {
                    continue;
                }
                $result[] = $content->get_unfiltered_stream();
            }
            return \implode("\n", $result);
        }
        if ($contents instanceof Pdf_Stream) {
            return $contents->get_unfiltered_stream();
        }
        throw new Pdf_Reader_Exception('Array or stream expected.', Pdf_Reader_Exception::UNEXPECTED_DATA_TYPE);
    }
    /**
     * Get information of all external links on this page.
     *
     * All coordinates are normalized in view to rotation and translation of the boundary-box, so that their
     * origin is lower-left.
     *
     * The URI is the binary value of the PDF string object. It can be in PdfDocEncoding or in UTF-16BE encoding.
     */
    public function get_external_links($box = Page_Boundaries::CROP_BOX): array
    {
        try {
            $dict = $this->get_page_dictionary();
            $annotations = Pdf_Type::resolve(Pdf_Dictionary::get($dict, 'Annots'), $this->parser);
        } catch (Fpdi_Exception $e) {
            return [];
        }
        if (!$annotations instanceof Pdf_Array) {
            return [];
        }
        $links = [];
        foreach ($annotations->value as $entry) {
            try {
                $annotation = Pdf_Type::resolve($entry, $this->parser);
                $value = Pdf_Type::resolve(Pdf_Dictionary::get($annotation, 'Subtype'), $this->parser);
                if (!$value instanceof Pdf_Name) {
                    continue;
                }
                if ($value->value !== 'Link') {
                    continue;
                }
                $dest = Pdf_Type::resolve(Pdf_Dictionary::get($annotation, 'Dest'), $this->parser);
                if (!$dest instanceof Pdf_Null) {
                    continue;
                }
                $action = Pdf_Type::resolve(Pdf_Dictionary::get($annotation, 'A'), $this->parser);
                if (!$action instanceof Pdf_Dictionary) {
                    continue;
                }
                $action_type = Pdf_Type::resolve(Pdf_Dictionary::get($action, 'S'), $this->parser);
                if (!$action_type instanceof Pdf_Name) {
                    continue;
                }
                if ($action_type->value !== 'URI') {
                    continue;
                }
                $uri = Pdf_Type::resolve(Pdf_Dictionary::get($action, 'URI'), $this->parser);
                if ($uri instanceof Pdf_String) {
                    $uri_value = Pdf_String::unescape($uri->value);
                } elseif ($uri instanceof Pdf_Hex_String) {
                    $uri_value = \hex2bin($uri->value);
                } else {
                    continue;
                }
                $rect = Pdf_Type::resolve(Pdf_Dictionary::get($annotation, 'Rect'), $this->parser);
                if (!$rect instanceof Pdf_Array) {
                    continue;
                }
                if (\count($rect->value) !== 4) {
                    continue;
                }
                $rect = Rectangle::by_pdf_array($rect, $this->parser);
                if ($rect->get_width() === 0) {
                    continue;
                }
                if ($rect->get_height() === 0) {
                    continue;
                }
                $bbox = $this->get_boundary($box);
                $rotation = $this->get_rotation();
                $gs = new Graphics_State();
                $gs->translate(-$bbox->get_llx(), -$bbox->get_lly());
                $gs->rotate($bbox->get_llx(), $bbox->get_lly(), -$rotation);
                switch ($rotation) {
                    case 90:
                        $gs->translate(-$bbox->get_width(), 0);
                        break;
                    case 180:
                        $gs->translate(-$bbox->get_width(), -$bbox->get_height());
                        break;
                    case 270:
                        $gs->translate(0, -$bbox->get_height());
                        break;
                }
                $normalized_rect = Rectangle::by_vectors($gs->to_user_space(new Vector($rect->get_llx(), $rect->get_lly())), $gs->to_user_space(new Vector($rect->get_urx(), $rect->get_ury())));
                $quad_points = Pdf_Type::resolve(Pdf_Dictionary::get($annotation, 'QuadPoints'), $this->parser);
                $normalized_quad_points = [];
                if ($quad_points instanceof Pdf_Array) {
                    $quad_points_count = \count($quad_points->value);
                    if ($quad_points_count % 8 === 0) {
                        for ($i = 0; $i + 1 < $quad_points_count; $i += 2) {
                            $x = Pdf_Numeric::ensure(Pdf_Type::resolve($quad_points->value[$i], $this->parser));
                            $y = Pdf_Numeric::ensure(Pdf_Type::resolve($quad_points->value[$i + 1], $this->parser));
                            $v = $gs->to_user_space(new Vector($x->value, $y->value));
                            $normalized_quad_points[] = $v->get_x();
                            $normalized_quad_points[] = $v->get_y();
                        }
                    }
                }
                // we remove unsupported/unneeded values here
                unset($annotation->value['P'], $annotation->value['NM'], $annotation->value['AP'], $annotation->value['AS'], $annotation->value['Type'], $annotation->value['Subtype'], $annotation->value['Rect'], $annotation->value['A'], $annotation->value['QuadPoints'], $annotation->value['Rotate'], $annotation->value['M'], $annotation->value['StructParent'], $annotation->value['OC']);
                // ...and flatten the PDF object to eliminate any indirect references.
                // Indirect references are a problem when writing the output in FPDF
                // because FPDF uses pre-calculated object numbers while FPDI creates
                // them at runtime.
                $annotation = Pdf_Type::flatten($annotation, $this->parser);
                $links[] = ['rect' => $normalized_rect, 'quadPoints' => $normalized_quad_points, 'uri' => $uri_value, 'pdfObject' => $annotation];
            } catch (Fpdi_Exception $e) {
                continue;
            }
        }
        return $links;
    }
}