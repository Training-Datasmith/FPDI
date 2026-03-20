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
use setasign\Fpdi\Pdf_Parser\Pdf_Parser_Exception;
use setasign\Fpdi\Pdf_Parser\Type\Pdf_Indirect_Object;
use setasign\Fpdi\Pdf_Parser\Type\Pdf_Null;
/**
 * This trait is used for the implementation of FPDI in FPDF and tFPDF.
 */
trait Fpdf_Trait
{
    protected function _enddoc()
    {
        parent::_enddoc();
        $this->clean_up();
    }
    /**
     * Draws an imported page or a template onto the page or another template.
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
     * @see Fpdi::getTemplateSize()
     */
    public function use_template($tpl, $x = 0, $y = 0, $width = null, $height = null, $adjust_page_size = false)
    {
        if (isset($this->imported_pages[$tpl])) {
            $size = $this->use_imported_page($tpl, $x, $y, $width, $height, $adjust_page_size);
            if ($this->current_template_id !== null) {
                $this->templates[$this->current_template_id]['resources']['templates']['importedPages'][$tpl] = $tpl;
            }
            return $size;
        }
        return parent::use_template($tpl, $x, $y, $width, $height, $adjust_page_size);
    }
    /**
     * Get the size of an imported page or template.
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
        $size = parent::get_template_size($tpl, $width, $height);
        if ($size === false) {
            return $this->get_imported_page_size($tpl, $width, $height);
        }
        return $size;
    }
    /**
     * @throws CrossReferenceException
     * @throws PdfParserException
     */
    protected function _putimages()
    {
        $this->current_reader_id = null;
        parent::_putimages();
        foreach ($this->imported_pages as $key => $page_data) {
            $this->_newobj();
            $this->imported_pages[$key]['objectNumber'] = $this->n;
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
        $this->current_reader_id = null;
    }
    /**
     * @inheritdoc
     */
    protected function _putxobjectdict()
    {
        foreach ($this->imported_pages as $page_data) {
            $this->_put('/' . $page_data['id'] . ' ' . $page_data['objectNumber'] . ' 0 R');
        }
        parent::_putxobjectdict();
    }
    /**
     * @param int $n
     * @return void
     * @throws PdfParser\Type\PdfTypeException
     */
    protected function _putlinks($n)
    {
        foreach ($this->page_links[$n] as $pl) {
            $this->_newobj();
            $rect = \sprintf('%.2F %.2F %.2F %.2F', $pl[0], $pl[1], $pl[0] + $pl[2], $pl[1] - $pl[3]);
            $this->_put('<</Type /Annot /Subtype /Link /Rect [' . $rect . ']', false);
            if (is_string($pl[4])) {
                if (isset($pl['importedLink'])) {
                    $this->_put('/A <</S /URI /URI (' . $this->_escape($pl[4]) . ')>>');
                    $values = $pl['importedLink']['pdfObject']->value;
                    foreach ($values as $name => $entry) {
                        $this->_put('/' . $name . ' ', false);
                        $this->write_pdf_type($entry);
                    }
                    if (isset($pl['quadPoints'])) {
                        $s = '/QuadPoints[';
                        foreach ($pl['quadPoints'] as $value) {
                            $s .= \sprintf('%.2F ', $value);
                        }
                        $s .= ']';
                        $this->_put($s);
                    }
                } else {
                    $this->_put('/A <</S /URI /URI ' . $this->_textstring($pl[4]) . '>>');
                    $this->_put('/Border [0 0 0]', false);
                }
                $this->_put('>>');
            } else {
                $this->_put('/Border [0 0 0] ', false);
                $l = $this->links[$pl[4]];
                if (isset($this->page_info[$l[0]]['size'])) {
                    $h = $this->page_info[$l[0]]['size'][1];
                } else {
                    $h = $this->def_orientation === 'P' ? $this->def_page_size[1] * $this->k : $this->def_page_size[0] * $this->k;
                }
                $this->_put(\sprintf('/Dest [%d 0 R /XYZ 0 %.2F null]>>', $this->page_info[$l[0]]['n'], $h - $l[1] * $this->k));
            }
            $this->_put('endobj');
        }
    }
    protected function _put(string $s, $new_line = true)
    {
        if ($new_line) {
            $this->buffer .= $s . "\n";
        } else {
            $this->buffer .= $s;
        }
    }
}