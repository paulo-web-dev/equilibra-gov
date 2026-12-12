<?php

namespace App\Support;

use RuntimeException;
use ZipArchive;

/**
 * Minimal Word (.docx, Office Open XML) writer for the documents generated
 * from deterministic templates (the company's request and reply). Same block
 * model as the HTML/PDF view (resources/views/claims/document.blade.php):
 *
 * - ['type' => 'title', 'text' => …]
 * - ['type' => 'heading', 'text' => …]
 * - ['type' => 'paragraph', 'text' => …, 'bold' => bool, 'align' => 'justify'|'left'|'right'|'center']
 * - ['type' => 'list', 'items' => [...]]
 * - ['type' => 'table', 'header' => [...], 'rows' => [[...]], 'align' => ['left', 'right', …], 'bold_last' => bool]
 * - ['type' => 'signature', 'lines' => [...]]
 *
 * PHP's zip extension only: no extra dependency. A4, 2,5 cm margins, Arial 11.
 */
final class DocxWriter
{
    public const CREATOR = 'Equilibra.gov';

    /** @param list<array<string, mixed>> $blocks */
    public function render(string $title, array $blocks): string
    {
        $path = tempnam(sys_get_temp_dir(), 'docx');
        $zip = new ZipArchive;

        if ($path === false || $zip->open($path, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Não foi possível gerar o arquivo .docx.');
        }

        $zip->addFromString('[Content_Types].xml', self::contentTypes());
        $zip->addFromString('_rels/.rels', self::rootRels());
        $zip->addFromString('docProps/core.xml', self::core($title));
        $zip->addFromString('word/_rels/document.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
        $zip->addFromString('word/styles.xml', self::styles());
        $zip->addFromString('word/document.xml', $this->document($blocks));
        $zip->close();

        $bytes = (string) file_get_contents($path);
        @unlink($path);

        return $bytes;
    }

    /** @param list<array<string, mixed>> $blocks */
    private function document(array $blocks): string
    {
        $body = '';

        foreach ($blocks as $block) {
            $body .= match ($block['type']) {
                'title' => self::paragraph((string) $block['text'], ['style' => 'Title', 'align' => 'center']),
                'heading' => self::paragraph((string) $block['text'], ['style' => 'Heading1']),
                'paragraph' => self::paragraph((string) $block['text'], ['bold' => $block['bold'] ?? false, 'align' => $block['align'] ?? 'justify']),
                'list' => implode('', array_map(fn ($item) => self::paragraph('•  '.$item, ['indent' => true, 'align' => 'left']), $block['items'])),
                'table' => self::table($block),
                'signature' => self::paragraph('', []).implode('', array_map(fn ($line, $i) => self::paragraph((string) $line, ['align' => 'center', 'bold' => $i === 0]), $block['lines'], array_keys($block['lines']))),
                default => '',
            };
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'
            .$body
            .'<w:sectPr><w:pgSz w:w="11906" w:h="16838"/><w:pgMar w:top="1418" w:right="1418" w:bottom="1418" w:left="1418" w:header="709" w:footer="709" w:gutter="0"/></w:sectPr>'
            .'</w:body></w:document>';
    }

    /** @param array{style?: string, bold?: bool, align?: string, indent?: bool, size?: int} $options */
    private static function paragraph(string $text, array $options): string
    {
        $pPr = '';
        $pPr .= isset($options['style']) ? '<w:pStyle w:val="'.$options['style'].'"/>' : '';
        $pPr .= ! empty($options['indent']) ? '<w:ind w:left="567" w:hanging="284"/>' : '';
        $align = ['justify' => 'both', 'left' => 'left', 'right' => 'right', 'center' => 'center'][$options['align'] ?? 'left'] ?? 'left';
        $pPr .= '<w:jc w:val="'.$align.'"/>';

        $runs = '';

        foreach (explode("\n", $text) as $i => $line) {
            $rPr = ! empty($options['bold']) ? '<w:rPr><w:b/></w:rPr>' : '';
            $runs .= ($i > 0 ? '<w:r><w:br/></w:r>' : '').'<w:r>'.$rPr.'<w:t xml:space="preserve">'.self::escape($line).'</w:t></w:r>';
        }

        return '<w:p><w:pPr>'.$pPr.'</w:pPr>'.$runs.'</w:p>';
    }

    /** @param array<string, mixed> $block */
    private static function table(array $block): string
    {
        $align = $block['align'] ?? [];
        $border = '<w:tblBorders>'.implode('', array_map(fn ($side) => '<w:'.$side.' w:val="single" w:sz="4" w:space="0" w:color="999999"/>', ['top', 'left', 'bottom', 'right', 'insideH', 'insideV'])).'</w:tblBorders>';
        $xml = '<w:tbl><w:tblPr><w:tblW w:w="5000" w:type="pct"/>'.$border.'<w:tblCellMar><w:left w:w="80" w:type="dxa"/><w:right w:w="80" w:type="dxa"/></w:tblCellMar></w:tblPr>';
        $rows = $block['rows'];
        $last = count($rows) - 1;

        $cell = function (string $text, int $column, bool $bold, bool $shade) use ($align): string {
            $shading = $shade ? '<w:shd w:val="clear" w:color="auto" w:fill="EEF2F6"/>' : '';

            return '<w:tc><w:tcPr>'.$shading.'</w:tcPr>'.self::paragraph($text, ['bold' => $bold, 'align' => $align[$column] ?? 'left']).'</w:tc>';
        };

        if (! empty($block['header'])) {
            $xml .= '<w:tr><w:trPr><w:tblHeader/></w:trPr>'.implode('', array_map(fn ($text, $i) => $cell((string) $text, $i, true, true), $block['header'], array_keys($block['header']))).'</w:tr>';
        }

        foreach ($rows as $r => $row) {
            $bold = ! empty($block['bold_last']) && $r === $last;
            $xml .= '<w:tr>'.implode('', array_map(fn ($text, $i) => $cell((string) $text, $i, $bold, false), $row, array_keys($row))).'</w:tr>';
        }

        return $xml.'</w:tbl>'.self::paragraph('', []);
    }

    private static function escape(string $text): string
    {
        // XML 1.0 forbids most control characters.
        $text = (string) preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}]/u', '', $text);

        return htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private static function contentTypes(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>'
            .'<Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/>'
            .'<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'
            .'</Types>';
    }

    private static function rootRels(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>'
            .'</Relationships>';
    }

    private static function core(string $title): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
            .'<dc:title>'.self::escape($title).'</dc:title><dc:creator>'.self::CREATOR.'</dc:creator>'
            .'<dcterms:created xsi:type="dcterms:W3CDTF">'.gmdate('Y-m-d\TH:i:s\Z').'</dcterms:created>'
            .'</cp:coreProperties>';
    }

    private static function styles(): string
    {
        $font = '<w:rFonts w:ascii="Arial" w:hAnsi="Arial" w:cs="Arial"/>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<w:styles xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
            .'<w:docDefaults><w:rPrDefault><w:rPr>'.$font.'<w:sz w:val="22"/><w:lang w:val="pt-BR"/></w:rPr></w:rPrDefault>'
            .'<w:pPrDefault><w:pPr><w:spacing w:after="120" w:line="276" w:lineRule="auto"/></w:pPr></w:pPrDefault></w:docDefaults>'
            .'<w:style w:type="paragraph" w:default="1" w:styleId="Normal"><w:name w:val="Normal"/></w:style>'
            .'<w:style w:type="paragraph" w:styleId="Title"><w:name w:val="Title"/><w:basedOn w:val="Normal"/><w:pPr><w:spacing w:before="120" w:after="240"/></w:pPr><w:rPr><w:b/><w:sz w:val="28"/></w:rPr></w:style>'
            .'<w:style w:type="paragraph" w:styleId="Heading1"><w:name w:val="heading 1"/><w:basedOn w:val="Normal"/><w:pPr><w:keepNext/><w:spacing w:before="240" w:after="120"/><w:outlineLvl w:val="0"/></w:pPr><w:rPr><w:b/><w:sz w:val="24"/></w:rPr></w:style>'
            .'</w:styles>';
    }
}
