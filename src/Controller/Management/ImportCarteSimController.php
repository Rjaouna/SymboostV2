<?php

namespace App\Controller\Management;

use App\Form\CarteSimImportType;
use App\Service\CarteSimImportService;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
#[Route('/management/import')]
final class ImportCarteSimController extends AbstractController
{
	#[Route('/carte-sim', name: 'management_import_carte_sim', methods: ['GET', 'POST'])]
	public function import(
		Request $request,
		CarteSimImportService $importService
	): Response {
		$form = $this->createForm(CarteSimImportType::class);
		$form->handleRequest($request);

		if ($form->isSubmitted() && !$form->isValid()) {
			if ($this->expectsJson($request)) {
				return $this->json([
					'success' => false,
					'message' => 'Le fichier CSV et le type de carte sont obligatoires.',
				], Response::HTTP_UNPROCESSABLE_ENTITY);
			}
		}

		if ($form->isSubmitted() && $form->isValid()) {
			$csvFile = $form->get('csvFile')->getData();
			$simType = $form->get('simType')->getData();

			if ($csvFile) {
				$filePath = $csvFile->getRealPath();

				$result = $importService->importFromCsvWithSimType($filePath, $simType);

				if ($result->isSuccessful()) {
					$message = sprintf(
						'Importation réussie : %d carte(s) ajoutée(s) dans %d chapelet(s).',
						$result->importedCards,
						$result->createdChapelets,
					);

					if ($this->expectsJson($request)) {
						return $this->json([
							'success' => true,
							'message' => $message,
							'importedCards' => $result->importedCards,
							'createdChapelets' => $result->createdChapelets,
						], Response::HTTP_CREATED);
					}

					$this->addFlash('success', $message);
				} else {
					if ($this->expectsJson($request)) {
						return $this->json([
							'success' => false,
							'message' => 'Le fichier comporte des erreurs. Aucune carte n a ete importee.',
							'errors' => $result->errors,
						], Response::HTTP_UNPROCESSABLE_ENTITY);
					}

					foreach ($result->errors as $error) {
						$this->addFlash('error', $error);
					}
				}
			}
		}

		return $this->render('interfaces_admin/import/import.html.twig', [
			'form' => $form->createView(),
		]);
	}

	private function expectsJson(Request $request): bool
	{
		return $request->isXmlHttpRequest()
			|| str_contains((string) $request->headers->get('Accept'), 'application/json');
	}
}
