<?php

namespace App\Service;

use App\Entity\Facture;
use App\Entity\SymaBusinessConfig;
use App\Repository\SymaBusinessConfigRepository;
use Doctrine\DBAL\Connection;

final class InvoiceNumberingService
{
    private const TYPE_INVOICE = 'INVOICE';
    private const TYPE_CREDIT_NOTE = 'CREDIT_NOTE';

    public function __construct(
        private readonly Connection $connection,
        private readonly SymaBusinessConfigRepository $businessConfigRepository,
    ) {
    }

    public function assignNumber(Facture $facture): string
    {
        if (null !== $facture->getNumeroFacture()) {
            return $facture->getNumeroFacture();
        }

        $issuedAt = $facture->getCreatedAt() ?? new \DateTimeImmutable();
        $facture->setCreatedAt($issuedAt);
        $config = $this->businessConfigRepository->findOneBy([]) ?? new SymaBusinessConfig();
        $this->validateConfiguration($config);

        $documentType = $facture->getType() === 'AVV' ? self::TYPE_CREDIT_NOTE : self::TYPE_INVOICE;
        $sequence = $this->reserveSequence($documentType, $issuedAt);
        $prefix = $documentType === self::TYPE_CREDIT_NOTE ? $config->getPrefixeAvoir() : $config->getPrefixeFacture();
        $number = sprintf(
            '%s-%s-%s',
            strtoupper($prefix),
            $this->formatDate($issuedAt, $config->getFormatDateFacture()),
            str_pad((string) $sequence, $config->getLongueurCompteurFacture(), '0', STR_PAD_LEFT),
        );

        $facture->setNumeroFacture($number);

        return $number;
    }

    public function buildDownloadFilename(Facture $facture): string
    {
        $config = $this->businessConfigRepository->findOneBy([]) ?? new SymaBusinessConfig();
        $this->validateConfiguration($config);

        $client = $facture->getClient();
        $clientName = $client?->getNomSociete() ?: $client?->getNomResponsable() ?: 'client';
        $filename = strtr($config->getFormatNomFichierFacture(), [
            '{type}' => $facture->getType() === 'AVV' ? 'avoir' : 'facture',
            '{reference}' => $facture->getNumeroFacture() ?? 'document',
            '{client}' => $clientName,
            '{date}' => $this->formatDate($facture->getCreatedAt() ?? new \DateTimeImmutable(), $config->getFormatDateFacture()),
        ]);

        $filename = $this->safeFilename($filename);

        return substr($filename, 0, 120) . '.pdf';
    }

    public function validateConfiguration(SymaBusinessConfig $config): void
    {
        foreach ([$config->getPrefixeFacture(), $config->getPrefixeAvoir()] as $prefix) {
            if (!preg_match('/^[A-Za-z0-9]{1,16}$/', $prefix)) {
                throw new \InvalidArgumentException('Les préfixes de facturation ne peuvent contenir que des lettres et des chiffres.');
            }
        }

        if (!in_array($config->getFormatDateFacture(), ['DDMMYYYY', 'YYYYMMDD'], true)) {
            throw new \InvalidArgumentException('Le format de date de facturation est invalide.');
        }

        if ($config->getLongueurCompteurFacture() < 3 || $config->getLongueurCompteurFacture() > 9) {
            throw new \InvalidArgumentException('La longueur du compteur doit être comprise entre 3 et 9 caractères.');
        }

        $pattern = $config->getFormatNomFichierFacture();
        if (!str_contains($pattern, '{reference}') || !preg_match('/^[A-Za-z0-9 _{}-]{1,120}$/', $pattern)) {
            throw new \InvalidArgumentException('Le modèle de fichier doit contenir {reference} et uniquement des caractères sûrs.');
        }
    }

    private function reserveSequence(string $documentType, \DateTimeImmutable $issuedAt): int
    {
        $issuedDate = $issuedAt->format('Y-m-d');
        $this->connection->beginTransaction();

        try {
            $platform = $this->connection->getDatabasePlatform()->getName();
            if ($platform === 'mysql') {
                $this->connection->executeStatement(
                    'INSERT INTO invoice_number_sequence (document_type, invoice_date, counter_value) VALUES (?, ?, 1) ON DUPLICATE KEY UPDATE counter_value = counter_value + 1',
                    [$documentType, $issuedDate],
                );
            } else {
                $this->connection->executeStatement(
                    'INSERT INTO invoice_number_sequence (document_type, invoice_date, counter_value) VALUES (?, ?, 1) ON CONFLICT(document_type, invoice_date) DO UPDATE SET counter_value = invoice_number_sequence.counter_value + 1',
                    [$documentType, $issuedDate],
                );
            }

            $sequence = (int) $this->connection->fetchOne(
                'SELECT counter_value FROM invoice_number_sequence WHERE document_type = ? AND invoice_date = ?',
                [$documentType, $issuedDate],
            );
            $this->connection->commit();

            return $sequence;
        } catch (\Throwable $exception) {
            if ($this->connection->isTransactionActive()) {
                $this->connection->rollBack();
            }

            throw $exception;
        }
    }

    private function formatDate(\DateTimeImmutable $date, string $format): string
    {
        return $date->format($format === 'YYYYMMDD' ? 'Ymd' : 'dmY');
    }

    private function safeFilename(string $value): string
    {
        $value = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value) ?: $value;
        $value = preg_replace('/[^A-Za-z0-9._-]+/', '-', $value) ?? '';
        $value = trim($value, '.-');

        return $value !== '' ? $value : 'document';
    }
}
