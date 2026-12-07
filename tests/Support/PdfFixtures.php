<?php

namespace Tests\Support;

use Illuminate\Http\UploadedFile;

trait PdfFixtures
{
    private function pdf(string|array $text = 'CV'): UploadedFile
    {
        $pages = is_array($text) ? $text : [$text];
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
            "<< /Type /XObject /Subtype /Image /Width 1 /Height 1 /ColorSpace /DeviceGray /BitsPerComponent 8 /Length 1 >>\nstream\nX\nendstream",
        ];
        $kids = [];
        foreach ($pages as $pageText) {
            $pageId = count($objects) + 1;
            $contentsId = $pageId + 1;
            $kids[] = "$pageId 0 R";
            $stream = $pageText === null ? 'q 150 0 0 150 10 10 cm /Scan Do Q' : "BT /F1 12 Tf 10 50 Td ($pageText) Tj ET";
            $objects[] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 200 200] /Resources << /Font << /F1 3 0 R >> /XObject << /Scan 4 0 R >> >> /Contents $contentsId 0 R >>";
            $objects[] = '<< /Length '.strlen($stream).">>\nstream\n$stream\nendstream";
        }
        $objects[1] = '<< /Type /Pages /Kids ['.implode(' ', $kids).'] /Count '.count($pages).' >>';
        $size = count($objects) + 1;
        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $index => $object) {
            $offsets[] = strlen($pdf);
            $pdf .= ($index + 1)." 0 obj\n$object\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 $size\n0000000000 65535 f \n";
        foreach (array_slice($offsets, 1) as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }
        $pdf .= "trailer\n<< /Size $size /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n";

        return UploadedFile::fake()->createWithContent('cv.pdf', $pdf);
    }
}
