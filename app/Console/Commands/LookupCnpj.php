<?php

namespace App\Console\Commands;

use App\Domain\Enrichment\CompanyRegistry;
use App\Domain\Enrichment\Data\RegimeDecision;
use App\Domain\Enrichment\Exceptions\CompanyNotFound;
use App\Domain\Enrichment\Exceptions\RegistryUnavailable;
use App\Domain\Enrichment\RegimeFromRegistry;
use App\Domain\Enrichment\RegimeResolver;
use App\Enums\FieldSource;
use App\Support\Cnpj;
use Illuminate\Console\Command;

/**
 * Looks up a CNPJ in the Receita registry (BrasilAPI) and shows what the
 * enrichment would do with the tax regime. Uses the same cache as the flow.
 */
class LookupCnpj extends Command
{
    protected $signature = 'equilibra:cnpj
        {cnpj : CNPJ com ou sem máscara}
        {--sem-cache : Consulta a BrasilAPI mesmo com resposta em cache}
        {--json : Imprime os dados consultados em JSON}';

    protected $description = 'Consulta um CNPJ na Receita Federal (via BrasilAPI) e mostra o regime que o enriquecimento adotaria';

    public function handle(CompanyRegistry $registry): int
    {
        $cnpj = (string) $this->argument('cnpj');

        if (! Cnpj::isValid($cnpj)) {
            $this->error("CNPJ inválido: {$cnpj}");

            return self::FAILURE;
        }

        try {
            $company = $registry->find($cnpj, fresh: (bool) $this->option('sem-cache'));
        } catch (CompanyNotFound $e) {
            $this->error('CNPJ não encontrado: '.$e->getMessage());

            return self::FAILURE;
        } catch (RegistryUnavailable $e) {
            $this->error('Consulta indisponível: '.$e->getMessage());

            return self::FAILURE;
        }

        if ($this->option('json')) {
            $this->line((string) json_encode($company->toArray(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

            return self::SUCCESS;
        }

        $date = fn (?string $d) => $d === null ? '—' : RegimeFromRegistry::br($d);
        $flag = fn (?bool $b) => match ($b) {
            true => 'sim',
            false => 'não',
            null => 'não informado',
        };

        $this->table(['Dado', 'Valor'], [
            ['CNPJ', Cnpj::format($company->cnpj)],
            ['Razão social', $company->legalName ?? '—'],
            ['Situação cadastral', ($company->registrationStatus ?? '—').' (desde '.$date($company->registrationStatusDate).')'],
            ['Optante pelo Simples', $flag($company->simplesOpted).' · opção '.$date($company->simplesSince).' · exclusão '.$date($company->simplesUntil)],
            ['MEI', $flag($company->meiOpted).' · opção '.$date($company->meiSince).' · exclusão '.$date($company->meiUntil)],
            ['Tributação declarada (ECF)', $company->declaredTaxation === [] ? '—' : implode('; ', array_map(fn ($t) => "{$t['year']}: {$t['form']}", $company->declaredTaxation))],
            ['Fonte', "{$company->source}, consulta em ".$date($company->consultedOn())],
        ]);

        $decision = RegimeFromRegistry::decide($company);
        [$chosen, $alerts] = RegimeResolver::resolve($decision, $company, null, null); // no contract here: no BDI nor AI

        if ($chosen === null) {
            $this->line('<comment>Regime: fica para o usuário escolher</comment> — '.$decision->basis.'.');
        } elseif ($chosen->source === FieldSource::Registry) {
            $this->line("<info>Regime preenchido: {$chosen->regime->label()}</info> — {$decision->basis}.");
        } else {
            $this->line("<comment>Regime pré-preenchido: {$chosen->regime->label()}</comment> ({$chosen->source->label()}, confiança {$chosen->confidence?->label()}) — {$chosen->detail}. Num contrato, o BDI tem prioridade sobre a ECF.");
        }

        $decision = new RegimeDecision($decision->regime, $decision->notSimples, $decision->basis, [...$decision->alerts, ...$alerts]);

        foreach ($decision->alerts as $alert) {
            $this->line("[{$alert->level->label()}] {$alert->message}");
        }

        return self::SUCCESS;
    }
}
