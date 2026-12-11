<?php

namespace Database\Seeders;

use App\Enums\NormativeStatus;
use App\Enums\TaxScenario;
use App\Models\TaxParameter;
use Illuminate\Database\Seeder;

/**
 * Initial IBS/CBS parameters. Idempotent: safe to run again, it updates the
 * rows keyed by (scenario, valid_from). After deploy, the table is the source
 * of truth — edit the data, not this file.
 */
class TaxParameterSeeder extends Seeder
{
    public function run(): void
    {
        TaxParameter::updateOrCreate(
            ['scenario' => TaxScenario::Primary, 'valid_from' => '2027-01-01'],
            [
                'description' => '2027 — CBS 10,4% + IBS 0,1%; redutor de compras governamentais 39,7% (PRS 76/2026)',
                'valid_until' => '2027-12-31',
                'cbs_rate' => '10.4000',
                'ibs_rate' => '0.1000',
                'government_purchase_reducer' => '39.7000',
                'iss_icms_factor' => '100.0000',
                'normative_status' => NormativeStatus::PendingEnactment,
                'legal_source' => 'LC 214/2025, arts. 373 a 377 (compras governamentais); '
                    .'PRS 76/2026, aprovado pelo Senado Federal em 09/12/2026, pendente de promulgação.',
            ],
        );

        TaxParameter::updateOrCreate(
            ['scenario' => TaxScenario::Alternative, 'valid_from' => '2027-01-01'],
            [
                'description' => '2027 — valores do TCU (Acórdão 3.290/2026-TCU-Plenário): CBS 11,2% + IBS 0,1% (11,3% de referência); redutor 44,2%',
                'valid_until' => '2027-12-31',
                'cbs_rate' => '11.2000',
                'ibs_rate' => '0.1000',
                'government_purchase_reducer' => '44.2000',
                'iss_icms_factor' => '100.0000',
                'normative_status' => NormativeStatus::Estimate,
                'legal_source' => 'Acórdão 3.290/2026-TCU-Plenário — estimativa do Tribunal de Contas da União '
                    .'(cenário alternativo). Base: LC 214/2025, arts. 373 a 377.',
            ],
        );
    }
}
