<?php

use App\Domain\Enrichment\CompanyRegistry;
use App\Domain\Enrichment\Exceptions\CompanyNotFound;
use App\Domain\Enrichment\Exceptions\RegistryUnavailable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\BrasilApiFake;

function registry(): CompanyRegistry
{
    return app(CompanyRegistry::class);
}

it('maps the BrasilAPI answer, with the consultation date', function () {
    $this->travelTo('2026-12-11 10:00:00');
    BrasilApiFake::answer(BrasilApiFake::company([
        'opcao_pelo_simples' => false,
        'data_opcao_pelo_simples' => '2016-01-01',
        'data_exclusao_do_simples' => '2016-12-31',
    ]));

    $company = registry()->find('11.222.333/0001-81');

    expect($company->cnpj)->toBe('11222333000181')
        ->and($company->legalName)->toBe('LIMPA BEM SERVICOS LTDA')
        ->and($company->registrationStatus)->toBe('ATIVA')
        ->and($company->isActive())->toBeTrue()
        ->and($company->simplesOpted)->toBeFalse()
        ->and($company->simplesSince)->toBe('2016-01-01')
        ->and($company->simplesUntil)->toBe('2016-12-31')
        ->and($company->meiOpted)->toBeFalse()
        ->and($company->declaredTaxation)->toBe([['year' => 2023, 'form' => 'LUCRO REAL'], ['year' => 2024, 'form' => 'LUCRO REAL']])
        ->and($company->consultedOn())->toBe('2026-12-11')
        ->and($company->source)->toBe('Receita Federal via BrasilAPI');
});

it('calls the configured URL with the digits only, a short timeout and no personal data', function () {
    BrasilApiFake::answer(BrasilApiFake::company());

    registry()->find('11.222.333/0001-81');

    Http::assertSent(fn (Request $request) => $request->url() === 'https://brasilapi.com.br/api/cnpj/v1/11222333000181'
        && $request->method() === 'GET'
        && $request->header('User-Agent') === ['Equilibra.gov']
        && $request->header('Accept') === ['application/json']);
    expect(config('equilibra.enrichment.cnpj.timeout'))->toBe(5)
        ->and(config('equilibra.enrichment.cnpj.connect_timeout'))->toBe(3);
});

it('treats an absent or null Simples/MEI option as not informed', function () {
    $payload = BrasilApiFake::company(['opcao_pelo_mei' => null]);
    unset($payload['opcao_pelo_simples'], $payload['regime_tributario']);
    BrasilApiFake::answer($payload);

    $company = registry()->find('11222333000181');

    expect($company->simplesOpted)->toBeNull()
        ->and($company->meiOpted)->toBeNull()
        ->and($company->declaredTaxation)->toBe([]);
});

describe('cache', function () {
    it('serves the same CNPJ from the cache for 30 days, keeping the original consultation date', function () {
        $this->travelTo('2026-12-11 10:00:00');
        BrasilApiFake::answer(BrasilApiFake::company());

        registry()->find('11222333000181');
        $this->travelTo('2027-01-09 10:00:00'); // 29 days later
        $cached = registry()->find('11222333000181');

        Http::assertSentCount(1);
        expect($cached->consultedOn())->toBe('2026-12-11');

        $this->travelTo('2027-01-11 10:00:01'); // past 30 days
        $fresh = registry()->find('11222333000181');

        Http::assertSentCount(2);
        expect($fresh->consultedOn())->toBe('2027-01-11');
    });

    it('can skip the cache', function () {
        BrasilApiFake::answer(BrasilApiFake::company());

        registry()->find('11222333000181');
        registry()->find('11222333000181', fresh: true);

        Http::assertSentCount(2);
    });

    it('does not cache failures', function () {
        Http::fakeSequence(BrasilApiFake::URL)
            ->pushStatus(503)
            ->push(BrasilApiFake::company());

        expect(fn () => registry()->find('11222333000181'))->toThrow(RegistryUnavailable::class);
        expect(registry()->find('11222333000181')->legalName)->toBe('LIMPA BEM SERVICOS LTDA');
    });
});

describe('failures', function () {
    it('reports not found (404) and rejected (400) CNPJs with the API message', function (int $status) {
        Http::fake([BrasilApiFake::URL => Http::response(['message' => 'CNPJ 11.222.333/0001-81 não encontrado.', 'type' => 'not_found'], $status)]);

        expect(fn () => registry()->find('11222333000181'))->toThrow(CompanyNotFound::class, 'não encontrado');
    })->with([404, 400]);

    it('reports timeouts, server errors, rate limits and odd answers as unavailable', function (Closure $fake, string $message) {
        $fake();

        expect(fn () => registry()->find('11222333000181'))->toThrow(RegistryUnavailable::class, $message);
    })->with([
        'timeout' => [fn () => BrasilApiFake::down(), 'Sem resposta da BrasilAPI no tempo limite'],
        'server error' => [fn () => Http::fake([BrasilApiFake::URL => Http::response('', 502)]), 'erro 502'],
        'rate limit' => [fn () => Http::fake([BrasilApiFake::URL => Http::response(['message' => 'Too many requests'], 429)]), 'erro 429: Too many requests'],
        'not json' => [fn () => Http::fake([BrasilApiFake::URL => Http::response('<html>manutenção</html>', 200)]), 'Resposta inesperada'],
    ]);
});
