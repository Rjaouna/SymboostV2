<?php

namespace App\Controller;

use App\Entity\Zone;
use App\Form\ZoneType;
use App\Repository\ZoneRepository;
use App\Repository\TourneeRepository;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use App\Service\CodeGenerator;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use App\Service\TourneeOverview;
use App\Entity\User;

#[IsGranted('ROLE_ADMIN')]
#[Route('/zone')]
class ZoneController extends AbstractController
{
	#[Route('/', name: 'zone_index', methods: ['GET'])]
	public function index(Request $request, TourneeOverview $overview): Response
	{
		$zones = $overview->zones();
		$query = mb_strtolower(mb_substr(trim($request->query->getString('q')), 0, 100));
		$status = $request->query->getString('status');
		$filtered = array_values(array_filter($zones, static fn ($z) => ($query === '' || str_contains(mb_strtolower($z['nom'].' '.$z['description'].' '.$z['code']), $query)) && ($status !== 'active' || $z['tour'] !== null) && ($status !== 'free' || $z['tour'] === null)));
		return $this->render('zone/index.html.twig', [
			'zones' => $filtered, 'zone_total' => count($zones), 'reseller_total' => array_sum(array_column($zones, 'resellers')),
			'active_total' => count(array_filter($zones, static fn ($z) => $z['tour'] !== null)), 'q' => $request->query->getString('q'), 'status' => $status, 'tour_metrics' => $overview->metrics(),
		]);
	}

    #[Route('/{id}', name: 'zone_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(Zone $zone, Request $request, EntityManagerInterface $manager, TourneeRepository $tourneeRepository): Response
    {
        $search = mb_substr(trim($request->query->getString('q')), 0, 100);
        $query = $manager->createQueryBuilder()->select('u')->from(User::class, 'u')->where("u.codeZone = :zone AND u.type = 'Revendeur'")->setParameter('zone', $zone)->orderBy('u.nomSociete', 'ASC')->addOrderBy('u.id', 'ASC');
        if ($search !== '') $query->andWhere('LOWER(u.nomSociete) LIKE :q OR LOWER(u.nomResponsable) LIKE :q OR u.codeClient LIKE :q')->setParameter('q', '%'.mb_strtolower($search).'%');
        $total = (int) (clone $query)->select('COUNT(u.id)')->resetDQLPart('orderBy')->getQuery()->getSingleScalarResult();
        $pages = max(1, (int) ceil($total / 20)); $page = max(1, min($pages, $request->query->getInt('page', 1)));
        return $this->render('zone/show.html.twig', [
            'zone' => $zone,
            'clients' => $query->setFirstResult(($page-1)*20)->setMaxResults(20)->getQuery()->getResult(),
            'total' => $total,
            'assigned_count' => $manager->getRepository(User::class)->count(['codeZone' => $zone]),
            'tour_history_count' => $tourneeRepository->count(['zone' => $zone]),
            'pages' => $pages,
            'page' => $page,
            'q' => $search,
        ]);
    }

    #[Route('/{id}/delete', name: 'zone_delete', requirements: ['id' => '\\d+'], methods: ['POST'])]
    public function delete(Zone $zone, Request $request, EntityManagerInterface $manager, TourneeRepository $tourneeRepository): Response
    {
        if (!$this->isCsrfTokenValid('delete-zone-'.$zone->getId(), $request->request->get('_token'))) {
            $this->addFlash('error', 'La demande de suppression a expiré. Actualisez la page puis réessayez.');
            return $this->redirectToRoute('zone_index', [], Response::HTTP_SEE_OTHER);
        }

        $connection = $manager->getConnection();
        $connection->beginTransaction();

        try {
            // Keep every tour record: the zone remains protected while it is referenced by tour history.
            if ($tourneeRepository->count(['zone' => $zone]) > 0) {
                $connection->rollBack();
                $this->addFlash('error', 'Cette zone est liée à une ou plusieurs tournées. Leur historique doit être conservé, la zone ne peut donc pas être supprimée.');
                return $this->redirectToRoute('zone_index', [], Response::HTTP_SEE_OTHER);
            }

            $users = $manager->getRepository(User::class)->findBy(['codeZone' => $zone]);
            foreach ($users as $user) {
                $user->setCodeZone(null);
            }

            $zoneName = $zone->getNom();
            $resellerCount = count(array_filter($users, static fn (User $user): bool => $user->getType() === 'Revendeur'));
            $manager->remove($zone);
            $manager->flush();
            $connection->commit();

            $this->addFlash('success', $resellerCount > 0
                ? sprintf('La zone « %s » a été supprimée. Les %d revendeur%s sont conservés dans l’application sans rattachement à cette zone.', $zoneName, $resellerCount, $resellerCount > 1 ? 's' : '')
                : sprintf('La zone « %s » a été supprimée.', $zoneName));
        } catch (ForeignKeyConstraintViolationException) {
            if ($connection->isTransactionActive()) $connection->rollBack();
            $this->addFlash('error', 'La zone est encore utilisée par des données de l’application et ne peut pas être supprimée.');
        } catch (\Throwable $error) {
            if ($connection->isTransactionActive()) $connection->rollBack();
            throw $error;
        }

        return $this->redirectToRoute('zone_index', [], Response::HTTP_SEE_OTHER);
    }

	#[Route('/new', name: 'zone_new', methods: ['GET', 'POST'])]
	public function new(Request $request, EntityManagerInterface $entityManager, ZoneRepository $zoneRepository): Response
	{
		$zone = new Zone();
		$form = $this->createForm(ZoneType::class, $zone);
		$form->handleRequest($request);

		if ($form->isSubmitted() && $form->isValid()) {
			// Générer un code unique
			$uniqueCode = $this->generateUniqueCode($zoneRepository);
			$zone->setCodeZone($uniqueCode);

			try {
				$entityManager->persist($zone);
				$entityManager->flush();

				$this->addFlash('success', 'La zone a été créée avec succès avec le code ' . $uniqueCode . '.');

				return $this->redirectToRoute('zone_index', [], Response::HTTP_SEE_OTHER);
			} catch (UniqueConstraintViolationException $e) {
				// Si le code est déjà utilisé, génère un nouveau code et réessaie
				$this->addFlash('danger', 'Erreur lors de la création de la zone. Veuillez réessayer.');

				// Optionnel : Log l'erreur pour le débogage
				// $this->logger->error('Erreur de contrainte unique: ' . $e->getMessage());

				return $this->redirectToRoute('zone_new');
			}
		}


		return $this->render('zone/new.html.twig', [
			'zone' => $zone,
			'form' => $form->createView(),
		], new Response(status: $form->isSubmitted() ? 422 : 200));
	}

	#[Route('/{id}/edit', name: 'zone_edit', methods: ['GET', 'POST'])]
	public function edit(Request $request, Zone $zone, EntityManagerInterface $entityManager): Response
	{
		// Créer le formulaire en liant l'entité Zone existante
		$form = $this->createForm(ZoneType::class, $zone);
		$form->handleRequest($request);

		// Vérifier si le formulaire a été soumis et est valide
		if ($form->isSubmitted() && $form->isValid()) {
			// Persist les modifications apportées à l'entité Zone
			$entityManager->flush();

			// Ajouter un message flash de succès
			$this->addFlash('success', 'La zone a été mise à jour avec succès.');

			// Rediriger vers la page de liste des zones ou une autre page appropriée
			return $this->redirectToRoute('zone_index', [], 303);
		}

		// Rendre le formulaire d'édition
		return $this->render('zone/edit.html.twig', [
			'zone' => $zone,
			'form' => $form->createView(),
		], new Response(status: $form->isSubmitted() ? 422 : 200));
	}
	private function generateUniqueCode(ZoneRepository $zoneRepository): string
	{
		do {
			// Génère un nombre aléatoire à 6 chiffres avec des zéros initiaux si nécessaire
			$randomNumber = str_pad(random_int(0, 999999), 6, '0', STR_PAD_LEFT);
			$code = 'Zone_code_' . $randomNumber;
			// Vérifie si le code existe déjà
			$existingZone = $zoneRepository->findOneBy(['codeZone' => $code]);
		} while ($existingZone !== null);

		return $code;
	}
}
