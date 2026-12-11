<?php

namespace App\Console\Commands;

use App\Domain\Extraction\ContractExtractor;
use App\Domain\Extraction\Data\ExtractedValue;
use App\Domain\Extraction\Data\ExtractionRequest;
use App\Domain\Extraction\Data\ExtractionResult;
use App\Domain\Extraction\Exceptions\ExtractionFailed;
use App\Domain\Extraction\FieldCatalog;
use App\Domain\Extraction\FieldConsolidator;
use App\Enums\DocumentType;
use App\Models\Contract;
use App\Models\ContractDocument;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Contracts\ContractEnricher;
use App\Services\Contracts\DocumentIntake;
use App\Services\Contracts\ExtractionRecorder;
use App\Support\Cnpj;
use App\Support\ExtractionCost;
use App\Tenancy\TenantContext;
use Illuminate\Console\Command;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/**
 * Sends one or more local PDFs (or every PDF of a folder) to the real
 * extractor (Claude API) and consolidates them into one draft: each field
 * shows the document, page and excerpt that support it.
 *
 * Without --salvar nothing is written. With --salvar --tenant=…, the files
 * become documents of one contract draft in that tenant (same rules as the
 * API: consolidation, Receita and IBGE enrichment), reusing the extraction
 * already paid for.
 */
class ExtractContract extends Command
{
    protected $signature = 'equilibra:extrair
        {arquivos* : PDFs (texto ou digitalizados) e/ou pastas com PDFs}
        {--tipo= : Tipo de todos os arquivos (contrato, aditivo, planilha_custos, bdi, proposta, edital, extrato); sem ele, a IA identifica}
        {--json : Imprime o resultado consolidado em JSON}
        {--salvar : Grava os documentos num rascunho de contrato (exige --tenant)}
        {--tenant= : Id ou CNPJ do órgão (tenant) onde salvar}
        {--usuario= : E-mail do usuário que envia (padrão: o primeiro usuário do tenant)}';

    protected $description = 'Extrai os dados de um ou mais PDFs com a API do Claude e consolida num único rascunho (consome tokens)';

    public function handle(ContractExtractor $extractor): int
    {
        $files = $this->files();

        if ($files === null) {
            return self::FAILURE;
        }

        $type = null;

        if ($this->option('tipo') !== null) {
            $type = DocumentType::tryFrom((string) $this->option('tipo'));

            if ($type === null) {
                $this->error('Tipo inválido em --tipo: use '.implode(', ', array_map(fn ($t) => $t->value, DocumentType::cases())).'.');

                return self::FAILURE;
            }
        }

        $target = null;

        if ($this->option('salvar')) {
            $target = $this->target($files);

            if ($target === null) {
                return self::FAILURE;
            }
        }

        $documents = [];

        foreach ($files as $i => $path) {
            $this->line(sprintf('[%d/%d] %s (%s KB)…', $i + 1, count($files), basename($path), number_format(filesize($path) / 1024, 0, ',', '.')));

            try {
                $result = $extractor->extract(new ExtractionRequest((string) file_get_contents($path), $type));
            } catch (ExtractionFailed $e) {
                $this->error('      '.$e->getMessage());

                continue;
            }

            $effective = $type ?? $result->detectedType;
            $documents[] = ['path' => $path, 'type' => $effective, 'result' => $result];
            $found = count(array_filter($result->values, fn ($v) => $v->found()));

            $this->line(sprintf(
                '      %s · %d de %d campos · US$ %s',
                $this->typeLine($type, $result),
                $found,
                count($result->values),
                $this->cost($result),
            ));
        }

        if ($documents === []) {
            $this->error('Nenhum documento pôde ser extraído.');

            return self::FAILURE;
        }

        $consolidated = FieldConsolidator::consolidate(array_map(fn ($d) => ['type' => $d['type'], 'result' => $d['result']], $documents));

        $this->option('json') ? $this->printJson($documents, $consolidated) : $this->printTable($documents, $consolidated);

        if ($target !== null) {
            $this->save($target, $documents);
        }

        return self::SUCCESS;
    }

    /** @return list<string>|null */
    private function files(): ?array
    {
        $files = [];

        foreach ((array) $this->argument('arquivos') as $argument) {
            if (is_dir($argument)) {
                $found = array_filter(scandir($argument) ?: [], fn ($name) => strtolower(pathinfo($name, PATHINFO_EXTENSION)) === 'pdf');
                sort($found, SORT_NATURAL | SORT_FLAG_CASE);

                if ($found === []) {
                    $this->warn("Nenhum PDF em {$argument}.");
                }

                foreach ($found as $name) {
                    $files[] = rtrim($argument, '/\\').DIRECTORY_SEPARATOR.$name;
                }
            } elseif (is_file($argument) && is_readable($argument)) {
                $files[] = $argument;
            } else {
                $this->error("Arquivo ou pasta não encontrado: {$argument}");

                return null;
            }
        }

        $unique = [];

        foreach ($files as $file) {
            $unique[realpath($file) ?: $file] ??= $file;
        }

        if ($unique === []) {
            $this->error('Nenhum PDF para extrair.');

            return null;
        }

        return array_values($unique);
    }

    /**
     * Tenant and user for --salvar, checked before spending tokens.
     *
     * @param  list<string>  $files
     * @return array{tenant: Tenant, user: User}|null
     */
    private function target(array $files): ?array
    {
        $key = (string) $this->option('tenant');

        if ($key === '') {
            $this->error('--salvar exige --tenant (id ou CNPJ do órgão).');

            return null;
        }

        $tenant = ctype_digit($key) && strlen($key) < 14 ? Tenant::find((int) $key) : Tenant::where('cnpj', Cnpj::normalize($key))->first();

        if ($tenant === null) {
            $this->error("Tenant não encontrado: {$key}");

            return null;
        }

        $email = $this->option('usuario');
        $user = $email ? $tenant->users()->where('email', $email)->first() : $tenant->users()->orderBy('id')->first();

        if ($user === null) {
            $this->error($email ? "Usuário {$email} não encontrado no tenant." : 'O tenant não tem usuários.');

            return null;
        }

        $duplicates = app(TenantContext::class)->runAs($tenant, fn () => ContractDocument::query()
            ->whereIn('sha256', array_map(fn ($f) => hash_file('sha256', $f), $files))
            ->get(['id', 'original_name', 'contract_id']));

        if ($duplicates->isNotEmpty()) {
            $this->error('Arquivos já enviados a este tenant (mesmo SHA-256): '.$duplicates
                ->map(fn ($d) => "{$d->original_name} (documento {$d->id}, contrato {$d->contract_id})")->implode('; '));

            return null;
        }

        return ['tenant' => $tenant, 'user' => $user];
    }

    /**
     * @param  array{tenant: Tenant, user: User}  $target
     * @param  list<array{path: string, type: ?DocumentType, result: ExtractionResult}>  $documents
     */
    private function save(array $target, array $documents): void
    {
        $contract = app(TenantContext::class)->runAs($target['tenant'], function () use ($target, $documents) {
            $intake = app(DocumentIntake::class);
            $recorder = app(ExtractionRecorder::class);
            $contract = null;

            foreach ($documents as $document) {
                $upload = new UploadedFile($document['path'], basename($document['path']), 'application/pdf', null, true);
                $stored = $intake->receive($upload, $this->option('tipo') ? $document['type'] : null, $target['user'], $contract, queue: false);
                $contract = $recorder->record($stored, $document['result']);
            }

            app(ContractEnricher::class)->enrich($contract);

            return $contract->refresh();
        });

        /** @var Contract $contract */
        $this->newLine();
        $this->info("Rascunho gravado: contrato {$contract->id} no tenant {$target['tenant']->id}, com ".count($documents).' documento(s).');

        foreach (ContractEnricher::alerts($contract->enrichment) as $alert) {
            $this->line("[{$alert['level_label']}] {$alert['message']}");
        }

        $this->line("Confira os campos em GET /api/contracts/{$contract->id}/fields.");
    }

    private function typeLine(?DocumentType $informed, ExtractionResult $result): string
    {
        $detected = $result->detectedType;

        if ($informed === null) {
            return 'tipo identificado: '.($detected?->label() ?? 'não identificado');
        }

        if ($detected !== null && $detected !== $informed) {
            return "tipo informado: {$informed->label()} (a IA identificou {$detected->label()}: {$result->detectedTypeReason})";
        }

        return "tipo informado: {$informed->label()}";
    }

    private function cost(ExtractionResult $result): string
    {
        return ExtractionCost::estimate($result->inputTokens, $result->outputTokens, $result->cacheReadTokens, $result->cacheCreationTokens);
    }

    /**
     * @param  list<array{path: string, type: ?DocumentType, result: ExtractionResult}>  $documents
     * @param  array<string, array{value: ExtractedValue, document: ?int}>  $consolidated
     */
    private function printTable(array $documents, array $consolidated): void
    {
        $rows = [];

        foreach ($consolidated as $key => ['value' => $value, 'document' => $index]) {
            $rows[] = [
                FieldCatalog::get($key)->label,
                $value->value ?? '—',
                $value->confidence?->label() ?? '—',
                $index === null ? '—' : Str::limit(basename($documents[$index]['path']), 28),
                $value->page ?? '—',
                $value->excerpt === null ? '—' : Str::limit((string) preg_replace('/\s+/', ' ', $value->excerpt), 60),
                $value->reason === null ? '' : Str::limit($value->reason, 60),
            ];
        }

        $this->newLine();
        $this->table(['Campo', 'Valor', 'Confiança', 'Documento', 'Pág.', 'Trecho', 'Motivo / observação'], $rows);

        $found = count(array_filter($consolidated, fn ($c) => $c['value']->found()));
        $tokens = fn (string $p) => array_sum(array_map(fn ($d) => $d['result']->{$p}, $documents));
        $total = array_reduce($documents, fn ($sum, $d) => bcadd($sum, $this->cost($d['result']), 4), '0');

        $this->line(sprintf('%d de %d campos encontrados em %d documento(s). Modelo: %s.', $found, count($consolidated), count($documents), $documents[0]['result']->model));
        $this->line(sprintf(
            'Tokens: entrada %s, saída %s (inclui raciocínio), cache lido %s, cache gravado %s. Custo estimado: US$ %s.',
            number_format($tokens('inputTokens'), 0, ',', '.'),
            number_format($tokens('outputTokens'), 0, ',', '.'),
            number_format($tokens('cacheReadTokens'), 0, ',', '.'),
            number_format($tokens('cacheCreationTokens'), 0, ',', '.'),
            $total,
        ));
    }

    /**
     * @param  list<array{path: string, type: ?DocumentType, result: ExtractionResult}>  $documents
     * @param  array<string, array{value: ExtractedValue, document: ?int}>  $consolidated
     */
    private function printJson(array $documents, array $consolidated): void
    {
        $this->line((string) json_encode([
            'documents' => array_map(fn ($d) => [
                'file' => basename($d['path']),
                'type' => $d['type']?->value,
                'detected_type' => $d['result']->detectedType?->value,
                'detected_type_reason' => $d['result']->detectedTypeReason,
                'model' => $d['result']->model,
                'usage' => [
                    'input_tokens' => $d['result']->inputTokens,
                    'output_tokens' => $d['result']->outputTokens,
                    'cache_read_tokens' => $d['result']->cacheReadTokens,
                    'cache_creation_tokens' => $d['result']->cacheCreationTokens,
                    'estimated_cost_usd' => $this->cost($d['result']),
                ],
            ], $documents),
            'fields' => array_map(fn ($c) => [
                'value' => $c['value']->value,
                'confidence' => $c['value']->confidence?->value,
                'document' => $c['document'] === null ? null : basename($documents[$c['document']]['path']),
                'page' => $c['value']->page,
                'excerpt' => $c['value']->excerpt,
                'reason' => $c['value']->reason,
                'raw_value' => $c['value']->rawValue,
            ], $consolidated),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}
