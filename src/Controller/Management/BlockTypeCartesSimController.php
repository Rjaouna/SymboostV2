<?php

namespace App\Controller\Management;

use App\Repository\CarteSimRepository;
use App\Repository\ChapeletCodeFormatRepository;
use App\Repository\CommandeRepository;
use App\Repository\SimTypeRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
#[Route('/stock/cartes/sim')]
final class BlockTypeCartesSimController extends AbstractController
{
	#[Route(name: 'app_carte_sim_types_block_index', methods: ['GET'])]
	public function index(
		CarteSimRepository $carteSimRepository,
		CommandeRepository $commandeRepository,
		ChapeletCodeFormatRepository $codeFormatRepository,
        SimTypeRepository $typeRepository,
	): Response
	{
		// Récupérer toutes les commandes filtrées selon des critères
		$commandes = $commandeRepository->findBy(['status' => ['en_attente', 'en_cours']], ['id' => 'ASC']);

		// Initialiser un tableau pour stocker les résultats par type de carte
		$quantitesRestantes = [];

		foreach ($commandes as $commande) {
            foreach ($commande->getPreparationLines() as $line) {
                $label = $line['type']->getNom();
                $quantitesRestantes[$label] = ($quantitesRestantes[$label] ?? 0) + $line['remaining'];
            }
		}

		$formats = $codeFormatRepository->findBy([], ['prefixe' => 'ASC']);
		usort($formats, static fn ($left, $right): int => strlen((string) $right->getPrefixe()) <=> strlen((string) $left->getPrefixe()));
		$stockByFormat = [];

		foreach ($carteSimRepository->summarizeByTypeAndChapelet() as $stock) {
			$code = (string) ($stock['chapeletCode'] ?? '');
			$format = null;
			foreach ($formats as $candidate) {
				if (str_starts_with($code, (string) $candidate->getPrefixe())) {
					$format = $candidate;
					break;
				}
			}

			$prefix = $format?->getPrefixe() ?? 'NON_CLASSÉ';
			if (!isset($stockByFormat[$prefix])) {
				$stockByFormat[$prefix] = [
					'prefix' => $prefix,
					'label' => $format?->getNom() ?? 'Sans format déclaré',
					'types' => [],
					'availableCount' => 0,
					'reservedCount' => 0,
					'chapelets' => 0,
					'reservedChapelets' => 0,
				];
			}

			$typeKey = (string) $stock['typeId'];
			if (!isset($stockByFormat[$prefix]['types'][$typeKey])) {
				$stockByFormat[$prefix]['types'][$typeKey] = [
					'id' => $stock['typeId'] ? (int) $stock['typeId'] : null,
					'name' => $stock['typeName'] ?? 'Type non renseigné',
					'code' => $stock['typeCode'] ?? '',
					'availableCount' => 0,
					'reservedCount' => 0,
					'chapelets' => 0,
					'reservedChapelets' => 0,
				];
			}

			$totalCount = (int) $stock['cardCount'];
			$reservedCount = (int) $stock['reservedCount'];
			$availableCount = $totalCount - $reservedCount;
			$isReservedChapelet = (bool) ($stock['chapeletReserved'] ?? false);

			$stockByFormat[$prefix]['types'][$typeKey]['availableCount'] += $availableCount;
			$stockByFormat[$prefix]['types'][$typeKey]['reservedCount'] += $reservedCount;
			$stockByFormat[$prefix]['types'][$typeKey]['chapelets'] += $code !== '' ? 1 : 0;
			$stockByFormat[$prefix]['types'][$typeKey]['reservedChapelets'] += $isReservedChapelet ? 1 : 0;
			$stockByFormat[$prefix]['availableCount'] += $availableCount;
			$stockByFormat[$prefix]['reservedCount'] += $reservedCount;
			$stockByFormat[$prefix]['chapelets'] += $code !== '' ? 1 : 0;
			$stockByFormat[$prefix]['reservedChapelets'] += $isReservedChapelet ? 1 : 0;
		}

        $positions = array_flip(array_map(static fn ($type) => $type->getId(), $typeRepository->findInDisplayOrder()));
        foreach ($stockByFormat as &$format) {
            uasort($format['types'], static fn ($a, $b) => ($positions[$a['id']] ?? PHP_INT_MAX) <=> ($positions[$b['id']] ?? PHP_INT_MAX));
        }
        unset($format);
        // Passer les données au template
		return $this->render('carte_sim/_block_sim_type.html.twig', [
			'stock_by_format' => $stockByFormat,
			'quantitesRestantes' => $quantitesRestantes
		]);
	}
}
