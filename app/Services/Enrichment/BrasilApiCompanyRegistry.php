<?php

namespace App\Services\Enrichment;

use App\Domain\Enrichment\CompanyRegistry;
use App\Domain\Enrichment\Data\CompanyRegistration;
use App\Domain\Enrichment\Exceptions\CompanyNotFound;
use App\Domain\Enrichment\Exceptions\RegistryUnavailable;
use App\Support\Cnpj;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Http\Client\Response;

/**
 * Receita Federal registry through BrasilAPI (GET {url}{cnpj}).
 *
 * Short timeouts and no retries: the lookup runs inside the extraction job and
 * the review request, and a slow or broken API must not hold them. Successful
 * answers are cached (30 days by default) with the date of the original
 * consultation; failures are not cached.
 */
final class BrasilApiCompanyRegistry implements CompanyRegistry
{
    public const SOURCE = 'Receita Federal via BrasilAPI';

    public function __construct(
        private readonly Http $http,
        private readonly Cache $cache,
        private readonly string $url,
        private readonly int $timeoutSeconds,
        private readonly int $connectTimeoutSeconds,
        private readonly int $cacheDays,
    ) {}

    public function find(string $cnpj, bool $fresh = false): CompanyRegistration
    {
        $cnpj = Cnpj::normalize($cnpj);
        $key = "equilibra:cnpj:{$cnpj}";

        if (! $fresh && is_array($cached = $this->cache->get($key))) {
            return CompanyRegistration::fromArray($cached);
        }

        $company = $this->fetch($cnpj);
        $this->cache->put($key, $company->toArray(), now()->addDays($this->cacheDays));

        return $company;
    }

    private function fetch(string $cnpj): CompanyRegistration
    {
        try {
            $response = $this->http
                ->acceptJson()
                ->withUserAgent('Equilibra.gov')
                ->timeout($this->timeoutSeconds)
                ->connectTimeout($this->connectTimeoutSeconds)
                ->get(rtrim($this->url, '/').'/'.$cnpj);
        } catch (ConnectionException $e) {
            throw new RegistryUnavailable('Sem resposta da BrasilAPI no tempo limite ('.$e->getMessage().').', previous: $e);
        }

        if ($response->status() === 404 || $response->status() === 400) {
            throw new CompanyNotFound($this->message($response) ?? 'CNPJ não encontrado na Receita Federal.');
        }

        if (! $response->successful()) {
            throw new RegistryUnavailable("A BrasilAPI respondeu com erro {$response->status()}".(($m = $this->message($response)) ? ": {$m}" : '.'));
        }

        $data = $response->json();

        if (! is_array($data) || ! isset($data['cnpj'])) {
            throw new RegistryUnavailable('Resposta inesperada da BrasilAPI.');
        }

        return new CompanyRegistration(
            cnpj: Cnpj::normalize((string) $data['cnpj']),
            legalName: self::text($data['razao_social'] ?? null),
            registrationStatus: self::text($data['descricao_situacao_cadastral'] ?? null),
            registrationStatusDate: self::date($data['data_situacao_cadastral'] ?? null),
            simplesOpted: self::flag($data['opcao_pelo_simples'] ?? null),
            simplesSince: self::date($data['data_opcao_pelo_simples'] ?? null),
            simplesUntil: self::date($data['data_exclusao_do_simples'] ?? null),
            meiOpted: self::flag($data['opcao_pelo_mei'] ?? null),
            meiSince: self::date($data['data_opcao_pelo_mei'] ?? null),
            meiUntil: self::date($data['data_exclusao_do_mei'] ?? null),
            declaredTaxation: self::declaredTaxation($data['regime_tributario'] ?? []),
            consultedAt: now()->toIso8601String(),
            source: self::SOURCE,
            city: self::text($data['municipio'] ?? null),
            state: self::text($data['uf'] ?? null),
            ibgeCityCode: isset($data['codigo_municipio_ibge']) && preg_match('/^\d{7}$/', (string) $data['codigo_municipio_ibge']) ? (string) $data['codigo_municipio_ibge'] : null,
            cnaeCode: isset($data['cnae_fiscal']) && preg_match('/^\d{5,7}$/', (string) $data['cnae_fiscal']) ? str_pad((string) $data['cnae_fiscal'], 7, '0', STR_PAD_LEFT) : null,
            cnaeDescription: self::text($data['cnae_fiscal_descricao'] ?? null),
        );
    }

    private function message(Response $response): ?string
    {
        $message = $response->json('message');

        return is_string($message) && $message !== '' ? $message : null;
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    /** true/false as sent; anything else (absent, null) = not informed. */
    private static function flag(mixed $value): ?bool
    {
        return is_bool($value) ? $value : null;
    }

    private static function date(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}/', $value) ? substr($value, 0, 10) : null;
    }

    /**
     * @return list<array{year: int, form: string}>
     */
    private static function declaredTaxation(mixed $entries): array
    {
        if (! is_array($entries)) {
            return [];
        }

        $result = [];

        foreach ($entries as $entry) {
            if (is_array($entry) && is_numeric($entry['ano'] ?? null) && is_string($entry['forma_de_tributacao'] ?? null) && trim($entry['forma_de_tributacao']) !== '') {
                $result[] = ['year' => (int) $entry['ano'], 'form' => trim($entry['forma_de_tributacao'])];
            }
        }

        usort($result, fn ($a, $b) => $a['year'] <=> $b['year']);

        return $result;
    }
}
