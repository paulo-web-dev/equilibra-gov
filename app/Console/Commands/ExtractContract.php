<?php

namespace App\Console\Commands;

use App\Domain\Extraction\ContractExtractor;
use App\Domain\Extraction\Data\ExtractionRequest;
use App\Domain\Extraction\Exceptions\ExtractionFailed;
use App\Domain\Extraction\FieldCatalog;
use App\Enums\DocumentType;
use App\Support\ExtractionCost;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Sends one local PDF to the real extractor (Claude API) and prints every
 * field with confidence, page and excerpt. Nothing is saved: it is a tool to
 * test the extraction on real contracts.
 */
class ExtractContract extends Command
{
    protected $signature = 'equilibra:extrair
        {arquivo : Caminho do PDF (texto ou digitalizado)}
        {--tipo=contrato : contrato, aditivo, planilha_custos, proposta, edital ou extrato}
        {--json : Imprime o resultado completo em JSON}';

    protected $description = 'Extrai os dados de um contrato em PDF com a API do Claude (não grava nada; consome tokens)';

    public function handle(ContractExtractor $extractor): int
    {
        $path = (string) $this->argument('arquivo');

        if (! is_file($path) || ! is_readable($path)) {
            $this->error("Arquivo não encontrado: {$path}");

            return self::FAILURE;
        }

        $type = DocumentType::tryFrom((string) $this->option('tipo'));

        if ($type === null) {
            $this->error('Tipo inválido em --tipo: use '.implode(', ', array_map(fn ($t) => $t->value, DocumentType::cases())).'.');

            return self::FAILURE;
        }

        $this->line(sprintf('Enviando %s (%s KB, %s) para %s…', basename($path), number_format(filesize($path) / 1024, 0, ',', '.'), $type->label(), config('equilibra.extraction.model')));

        $started = microtime(true);

        try {
            $result = $extractor->extract(new ExtractionRequest((string) file_get_contents($path), $type));
        } catch (ExtractionFailed $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $seconds = microtime(true) - $started;

        if ($this->option('json')) {
            $this->line((string) json_encode([
                'model' => $result->model,
                'usage' => [
                    'input_tokens' => $result->inputTokens,
                    'output_tokens' => $result->outputTokens,
                    'cache_read_tokens' => $result->cacheReadTokens,
                    'cache_creation_tokens' => $result->cacheCreationTokens,
                ],
                'fields' => array_map(fn ($v) => [
                    'value' => $v->value,
                    'confidence' => $v->confidence?->value,
                    'excerpt' => $v->excerpt,
                    'page' => $v->page,
                    'reason' => $v->reason,
                    'raw_value' => $v->rawValue,
                ], $result->values),
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

            return self::SUCCESS;
        }

        $rows = [];

        foreach ($result->values as $key => $value) {
            $rows[] = [
                FieldCatalog::get($key)->label,
                $value->value ?? '—',
                $value->confidence?->label() ?? '—',
                $value->page ?? '—',
                $value->excerpt === null ? '—' : Str::limit(preg_replace('/\s+/', ' ', $value->excerpt), 70),
                $value->reason === null ? '' : Str::limit($value->reason, 70),
            ];
        }

        $this->table(['Campo', 'Valor', 'Confiança', 'Pág.', 'Trecho', 'Motivo / observação'], $rows);

        $found = count(array_filter($result->values, fn ($v) => $v->found()));

        $this->line(sprintf('%d de %d campos encontrados em %.1f s. Modelo: %s.', $found, count($result->values), $seconds, $result->model));
        $this->line(sprintf(
            'Tokens: entrada %s, saída %s (inclui raciocínio), cache lido %s, cache gravado %s. Custo estimado: US$ %s.',
            number_format($result->inputTokens, 0, ',', '.'),
            number_format($result->outputTokens, 0, ',', '.'),
            number_format($result->cacheReadTokens, 0, ',', '.'),
            number_format($result->cacheCreationTokens, 0, ',', '.'),
            ExtractionCost::estimate($result->inputTokens, $result->outputTokens, $result->cacheReadTokens, $result->cacheCreationTokens),
        ));

        return self::SUCCESS;
    }
}
