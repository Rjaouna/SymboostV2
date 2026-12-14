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

    #[Route('/{id}/delete', name: 'zone_delete_preview', requirements: ['id' => '\\d+'], methods: ['GET'])]
    public function deletePreview(Zone $zone, EntityManagerInterface $manager, ZoneRepository $zoneRepository): Response
    {
        return $this->renderZoneDeletePreview($zone, $manager, $zoneRepository);
    }

    #[Route('/{id}/delete', name: 'zone_delete', requirements: ['id' => '\\d+'], methods: ['POST'])]
    public function delete(Zone $zone, Request $request, EntityManagerInterface $manager, ZoneRepository $zoneRepository): Response
    {
        $targetZoneId = $request->request->getInt('target_zone_id');
        if (!$this->isCsrfTokenValid('delete-zone-'.$zone->getId(), $request->request->get('_token'))) {
            return $this->renderZoneDeletePreview($zone, $manager, $zoneRepository, 'La demande a expiré. Vérifiez les informations puis réessayez.', Response::HTTP_FORBIDDEN, $targetZoneId);
        }

        $connection = $manager->getConnection();
        $connection->beginTransaction();

        try {
            $zoneId = (int) $zone->getId();
            $lockIds = [$zoneId];
            if ($targetZoneId > 0 && $targetZoneId !== $zoneId) $lockIds[] = $targetZoneId;
            sort($lockIds);
            $placeholders = implode(', ', array_fill(0, count($lockIds), '?'));
            $lockedZones = $connection->fetchFirstColumn("SELECT id FROM zone WHERE id IN ($placeholders) ORDER BY id FOR UPDATE", $lockIds);
            if (!in_array($zoneId, array_map('intval', $lockedZones), true)) {
                $connection->rollBack();
                throw $this->createNotFoundException('Cette zone n’existe plus.');
            }

            $assignedCount = (int) $connection->fetchOne('SELECT COUNT(*) FROM user WHERE code_zone_id = ?', [$zoneId]);
            if ($assignedCount > 0) {
                if ($targetZoneId < 1 || $targetZoneId === $zoneId || !in_array($targetZoneId, array_map('intval', $lockedZones), true)) {
                    $connection->rollBack();
                    return $this->renderZoneDeletePreview($zone, $manager, $zoneRepository, 'Choisissez une autre zone existante pour y rattacher les clients avant la suppression.', Response::HTTP_UNPROCESSABLE_ENTITY, $targetZoneId);
                }

                $targetHasOpenTours = $connection->fetchOne("SELECT id FROM tournee WHERE zone_id = ? AND (status IS NULL OR status <> 'closed') ORDER BY id LIMIT 1 FOR UPDATE", [$targetZoneId]);
                if ($targetHasOpenTours !== false) {
                    $connection->rollBack();
                    return $this->renderZoneDeletePreview($zone, $manager, $zoneRepository, 'La zone de destination a une tournée ouverte. Choisissez une zone disponible ou clôturez d’abord cette tournée.', Response::HTTP_CONFLICT, $targetZoneId);
                }
            }

            $openTours = $connection->fetchFirstColumn("SELECT id FROM tournee WHERE zone_id = ? AND (status IS NULL OR status <> 'closed') ORDER BY id FOR UPDATE", [$zoneId]);
            if ($openTours !== []) {
                $connection->rollBack();
                return $this->renderZoneDeletePreview($zone, $manager, $zoneRepository, 'Cette zone a encore une tournée ouverte. Clôturez ou annulez-la avant de supprimer la zone.', Response::HTTP_CONFLICT, $targetZoneId);
            }

            $tourCount = (int) $connection->fetchOne('SELECT COUNT(*) FROM tournee WHERE zone_id = ?', [$zoneId]);
            $clientCount = $assignedCount;
            $zoneName = (string) $connection->fetchOne('SELECT nom FROM zone WHERE id = ?', [$zoneId]);

            // Move every account attached to the zone before removing it.
            if ($clientCount > 0) {
                $connection->executeStatement('UPDATE user SET code_zone_id = ? WHERE code_zone_id = ?', [$targetZoneId, $zoneId]);
            }

            // Preserve sales and invoices, but remove their reference to the tours being purged.
            $connection->executeStatement('UPDATE commande SET field_tour_id = NULL WHERE field_tour_id IN (SELECT id FROM tournee WHERE zone_id = ?)', [$zoneId]);
            $connection->executeStatement('UPDATE user SET tournee_id = NULL WHERE tournee_id IN (SELECT id FROM tournee WHERE zone_id = ?)', [$zoneId]);

            if ($connection->createSchemaManager()->tablesExist(['tournee_client_history'])) {
                $connection->executeStatement('DELETE FROM tournee_client_history WHERE tournee_id IN (SELECT id FROM tournee WHERE zone_id = ?)', [$zoneId]);
            }
            $connection->executeStatement('DELETE FROM tournee WHERE zone_id = ?', [$zoneId]);

            $manager->remove($zone);
            $manager->flush();
            $connection->commit();

            $accountSummary = $clientCount === 1 ? '1 compte a été transféré' : $clientCount.' comptes ont été transférés';
            $tourSummary = $tourCount === 1 ? '1 tournée et son historique ont été supprimés' : $tourCount.' tournées et leur historique ont été supprimés';
            $this->addFlash('success', sprintf('La zone « %s » a été supprimée. %s ; %s. Les ventes et factures sont conservées.', $zoneName, $accountSummary, $tourSummary));
        } catch (ForeignKeyConstraintViolationException) {
            if ($connection->isTransactionActive()) $connection->rollBack();
            return $this->renderZoneDeletePreview($zone, $manager, $zoneRepository, 'La suppression a été bloquée par une autre donnée liée. Aucune modification n’a été conservée.', Response::HTTP_CONFLICT, $targetZoneId);
        } catch (\Throwable $error) {
            if ($connection->isTransactionActive()) $connection->rollBack();
            throw $error;
        }

        return $this->redirectToRoute('zone_index', [], Response::HTTP_SEE_OTHER);
    }

    private function renderZoneDeletePreview(Zone $zone, EntityManagerInterface $manager, ZoneRepository $zoneRepository, ?string $error = null, int $status = Response::HTTP_OK, int $selectedTargetId = 0): Response
    {
        $connection = $manager->getConnection();
        $zoneId = (int) $zone->getId();
        $activeDestinationIds = array_map('intval', $connection->fetchFirstColumn("SELECT DISTINCT zone_id FROM tournee WHERE (status IS NULL OR status <> 'closed')"));
        $targetZones = array_values(array_filter(
            $zoneRepository->findBy([], ['nom' => 'ASC']),
            static fn (Zone $target): bool => $target->getId() !== $zoneId && !in_array($target->getId(), $activeDestinationIds, true),
        ));
        $openTours = $connection->fetchAllAssociative("SELECT id, completed FROM tournee WHERE zone_id = ? AND (status IS NULL OR status <> 'closed') ORDER BY id", [$zoneId]);

        return $this->render('zone/delete.html.twig', [
            'zone' => $zone,
            'assigned_count' => (int) $connection->fetchOne('SELECT COUNT(*) FROM user WHERE code_zone_id = ?', [$zoneId]),
            'tour_count' => (int) $connection->fetchOne('SELECT COUNT(*) FROM tournee WHERE zone_id = ?', [$zoneId]),
            'open_tours' => $openTours,
            'target_zones' => $targetZones,
            'selected_target_id' => $selectedTargetId,
            'delete_error' => $error,
        ], new Response(status: $status));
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
