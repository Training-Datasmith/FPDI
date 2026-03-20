<?php

declare(strict_types=1);

/**
 * Example: Import the first page of an existing PDF as a background template,
 * then add new text on top of it and save the result.
 *
 * Requires the FPDF library (fpdf/fpdf) and a local PDF file to import.
 */

require_once __DIR__ . '/../vendor/autoload.php';

use setasign\Fpdi\Fpdi;

$pdf = new Fpdi();
$pdf->AddPage();

// Import the first page of the source PDF.
$sourcePdf = __DIR__ . '/../tests/_files/pdfs/tektown/Logo.pdf';
$pageCount = $pdf->setSourceFile($sourcePdf);
$templateId = $pdf->importPage(1);

// Place the imported page as a background (full A4 page: 210×297 mm).
$pdf->useTemplate($templateId, 0, 0, 210, 297);

// Add new content on top of the template.
$pdf->SetFont('Helvetica', 'B', 16);
$pdf->SetXY(20, 20);
$pdf->SetTextColor(200, 0, 0);
$pdf->Cell(0, 10, 'Watermark: CONFIDENTIAL');

// Output the result.
$pdf->Output('F', sys_get_temp_dir() . '/fpdi_output.pdf');
echo 'PDF written to: ' . sys_get_temp_dir() . '/fpdi_output.pdf' . PHP_EOL;
