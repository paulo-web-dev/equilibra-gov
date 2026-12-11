<?php

namespace App\Domain\Enrichment;

use App\Domain\Enrichment\Data\CompanyRegistration;
use App\Domain\Enrichment\Exceptions\CompanyNotFound;
use App\Domain\Enrichment\Exceptions\RegistryUnavailable;

/**
 * Lookup of a company in the CNPJ registry (Receita Federal).
 */
interface CompanyRegistry
{
    /**
     * @param  bool  $fresh  skip the cache
     *
     * @throws CompanyNotFound when the registry has no such CNPJ (or rejects it)
     * @throws RegistryUnavailable on timeout, network or server errors
     */
    public function find(string $cnpj, bool $fresh = false): CompanyRegistration;
}
