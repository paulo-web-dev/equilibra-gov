<?php

namespace Database\Seeders;

use App\Models\Municipality;
use App\Support\PlaceName;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * The municipalities of Brazil (code, name, UF), from the IBGE localidades
 * API (servicodados.ibge.gov.br/api/v1/localidades/municipios), saved in
 * database/data/municipios_ibge.csv on 11/12/2026: 5.571 municipalities,
 * including Boa Esperança do Norte/MT (5101837), installed in 2025.
 *
 * Idempotent: upsert by IBGE code.
 */
class MunicipalitySeeder extends Seeder
{
    public const FILE = 'data/municipios_ibge.csv';

    public function run(): void
    {
        foreach (array_chunk(self::rows(), 500) as $chunk) {
            Municipality::upsert($chunk, ['ibge_code'], ['name', 'state', 'search_name']);
        }
    }

    /**
     * @return list<array{ibge_code: string, name: string, state: string, search_name: string}>
     */
    public static function rows(): array
    {
        $path = database_path(self::FILE);
        $handle = fopen($path, 'rb');

        if ($handle === false) {
            throw new RuntimeException("Arquivo de municípios não encontrado: {$path}");
        }

        $header = fgetcsv($handle, escape: '');

        if ($header !== ['codigo_ibge', 'nome', 'uf']) {
            throw new RuntimeException('Cabeçalho inesperado em '.self::FILE.'.');
        }

        $rows = [];

        while (($line = fgetcsv($handle, escape: '')) !== false) {
            [$code, $name, $state] = $line;
            $rows[] = ['ibge_code' => $code, 'name' => $name, 'state' => $state, 'search_name' => PlaceName::normalize($name)];
        }

        fclose($handle);

        return $rows;
    }
}
