<?php

namespace App\Services\Extraction;

use App\Domain\Extraction\Data\TriageRequest;
use App\Domain\Extraction\Data\TriageResult;
use App\Domain\Extraction\DocumentTriage;
use App\Domain\Extraction\Exceptions\ExtractionFailed;
use App\Enums\TriageCategory;
use App\Support\PdfFirstPage;
use App\Support\PdfRenderer;

/**
 * Decides how to triage a file before the full extraction:
 *
 * - above the size limit (default 5 MB) the first page cannot be isolated
 *   cheaply: no triage, the file is extracted (big files are usually the
 *   edital or the contract);
 * - first page with text → only that text goes to the triage model;
 * - first page without text (scanned) → the PDF itself goes to the triage
 *   model (still a fraction of a cent with Haiku);
 * - a triage failure never blocks: the file is extracted without it;
 * - a report made by Equilibra.gov itself (PDF metadata or the heading of
 *   the first page) is recognized without the model and skipped, even when
 *   the triage is off: it is the result of an analysis, not a document of
 *   the contract.
 */
final class DocumentScreener
{
    public function __construct(
        private readonly DocumentTriage $triage,
        private readonly bool $enabled = true,
        private readonly int $maxTextBytes = 5 * 1024 * 1024,
        private readonly int $minTextChars = 200,
    ) {}

    public function screen(string $pdf, string $fileName): Screening
    {
        if (self::isEquilibraReport($pdf, $fileName)) {
            return new Screening(new TriageResult(
                category: TriageCategory::EquilibraReport,
                reason: "\"{$fileName}\": relatório gerado pelo próprio Equilibra.gov (resultado de uma análise, não documento do contrato)",
                method: TriageResult::METHOD_LOCAL,
                model: 'equilibra',
            ));
        }

        if (! $this->enabled) {
            return new Screening(null, 'triagem desativada');
        }

        if (strlen($pdf) > $this->maxTextBytes) {
            return new Screening(null, sprintf('sem triagem: arquivo de %s MB, acima do limite de %s MB para ler só a 1ª página; extraído direto',
                number_format(strlen($pdf) / 1048576, 1, ',', '.'), number_format($this->maxTextBytes / 1048576, 0, ',', '.')));
        }

        $text = PdfFirstPage::text($pdf);
        $usable = $text !== null && mb_strlen((string) preg_replace('/\s+/u', '', $text)) >= $this->minTextChars;

        try {
            return new Screening($this->triage->triage(new TriageRequest(
                fileName: $fileName,
                firstPageText: $usable ? $text : null,
                pdf: $usable ? null : $pdf,
            )));
        } catch (ExtractionFailed $e) {
            return new Screening(null, 'triagem indisponível ('.$e->getMessage().'); extraído direto');
        }
    }

    /**
     * PDFs from PdfRenderer carry "Equilibra.gov" as Creator; older ones are
     * recognized by the heading of the first page. Only the first page is read,
     * and only below the size limit.
     */
    public static function isEquilibraReport(string $pdf, string $fileName = ''): bool
    {
        // dompdf writes the Info strings in UTF-16BE with a byte order mark.
        $creator = PdfRenderer::CREATOR;

        if (str_contains($pdf, '/Creator ('.$creator.')') || str_contains($pdf, "/Creator (\xFE\xFF".mb_convert_encoding($creator, 'UTF-16BE', 'UTF-8').')')) {
            return true;
        }

        if (strlen($pdf) > 5 * 1024 * 1024) {
            return false;
        }

        $text = (string) PdfFirstPage::text($pdf);

        return preg_match('/equilibra\.gov\s*·\s*relat[óo]rio/iu', $text) === 1;
    }
}
