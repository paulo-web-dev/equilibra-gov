<?php

namespace Tests\Support;

/**
 * Minimal valid PDFs (one page) for tests that parse the file: with a text
 * layer, or without one (like a scanned page).
 */
final class PdfFactory
{
    /** @param list<string> $lines ASCII text lines of the first page */
    public static function withText(array $lines, int $pages = 1): string
    {
        $content = "BT /F1 11 Tf 14 TL 50 800 Td\n";

        foreach ($lines as $line) {
            $content .= '('.str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $line).") Tj T*\n";
        }

        return self::build($content.'ET', $pages);
    }

    public static function withoutText(): string
    {
        return self::build('', 1);
    }

    private static function build(string $content, int $pages): string
    {
        $kids = implode(' ', array_map(fn ($i) => (3 + $i * 2).' 0 R', range(0, $pages - 1)));
        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => "<< /Type /Pages /Kids [{$kids}] /Count {$pages} >>",
        ];

        for ($i = 0; $i < $pages; $i++) {
            $page = 3 + $i * 2;
            $stream = $i === 0 ? $content : '';
            $objects[$page] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents '.($page + 1).' 0 R /Resources << /Font << /F1 '.(3 + $pages * 2).' 0 R >> >> >>';
            $objects[$page + 1] = '<< /Length '.strlen($stream)." >>\nstream\n{$stream}\nendstream";
        }

        $objects[3 + $pages * 2] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>';

        $pdf = "%PDF-1.4\n";
        $offsets = [];

        foreach ($objects as $number => $body) {
            $offsets[$number] = strlen($pdf);
            $pdf .= "{$number} 0 obj\n{$body}\nendobj\n";
        }

        $xref = strlen($pdf);
        $pdf .= 'xref'."\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";

        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        return $pdf.'trailer << /Size '.(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";
    }
}
