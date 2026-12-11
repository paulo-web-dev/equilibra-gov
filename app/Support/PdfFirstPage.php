<?php

namespace App\Support;

use Smalot\PdfParser\Config;
use Smalot\PdfParser\Parser;
use Throwable;

/**
 * Text of the first page of a PDF (pure PHP, smalot/pdfparser), for the
 * triage. The parser decodes the whole file, so callers only use it below a
 * size limit (a 13 MB edital needs more than 1 GB). Null when the page has no
 * text layer (scanned) or the file cannot be parsed (encrypted, damaged).
 */
final class PdfFirstPage
{
    public static function text(string $pdf): ?string
    {
        try {
            $config = new Config;
            $config->setRetainImageContent(false);
            $config->setDecodeMemoryLimit(64 * 1024 * 1024);

            $pages = (new Parser([], $config))->parseContent($pdf)->getPages();
            $text = isset($pages[0]) ? trim($pages[0]->getText()) : '';
        } catch (Throwable) {
            return null;
        }

        return $text === '' ? null : $text;
    }
}
