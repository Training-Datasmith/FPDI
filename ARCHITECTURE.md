# FPDI Architecture

## Purpose

A PHP library that imports pages from existing PDF documents and uses them as
templates in newly generated PDFs (via FPDF, TCPDF, or tFPDF).

## Directory Structure

```
src/
  Fpdi.php                    — main class; extends FPDF/TCPDF/tFPDF via the trait
  Fpdi_Trait.php              — core FPDI behaviour as a trait (framework-agnostic)
  Fpdi_Exception.php          — base exception for FPDI errors
  Fpdf_Tpl.php / Fpdf_Tpl_Trait.php  — template buffering support
  Fpdf_Trait.php              — low-level FPDF method additions
  Graphics_State.php          — PDF graphics state (CTM, clipping) value object
  Math/
    Matrix.php                — 3×3 transformation matrix arithmetic
    Vector.php                — 2D / 3D vector arithmetic
  PdfParser/
    CrossReference/
      Abstract_Reader.php     — base for cross-reference readers
      Cross_Reference.php     — resolves PDF object references
      Cross_Reference_Exception.php
      Fixed_Reader.php        — reads fixed-format xref tables
      Line_Reader.php         — reads line-by-line xref streams
      Reader_Interface.php
    Filter/
      Ascii85.php / Ascii_Hex.php / Flate.php / Lzw.php
                              — PDF stream filter decoders
      Filter_Exception.php / Filter_Interface.php
    Type/                     — typed PDF object classes (Array, Dictionary, Stream, …)
    Pdf_Parser.php            — top-level PDF parser (locates xref, reads objects)
    Stream_Reader.php         — buffered binary stream reader
    Tokenizer.php             — PDF token lexer
  PdfReader/
    DataStructure/
      Rectangle.php           — PDF rectangle (media box, crop box, …)
    Page.php                  — represents a single page from a source PDF
    Page_Boundaries.php       — PDF page boundary types (MediaBox, CropBox, …)
    Pdf_Reader.php            — opens a PDF file and provides page access
```

## Key Design Decisions

- **Trait-based integration**: `Fpdi_Trait` contains the FPDI logic as a PHP
  trait so it can be composed into any FPDF-compatible class (`Fpdi extends Fpdf`,
  `Fpdi extends Tcpdf`, etc.) without inheritance conflicts.
- **Streaming parser**: `Stream_Reader` reads the PDF binary in a buffered,
  forward-only pass; combined with xref-directed seeks it avoids loading the
  entire PDF into memory.
- **Typed PDF object model**: each PDF data type (array, dictionary, stream,
  name, string, numeric, …) is a value class in `PdfParser\Type\`, making the
  object graph explicit and easy to traverse.
- **Pluggable filter decoders**: stream filters (`FlateDecode`, `ASCII85Decode`,
  etc.) are decoupled classes implementing `Filter_Interface`.

## Extension Points

- Extend `Fpdi` (or compose `Fpdi_Trait`) to use a different FPDF-compatible
  base library.
- Register additional stream filter decoders by extending the filter factory.
- Use `Page_Boundaries` constants to choose which page box to import
  (MediaBox, CropBox, TrimBox, etc.).

## Dependency Flow

```
Consumer
  └── Fpdi (extends FPDF/TCPDF)
        ├── Fpdi_Trait
        │     └── PdfReader\Pdf_Reader  → PdfParser\Pdf_Parser
        │           ├── CrossReference\Cross_Reference
        │           ├── Tokenizer
        │           └── PdfParser\Type\*
        └── FPDF / TCPDF / tFPDF  (output generation)
```
