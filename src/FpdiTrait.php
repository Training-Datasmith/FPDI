<?php

declare (strict_types=1);
/**
 * This file is part of FPDI
 *
 * @package   setasign\Fpdi
 * @copyright Copyright (c) 2026 Setasign GmbH & Co. KG (https://www.setasign.com)
 * @license   http://opensource.org/licenses/mit-license The MIT License
 */
namespace setasign\Fpdi;

use setasign\Fpdi\Pdf_Parser\Cross_Reference\Cross_Reference_Exception;
use setasign\Fpdi\Pdf_Parser\Filter\Filter_Exception;
use setasign\Fpdi\Pdf_Parser\Pdf_Parser;
use setasign\Fpdi\Pdf_Parser\Pdf_Parser_Exception;
use setasign\Fpdi\Pdf_Parser\Stream_Reader;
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
use setasign\Fpdi\Pdf_Reader\Data_Structure\Rectangle;
use setasign\Fpdi\Pdf_Reader\Page_Boundaries;
use setasign\Fpdi\Pdf_Reader\Pdf_Reader;
use setasign\Fpdi\Pdf_Reader\Pdf_Reader_Exception;
use setasign\Fpdi_Pdf_Parser\Pdf_Parser\Pdf_Parser as FpdiPdfParser;
/**
 * The FpdiTrait
 *
 * This trait offers the core functionalities of FPDI. By passing them to a trait we can reuse it with e.g. TCPDF in a
 * very easy way.
 */
trait Fpdi_Trait
{
    /**
     * The pdf reader instances.
     *
     * @var PdfReader[]
     */
    protected $readers = [];
    /**
     * Instances created internally.
     *
     * @var array
     */
    protected $created_readers = [];
    /**
     * The current reader id.
     *
     * @var string|null
     */
    protected $current_reader_id;
    /**
     * Data of all imported pages.
     *
     * @var array
     */
    protected $imported_pages = [];
    /**
     * A map from object numbers of imported objects to new assigned object numbers by FPDF.
     *
     * @var array
     */
    protected $object_map = [];
    /**
     * An array with information about objects, which needs to be copied to the resulting document.
     *
     * @var array
     */
    protected $objects_to_copy = [];
    /**
     * Release resources and file handles.
     *
     * This method is called internally when the document is created successfully. By default it only cleans up
     * stream reader instances which were created internally.
     *
     * @param bool $allReaders
     */
    public function clean_up($all_readers = false): void
    {
        $readers = $all_readers ? array_keys($this->readers) : $this->created_readers;
        foreach ($readers as $id) {
            $this->readers[$id]->get_parser()->get_stream_reader()->clean_up();
            unset($this->readers[$id]);
        }
        $this->created_readers = [];
    }
    /**
     * Set the minimal PDF version.
     *
     * @param string $pdfVersion
     */
    protected function set_min_pdf_version($pdf_version)
    {
        if (\version_compare($pdf_version, $this->pdf_version, '>')) {
            $this->pdf_version = $pdf_version;
        }
    }
    /** @noinspection PhpUndefinedClassInspection */
    /**
     * Get a new pdf parser instance.
     *
     * @param array $parserParams Individual parameters passed to the parser instance.
     * @return PdfParser|FpdiPdfParser
     */
    protected function get_pdf_parser_instance(
        Stream_Reader $stream_reader,
        #[\Sensitive_Parameter]
        array $parser_params = []
    )
    {
        // note: if you get an exception here - turn off errors/warnings on not found classes for your autoloader.
        // psr-4 (https://www.php-fig.org/psr/psr-4/) says: Autoloader implementations MUST NOT throw
        // exceptions, MUST NOT raise errors of any level, and SHOULD NOT return a value.
        /** @noinspection PhpUndefinedClassInspection */
        if (\class_exists(Fpdi_Pdf_Parser::class)) {
            /** @noinspection PhpUndefinedClassInspection */
            return new Fpdi_Pdf_Parser($stream_reader, $parser_params);
        }
        return new Pdf_Parser($stream_reader);
    }
    /**
     * Get an unique reader id by the $file parameter.
     *
     * @param string|resource|PdfReader|StreamReader $file An open file descriptor, a path to a file, a PdfReader
     *                                                     instance or a StreamReader instance.
     * @param array $parserParams Individual parameters passed to the parser instance.
     */
    protected function get_pdf_reader_id(
        $file,
        #[\Sensitive_Parameter]
        array $parser_params = []
    ): string
    {
        if (\is_resource($file)) {
            $id = (string) $file;
        } elseif (\is_string($file)) {
            $id = \realpath($file);
            if ($id === false) {
                $id = $file;
            }
        } elseif (\is_object($file)) {
            $id = \spl_object_hash($file);
        } else {
            throw new \InvalidArgumentException(\sprintf('Invalid type in $file parameter (%s)', \gettype($file)));
        }
        $id = \md5($id . '|' . \print_r($parser_params, true));
        if (isset($this->readers[$id])) {
            return $id;
        }
        if (\is_resource($file)) {
            $stream_reader = new Stream_Reader($file);
        } elseif (\is_string($file)) {
            $stream_reader = Stream_Reader::create_by_file($file);
            $this->created_readers[] = $id;
        } else {
            $stream_reader = $file;
        }
        $reader = new Pdf_Reader($this->get_pdf_parser_instance($stream_reader, $parser_params));
        $this->readers[$id] = $reader;
        return $id;
    }
    /**
     * Get a pdf reader instance by its id.
     *
     * @param string $id
     * @return PdfReader
     */
    protected function get_pdf_reader($id)
    {
        if (isset($this->readers[$id])) {
            return $this->readers[$id];
        }
        throw new \InvalidArgumentException(\sprintf('No pdf reader with the given id (%s) exists.', $id));
    }
    /**
     * Set the source PDF file.
     *
     * @param string|resource|StreamReader $file Path to the file or a stream resource or a StreamReader instance.
     * @return int The page count of the PDF document.
     * @throws PdfParserException
     */
    public function set_source_file($file)
    {
        return $this->set_source_file_with_parser_params($file);
    }
    /**
     * Set the source PDF file with parameters which are passed to the parser instance.
     *
     * This method allows us to pass e.g. authentication information to the parser instance.
     *
     * @param string|resource|StreamReader $file Path to the file or a stream resource or a StreamReader instance.
     * @param array $parserParams Individual parameters passed to the parser instance.
     * @return int The page count of the PDF document.
     * @throws CrossReferenceException
     * @throws PdfParserException
     * @throws PdfTypeException
     */
    public function set_source_file_with_parser_params(
        $file,
        #[\Sensitive_Parameter]
        array $parser_params = []
    )
    {
        $this->current_reader_id = $this->get_pdf_reader_id($file, $parser_params);
        $this->objects_to_copy[$this->current_reader_id] = [];
        $reader = $this->get_pdf_reader($this->current_reader_id);
        $this->set_min_pdf_version($reader->get_pdf_version());
        return $reader->get_page_count();
    }
    /**
     * Imports a page.
     *
     * @param int $pageNumber The page number.
     * @param string $box The page boundary to import. Default set to PageBoundaries::CROP_BOX.
     * @param bool $groupXObject Define the form XObject as a group XObject to support transparency (if used).
     * @param bool $importExternalLinks Define whether external links are imported or not.
     * @return string A unique string identifying the imported page.
     * @throws CrossReferenceException
     * @throws FilterException
     * @throws PdfParserException
     * @throws PdfTypeException
     * @throws PdfReaderException
     * @see PageBoundaries
     */
    public function import_page($page_number, $box = Page_Boundaries::CROP_BOX, $group_x_object = true, $import_external_links = false): string
    {
        if ($this->current_reader_id === null) {
            throw new \BadMethodCallException('No reader initiated. Call setSourceFile() first.');
        }
        $page_id = $this->current_reader_id;
        $page_number = (int) $page_number;
        $page_id .= '|' . $page_number . '|' . ($group_x_object ? '1' : '0') . '|' . ($import_external_links ? '1' : '0');
        // for backwards compatibility with FPDI 1
        $box = \ltrim($box, '/');
        if (!Page_Boundaries::is_valid_name($box)) {
            throw new \InvalidArgumentException(\sprintf('Box name is invalid: "%s"', $box));
        }
        $page_id .= '|' . $box;
        if (isset($this->imported_pages[$page_id])) {
            return $page_id;
        }
        $reader = $this->get_pdf_reader($this->current_reader_id);
        $page = $reader->get_page($page_number);
        $bbox = $page->get_boundary($box);
        if ($bbox === false) {
            throw new Pdf_Reader_Exception(\sprintf("Page doesn't have a boundary box (%s).", $box), Pdf_Reader_Exception::MISSING_DATA);
        }
        $dict = new Pdf_Dictionary();
        $dict->value['Type'] = Pdf_Name::create('XObject');
        $dict->value['Subtype'] = Pdf_Name::create('Form');
        $dict->value['FormType'] = Pdf_Numeric::create(1);
        $dict->value['BBox'] = $bbox->to_pdf_array();
        if ($group_x_object) {
            $this->set_min_pdf_version('1.4');
            $dict->value['Group'] = Pdf_Dictionary::create(['Type' => Pdf_Name::create('Group'), 'S' => Pdf_Name::create('Transparency')]);
        }
        $resources = $page->get_attribute('Resources');
        if ($resources !== null) {
            $dict->value['Resources'] = $resources;
        }
        [$width, $height] = $page->get_width_and_height($box);
        $a = 1;
        $b = 0;
        $c = 0;
        $d = 1;
        $e = -$bbox->get_llx();
        $f = -$bbox->get_lly();
        $rotation = $page->get_rotation();
        if ($rotation !== 0) {
            $rotation *= -1;
            $angle = $rotation * M_PI / 180;
            $a = \cos($angle);
            $b = \sin($angle);
            $c = -$b;
            $d = $a;
            switch ($rotation) {
                case -90:
                    $e = -$bbox->get_lly();
                    $f = $bbox->get_urx();
                    break;
                case -180:
                    $e = $bbox->get_urx();
                    $f = $bbox->get_ury();
                    break;
                case -270:
                    $e = $bbox->get_ury();
                    $f = -$bbox->get_llx();
                    break;
            }
        }
        // we need to rotate/translate
        if ($a != 1 || $b != 0 || $c != 0 || $d != 1 || $e != 0 || $f != 0) {
            $dict->value['Matrix'] = Pdf_Array::create([Pdf_Numeric::create($a), Pdf_Numeric::create($b), Pdf_Numeric::create($c), Pdf_Numeric::create($d), Pdf_Numeric::create($e), Pdf_Numeric::create($f)]);
        }
        // try to use the existing content stream
        $page_dict = $page->get_page_dictionary();
        try {
            $contents_object = Pdf_Type::resolve(Pdf_Dictionary::get($page_dict, 'Contents'), $reader->get_parser(), true);
            $contents = Pdf_Type::resolve($contents_object, $reader->get_parser());
            // just copy the stream reference if it is only a single stream
            if (($contents_is_stream = $contents instanceof Pdf_Stream) || $contents instanceof Pdf_Array && \count($contents->value) === 1) {
                if ($contents_is_stream) {
                    $stream = $contents;
                } else {
                    $stream = Pdf_Type::resolve($contents->value[0], $reader->get_parser());
                }
                $filter = Pdf_Dictionary::get($stream->value, 'Filter');
                if (!$filter instanceof Pdf_Null) {
                    $dict->value['Filter'] = $filter;
                }
                $length = Pdf_Type::resolve(Pdf_Dictionary::get($stream->value, 'Length'), $reader->get_parser());
                $dict->value['Length'] = $length;
                $stream->value = $dict;
                // otherwise extract it from the array and re-compress the whole stream
            } else {
                $stream_content = $this->compress ? \gzcompress($page->get_content_stream()) : $page->get_content_stream();
                $dict->value['Length'] = Pdf_Numeric::create(\strlen($stream_content));
                if ($this->compress) {
                    $dict->value['Filter'] = Pdf_Name::create('FlateDecode');
                }
                $stream = Pdf_Stream::create($dict, $stream_content);
            }
            // Catch faulty pages and use an empty content stream
        } catch (Fpdi_Exception $e) {
            $dict->value['Length'] = Pdf_Numeric::create(0);
            $stream = Pdf_Stream::create($dict, '');
        }
        $external_links = [];
        if ($import_external_links) {
            $external_links = $page->get_external_links($box);
        }
        $this->imported_pages[$page_id] = ['objectNumber' => null, 'readerId' => $this->current_reader_id, 'id' => 'TPL' . $this->get_next_template_id(), 'width' => $width / $this->k, 'height' => $height / $this->k, 'stream' => $stream, 'externalLinks' => $external_links];
        return $page_id;
    }
    /**
     * Draws an imported page onto the page.
     *
     * Give only one of the size parameters (width, height) to calculate the other one automatically in view to the
     * aspect ratio.
     *
     * @param mixed $pageId The page id
     * @param float|int|array $x The abscissa of upper-left corner. Alternatively you could use an assoc array
     *                           with the keys "x", "y", "width", "height", "adjustPageSize".
     * @param float|int $y The ordinate of upper-left corner.
     * @param float|int|null $width The width.
     * @param float|int|null $height The height.
     * @param bool $adjustPageSize
     * @return array The size.
     * @see Fpdi::getTemplateSize()
     */
    public function use_imported_page($page_id, $x = 0, $y = 0, $width = null, $height = null, $adjust_page_size = false)
    {
        if (\is_array($x)) {
            /** @noinspection OffsetOperationsInspection */
            unset($x['pageId']);
            \extract($x, EXTR_IF_EXISTS);
            /** @noinspection NotOptimalIfConditionsInspection */
            /** @phpstan-ignore function.alreadyNarrowedType  */
            if (\is_array($x)) {
                $x = 0;
            }
        }
        if (!isset($this->imported_pages[$page_id])) {
            throw new \InvalidArgumentException('Imported page does not exist!');
        }
        $imported_page = $this->imported_pages[$page_id];
        $original_size = $this->get_template_size($page_id);
        $new_size = $this->get_template_size($page_id, $width, $height);
        if ($adjust_page_size) {
            $this->set_page_format($new_size, $new_size['orientation']);
        }
        $scale_x = $new_size['width'] / $original_size['width'];
        $scale_y = $new_size['height'] / $original_size['height'];
        $x_pt = $x * $this->k;
        $y_pt = $y * $this->k;
        $new_height_pt = $new_size['height'] * $this->k;
        $this->_out(
            // reset standard values, translate and scale
            \sprintf('q 0 J 1 w 0 j 0 G 0 g %.4F 0 0 %.4F %.4F %.4F cm /%s Do Q', $scale_x, $scale_y, $x_pt, $this->h_pt - $y_pt - $new_height_pt, $imported_page['id'])
        );
        if (count($imported_page['externalLinks']) > 0) {
            foreach ($imported_page['externalLinks'] as $external_link) {
                // mPDF uses also 'externalLinks' but doesn't come with a rect-value
                if (!isset($external_link['rect'])) {
                    continue;
                }
                /** @var Rectangle $rect */
                $rect = $external_link['rect'];
                $this->Link($x + $rect->get_llx() / $this->k * $scale_x, $y + $new_size['height'] - ($rect->get_lly() + $rect->get_height()) / $this->k * $scale_y, $rect->get_width() / $this->k * $scale_x, $rect->get_height() / $this->k * $scale_y, $external_link['uri']);
                $this->adjust_last_link($external_link, $x_pt, $scale_x, $y_pt, $new_height_pt, $scale_y, $imported_page);
            }
        }
        return $new_size;
    }
    /**
     * This method will add additional data to the last created link/annotation.
     *
     * It is separated because TCPDF uses its own logic to handle link annotations.
     * This method is overwritten in the TCPDF implementation.
     *
     * @param float|int $xPt
     * @param float|int $scaleX
     * @param float|int $yPt
     * @param float|int $newHeightPt
     * @param float|int $scaleY
     * @param array $importedPage
     * @return void
     */
    protected function adjust_last_link(array $external_link, $x_pt, $scale_x, $y_pt, $new_height_pt, $scale_y, $imported_page)
    {
        // let's create a relation of the newly created link to the data of the external link
        $last_link = \count($this->page_links[$this->page]);
        $this->page_links[$this->page][$last_link - 1]['importedLink'] = $external_link;
        if (\count($external_link['quadPoints']) > 0) {
            $quad_points = [];
            for ($i = 0, $n = \count($external_link['quadPoints']); $i < $n; $i += 2) {
                $quad_points[] = $x_pt + $external_link['quadPoints'][$i] * $scale_x;
                $quad_points[] = $this->h_pt - $y_pt - $new_height_pt + $external_link['quadPoints'][$i + 1] * $scale_y;
            }
            $this->page_links[$this->page][$last_link - 1]['quadPoints'] = $quad_points;
        }
    }
    /**
     * Get the size of an imported page.
     *
     * Give only one of the size parameters (width, height) to calculate the other one automatically in view to the
     * aspect ratio.
     *
     * @param mixed $tpl The template id
     * @param float|int|null $width The width.
     * @param float|int|null $height The height.
     * @return array|bool An array with following keys: width, height, 0 (=width), 1 (=height), orientation (L or P)
     */
    public function get_imported_page_size($tpl, $width = null, $height = null)
    {
        if (isset($this->imported_pages[$tpl])) {
            $imported_page = $this->imported_pages[$tpl];
            if ($width === null && $height === null) {
                $width = $imported_page['width'];
                $height = $imported_page['height'];
            } elseif ($width === null) {
                $width = $height * $imported_page['width'] / $imported_page['height'];
            }
            if ($height === null) {
                $height = $width * $imported_page['height'] / $imported_page['width'];
            }
            if ($height <= 0.0 || $width <= 0.0) {
                throw new \InvalidArgumentException('Width or height parameter needs to be larger than zero.');
            }
            return ['width' => $width, 'height' => $height, 0 => $width, 1 => $height, 'orientation' => $width > $height ? 'L' : 'P'];
        }
        return false;
    }
    /**
     * Writes a PdfType object to the resulting buffer.
     *
     * @throws PdfTypeException
     */
    protected function write_pdf_type(Pdf_Type $value)
    {
        if ($value instanceof Pdf_Numeric) {
            if (\is_int($value->value)) {
                $this->_put($value->value . ' ', false);
            } else {
                $this->_put(\rtrim(\rtrim(\sprintf('%.5F', $value->value), '0'), '.') . ' ', false);
            }
        } elseif ($value instanceof Pdf_Name) {
            $this->_put('/' . $value->value . ' ', false);
        } elseif ($value instanceof Pdf_String) {
            $this->_put('(' . $value->value . ')', false);
        } elseif ($value instanceof Pdf_Hex_String) {
            $this->_put('<' . $value->value . '>', false);
        } elseif ($value instanceof Pdf_Boolean) {
            $this->_put($value->value ? 'true ' : 'false ', false);
        } elseif ($value instanceof Pdf_Array) {
            $this->_put('[', false);
            foreach ($value->value as $entry) {
                $this->write_pdf_type($entry);
            }
            $this->_put(']');
        } elseif ($value instanceof Pdf_Dictionary) {
            $this->_put('<<', false);
            foreach ($value->value as $name => $entry) {
                $this->_put('/' . $name . ' ', false);
                $this->write_pdf_type($entry);
            }
            $this->_put('>>');
        } elseif ($value instanceof Pdf_Token) {
            $this->_put($value->value);
        } elseif ($value instanceof Pdf_Null) {
            $this->_put('null ', false);
        } elseif ($value instanceof Pdf_Stream) {
            $this->write_pdf_type($value->value);
            $this->_put('stream');
            $this->_put($value->get_stream());
            $this->_put('endstream');
        } elseif ($value instanceof Pdf_Indirect_Object_Reference) {
            if (!isset($this->object_map[$this->current_reader_id])) {
                $this->object_map[$this->current_reader_id] = [];
            }
            if (!isset($this->object_map[$this->current_reader_id][$value->value])) {
                $this->object_map[$this->current_reader_id][$value->value] = ++$this->n;
                $this->objects_to_copy[$this->current_reader_id][] = $value->value;
            }
            $this->_put($this->object_map[$this->current_reader_id][$value->value] . ' 0 R ', false);
        } elseif ($value instanceof Pdf_Indirect_Object) {
            $n = $this->object_map[$this->current_reader_id][$value->object_number];
            $this->_newobj($n);
            $this->write_pdf_type($value->value);
            // add newline before "endobj" for all objects in view to PDF/A conformance
            if (!($value->value instanceof Pdf_Array || $value->value instanceof Pdf_Dictionary || $value->value instanceof Pdf_Token || $value->value instanceof Pdf_Stream)) {
                $this->_put("\n", false);
            }
            $this->_put('endobj');
        }
    }
}