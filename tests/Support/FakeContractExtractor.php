<?php

namespace Tests\Support;

use App\Domain\Extraction\ContractExtractor;
use App\Domain\Extraction\Data\ExtractedValue;
use App\Domain\Extraction\Data\ExtractionRequest;
use App\Domain\Extraction\Data\ExtractionResult;
use App\Domain\Extraction\Exceptions\ExtractionFailed;
use App\Domain\Extraction\FieldCatalog;
use App\Enums\Confidence;
use App\Enums\DocumentType;
use Illuminate\Http\UploadedFile;

/**
 * Extractor double: answers with a configurable set of values (a cleaning
 * contract by default) and records the calls. Never touches the API.
 */
final class FakeContractExtractor implements ContractExtractor
{
    /** @var list<ExtractionRequest> */
    public array $calls = [];

    public ?string $failWith = null;

    /**
     * One answer per call, in order (see sequence()); empty = always $values.
     *
     * @var list<array{type: ?DocumentType, values: array<string, string|null>}>
     */
    public array $queue = [];

    /**
     * @param  array<string, string|null>  $values
     * @param  DocumentType|null  $detectedType  null = the informed type, or "contrato"
     */
    public function __construct(public array $values = [], public ?DocumentType $detectedType = null) {}

    /**
     * Cleaning contract, lucro real, 10% materials, 75% labor, ISS 5%, CCT 44h —
     * the reference case of the engine (Senado 2027: −3,5216% tax, −0,0754% combined).
     *
     * @return array<string, string|null>
     */
    public static function cleaningContract(): array
    {
        return [
            'number' => '015/2024',
            'object' => 'Serviços contínuos de limpeza e conservação com dedicação exclusiva de mão de obra',
            'category' => 'servico_dedicacao_exclusiva',
            'contractor_name' => 'Limpa Bem Serviços Ltda.',
            'contractor_cnpj' => '11222333000181',
            'contracting_party_name' => 'Prefeitura Municipal de Exemplo',
            'contracting_party_cnpj' => '46464646000120',
            'contractor_tax_regime' => 'lucro_real',
            'total_value' => '1000000.00',
            'monthly_value' => '83333.33',
            'balance_value' => null,
            'signed_on' => '2024-07-01',
            'starts_on' => '2024-07-01',
            'ends_on' => '2027-06-30',
            'proposal_date' => '2024-06-10',
            'city' => 'Campinas',
            'state' => 'SP',
            'ibge_city_code' => null,
            'iss_rate' => '5.0000',
            'materials_share' => '10.0000',
            'labor_share' => '75.0000',
            'bdi_rate' => '24.5000',
            'pis_rate' => '1.6500',      // non-cumulative: the BDI suggests lucro real
            'cofins_rate' => '7.6000',
            'pis_cofins_rate' => null,
            'cprb_rate' => null,
            'irpj_csll_rate' => '2.8800',
            'profit_rate' => '6.0000',
            'overhead_rate' => '4.0000',
            'cct_weekly_hours' => '44.00',
            'cct_monthly_divisor' => '220.00',
            'adjustment_clause' => 'Repactuação anual pela convenção coletiva; insumos pelo IPCA.',
            'revision_clause' => 'Reequilíbrio econômico-financeiro nos termos do art. 124, II, d, da Lei 14.133/2021.',
            'risk_matrix_clause' => 'Alteração de tributos: risco do contratante, com reequilíbrio.',
            'tax_risk_assigned_to_contractor' => 'false',
        ];
    }

    /** @param array<string, string|null> $overrides */
    public static function with(array $overrides = [], ?DocumentType $detectedType = null): self
    {
        return new self(array_merge(self::cleaningContract(), $overrides), $detectedType);
    }

    /** Only the fields of a BDI composition; everything else missing. */
    public static function bdiSheet(array $overrides = []): array
    {
        $bdi = ['bdi_rate', 'pis_rate', 'cofins_rate', 'pis_cofins_rate', 'cprb_rate', 'irpj_csll_rate', 'profit_rate', 'overhead_rate', 'iss_rate'];

        return array_merge(
            array_map(fn () => null, self::cleaningContract()),
            array_intersect_key(self::cleaningContract(), array_flip($bdi)),
            $overrides,
        );
    }

    /**
     * A different answer for each call, e.g. a contract then its BDI.
     *
     * @param  list<array{type: ?DocumentType, values: array<string, string|null>}>  $documents
     */
    public static function sequence(array $documents): self
    {
        $fake = new self;
        $fake->queue = $documents;

        return $fake;
    }

    public static function failing(string $message): self
    {
        $fake = new self;
        $fake->failWith = $message;

        return $fake;
    }

    public function extract(ExtractionRequest $request): ExtractionResult
    {
        $this->calls[] = $request;

        if ($this->failWith !== null) {
            throw new ExtractionFailed($this->failWith);
        }

        $answer = $this->queue === [] ? null : array_shift($this->queue);
        $source = $answer['values'] ?? $this->values;
        $detected = $answer === null ? ($this->detectedType ?? $request->documentType ?? DocumentType::Contract) : ($answer['type'] ?? DocumentType::Contract);
        $values = [];

        foreach (FieldCatalog::keys() as $key) {
            $value = $source[$key] ?? null;
            $values[$key] = $value === null
                ? ExtractedValue::missing($key, 'Não consta no documento.')
                : new ExtractedValue($key, $value, Confidence::High, "Trecho literal de {$key}", 2, null, $value);
        }

        return new ExtractionResult($values, 'claude-sonnet-5-5', 52000, 3500, 2100, 0, $detected, "Título da primeira página: {$detected->label()}");
    }

    /** A minimal, valid-looking PDF (finfo detects application/pdf). */
    public static function pdf(string $marker = 'contrato'): string
    {
        return "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\n% {$marker}\ntrailer << /Root 1 0 R >>\n%%EOF\n";
    }

    public static function upload(string $marker = 'contrato', string $name = 'contrato.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, self::pdf($marker));
    }
}
