<?php

namespace App\Tests\Service;

use App\Entity\Commande;
use App\Entity\User;
use App\Service\ResellerDashboardMetrics;
use PHPUnit\Framework\TestCase;

final class ResellerDashboardMetricsTest extends TestCase
{
    public function testItCalculatesEveryResellerIndicator(): void
    {
        $user = (new User())->setTotalBonus('27.50');
        $user->addCommande((new Commande())->setStatus('en_attente'));
        $user->addCommande((new Commande())->setStatus('en_attente'));
        $user->addCommande((new Commande())->setStatus('en_cours'));
        $user->addCommande((new Commande())->setStatus('validee')->setQtevalidee(15));
        $user->addCommande((new Commande())->setStatus('validee')->setQtevalidee(10));
        $user->addCommande((new Commande())->setStatus('annulee'));

        self::assertSame([
            'pending' => 2,
            'active' => 1,
            'validated' => 2,
            'bonus' => 27.5,
            'sims' => 25,
        ], (new ResellerDashboardMetrics())->forUser($user));
    }
}
