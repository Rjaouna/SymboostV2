<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261004100200 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Safely link unambiguous historical credit notes to their matching invoices.';
    }

    public function up(Schema $schema): void
    {
        $creditNotes = $this->connection->fetchAllAssociative(
            "SELECT id, client_id, montant_ttc, created_at FROM facture WHERE type = 'AVV' AND facture_origine_id IS NULL",
        );

        foreach ($creditNotes as $creditNote) {
            $candidateInvoiceIds = $this->connection->fetchFirstColumn(
                "SELECT id FROM facture
                 WHERE type = 'FAC'
                   AND client_id = :clientId
                   AND DATE(created_at) = DATE(:issuedAt)
                   AND ABS(ROUND(montant_ttc, 2)) = ABS(ROUND(:amount, 2))
                 LIMIT 2",
                [
                    'clientId' => $creditNote['client_id'],
                    'issuedAt' => $creditNote['created_at'],
                    'amount' => $creditNote['montant_ttc'],
                ],
            );

            if (count($candidateInvoiceIds) !== 1) {
                continue;
            }

            $matchingCreditNotes = (int) $this->connection->fetchOne(
                "SELECT COUNT(id) FROM facture
                 WHERE type = 'AVV'
                   AND facture_origine_id IS NULL
                   AND client_id = :clientId
                   AND DATE(created_at) = DATE(:issuedAt)
                   AND ABS(ROUND(montant_ttc, 2)) = ABS(ROUND(:amount, 2))",
                [
                    'clientId' => $creditNote['client_id'],
                    'issuedAt' => $creditNote['created_at'],
                    'amount' => $creditNote['montant_ttc'],
                ],
            );

            if ($matchingCreditNotes !== 1) {
                continue;
            }

            $this->addSql(
                'UPDATE facture SET facture_origine_id = :invoiceId WHERE id = :creditNoteId',
                [
                    'invoiceId' => (int) $candidateInvoiceIds[0],
                    'creditNoteId' => (int) $creditNote['id'],
                ],
            );
        }
    }

    public function down(Schema $schema): void
    {
        // The prior link cannot be reconstructed safely after this backfill.
    }
}
