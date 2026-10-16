<?php

namespace App\Controller;

use App\Entity\SurpriseCampaign;
use App\Repository\SimTypeRepository;
use App\Repository\SurpriseCampaignRepository;
use App\Repository\SurpriseWinRepository;
use App\Repository\UserRepository;
use App\Service\SurpriseCampaignConfiguration;
use App\Service\SurpriseCampaignStatistics;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

#[IsGranted('ROLE_ADMIN')]
#[Route('/admin/cadeaux', name: 'surprise_admin_')]
final class SurpriseCampaignController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly SurpriseCampaignConfiguration $configuration,
        #[Autowire('%surprise_gifts_enabled%')] private readonly bool $giftsEnabled,
    ) {}

    #[Route('', name: 'index', methods: ['GET'])]
    public function index(SurpriseCampaignRepository $campaigns): Response
    {
        return $this->render('surprise/admin/index.html.twig', ['campaigns' => $campaigns->findBy([], ['createdAt' => 'DESC'])]);
    }

    #[Route('/nouvelle', name: 'new', methods: ['GET'])]
    public function new(SimTypeRepository $types, UserRepository $users): Response
    {
        return $this->wizardResponse(new SurpriseCampaign(), 1, $types, $users);
    }

    #[Route('/brouillon', name: 'create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        if (!$this->validToken($request)) { return $this->csrfError(); }
        try {
            $campaign = new SurpriseCampaign();
            $this->configuration->saveStep($campaign, 1, $request->request->all());
            $this->entityManager->persist($campaign);
            $this->entityManager->flush();
            return $this->saved($campaign, 1);
        } catch (\DomainException $error) { return $this->error($error); }
    }

    #[Route('/{id}/etape/{step}', name: 'step', requirements: ['id' => '\d+', 'step' => '[1-5]'], methods: ['GET'])]
    public function step(SurpriseCampaign $campaign, int $step, SimTypeRepository $types, UserRepository $users): Response
    {
        if (!in_array($campaign->effectiveStatus(), ['draft', 'paused', 'scheduled'], true)) {
            return $this->redirectToRoute('surprise_admin_show', ['id' => $campaign->getId()]);
        }
        if ($step > $campaign->getCompletedStep() + 1) {
            return $this->redirectToRoute('surprise_admin_step', ['id' => $campaign->getId(), 'step' => min(5, $campaign->getCompletedStep() + 1)]);
        }
        return $this->wizardResponse($campaign, $step, $types, $users);
    }

    #[Route('/{id}/enregistrer/{step}', name: 'save', requirements: ['id' => '\d+', 'step' => '[1-4]'], methods: ['POST'])]
    public function save(Request $request, SurpriseCampaign $campaign, int $step): JsonResponse
    {
        if (!$this->validToken($request)) { return $this->csrfError(); }
        try {
            $this->entityManager->getConnection()->transactional(function () use ($request, $campaign, $step): void {
                $this->entityManager->refresh($campaign, LockMode::PESSIMISTIC_WRITE);
                if ($request->request->getInt('revision') !== $campaign->getRevision()) { throw new \DomainException('Cette campagne a été modifiée dans un autre écran. Actualisez la page avant de continuer.'); }
                $this->configuration->saveStep($campaign, $step, $request->request->all());
                $this->entityManager->flush();
            });
            return $this->saved($campaign, $step);
        } catch (\DomainException $error) { return $this->error($error); }
    }

    #[Route('/{id}', name: 'show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(Request $request, SurpriseCampaign $campaign, SurpriseCampaignStatistics $statistics, SurpriseWinRepository $wins): Response
    {
        $page = max(1, $request->query->getInt('page', 1));
        return $this->render('surprise/admin/show.html.twig', ['campaign' => $campaign, 'stats' => $statistics->forCampaign($campaign), 'wins' => $wins->history(campaign: $campaign, offset: ($page - 1) * 50), 'page' => $page, 'total' => $wins->count(['campaign' => $campaign])]);
    }

    #[Route('/gagnants', name: 'winners', methods: ['GET'])]
    public function winners(Request $request, SurpriseWinRepository $wins): Response
    {
        $page = max(1, $request->query->getInt('page', 1));
        return $this->render('surprise/history.html.twig', ['wins' => $wins->history(offset: ($page - 1) * 50), 'page' => $page, 'total' => $wins->count([]), 'admin' => true]);
    }

    #[Route('/{id}/action/{action}', name: 'action', requirements: ['id' => '\d+', 'action' => 'activate|pause|resume|end'], methods: ['POST'])]
    public function action(Request $request, SurpriseCampaign $campaign, string $action): JsonResponse
    {
        if (!$this->validToken($request)) { return $this->csrfError(); }
        if (!$this->giftsEnabled && in_array($action, ['activate', 'resume'], true)) {
            return $this->json(['success' => false, 'message' => 'Les cadeaux surprises sont temporairement indisponibles.'], 409);
        }
        if ($action === 'activate' && $request->request->get('confirmed') !== '1') {
            return $this->json(['success' => false, 'message' => 'Confirmez la programmation avant de lancer la campagne.'], 422);
        }
        try {
            $this->entityManager->getConnection()->transactional(function () use ($request, $campaign, $action): void {
                $this->entityManager->refresh($campaign, LockMode::PESSIMISTIC_WRITE);
                if ($action === 'activate' && $request->request->getInt('revision') !== $campaign->getRevision()) { throw new \DomainException('Cette campagne a été modifiée. Actualisez le récapitulatif avant de la lancer.'); }
                $status = $campaign->effectiveStatus();
                if (in_array($status, ['ended', 'exhausted'], true)) { throw new \DomainException('Cette campagne est terminée et ne peut plus être modifiée.'); }
                if ($action === 'pause') {
                    if (!in_array($status, ['active', 'scheduled'], true)) { throw new \DomainException('Seule une campagne active ou programmée peut être suspendue.'); }
                    $campaign->setStatus('paused');
                } elseif ($action === 'end') {
                    $campaign->setStatus('ended');
                } else {
                    if ($action === 'resume' && $status !== 'paused') { throw new \DomainException('Cette campagne n’est pas suspendue.'); }
                    if ($action === 'activate' && !in_array($status, ['draft', 'paused', 'scheduled'], true)) { throw new \DomainException('Cette campagne est déjà active.'); }
                    $this->configuration->validateActivation($campaign, new \DateTimeImmutable('now', new \DateTimeZone('UTC')));
                    if ($campaign->getUnitPriceCents() === null) {
                        $price = str_replace(',', '.', trim((string) $campaign->getSimType()?->getPrix()));
                        if (!preg_match('/^\d{1,7}(?:\.\d{1,2})?$/D', $price) || (float) $price <= 0) { throw new \DomainException('Configurez un prix catalogue HT positif pour le type de SIM sélectionné.'); }
                        $campaign->setUnitPriceCents((int) round((float) $price * 100));
                    }
                    $campaign->setStatus('live');
                }
                $campaign->touch();
                $this->entityManager->flush();
            });
            $messages = ['pause' => 'Campagne suspendue.', 'end' => 'Campagne terminée.', 'resume' => 'Campagne relancée.', 'activate' => $campaign->effectiveStatus() === 'scheduled' ? 'Campagne programmée.' : 'Campagne activée.'];
            return $this->json(['success' => true, 'message' => $messages[$action], 'url' => $this->generateUrl('surprise_admin_show', ['id' => $campaign->getId()])]);
        } catch (\DomainException $error) { return $this->error($error); }
    }

    private function wizardResponse(SurpriseCampaign $campaign, int $step, SimTypeRepository $types, UserRepository $users): Response
    {
        return $this->render('surprise/admin/wizard.html.twig', ['campaign' => $campaign, 'step' => $step, 'gifts_enabled' => $this->giftsEnabled, 'sim_types' => $types->findBy([], ['nom' => 'ASC']), 'resellers' => $users->findBy(['type' => 'Revendeur', 'isVerified' => true], ['nomSociete' => 'ASC'])]);
    }

    private function saved(SurpriseCampaign $campaign, int $step): JsonResponse
    {
        return $this->json(['success' => true, 'message' => 'Brouillon enregistré.', 'revision' => $campaign->getRevision(), 'currentUrl' => $this->generateUrl('surprise_admin_step', ['id' => $campaign->getId(), 'step' => $step]), 'url' => $this->generateUrl('surprise_admin_step', ['id' => $campaign->getId(), 'step' => $step + 1])]);
    }
    private function validToken(Request $request): bool { return $this->isCsrfTokenValid('surprise_campaign', (string) $request->headers->get('X-CSRF-TOKEN', $request->request->get('_token', ''))); }
    private function csrfError(): JsonResponse { return $this->json(['success' => false, 'message' => 'Votre session a expiré. Actualisez la page avant de réessayer.'], 403); }
    private function error(\DomainException $error): JsonResponse { return $this->json(['success' => false, 'message' => $error->getMessage()], 422); }
}
