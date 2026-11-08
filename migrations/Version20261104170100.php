<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261104170100 extends AbstractMigration
{
    public function getDescription(): string { return 'Preserve legacy quota limits, usage and pending bonus credits without repricing existing orders.'; }
    public function up(Schema $schema): void
    {
        $types = $this->connection->fetchAllAssociative('SELECT id, nom, code, prix FROM sim_type ORDER BY id');
        $quotas = $this->connection->fetchAllAssociative('SELECT * FROM quota');
        $canonical = [];
        foreach ($types as $type) if (preg_match('/^cartesim(05|10|15|20)$/D', strtolower($type['code']), $m)) $canonical[(int) $m[1]] = (int) $type['id'];
        foreach ([5, 10, 15, 20] as $value) {
            $this->abortIf(!isset($canonical[$value]) && (int) $this->connection->fetchOne('SELECT COUNT(*) FROM user WHERE sim'.$value.'_bonus > 0') > 0,
                'Des bonus historiques SIM '.$value.' doivent être associés au type canonique avant cette migration.');
        }
        foreach ($types as $type) {
            $normalized = strtolower(preg_replace('/[^a-z0-9]/i', '', $type['code'].' '.$type['nom']) ?? '');
            if (str_contains($normalized, 'offert')) { $this->addSql('UPDATE sim_type SET gift_only = ? WHERE id = ?', [true, $type['id']], ['boolean', 'integer']); continue; }
            $denomination = null;
            foreach ([$type['code'], $type['nom']] as $name) {
                $name = strtolower(preg_replace('/[^a-z0-9]/i', '', $name) ?? '');
                if (preg_match('/^(?:cartes?sim[e]?|sim)(05|5|10|15|20)$/D', $name, $m)) { $denomination = (int) $m[1]; break; }
            }
            // Unrecognized types remain visible and require explicit configuration.
            if ($denomination === null) continue;
            foreach ($quotas as $quota) {
                $limit = $quota['sim'.$denomination.'_quota'] ?? '0';
                $this->abortIf(!ctype_digit((string) $limit) || (int) $limit > 1000000, 'Un plafond historique est invalide. Corrigez-le avant de migrer.');
                $this->addSql('INSERT INTO sim_type_quota (quota_id, sim_type_id, chapelets) VALUES (?, ?, ?)', [$quota['id'], $type['id'], (int) $limit]);
            }
            // Legacy aliases shared one counter. Copy it conservatively; do not duplicate pending credit notes.
            $bonus = ($canonical[$denomination] ?? null) === (int) $type['id'];
            $price = str_replace(',', '.', trim($type['prix']));
            $baseCents = preg_match('/^\d{1,7}(?:\.\d{1,2})?$/D', $price) ? (int) round((float) $price * 100) : 0;
            $this->abortIf($bonus && $baseCents < 1 && (int) $this->connection->fetchOne('SELECT COUNT(*) FROM user WHERE sim'.$denomination.'_bonus > 0') > 0, 'Un ancien bonus ne possède pas de tarif valide.');
            $bonusQuantity = $bonus ? 'COALESCE(sim'.$denomination.'_bonus, 0)' : '0';
            // Historical bonus credits used HT + 20%; freeze that value at cutover.
            $this->addSql('INSERT INTO user_sim_usage (user_id, sim_type_id, used, bonus_chapelets, bonus_ttc_cents) SELECT id, ?, COALESCE(sim'.$denomination.'_usage, 0), '.$bonusQuantity.', '.$bonusQuantity.' * ? FROM user', [$type['id'], $baseCents * 6]);
        }
        $this->addSql('UPDATE commande_item SET base_unit_price_cents = unit_price_cents');
        foreach ($types as $type) $this->addSql('UPDATE commande_item SET type_name = ? WHERE sim_type_id = ?', [$type['nom'], $type['id']]);
    }
    public function down(Schema $schema): void { $this->throwIrreversibleMigrationException('Restaurez la sauvegarde de bascule pour revenir au modèle historique.'); }
}
