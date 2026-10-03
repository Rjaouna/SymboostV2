<?php

namespace App\Dto;

final readonly class CompanyProfile
{
    public function __construct(
        public string $siret,
        public string $siren,
        public string $legalName,
        public string $address,
        public string $postalCode,
        public string $city,
        public string $country,
        public string $legalForm,
        public ?string $activityCode,
        public ?string $vatNumber,
        public ?float $latitude,
        public ?float $longitude,
    ) {
    }

    /** @return array<string, string|float|null> */
    public function toArray(): array
    {
        return [
            'siret' => $this->siret,
            'siren' => $this->siren,
            'legalName' => $this->legalName,
            'address' => $this->address,
            'postalCode' => $this->postalCode,
            'city' => $this->city,
            'country' => $this->country,
            'legalForm' => $this->legalForm,
            'activityCode' => $this->activityCode,
            'vatNumber' => $this->vatNumber,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
        ];
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            (string) ($data['siret'] ?? ''),
            (string) ($data['siren'] ?? ''),
            (string) ($data['legalName'] ?? ''),
            (string) ($data['address'] ?? ''),
            (string) ($data['postalCode'] ?? ''),
            (string) ($data['city'] ?? ''),
            (string) ($data['country'] ?? 'France'),
            (string) ($data['legalForm'] ?? 'Non renseignée'),
            isset($data['activityCode']) ? (string) $data['activityCode'] : null,
            isset($data['vatNumber']) ? (string) $data['vatNumber'] : null,
            isset($data['latitude']) ? (float) $data['latitude'] : null,
            isset($data['longitude']) ? (float) $data['longitude'] : null,
        );
    }
}
