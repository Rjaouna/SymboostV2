<?php

namespace App\Twig;

use App\Entity\User;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/** Link visibility only: each destination keeps its existing server authorization. No database lookup. */
final class EntityNavigationExtension extends AbstractExtension
{
    private const TARGETS = [
        'sim_type' => ['app_sim_type_show', 'Voir le type de carte'],
        'user' => ['app_user_show', 'Voir la fiche du client'],
        'order' => ['app_commande_show', 'Voir la commande'],
        'invoice' => ['facture_detail', 'Voir la facture'],
        'quota' => ['app_quota_show', 'Voir le profil de quota'],
        'tour' => ['tournee_show', 'Voir la tournée'],
        'zone' => ['zone_show', 'Voir les revendeurs de la zone'],
        'card' => ['app_carte_sim_show', 'Voir la carte SIM'],
        'limitation' => ['app_limitation_show', 'Voir le palier tarifaire'],
    ];

    public function __construct(
        private readonly Security $security,
        private readonly UrlGeneratorInterface $urls,
    ) {
    }

    public function getFunctions(): array
    {
        return [new TwigFunction('entity_destination', [$this, 'destination'])];
    }

    /** @return array{url: string, hint: string}|null */
    public function destination(string $kind, mixed $id, array $context = []): ?array
    {
        if (!isset(self::TARGETS[$kind]) || (!is_int($id) && !is_string($id)) || !preg_match('/^[1-9][0-9]*$/D', (string) $id)) {
            return null;
        }
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            return null;
        }
        [$route, $hint] = self::TARGETS[$kind];
        $parameters = ['id' => $id];
        if (!$this->security->isGranted('ROLE_ADMIN')) {
            $owns = isset($context['ownerId']) && (string) $context['ownerId'] === (string) $user->getId();
            if ($kind === 'invoice' && $owns) {
                $route = 'facture_client_detail';
            } elseif ($kind === 'order' && $owns && is_string($context['number'] ?? null) && $context['number'] !== '') {
                $route = 'lignes_commande_show';
                $parameters = ['numeroCommande' => $context['number']];
            } elseif (!($kind === 'tour' && $this->security->isGranted('ROLE_COMMERCIAL') && ($context['ownerEmail'] ?? null) === $user->getUserIdentifier())) {
                return null;
            }
        }
        return ['url' => $this->urls->generate($route, $parameters), 'hint' => $hint];
    }
}
