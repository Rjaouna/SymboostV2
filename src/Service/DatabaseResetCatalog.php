<?php

namespace App\Service;

/** Selection keys are shared by the interface and the reset endpoint. */
final class DatabaseResetCatalog
{
    public static function groups(): array
    {
        return [
            'Comptes et terrain' => [
                'resellers' => ['Comptes revendeurs', ['orders', 'invoices', 'bonus', 'gifts', 'payments', 'addresses', 'requests']],
                'commercials' => ['Comptes et fiches commerciaux', ['tours']],
                'tours' => ['Tournées et historique des visites', ['orders']],
                'zones' => ['Zones et affectations', ['tours']],
            ],
            'Ventes et stock' => [
                'invoices' => ['Factures et avoirs', ['invoice_lines', 'gifts', 'payments']],
                'invoice_lines' => ['Lignes de facture', []],
                'orders' => ['Commandes', ['order_lines', 'requested_items', 'gifts', 'payments']],
                'order_lines' => ['Lignes de commande', []],
                'requested_items' => ['Lignes des commandes groupées', []],
                'sim_cards' => ['Cartes SIM et stock en attente', ['orders', 'gifts']],
                'chapelets' => ['Chapelets', ['sim_cards']],
                'sim_types' => ['Types de cartes SIM', ['chapelets', 'type_prices', 'type_quotas', 'bonus', 'gifts', 'payments', 'orders']],
                'code_formats' => ['Formats et préfixes des codes', []],
                'type_prices' => ['Tarifs des types de cartes', []],
                'type_quotas' => ['Plafonds par type de carte', []],
            ],
            'Activité' => [
                'bonus' => ['Bonus, soldes et consommations', []],
                'gifts' => ['Campagnes cadeaux, gains et statistiques', []],
                'payments' => ['Paiements et paniers de commande', []],
                'addresses' => ['Adresses de livraison', []],
                'requests' => ['Demandes d’inscription et de réinitialisation', []],
            ],
            'Configuration' => [
                'email_logs' => ['Historique des e-mails', []],
                'email_templates' => ['Modèles d’e-mails personnalisés', []],
                'banners' => ['Bannières et visuels', []],
                'company' => ['Paramètres société et formats de facturation', []],
                'sequences' => ['Séquences de numérotation des factures', []],
            ],
        ];
    }

    public static function entries(): array
    {
        return array_merge(...array_values(self::groups()));
    }

    public static function defaults(): array
    {
        return ['resellers', 'commercials', 'tours', 'zones', 'invoices', 'orders', 'sim_cards', 'chapelets',
            'sim_types', 'type_prices', 'type_quotas', 'bonus', 'gifts', 'payments', 'addresses', 'requests', 'email_logs', 'email_templates'];
    }

    public static function expand(array $keys): array
    {
        $entries = self::entries();
        $selected = [];
        $visit = function (string $key) use (&$visit, &$selected, $entries): void {
            if (isset($selected[$key])) return;
            if (!isset($entries[$key])) throw new \InvalidArgumentException('Sélection inconnue.');
            $selected[$key] = true;
            foreach ($entries[$key][1] as $child) $visit($child);
        };
        foreach ($keys as $key) {
            if (!is_string($key)) throw new \InvalidArgumentException('Sélection invalide.');
            $visit($key);
        }
        return array_keys($selected);
    }
}
