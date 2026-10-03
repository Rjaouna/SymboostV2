<?php

namespace App\Service;

use App\Dto\CompanyProfile;
use App\Exception\CompanyLookupUnavailableException;
use App\Exception\CompanyNotFoundException;
use App\Exception\InactiveCompanyException;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\Exception\DecodingExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class CompanyLookupService
{
    public function __construct(
        private HttpClientInterface $httpClient,
        private LoggerInterface $logger,
        private string $baseUrl,
    ) {
    }

    public function lookupBySiret(string $siret): CompanyProfile
    {
        $siret = preg_replace('/\D+/', '', $siret) ?? '';

        if (!preg_match('/^\d{14}$/', $siret)) {
            throw new CompanyNotFoundException('Le numéro SIRET doit contenir exactement 14 chiffres.');
        }

        try {
            $response = $this->httpClient->request('GET', rtrim($this->baseUrl, '/').'/search', [
                'query' => [
                    'q' => $siret,
                    'page' => 1,
                    'per_page' => 5,
                ],
                'headers' => [
                    'Accept' => 'application/json',
                    'User-Agent' => 'SYM-Boost-Registration/1.0',
                ],
                'timeout' => 6,
            ]);

            if ($response->getStatusCode() !== 200) {
                throw new CompanyLookupUnavailableException('Le service public de vérification est momentanément indisponible.');
            }

            $payload = $response->toArray(false);
        } catch (TransportExceptionInterface|DecodingExceptionInterface $exception) {
            $this->logger->warning('La recherche SIRET a échoué.', [
                'siret' => $siret,
                'exception' => $exception,
            ]);

            throw new CompanyLookupUnavailableException(
                'Le service public de vérification est momentanément indisponible. Réessayez dans quelques instants.',
                previous: $exception,
            );
        }

        foreach ($payload['results'] ?? [] as $company) {
            $establishment = $this->findEstablishment($company, $siret);
            if ($establishment === null) {
                continue;
            }

            if (($establishment['etat_administratif'] ?? $company['etat_administratif'] ?? null) !== 'A') {
                throw new InactiveCompanyException('Cet établissement est enregistré comme fermé ou inactif.');
            }

            $legalName = trim((string) ($company['nom_raison_sociale'] ?? $company['nom_complet'] ?? ''));
            if ($legalName === '') {
                $legalName = 'Entreprise '.$company['siren'];
            }

            $legalFormCode = (string) ($company['nature_juridique'] ?? '');

            return new CompanyProfile(
                $siret,
                (string) ($company['siren'] ?? substr($siret, 0, 9)),
                $legalName,
                trim((string) ($establishment['adresse'] ?? '')),
                (string) ($establishment['code_postal'] ?? ''),
                (string) ($establishment['libelle_commune'] ?? ''),
                !empty($establishment['libelle_pays_etranger'])
                    ? (string) $establishment['libelle_pays_etranger']
                    : 'France',
                $this->legalFormLabel($legalFormCode),
                isset($establishment['activite_principale']) ? (string) $establishment['activite_principale'] : null,
                $this->firstStringValue($company['tva'] ?? null),
                $this->nullableFloat($establishment['latitude'] ?? null),
                $this->nullableFloat($establishment['longitude'] ?? null),
            );
        }

        throw new CompanyNotFoundException('Aucun établissement ne correspond exactement à ce numéro SIRET.');
    }

    /**
     * @param array<string, mixed> $company
     * @return array<string, mixed>|null
     */
    private function findEstablishment(array $company, string $siret): ?array
    {
        if (($company['siege']['siret'] ?? null) === $siret) {
            return $company['siege'];
        }

        foreach ($company['matching_etablissements'] ?? [] as $establishment) {
            if (($establishment['siret'] ?? null) === $siret) {
                return $establishment;
            }
        }

        return null;
    }

    private function legalFormLabel(string $code): string
    {
        return match ($code) {
            '1000' => 'Entrepreneur individuel',
            '5202', '5203', '5306', '5307' => 'Société en nom collectif',
            '5410', '5415', '5422', '5426', '5430', '5498', '5499' => 'Société à responsabilité limitée (SARL)',
            '5510', '5520', '5530', '5599' => 'Société anonyme (SA)',
            '5710' => 'Société par actions simplifiée (SAS)',
            '5720' => 'Société par actions simplifiée unipersonnelle (SASU)',
            '6540' => 'Société civile immobilière (SCI)',
            '6599' => 'Société civile',
            '9220', '9221', '9222' => 'Association déclarée',
            '' => 'Non renseignée',
            default => sprintf('Forme juridique (code %s)', $code),
        };
    }

    private function nullableFloat(mixed $value): ?float
    {
        return is_numeric($value) ? (float) $value : null;
    }

    private function firstStringValue(mixed $value): ?string
    {
        if (is_array($value)) {
            $value = $value[0] ?? null;
        }

        if (!is_string($value) || trim($value) === '') {
            return null;
        }

        return trim($value);
    }
}
