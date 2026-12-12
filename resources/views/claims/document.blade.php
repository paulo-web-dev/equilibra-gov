<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<title>{{ $document['title'] }}</title>
<style>
    @page { margin: 2.2cm 2.2cm 2cm 2.2cm; }
    body { font-family: "DejaVu Sans", sans-serif; font-size: 10.5pt; color: #111; line-height: 1.45; }
    .doc-title { font-size: 13pt; text-align: center; margin: 0 0 18pt; }
    .doc-heading { font-size: 11pt; margin: 16pt 0 6pt; text-transform: uppercase; }
    .doc-p { margin: 0 0 7pt; }
    .doc-justify { text-align: justify; } .doc-left { text-align: left; } .doc-right { text-align: right; } .doc-center { text-align: center; }
    .doc-list { margin: 0 0 8pt; padding-left: 16pt; } .doc-list li { margin-bottom: 4pt; text-align: justify; }
    .doc-table { width: 100%; border-collapse: collapse; margin: 4pt 0 10pt; font-size: 9pt; }
    .doc-table th, .doc-table td { border: 0.6pt solid #999; padding: 3pt 5pt; vertical-align: top; }
    .doc-table th { background: #eef2f6; }
    .doc-signature { margin-top: 24pt; page-break-inside: avoid; }
</style>
</head>
<body>
@include('claims._blocks', ['blocks' => $document['blocks']])
</body>
</html>
