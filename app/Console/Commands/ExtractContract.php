<?php

namespace App\Console\Commands;

use App\Domain\Enrichment\CompanyRegistry;
use App\Domain\Enrichment\Data\CompanyRegistration;
use App\Domain\Enrichment\DraftRegime;
use App\Domain\Extraction\ContractExtractor;
use App\Domain\Extraction\Data\ExtractedValue;
use App\Domain\Extraction\Data\ExtractionRequest;
use App\Domain\Extraction\Data\ExtractionResult;
use App\Domain\Extraction\DraftChecks;
use App\Domain\Extraction\Exceptions\ExtractionFailed;
use App\Domain\Extraction\ExtractionTokenCounter;
use App\Domain\Extraction\FieldCatalog;
use App\Domain\Extraction\FieldConsolidator;
use App\Domain\Rebalancing\Data\RebalancingAlert;
use App\Enums\DocumentType;
use App\Enums\ExtractionStatus;
use App\Enums\FieldSource;
use App\Models\Contract;
use App\Models\ContractDocument;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Contracts\ContractEnricher;
use App\Services\Contracts\DocumentIntake;
use App\Services\Contracts\ExtractionRecorder;
use App\Services\Extraction\DocumentScreener;
use App\Services\Extraction\Screening;
use App\Support\Cnpj;
use App\Support\ExtractionCost;
use App\Tenancy\TenantContext;
use Illuminate\Console\Command;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Throwable;

/**
 * Sends one or more local PDFs (or every PDF of a folder) to the real
 * extractor (Claude API) and consolidates them into one draft: each field
 * shows the document, page and excerpt that support it.
 *
 * Before the extraction, a triage with a small model reads only the first
 * page of each file and skips engineering projects, memorials, opinions and
 * session notices (--todos extracts them anyway). This command always calls
 * the API directly; the queue flow uses the Batch API.
 *
 * Without --salvar nothing is written. With --salvar --tenant=…, the files
 * become documents of one contract draft in that tenant (same rules as the
 * API), reusing the extraction already paid for. --estimar only triages and
 * counts tokens (free endpoint), printing the estimated cost.
 */
class ExtractContract extends Command
{
    protected $signature = 'equilibra:extrair
        {arquivos* : PDFs (texto ou digitalizados) e/ou pastas com PDFs}
        {--tipo= : Tipo de todos os arquivos (contrato, aditivo, planilha_custos, bdi, proposta, edital, extrato); sem ele, a triagem e a IA identificam}
        {--todos : Extrai também os arquivos que a triagem pularia (projetos, memoriais, pareceres, avisos de sessão)}
        {--estimar : Só faz a triagem e conta os tokens (sem extrair) e mostra o custo estimado}
        {--json : Imprime o resultado consolidado em JSON}
        {--salvar : Grava os documentos num rascunho de contrato (exige --tenant)}
        {--tenant= : Id ou CNPJ do órgão (tenant) onde salvar}
        {--usuario= : E-mail do usuário que envia (padrão: o primeiro usuário do tenant)}';

    protected $description = 'Extrai os dados de um ou mais PDFs com a API do Claude (triagem pela 1ª página antes) e consolida num único rascunho';

    public function handle(ContractExtractor $extractor, DocumentScreener $screener): int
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

        if ($this->option('estimar')) {
            return $this->estimate($files, $type, $screener);
        }

        $target = null;

        if ($this->option('salvar')) {
            $target = $this->target($files);

            if ($target === null) {
                return self::FAILURE;
            }
        }

        $documents = [];
        $skipped = [];

        foreach ($files as $i => $path) {
            $pdf = (string) file_get_contents($path);
            $this->line(sprintf('[%d/%d] %s (%s KB)', $i + 1, count($files), basename($path), number_format(strlen($pdf) / 1024, 0, ',', '.')));

            $screening = $type === null ? $screener->screen($pdf, basename($path)) : null;
            $this->line('      '.$this->screeningLine($screening, $type));

            if ($screening?->skip() && ! $this->option('todos')) {
                $skipped[] = ['path' => $path, 'screening' => $screening];

                continue;
            }

            $hint = $type ?? $screening?->result?->category->documentType();

            try {
                $result = $extractor->extract(new ExtractionRequest($pdf, $hint, $type === null && $hint !== null));
            } catch (ExtractionFailed $e) {
                $this->error('      '.$e->getMessage());

                continue;
            }

            $documents[] = ['path' => $path, 'type' => $type ?? $result->detectedType ?? $hint, 'result' => $result, 'screening' => $screening];
            $found = count(array_filter($result->values, fn ($v) => $v->found()));

            $this->line(sprintf(
                '      extraído · %s · %d de %d campos · US$ %s',
                $this->typeLine($type, $result),
                $found,
                count($result->values),
                $this->cost($result),
            ));
        }

        $this->printSkipped($skipped);

        if ($documents === []) {
            $this->error('Nenhum documento foi extraído.');

            return self::FAILURE;
        }

        $consolidated = FieldConsolidator::consolidate(array_map(
            fn ($d) => ['type' => $d['type'], 'result' => $d['result'], 'name' => basename($d['path'])],
            $documents,
        ));
        $origins = [];
        $alerts = $this->resolveRegime($consolidated, $origins);
        $alerts = [...$alerts, ...DraftChecks::alerts(
            array_map(fn ($c) => $c['value']->value, $consolidated),
            array_map(fn ($c) => $c['value']->reason ?? $c['value']->excerpt, $consolidated),
        )];

        $this->option('json')
            ? $this->printJson($documents, $skipped, $consolidated, $origins, $alerts)
            : $this->printTable($documents, $skipped, $consolidated, $origins, $alerts);

        if ($target !== null) {
            $this->save($target, $documents, $skipped);
        }

        return self::SUCCESS;
    }

    /**
     * The regime with the priority of the draft (Receita > BDI > ECF > IA):
     * replaces the AI answer in the consolidated fields.
     *
     * @param  array<string, array{value: ExtractedValue, document: ?int}>  $consolidated
     * @param  array<string, string>  $origins  field → origin label, for values that did not come from a document
     * @return list<RebalancingAlert>
     */
    private function resolveRegime(array &$consolidated, array &$origins): array
    {
        $values = array_map(fn ($c) => $c['value']->value, $consolidated);
        $read = $consolidated['contractor_tax_regime'];
        $company = $this->company($values['contractor_cnpj'] ?? null);

        [$chosen, $alerts] = DraftRegime::resolve($values, $read['value']->confidence, $read['value']->excerpt ?? 'Lido no documento', $company);

        if ($chosen !== null && $chosen->source !== FieldSource::Ai) {
            $consolidated['contractor_tax_regime'] = [
                'value' => new ExtractedValue('contractor_tax_regime', $chosen->regime->value, $chosen->confidence, null, null, $chosen->detail, $chosen->regime->value),
                'document' => null,
            ];
            $origins['contractor_tax_regime'] = $chosen->source->label();
        } elseif ($chosen === null && $read['value']->found()) {
            $consolidated['contractor_tax_regime'] = [
                'value' => ExtractedValue::missing('contractor_tax_regime', 'O valor lido pela IA foi descartado: a Receita informa que a contratada não é optante do Simples Nacional nem MEI.', $read['value']->value),
                'document' => null,
            ];
        }

        return $alerts;
    }

    /** Receita registry for the consolidated CNPJ (same cache as the API); null when unavailable. */
    private function company(?string $cnpj): ?CompanyRegistration
    {
        if ($cnpj === null) {
            return null;
        }

        try {
            return app(CompanyRegistry::class)->find($cnpj);
        } catch (Throwable $e) {
            $this->warn('Receita Federal (BrasilAPI) não consultada: '.$e->getMessage());

            return null;
        }
    }

    /**
     * --estimar: triage (small model, real call) and token counting (free), no extraction.
     *
     * @param  list<string>  $files
     */
    private function estimate(array $files, ?DocumentType $type, DocumentScreener $screener): int
    {
        $counter = app(ExtractionTokenCounter::class);
        $output = (int) config('equilibra.extraction.estimated_output_tokens');
        $rows = [];
        $all = ['tokens' => 0, 'direct' => '0', 'batch' => '0'];
        $kept = ['files' => 0, 'tokens' => 0, 'direct' => '0', 'batch' => '0'];
        $triageCost = '0';

        foreach ($files as $i => $path) {
            $pdf = (string) file_get_contents($path);
            $this->line(sprintf('[%d/%d] %s', $i + 1, count($files), basename($path)));
            $screening = $type === null ? $screener->screen($pdf, basename($path)) : null;
            $skip = $screening?->skip() && ! $this->option('todos');
            $this->line('      '.$this->screeningLine($screening, $type));

            if ($screening?->result !== null) {
                $triageCost = bcadd($triageCost, ExtractionCost::triage($screening->result->inputTokens, $screening->result->outputTokens), 6);
            }

            $hint = $type ?? $screening?->result?->category->documentType();

            try {
                $tokens = $counter->countInputTokens(new ExtractionRequest($pdf, $hint, $type === null && $hint !== null));
            } catch (ExtractionFailed $e) {
                $this->error('      '.$e->getMessage());

                continue;
            }

            $direct = ExtractionCost::estimate($tokens, $output);
            $batch = ExtractionCost::estimate($tokens, $output, batch: true);
            $all = ['tokens' => $all['tokens'] + $tokens, 'direct' => bcadd($all['direct'], $direct, 4), 'batch' => bcadd($all['batch'], $batch, 4)];

            if (! $skip) {
                $kept = ['files' => $kept['files'] + 1, 'tokens' => $kept['tokens'] + $tokens, 'direct' => bcadd($kept['direct'], $direct, 4), 'batch' => bcadd($kept['batch'], $batch, 4)];
            }

            $rows[] = [
                Str::limit(basename($path), 44),
                $screening?->result?->category->label() ?? ($type?->label() ?? '—'),
                $skip ? 'pular' : 'extrair',
                number_format($tokens, 0, ',', '.'),
                $direct,
                $batch,
            ];
        }

        $this->newLine();
        $this->table(['Arquivo', 'Triagem', 'Decisão', 'Tokens de entrada', 'US$ direto', 'US$ lote'], $rows);
        $this->line(sprintf('Saída estimada: %s tokens por documento (campos, trechos e raciocínio). Tokens de entrada contados pela API (contagem gratuita); o cache das instruções reduz um pouco o valor real.', number_format($output, 0, ',', '.')));
        $this->line(sprintf('Sem triagem: %d arquivos, %s tokens de entrada → US$ %s direto, US$ %s em lote.', count($rows), number_format($all['tokens'], 0, ',', '.'), $all['direct'], $all['batch']));
        $this->line(sprintf(
            'Com triagem: %d arquivos extraídos, %s tokens de entrada → US$ %s direto (comando), US$ %s em lote (fila); triagem: US$ %s.',
            $kept['files'], number_format($kept['tokens'], 0, ',', '.'), bcadd($kept['direct'], $triageCost, 4), bcadd($kept['batch'], $triageCost, 4), $triageCost,
        ));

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
     * @param  list<array{path: string, type: ?DocumentType, result: ExtractionResult, screening: ?Screening}>  $documents
     * @param  list<array{path: string, screening: Screening}>  $skipped
     */
    private function save(array $target, array $documents, array $skipped): void
    {
        $contract = app(TenantContext::class)->runAs($target['tenant'], function () use ($target, $documents, $skipped) {
            $intake = app(DocumentIntake::class);
            $recorder = app(ExtractionRecorder::class);
            $informed = $this->option('tipo') ? DocumentType::from((string) $this->option('tipo')) : null;
            $contract = null;

            foreach ($documents as $document) {
                $stored = $intake->receive($this->upload($document['path']), $informed, $target['user'], $contract, queue: false);
                $this->recordTriage($stored, $document['screening']);
                $contract = $recorder->record($stored, $document['result']);
            }

            foreach ($skipped as $file) { // kept with the draft, not extracted (API: POST /contract-documents/{id}/extract)
                $stored = $intake->receive($this->upload($file['path']), null, $target['user'], $contract, queue: false);
                $this->recordTriage($stored, $file['screening']);
                $stored->update(['extraction_status' => ExtractionStatus::SkippedByTriage]);
            }

            app(ContractEnricher::class)->enrich($contract);

            return $contract->refresh();
        });

        /** @var Contract $contract */
        $this->newLine();
        $this->info("Rascunho gravado: contrato {$contract->id} no tenant {$target['tenant']->id}, com ".count($documents).' documento(s) extraído(s)'
            .($skipped === [] ? '.' : ' e '.count($skipped).' pulado(s) na triagem.'));

        foreach (ContractEnricher::alerts($contract->enrichment) as $alert) {
            $this->line("[{$alert['level_label']}] {$alert['message']}");
        }

        $this->line("Confira os campos em GET /api/contracts/{$contract->id}/fields.");
    }

    private function upload(string $path): UploadedFile
    {
        return new UploadedFile($path, basename($path), 'application/pdf', null, true);
    }

    private function recordTriage(ContractDocument $document, ?Screening $screening): void
    {
        if ($screening === null) {
            return;
        }

        $triage = $screening->result;

        $document->fill([
            'triage_category' => $triage?->category,
            'triage_reason' => $triage?->reason ?? $screening->note,
            'triage_method' => $triage?->method,
            'triage_model' => $triage?->model,
            'triage_input_tokens' => $triage->inputTokens ?? 0,
            'triage_output_tokens' => $triage->outputTokens ?? 0,
        ]);

        if ($document->type === null && $triage?->category->documentType() !== null) {
            $document->fill(['type' => $triage->category->documentType(), 'type_source' => 'ia']);
        }

        $document->save();
    }

    private function screeningLine(?Screening $screening, ?DocumentType $informed): string
    {
        if ($screening === null) {
            return "tipo informado: {$informed?->label()} (sem triagem)";
        }

        if ($screening->result === null) {
            return ucfirst((string) $screening->note);
        }

        $triage = $screening->result;
        $how = $triage->method === 'texto_1a_pagina' ? 'texto da 1ª página' : 'PDF digitalizado';
        $decision = ! $triage->skip() ? 'extrair' : ($this->option('todos') ? 'extrair (--todos)' : 'pular');

        return sprintf('triagem: %s (%s, US$ %s) → %s · %s', $triage->category->label(), $how,
            ExtractionCost::triage($triage->inputTokens, $triage->outputTokens), $decision, Str::limit($triage->reason, 90));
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

    /** @param list<array{path: string, screening: Screening}> $skipped */
    private function printSkipped(array $skipped): void
    {
        if ($skipped === []) {
            return;
        }

        $this->newLine();
        $this->line('<comment>Pulados na triagem</comment> (sem dados do contrato; use --todos para extrair também):');
        $this->table(['Arquivo', 'Categoria', 'Motivo'], array_map(fn ($s) => [
            Str::limit(basename($s['path']), 50),
            $s['screening']->result->category->label(),
            Str::limit($s['screening']->result->reason, 80),
        ], $skipped));
    }

    /**
     * @param  list<array{path: string, type: ?DocumentType, result: ExtractionResult, screening: ?Screening}>  $documents
     * @param  list<array{path: string, screening: Screening}>  $skipped
     * @param  array<string, array{value: ExtractedValue, document: ?int}>  $consolidated
     * @param  array<string, string>  $origins
     * @param  list<RebalancingAlert>  $alerts
     */
    private function printTable(array $documents, array $skipped, array $consolidated, array $origins, array $alerts): void
    {
        $rows = [];

        foreach ($consolidated as $key => ['value' => $value, 'document' => $index]) {
            $rows[] = [
                FieldCatalog::get($key)->label,
                $value->value ?? '—',
                $value->confidence?->label() ?? '—',
                $origins[$key] ?? ($index === null ? '—' : Str::limit(basename($documents[$index]['path']), 28)),
                $value->page ?? '—',
                $value->excerpt === null ? '—' : Str::limit((string) preg_replace('/\s+/', ' ', $value->excerpt), 60),
                $value->reason === null ? '' : Str::limit($value->reason, 70),
            ];
        }

        $this->newLine();
        $this->table(['Campo', 'Valor', 'Confiança', 'Origem', 'Pág.', 'Trecho', 'Motivo / observação'], $rows);

        foreach ($alerts as $alert) {
            $this->line("[{$alert->level->label()}] {$alert->message}");
        }

        $found = count(array_filter($consolidated, fn ($c) => $c['value']->found()));
        $tokens = fn (string $p) => array_sum(array_map(fn ($d) => $d['result']->{$p}, $documents));
        $extraction = array_reduce($documents, fn ($sum, $d) => bcadd($sum, $this->cost($d['result']), 4), '0');
        $triage = array_reduce(
            [...array_column($documents, 'screening'), ...array_column($skipped, 'screening')],
            fn ($sum, $s) => $s?->result === null ? $sum : bcadd($sum, ExtractionCost::triage($s->result->inputTokens, $s->result->outputTokens), 4),
            '0',
        );

        $this->line(sprintf('%d de %d campos encontrados em %d documento(s) extraído(s)%s. Modelo: %s.', $found, count($consolidated), count($documents),
            $skipped === [] ? '' : ' ('.count($skipped).' pulado(s) na triagem)', $documents[0]['result']->model));
        $this->line(sprintf(
            'Tokens da extração: entrada %s, saída %s (inclui raciocínio), cache lido %s, cache gravado %s. Custo estimado: US$ %s (extração) + US$ %s (triagem) = US$ %s.',
            number_format($tokens('inputTokens'), 0, ',', '.'),
            number_format($tokens('outputTokens'), 0, ',', '.'),
            number_format($tokens('cacheReadTokens'), 0, ',', '.'),
            number_format($tokens('cacheCreationTokens'), 0, ',', '.'),
            $extraction,
            $triage,
            bcadd($extraction, $triage, 4),
        ));
    }

    /**
     * @param  list<array{path: string, type: ?DocumentType, result: ExtractionResult, screening: ?Screening}>  $documents
     * @param  list<array{path: string, screening: Screening}>  $skipped
     * @param  array<string, array{value: ExtractedValue, document: ?int}>  $consolidated
     * @param  array<string, string>  $origins
     * @param  list<RebalancingAlert>  $alerts
     */
    private function printJson(array $documents, array $skipped, array $consolidated, array $origins, array $alerts): void
    {
        $triage = fn (?Screening $s) => $s === null ? null : [
            'category' => $s->result?->category->value,
            'reason' => $s->result?->reason ?? $s->note,
            'method' => $s->result?->method,
            'estimated_cost_usd' => $s->result === null ? null : ExtractionCost::triage($s->result->inputTokens, $s->result->outputTokens),
        ];

        $this->line((string) json_encode([
            'documents' => array_map(fn ($d) => [
                'file' => basename($d['path']),
                'type' => $d['type']?->value,
                'detected_type' => $d['result']->detectedType?->value,
                'detected_type_reason' => $d['result']->detectedTypeReason,
                'triage' => $triage($d['screening']),
                'model' => $d['result']->model,
                'usage' => [
                    'input_tokens' => $d['result']->inputTokens,
                    'output_tokens' => $d['result']->outputTokens,
                    'cache_read_tokens' => $d['result']->cacheReadTokens,
                    'cache_creation_tokens' => $d['result']->cacheCreationTokens,
                    'estimated_cost_usd' => $this->cost($d['result']),
                ],
            ], $documents),
            'skipped' => array_map(fn ($s) => ['file' => basename($s['path']), 'triage' => $triage($s['screening'])], $skipped),
            'fields' => array_map(fn ($c) => [
                'value' => $c['value']->value,
                'confidence' => $c['value']->confidence?->value,
                'document' => $c['document'] === null ? null : basename($documents[$c['document']]['path']),
                'page' => $c['value']->page,
                'excerpt' => $c['value']->excerpt,
                'reason' => $c['value']->reason,
                'raw_value' => $c['value']->rawValue,
            ], $consolidated),
            'origins' => $origins,
            'alerts' => array_map(fn (RebalancingAlert $a) => $a->toArray(), $alerts),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}
