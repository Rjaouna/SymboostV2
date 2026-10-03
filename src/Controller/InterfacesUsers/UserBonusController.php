<?php

namespace App\Controller\InterfacesUsers;

use App\Entity\User;
use App\Service\BonusRedemptionService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
#[Route('/userbonus')]
final class UserBonusController extends AbstractController
{
    #[Route('/app/user/Bonus', name: 'app_user_Bonus_Controller')]
    public function gestion(BonusRedemptionService $bonusRedemption): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        return $this->render('interfaces_users/bonus/bonus_manager.html.twig', [
            'user' => $user,
            'bonusCatalog' => $bonusRedemption->getCatalog($user),
        ]);
    }
}
