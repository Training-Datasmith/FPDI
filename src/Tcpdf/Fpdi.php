<?php

declare (strict_types=1);
/**
 * This file is part of FPDI
 *
 * @package   setasign\Fpdi
 * @copyright Copyright (c) 2026 Setasign GmbH & Co. KG (https://www.setasign.com)
 * @license   http://opensource.org/licenses/mit-license The MIT License
 */
namespace setasign\Fpdi\Tcpdf;

use setasign\Fpdi\Fpdi_Exception;
use setasign\Fpdi\Fpdi_Trait;
use setasign\Fpdi\Pdf_Parser\Cross_Reference\Cross_Reference_Exception;
use setasign\Fpdi\Pdf_Parser\Filter\Ascii_Hex;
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
/**
 * Class Fpdi
 *
 * This class let you import pages of existing PDF documents into a reusable structure for TCPDF.
 *
 * @method _encrypt_data(int $n, string $s) string
 */
class Fpdi extends \TCPDF
{
    use Fpdi_Trait {
        writePdfType as fpdiWritePdfType;
        useImportedPage as fpdiUseImportedPage;
    }
    /**
     * FPDI version
     *
     * @string
     */
    public const VERSION = '2.6.6';
    /**
     * A counter for template ids.
     *
     * @var int
     */
    protected $template_id = 0;
    /**
     * The currently used object number.
     *
     * @var int|null
     */
    protected $current_object_number;
    protected function _enddoc()
    {
        parent::_enddoc();
        $this->clean_up();
    }
    /**
     * Get the next template id.
     *
     * @return int
     */
    protected function get_next_template_id()
    {
        return $this->template_id++;
    }
    /**
     * Draws an imported page onto the page or another template.
     *
     * Give only one of the size parameters (width, height) to calculate the other one automatically in view to the
     * aspect ratio.
     *
     * @param mixed $tpl The template id
     * @param float|int|array $x The abscissa of upper-left corner. Alternatively you could use an assoc array
     *                           with the keys "x", "y", "width", "height", "adjustPageSize".
     * @param float|int $y The ordinate of upper-left corner.
     * @param float|int|null $width The width.
     * @param float|int|null $height The height.
     * @param bool $adjustPageSize
     * @return array The size
     * @see FpdiTrait::getTemplateSize()
     */
    public function use_template($tpl, $x = 0, $y = 0, $width = null, $height = null, $adjust_page_size = false)
    {
        return $this->use_imported_page($tpl, $x, $y, $width, $height, $adjust_page_size);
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
        $size = $this->fpdi_use_imported_page($page_id, $x, $y, $width, $height, $adjust_page_size);
        if ($this->inxobj) {
            $imported_page = $this->imported_pages[$page_id];
            $this->xobjects[$this->xobjid]['importedPages'][$imported_page['id']] = $page_id;
        }
        return $size;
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
    public function get_template_size($tpl, $width = null, $height = null)
    {
        return $this->get_imported_page_size($tpl, $width, $height);
    }
    /**
     * @inheritdoc
     * @return string
     */
    protected function _getxobjectdict()
    {
        $out = parent::_getxobjectdict();
        foreach ($this->imported_pages as $page_data) {
            $out .= '/' . $page_data['id'] . ' ' . $page_data['objectNumber'] . ' 0 R ';
        }
        return $out;
    }
    /**
     * @inheritdoc
     * @throws CrossReferenceException
     * @throws PdfParserException
     */
    protected function _putxobjects()
    {
        foreach ($this->imported_pages as $key => $page_data) {
            $this->current_object_number = $this->_newobj();
            $this->imported_pages[$key]['objectNumber'] = $this->current_object_number;
            $this->current_reader_id = $page_data['readerId'];
            $this->write_pdf_type($page_data['stream']);
            $this->_put('endobj');
        }
        foreach (\array_keys($this->readers) as $reader_id) {
            $parser = $this->get_pdf_reader($reader_id)->get_parser();
            $this->current_reader_id = $reader_id;
            while (($object_number = \array_pop($this->objects_to_copy[$reader_id])) !== null) {
                try {
                    $object = $parser->get_indirect_object($object_number);
                } catch (Cross_Reference_Exception $e) {
                    if ($e->get_code() === Cross_Reference_Exception::OBJECT_NOT_FOUND) {
                        $object = Pdf_Indirect_Object::create($object_number, 0, new Pdf_Null());
                    } else {
                        throw $e;
                    }
                }
                $this->write_pdf_type($object);
            }
        }
        // let's prepare resources for imported pages in templates
        foreach ($this->xobjects as $x_object_id => $data) {
            if (!isset($data['importedPages'])) {
                continue;
            }
            foreach ($data['importedPages'] as $id => $page_key) {
                $page = $this->imported_pages[$page_key];
                $this->xobjects[$x_object_id]['xobjects'][$id] = ['n' => $page['objectNumber']];
            }
        }
        parent::_putxobjects();
        $this->current_object_number = null;
    }
    /**
     * Append content to the buffer of TCPDF.
     *
     * @param string $s
     * @param bool $newLine
     */
    protected function _put($s, $new_line = true)
    {
        if ($new_line) {
            $this->set_buffer($s . "\n");
        } else {
            $this->set_buffer($s);
        }
    }
    /**
     * Begin a new object and return the object number.
     *
     * @param int|string $objid Object ID (leave empty to get a new ID).
     * @return int object number
     */
    protected function _newobj($objid = '')
    {
        $this->_out($this->_getobj($objid));
        return $this->n;
    }
    /**
     * Writes a PdfType object to the resulting buffer.
     *
     * @throws PdfTypeException
     */
    protected function write_pdf_type(Pdf_Type $value)
    {
        if (!$this->encrypted) {
            $this->fpdi_write_pdf_type($value);
            return;
        }
        if ($value instanceof Pdf_String) {
            $string = Pdf_String::unescape($value->value);
            $string = $this->_encrypt_data($this->current_object_number, $string);
            $value->value = Pdf_String::escape($string);
        } elseif ($value instanceof Pdf_Hex_String) {
            $filter = new Ascii_Hex();
            $string = $filter->decode($value->value);
            $string = $this->_encrypt_data($this->current_object_number, $string);
            $value->value = $filter->encode($string, true);
        } elseif ($value instanceof Pdf_Stream) {
            $stream = $value->get_stream();
            $stream = $this->_encrypt_data($this->current_object_number, $stream);
            $dictionary = $value->value;
            $dictionary->value['Length'] = Pdf_Numeric::create(\strlen($stream));
            $value = Pdf_Stream::create($dictionary, $stream);
        } elseif ($value instanceof Pdf_Indirect_Object) {
            /**
             * @var PdfIndirectObject $value
             */
            $this->current_object_number = $this->object_map[$this->current_reader_id][$value->object_number];
        }
        $this->fpdi_write_pdf_type($value);
    }
    /**
     * This method will add additional data to the last created link/annotation.
     *
     * It will copy styling properties (supported by TCPDF) of the imported link.
     *
     * @param array $externalLink
     * @param float|int $xPt
     * @param float|int $scaleX
     * @param float|int $yPt
     * @param float|int $newHeightPt
     * @param float|int $scaleY
     * @param array $importedPage
     * @return void
     */
    protected function adjust_last_link($external_link, $x_pt, $scale_x, $y_pt, $new_height_pt, $scale_y, $imported_page)
    {
        $parser = $this->get_pdf_reader($imported_page['readerId'])->get_parser();
        if ($this->inxobj) {
            // store parameters for later use on template
            $last_annotation_key = \count($this->xobjects[$this->xobjid]['annotations']) - 1;
            $last_annotation_opt =& $this->xobjects[$this->xobjid]['annotations'][$last_annotation_key]['opt'];
        } else {
            $last_annotation_key = \count($this->page_annots[$this->page]) - 1;
            $last_annotation_opt =& $this->page_annots[$this->page][$last_annotation_key]['opt'];
        }
        // ensure we have a default value - otherwise TCPDF will set it to 4 throughout
        $last_annotation_opt['f'] = 0;
        // values in this dictonary are all direct objects and we don't need to resolve them here again.
        $values = $external_link['pdfObject']->value;
        foreach ($values as $key => $value) {
            try {
                switch ($key) {
                    case 'BS':
                        $value = Pdf_Dictionary::ensure($value);
                        $bs = [];
                        if (isset($value->value['W'])) {
                            $bs['w'] = Pdf_Numeric::ensure($value->value['W'])->value;
                        }
                        if (isset($value->value['S'])) {
                            $bs['s'] = Pdf_Name::ensure($value->value['S'])->value;
                        }
                        if (isset($value->value['D'])) {
                            $d = [];
                            foreach (Pdf_Array::ensure($value->value['D'])->value as $item) {
                                $d[] = Pdf_Numeric::ensure($item)->value;
                            }
                            $bs['d'] = $d;
                        }
                        $last_annotation_opt['bs'] = $bs;
                        break;
                    case 'Border':
                        $border_array = Pdf_Array::ensure($value)->value;
                        if (count($border_array) < 3) {
                            continue 2;
                        }
                        $border = [Pdf_Numeric::ensure($border_array[0])->value, Pdf_Numeric::ensure($border_array[1])->value, Pdf_Numeric::ensure($border_array[2])->value];
                        if (isset($border_array[3])) {
                            $dash_array = [];
                            foreach (Pdf_Array::ensure($border_array[3])->value as $item) {
                                $dash_array[] = Pdf_Numeric::ensure($item)->value;
                            }
                            $border[] = $dash_array;
                        }
                        $last_annotation_opt['border'] = $border;
                        break;
                    case 'C':
                        $c = [];
                        $colors = Pdf_Array::ensure(Pdf_Type::resolve($value, $parser))->value;
                        $m = \count($colors) === 4 ? 100 : 255;
                        foreach ($colors as $item) {
                            $c[] = Pdf_Numeric::ensure($item)->value * $m;
                        }
                        $last_annotation_opt['c'] = $c;
                        break;
                    case 'F':
                        $last_annotation_opt['f'] = $value->value;
                        break;
                    case 'BE':
                        // is broken in current TCPDF version: "bc" key is checked but "bs" is used.
                        break;
                }
                // let's silence invalid/not supported values
            } catch (Fpdi_Exception $e) {
                continue;
            }
        }
        // QuadPoints are not supported by TCPDF
        //        if (count($externalLink['quadPoints']) > 0) {
        //            $quadPoints = [];
        //            for ($i = 0, $n = count($externalLink['quadPoints']); $i < $n; $i += 2) {
        //                $quadPoints[] = $xPt + $externalLink['quadPoints'][$i] * $scaleX;
        //                $quadPoints[] = $this->hPt - $yPt - $newHeightPt + $externalLink['quadPoints'][$i + 1] * $scaleY;
        //            }
        //
        //            ????? = $quadPoints;
        //        }
    }
}