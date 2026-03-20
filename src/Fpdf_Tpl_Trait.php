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

/**
 * Trait FpdfTplTrait
 *
 * This trait adds a templating feature to FPDF and tFPDF.
 */
trait Fpdf_Tpl_Trait
{
    /**
     * Data of all created templates.
     *
     * @var array
     */
    protected $templates = [];
    /**
     * The template id for the currently created template.
     *
     * @var null|int
     */
    protected $current_template_id;
    /**
     * A counter for template ids.
     *
     * @var int
     */
    protected $template_id = 0;
    /**
     * Set the page format of the current page.
     *
     * @param array $size An array with two values defining the size.
     * @param string $orientation "L" for landscape, "P" for portrait.
     * @throws \BadMethodCallException
     */
    public function set_page_format($size, $orientation): void
    {
        if ($this->current_template_id !== null) {
            throw new \BadMethodCallException('The page format cannot be changed when writing to a template.');
        }
        if (!\in_array($orientation, ['P', 'L'], true)) {
            throw new \InvalidArgumentException(\sprintf('Invalid page orientation "%s"! Only "P" and "L" are allowed!', $orientation));
        }
        $size = $this->_getpagesize($size);
        if ($orientation != $this->cur_orientation || $size[0] != $this->cur_page_size[0] || $size[1] != $this->cur_page_size[1]) {
            // New size or orientation
            if ($orientation === 'P') {
                $this->w = $size[0];
                $this->h = $size[1];
            } else {
                $this->w = $size[1];
                $this->h = $size[0];
            }
            $this->w_pt = $this->w * $this->k;
            $this->h_pt = $this->h * $this->k;
            $this->page_break_trigger = $this->h - $this->b_margin;
            $this->cur_orientation = $orientation;
            $this->cur_page_size = $size;
            $this->page_info[$this->page]['size'] = [$this->w_pt, $this->h_pt];
        }
    }
    /**
     * Draws a template onto the page or another template.
     *
     * Give only one of the size parameters (width, height) to calculate the other one automatically in view to the
     * aspect ratio.
     *
     * @param mixed $tpl The template id
     * @param array|float|int $x The abscissa of upper-left corner. Alternatively you could use an assoc array
     *                           with the keys "x", "y", "width", "height", "adjustPageSize".
     * @param float|int $y The ordinate of upper-left corner.
     * @param float|int|null $width The width.
     * @param float|int|null $height The height.
     * @param bool $adjustPageSize
     * @return array The size
     * @see FpdfTplTrait::getTemplateSize()
     */
    public function use_template($tpl, $x = 0, $y = 0, $width = null, $height = null, $adjust_page_size = false)
    {
        if (!isset($this->templates[$tpl])) {
            throw new \InvalidArgumentException('Template does not exist!');
        }
        if (\is_array($x)) {
            unset($x['tpl']);
            \extract($x, EXTR_IF_EXISTS);
            /** @noinspection NotOptimalIfConditionsInspection */
            /** @phpstan-ignore function.alreadyNarrowedType  */
            if (\is_array($x)) {
                $x = 0;
            }
        }
        $template = $this->templates[$tpl];
        $original_size = $this->get_template_size($tpl);
        $new_size = $this->get_template_size($tpl, $width, $height);
        if ($adjust_page_size) {
            $this->set_page_format($new_size, $new_size['orientation']);
        }
        $this->_out(
            // reset standard values, translate and scale
            \sprintf('q 0 J 1 w 0 j 0 G 0 g %.4F 0 0 %.4F %.4F %.4F cm /%s Do Q', $new_size['width'] / $original_size['width'], $new_size['height'] / $original_size['height'], $x * $this->k, ($this->h - $y - $new_size['height']) * $this->k, $template['id'])
        );
        return $new_size;
    }
    /**
     * Get the size of a template.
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
        if (!isset($this->templates[$tpl])) {
            return false;
        }
        if ($width === null && $height === null) {
            $width = $this->templates[$tpl]['width'];
            $height = $this->templates[$tpl]['height'];
        } elseif ($width === null) {
            $width = $height * $this->templates[$tpl]['width'] / $this->templates[$tpl]['height'];
        }
        if ($height === null) {
            $height = $width * $this->templates[$tpl]['height'] / $this->templates[$tpl]['width'];
        }
        if ($height <= 0.0 || $width <= 0.0) {
            throw new \InvalidArgumentException('Width or height parameter needs to be larger than zero.');
        }
        return ['width' => $width, 'height' => $height, 0 => $width, 1 => $height, 'orientation' => $width > $height ? 'L' : 'P'];
    }
    /**
     * Begins a new template.
     *
     * @param float|int|null $width The width of the template. If null, the current page width is used.
     * @param float|int|null $height The height of the template. If null, the current page height is used.
     * @param bool $groupXObject Define the form XObject as a group XObject to support transparency (if used).
     * @return int A template identifier.
     */
    public function begin_template($width = null, $height = null, $group_x_object = false)
    {
        if ($width === null) {
            $width = $this->w;
        }
        if ($height === null) {
            $height = $this->h;
        }
        $template_id = $this->get_next_template_id();
        // initiate buffer with current state of FPDF
        $buffer = "2 J\n" . \sprintf('%.2F w', $this->line_width * $this->k) . "\n";
        if ($this->font_family) {
            $buffer .= \sprintf("BT /F%d %.2F Tf ET\n", $this->current_font['i'], $this->font_size_pt);
        }
        if ($this->draw_color !== '0 G') {
            $buffer .= $this->draw_color . "\n";
        }
        if ($this->fill_color !== '0 g') {
            $buffer .= $this->fill_color . "\n";
        }
        if ($group_x_object && \version_compare('1.4', $this->pdf_version, '>')) {
            $this->pdf_version = '1.4';
        }
        $this->templates[$template_id] = ['objectNumber' => null, 'id' => 'TPL' . $template_id, 'buffer' => $buffer, 'width' => $width, 'height' => $height, 'groupXObject' => $group_x_object, 'state' => ['x' => $this->x, 'y' => $this->y, 'AutoPageBreak' => $this->auto_page_break, 'bMargin' => $this->b_margin, 'tMargin' => $this->t_margin, 'lMargin' => $this->l_margin, 'rMargin' => $this->r_margin, 'h' => $this->h, 'hPt' => $this->h_pt, 'w' => $this->w, 'wPt' => $this->w_pt, 'FontFamily' => $this->font_family, 'FontStyle' => $this->font_style, 'FontSizePt' => $this->font_size_pt, 'FontSize' => $this->font_size, 'underline' => $this->underline, 'TextColor' => $this->text_color, 'DrawColor' => $this->draw_color, 'FillColor' => $this->fill_color, 'ColorFlag' => $this->color_flag]];
        $this->set_auto_page_break(false);
        $this->current_template_id = $template_id;
        $this->h = $height;
        $this->h_pt = $height * $this->k;
        $this->w = $width;
        $this->w_pt = $width * $this->k;
        $this->set_xy($this->l_margin, $this->t_margin);
        $this->set_right_margin($this->w - $width + $this->r_margin);
        return $template_id;
    }
    /**
     * Ends a template.
     *
     * @return bool|int|null A template identifier.
     */
    public function end_template()
    {
        if ($this->current_template_id === null) {
            return false;
        }
        $template_id = $this->current_template_id;
        $template = $this->templates[$template_id];
        $state = $template['state'];
        $this->set_xy($state['x'], $state['y']);
        $this->t_margin = $state['tMargin'];
        $this->l_margin = $state['lMargin'];
        $this->r_margin = $state['rMargin'];
        $this->h = $state['h'];
        $this->h_pt = $state['hPt'];
        $this->w = $state['w'];
        $this->w_pt = $state['wPt'];
        $this->set_auto_page_break($state['AutoPageBreak'], $state['bMargin']);
        $this->font_family = $state['FontFamily'];
        $this->font_style = $state['FontStyle'];
        $this->font_size_pt = $state['FontSizePt'];
        $this->font_size = $state['FontSize'];
        $this->text_color = $state['TextColor'];
        $this->draw_color = $state['DrawColor'];
        $this->fill_color = $state['FillColor'];
        $this->color_flag = $state['ColorFlag'];
        $this->underline = $state['underline'];
        $font_key = $this->font_family . $this->font_style;
        if ($font_key) {
            $this->current_font = $this->fonts[$font_key];
        } else {
            unset($this->current_font);
        }
        $this->current_template_id = null;
        return $template_id;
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
    /* overwritten FPDF methods: */
    /**
     * @inheritdoc
     */
    public function add_page($orientation = '', $size = '', $rotation = 0): void
    {
        if ($this->current_template_id !== null) {
            throw new \BadMethodCallException('Pages cannot be added when writing to a template.');
        }
        parent::add_page($orientation, $size, $rotation);
    }
    /**
     * @inheritdoc
     */
    public function Link($x, $y, $w, $h, $link): void
    {
        if ($this->current_template_id !== null) {
            throw new \BadMethodCallException('Links cannot be set when writing to a template.');
        }
        parent::Link($x, $y, $w, $h, $link);
    }
    /**
     * @inheritdoc
     */
    public function set_link($link, $y = 0, $page = -1)
    {
        if ($this->current_template_id !== null) {
            throw new \BadMethodCallException('Links cannot be set when writing to a template.');
        }
        return parent::set_link($link, $y, $page);
    }
    /**
     * @inheritdoc
     */
    public function set_draw_color($r, $g = null, $b = null): void
    {
        parent::set_draw_color($r, $g, $b);
        if ($this->page === 0 && $this->current_template_id !== null) {
            $this->_out($this->draw_color);
        }
    }
    /**
     * @inheritdoc
     */
    public function set_fill_color($r, $g = null, $b = null): void
    {
        parent::set_fill_color($r, $g, $b);
        if ($this->page === 0 && $this->current_template_id !== null) {
            $this->_out($this->fill_color);
        }
    }
    /**
     * @inheritdoc
     */
    public function set_line_width($width): void
    {
        parent::set_line_width($width);
        if ($this->page === 0 && $this->current_template_id !== null) {
            $this->_out(\sprintf('%.2F w', $width * $this->k));
        }
    }
    /**
     * @inheritdoc
     */
    public function set_font($family, $style = '', $size = 0): void
    {
        parent::set_font($family, $style, $size);
        if ($this->page === 0 && $this->current_template_id !== null) {
            $this->_out(\sprintf('BT /F%d %.2F Tf ET', $this->current_font['i'], $this->font_size_pt));
        }
    }
    /**
     * @inheritdoc
     */
    public function set_font_size($size): void
    {
        parent::set_font_size($size);
        if ($this->page === 0 && $this->current_template_id !== null) {
            $this->_out(sprintf('BT /F%d %.2F Tf ET', $this->current_font['i'], $this->font_size_pt));
        }
    }
    protected function _putimages()
    {
        parent::_putimages();
        foreach ($this->templates as $key => $template) {
            $this->_newobj();
            $this->templates[$key]['objectNumber'] = $this->n;
            $this->_put('<</Type /XObject /Subtype /Form /FormType 1');
            $this->_put(\sprintf('/BBox[0 0 %.2F %.2F]', $template['width'] * $this->k, $template['height'] * $this->k));
            $this->_put('/Resources 2 0 R');
            // default resources dictionary of FPDF
            if ($this->compress) {
                $buffer = \gzcompress($template['buffer']);
                $this->_put('/Filter/FlateDecode');
            } else {
                $buffer = $template['buffer'];
            }
            $this->_put('/Length ' . \strlen($buffer));
            if ($template['groupXObject']) {
                $this->_put('/Group <</Type/Group/S/Transparency>>');
            }
            $this->_put('>>');
            $this->_putstream($buffer);
            $this->_put('endobj');
        }
    }
    /**
     * @inheritdoc
     */
    protected function _putxobjectdict()
    {
        foreach ($this->templates as $template) {
            $this->_put('/' . $template['id'] . ' ' . $template['objectNumber'] . ' 0 R');
        }
        parent::_putxobjectdict();
    }
    /**
     * @inheritdoc
     */
    public function _out(string $s): void
    {
        if ($this->current_template_id !== null) {
            $this->templates[$this->current_template_id]['buffer'] .= $s . "\n";
        } else {
            parent::_out($s);
        }
    }
}