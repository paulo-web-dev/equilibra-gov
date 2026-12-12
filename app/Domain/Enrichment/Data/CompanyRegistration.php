<?php

namespace App\Domain\Enrichment\Data;

/**
 * What the Receita Federal registry says about a company, as of the
 * consultation date. Dates are Y-m-d strings; null = not informed.
 */
final readonly class CompanyRegistration
{
    /**
     * @param  list<array{year: int, form: string}>  $declaredTaxation  forma de tributação declared per calendar year (ECF), oldest first
     */
    public function __construct(
        public string $cnpj,
        public ?string $legalName,
        public ?string $registrationStatus,
        public ?string $registrationStatusDate,
        public ?bool $simplesOpted,
        public ?string $simplesSince,
        public ?string $simplesUntil,
        public ?bool $meiOpted,
        public ?string $meiSince,
        public ?string $meiUntil,
        public array $declaredTaxation,
        /** When the data was fetched from the source (ISO 8601) — kept when served from cache. */
        public string $consultedAt,
        /** Human-readable source, e.g. "Receita Federal via BrasilAPI". */
        public string $source,
        /** Address of the head office, as registered (city in the registry's own spelling). */
        public ?string $city = null,
        public ?string $state = null,
        public ?string $ibgeCityCode = null,
        /** Main economic activity (CNAE fiscal), 7 digits, and its description. */
        public ?string $cnaeCode = null,
        public ?string $cnaeDescription = null,
    ) {}

    public function consultedOn(): string
    {
        return substr($this->consultedAt, 0, 10);
    }

    public function isActive(): ?bool
    {
        return $this->registrationStatus === null ? null : strtoupper($this->registrationStatus) === 'ATIVA';
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'cnpj' => $this->cnpj,
            'legal_name' => $this->legalName,
            'registration_status' => $this->registrationStatus,
            'registration_status_date' => $this->registrationStatusDate,
            'simples' => ['opted' => $this->simplesOpted, 'since' => $this->simplesSince, 'until' => $this->simplesUntil],
            'mei' => ['opted' => $this->meiOpted, 'since' => $this->meiSince, 'until' => $this->meiUntil],
            'declared_taxation' => $this->declaredTaxation,
            'consulted_at' => $this->consultedAt,
            'source' => $this->source,
            'city' => $this->city,
            'state' => $this->state,
            'ibge_city_code' => $this->ibgeCityCode,
            'cnae_code' => $this->cnaeCode,
            'cnae_description' => $this->cnaeDescription,
        ];
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            cnpj: $data['cnpj'],
            legalName: $data['legal_name'],
            registrationStatus: $data['registration_status'],
            registrationStatusDate: $data['registration_status_date'],
            simplesOpted: $data['simples']['opted'],
            simplesSince: $data['simples']['since'],
            simplesUntil: $data['simples']['until'],
            meiOpted: $data['mei']['opted'],
            meiSince: $data['mei']['since'],
            meiUntil: $data['mei']['until'],
            declaredTaxation: $data['declared_taxation'],
            consultedAt: $data['consulted_at'],
            source: $data['source'],
            // Cached before the address was kept: not informed.
            city: $data['city'] ?? null,
            state: $data['state'] ?? null,
            ibgeCityCode: $data['ibge_city_code'] ?? null,
            cnaeCode: $data['cnae_code'] ?? null,
            cnaeDescription: $data['cnae_description'] ?? null,
        );
    }
}
