<?php

namespace App\Support;

use Dompdf\Dompdf;
use Dompdf\Options;

/**
 * HTML → PDF with dompdf (pure PHP: no Node, Chrome or Puppeteer on the
 * server). Remote resources are off: the HTML must be self-contained. Font
 * metrics are cached under storage/framework/dompdf (vendor stays read-only).
 */
final class PdfRenderer
{
    /** PDF Creator: lets the triage recognize (and skip) a report sent back as a document. */
    public const CREATOR = 'Equilibra.gov';

    public function render(string $html, string $orientation = 'portrait'): string
    {
        $cache = storage_path('framework/dompdf');

        if (! is_dir($cache)) {
            mkdir($cache, 0775, true);
        }

        $options = new Options;
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setIsJavascriptEnabled(false);
        $options->setDefaultFont('DejaVu Sans');
        $options->setFontDir($cache);
        $options->setFontCache($cache);
        $options->setTempDir($cache);
        $options->setChroot([resource_path('views')]);
        $options->setDefaultPaperSize('a4');
        $options->setDefaultPaperOrientation($orientation);

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->addInfo('Creator', self::CREATOR);
        $dompdf->addInfo('Producer', self::CREATOR);
        $dompdf->render();

        $canvas = $dompdf->getCanvas();
        $canvas->page_text(
            $canvas->get_width() - 120, $canvas->get_height() - 28,
            'Página {PAGE_NUM} de {PAGE_COUNT}', $dompdf->getFontMetrics()->getFont('DejaVu Sans'), 7, [0.4, 0.4, 0.4],
        );

        return (string) $dompdf->output();
    }
}
