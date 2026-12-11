<?php

namespace App\Controller\InterfacesUsers;

use App\Entity\Commande;
use App\Entity\User;
use App\Repository\CommandeRepository;
use App\Repository\SimTypeRepository;
use App\Service\SimOrderAvailability;
use App\Service\ResellerOrderWizard;
use App\Service\OrderCheckoutService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;


#[IsGranted('ROLE_USER')]
#[Route('/user/commande')]
final class UserCommandeController extends AbstractController
{
	#[Route(name: 'user_app_commande_index', methods: ['GET'])]
	public function index(CommandeRepository $commandeRepository): Response
	{
		return $this->render('interfaces_users/commande/index.html.twig', [
			'commandes' => $commandeRepository->findBy(['user' => $this->getUser()]),
		]);
	}

	#[Route('/attente', name: 'user_app_commande_attente', methods: ['GET'])]
	public function attente(CommandeRepository $commandeRepository): Response
	{
		return $this->render('interfaces_users/commande/attente.html.twig', [
			'commandes' => $commandeRepository->findBy(['user' => $this->getUser(), 'status' => 'en_attente']),
		]);
	}

	#[Route('/encours', name: 'user_app_commande_encours', methods: ['GET'])]
	public function encours(CommandeRepository $commandeRepository): Response
	{
		return $this->render('interfaces_users/commande/encours.html.twig', [
			'commandes' => $commandeRepository->findBy(['user' => $this->getUser(), 'status' => 'en_cours']),
		]);
	}

    #[Route('/new', name: 'user_app_commande_new', methods: ['GET', 'POST'])]
    public function new(Request $request, CommandeRepository $commandeRepository, SimTypeRepository $simTypeRepository,
        SimOrderAvailability $availability, ResellerOrderWizard $wizard, OrderCheckoutService $payments): Response
    {
        $user = $this->getUser();
        if (!$user instanceof User) { throw $this->createAccessDeniedException(); }
        if (!$user->getCodeClient()) {
            $this->addFlash('danger', 'Votre compte n’est pas encore activé.');
            return $this->redirectToRoute('app_syma_business');
        }
        $options = [];
        foreach ($simTypeRepository->findCatalogWithQuotas() as $type) {
            if (!$availability->isOrderable($type)) { continue; }
            $options[] = $availability->option($user, $type);
        }
        if ($request->isMethod('GET')) { return $this->render('interfaces_users/commande/new.html.twig', $wizard->context($request, $options, $user) + ['checkout_pending' => $payments->pendingFor($user)]); }
        $wizardMode = $request->request->getBoolean('_wizard');
        $reject = function (string $message, int $status = 422) use ($request): Response {
            if ($request->isXmlHttpRequest()) { return $this->json(['success' => false, 'message' => $message], $status); }
            $this->addFlash('danger', $message);
            return $this->redirectToRoute('user_app_commande_new');
        };
        if (!$this->isCsrfTokenValid('create_sim_order', $request->request->getString('_token'))) { return $reject('Le formulaire a expiré. Veuillez réessayer.', 403); }
        if (!$wizardMode) return $reject('Vérifiez le récapitulatif avant de payer votre commande.');
        try {
            if ($wizardMode) {
                if ($request->request->get('confirmed') !== '1') { return $reject('Confirmez le récapitulatif avant de valider la commande.'); }
                try { $existingId = $wizard->confirmedOrder($request); }
                catch (\DomainException $error) { return $reject($error->getMessage(), 409); }
                if ($existingId !== null) {
                    $existing = $commandeRepository->findOneBy(['id' => $existingId, 'user' => $user]);
                    if (!$existing) { return $reject('Cette commande n’est plus disponible.', 409); }
                    return $this->orderCreatedResponse($request, $existing);
                }
            }
            $checkout = $payments->start($user, $request->request->all(), $request->request->getString('_draft'), $wizard->confirmedQuote($request), $wizard->confirmedShipping($request));
            $order = $checkout->getOrder();
            if ($order === null) {
                $url = !$checkout->isEmbedded() && $checkout->getStatus() === 'pending' && $checkout->getSessionUrl() !== null ? $checkout->getSessionUrl()
                    : $this->generateUrl('reseller_checkout_status', ['id' => $checkout->getId()]);
                if ($request->isXmlHttpRequest()) return $this->json(['success' => true, 'checkoutUrl' => $url]);
                return $this->redirect($url, Response::HTTP_SEE_OTHER);
            }
            if ($wizardMode) { $wizard->complete($request, (int) $order->getId()); }
            return $this->orderCreatedResponse($request, $order);
        } catch (\DomainException $error) { return $reject($error->getMessage()); }
    }

    private function orderCreatedResponse(Request $request, Commande $commande): Response
    {
        $message = 'Commande créée avec succès. Elle est maintenant en attente de validation.';
        if ($request->request->getBoolean('_wizard') && $request->isXmlHttpRequest()) {
            return $this->json([
                'success' => true, 'message' => $message,
                'orderNumber' => $commande->getNumero(),
                'orderUrl' => $this->generateUrl('lignes_commande_show', ['numeroCommande' => $commande->getNumero()]),
                'ordersUrl' => $this->generateUrl('user_app_commande_attente'),
            ]);
        }

		$this->addFlash('success', $message);

		return $this->redirectToRoute('app_syma_business', [], Response::HTTP_SEE_OTHER);
	}



	// #[Route('/{id}', name: 'user_app_commande_show', methods: ['GET'])]
	// public function show(Commande $commande): Response
	// {
	// 	return $this->render('commande/show.html.twig', [
	// 		'commande' => $commande,
	// 	]);
	// }

}
