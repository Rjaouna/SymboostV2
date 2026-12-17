<?php

namespace App\Controller;

use App\Entity\Bonus;
use App\Service\BonusGrantService;
use App\Service\BonusLedger;
use App\Logging\EmailFailureLogger;
use Symfony\Component\Form\FormError;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use App\Form\BonusType;
use Symfony\Component\Mime\Email;
use App\Repository\BonusRepository;
use Symfony\Component\HttpFoundation\Request;
use App\Email\ManagedMailer;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;




#[IsGranted('ROLE_ADMIN')]
#[Route('/management/bonus')]
final class BonusController extends AbstractController
{
    #[Route('/', name: 'app_bonus_index', methods: ['GET'])]
    public function index(BonusRepository $bonusRepository): Response
    {
        return $this->render('bonus/index.html.twig', [
            'bonuses' => $bonusRepository->findAllWithResellers(),
        ]);
    }

    #[Route('/new', name: 'app_bonus_new', methods: ['GET', 'POST'])]
    public function new(Request $request, ManagedMailer $mailer, \Twig\Environment $twig, BonusGrantService $grants, EmailFailureLogger $emailFailures): Response
    {
        $bonu = new Bonus();
        $form = $this->createForm(BonusType::class, $bonu);
        $form->handleRequest($request);


        if ($form->isSubmitted() && $form->isValid()) {
            try { $grants->grant($bonu); }
            catch (\DomainException $error) {
                $form->addError(new FormError($error->getMessage()));
                return $this->render('bonus/new.html.twig', ['bonu' => $bonu, 'form' => $form], new Response(status: 422));
            }
            $user = $bonu->getUser();
            try {
                $emailContent = $twig->render('emails/bonus/index.html.twig', [
                    'user' => $user, 'bonu' => $bonu, 'bonusDate' => $bonu->getCreatedAt(),
                    'clientDashboardUrl' => $this->generateUrl('app_user_Bonus_Controller', [], UrlGeneratorInterface::ABSOLUTE_URL),
                ]);
                $mailer->send('bonus.granted', (new Email())->from('service@sym-boost.com')->to($user->getEmail())->subject('Bonus info')->html($emailContent), [
                    'nom' => $user->getNomResponsable(), 'montant' => $bonu->getValeur(), 'date' => $bonu->getCreatedAt()->format('d/m/Y'),
                    'total' => $user->getTotalBonus(), 'lien' => $this->generateUrl('app_user_Bonus_Controller', [], UrlGeneratorInterface::ABSOLUTE_URL),
                ]);
            } catch (\Throwable $error) {
                $emailFailures->logFailure('bonus_grant', $user, 'emails/bonus/index.html.twig', $error);
                $this->addFlash('warning', 'Le bonus a été attribué. La notification n’a pas pu être envoyée.');
            }
            $this->addFlash('success', 'Le bonus a été attribué au revendeur.');
            return $this->redirectToRoute('app_bonus_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('bonus/new.html.twig', [
            'bonu' => $bonu,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_bonus_show', methods: ['GET'])]
    public function show(Bonus $bonu): Response
    {
        return $this->render('bonus/show.html.twig', [
            'bonu' => $bonu,
        ]);
    }

    #[Route('/{id}', name: 'app_bonus_delete', methods: ['POST'])]
    public function delete(Request $request, Bonus $bonu, BonusLedger $ledger): Response
    {
        if (!$this->isCsrfTokenValid('delete' . $bonu->getId(), $request->getPayload()->getString('_token'))) {
            return $this->deleteResponse($request, false, 'Le jeton de sécurité a expiré.', Response::HTTP_FORBIDDEN);
        }

        try { $cancelled = $ledger->cancel($bonu, $this->getUser()); }
        catch (\DomainException $error) { return $this->deleteResponse($request, false, $error->getMessage(), Response::HTTP_CONFLICT); }
        return $this->deleteResponse($request, true, $cancelled ? 'Le bonus a été annulé et son montant retiré du solde du revendeur.' : 'Ce bonus est déjà annulé. Le solde n’a pas été débité une seconde fois.');
    }

    private function deleteResponse(Request $request, bool $success, string $message, int $status = Response::HTTP_OK): Response
    {
        if ($request->isXmlHttpRequest()) {
            return $this->json(['success' => $success, 'message' => $message], $status);
        }

        $this->addFlash($success ? 'success' : 'warning', $message);
        return $this->redirectToRoute('app_bonus_index', [], Response::HTTP_SEE_OTHER);
    }
}
