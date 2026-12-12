<?php

namespace Tests\Support;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * BrasilAPI CNPJ answers with fictitious data in the real response shape
 * (fields as returned on 11/12/2026). No real company or person.
 */
final class BrasilApiFake
{
    public const URL = 'brasilapi.com.br/api/cnpj/v1/*';

    /**
     * A company outside the Simples (lucro real in the ECF), like the
     * cleaning contractor of FakeContractExtractor.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public static function company(array $overrides = []): array
    {
        return array_merge([
            'uf' => 'SP',
            'cnpj' => '11222333000181',
            'razao_social' => 'LIMPA BEM SERVICOS LTDA',
            'nome_fantasia' => 'LIMPA BEM',
            'municipio' => 'CAMPINAS',
            'codigo_municipio_ibge' => 3509502,
            'situacao_cadastral' => 2,
            'descricao_situacao_cadastral' => 'ATIVA',
            'data_situacao_cadastral' => '2010-03-01',
            'cnae_fiscal' => 8121400,
            'cnae_fiscal_descricao' => 'Limpeza em prédios e em domicílios',
            'opcao_pelo_simples' => false,
            'data_opcao_pelo_simples' => null,
            'data_exclusao_do_simples' => null,
            'opcao_pelo_mei' => false,
            'data_opcao_pelo_mei' => null,
            'data_exclusao_do_mei' => null,
            'regime_tributario' => [
                ['ano' => 2023, 'cnpj_da_scp' => null, 'forma_de_tributacao' => 'LUCRO REAL', 'quantidade_de_escrituracoes' => 1],
                ['ano' => 2024, 'cnpj_da_scp' => null, 'forma_de_tributacao' => 'LUCRO REAL', 'quantidade_de_escrituracoes' => 1],
            ],
        ], $overrides);
    }

    /** @return array<string, mixed> */
    public static function mei(array $overrides = []): array
    {
        return self::company(array_merge([
            'razao_social' => '11.222.333 FULANO DE TAL',
            'opcao_pelo_simples' => true,
            'data_opcao_pelo_simples' => '2024-07-18',
            'opcao_pelo_mei' => true,
            'data_opcao_pelo_mei' => '2024-07-18',
            'regime_tributario' => [],
        ], $overrides));
    }

    /** @return array<string, mixed> */
    public static function simples(array $overrides = []): array
    {
        return self::company(array_merge([
            'opcao_pelo_simples' => true,
            'data_opcao_pelo_simples' => '2018-01-01',
            'regime_tributario' => [],
        ], $overrides));
    }

    /**
     * Answers every CNPJ lookup with this payload (or status). Replaces any
     * earlier fake: with Http::fake the first matching stub would win.
     */
    public static function answer(array|int $payload): void
    {
        self::reset();
        Http::fake([self::URL => is_int($payload)
            ? Http::response(['message' => 'CNPJ não encontrado.', 'type' => 'not_found'], $payload)
            : Http::response($payload)]);
    }

    public static function down(): void
    {
        self::reset();
        Http::fake([self::URL => function (Request $request) {
            throw new ConnectionException('cURL error 28: Operation timed out after 5001 milliseconds');
        }]);
    }

    private static function reset(): void
    {
        Http::swap(new Factory(app('events')));
        Http::preventStrayRequests();
    }
}
