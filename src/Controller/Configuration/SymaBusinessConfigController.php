<?php

namespace App\Controller\Configuration;

use App\Entity\SymaBusinessConfig;
use App\Exception\CompanyLookupException;
use App\Exception\CompanyLookupUnavailableException;
use App\Form\SymaBusinessConfigType;
use App\Repository\SymaBusinessConfigRepository;
use App\Service\BrandLogoUploader;
use App\Service\CompanyLookupService;
use App\Service\DatabaseResetPolicy;
use App\Service\DatabaseResetCatalog;
use App\Service\InvoiceNumberingService;
use App\Service\SimTypeCatalogImporter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\Exception\FileException;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;


#[IsGranted('ROLE_ADMIN')]
#[Route('/syma/business/config')]
final class SymaBusinessConfigController extends AbstractController
{
    public function __construct(private readonly BrandLogoUploader $logoUploader)
    {
    }

    #[Route('/', name: 'app_syma_business_config_index', methods: ['GET'])]
    public function index(
        SymaBusinessConfigRepository $symaBusinessConfigRepository,
        DatabaseResetPolicy $databaseResetPolicy,
    ): Response
    {
        return $this->render('syma_business_config/index.html.twig', [
            'syma_business_configs' => $symaBusinessConfigRepository->findAll(),
            'database_reset_available' => $databaseResetPolicy->isEnabled(),
            'database_reset_groups' => DatabaseResetCatalog::groups(),
            'database_reset_defaults' => DatabaseResetCatalog::defaults(),
        ]);
    }

    #[Route('/new', name: 'app_syma_business_config_new', methods: ['GET', 'POST'])]
    public function new(
        Request $request,
        EntityManagerInterface $entityManager,
        InvoiceNumberingService $invoiceNumbering,
    ): Response
    {
        $symaBusinessConfig = new SymaBusinessConfig();
        $form = $this->createForm(SymaBusinessConfigType::class, $symaBusinessConfig);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $invoiceNumbering->validateConfiguration($symaBusinessConfig);
            } catch (\InvalidArgumentException $exception) {
                $form->addError(new FormError($exception->getMessage()));
            }
        }

        if ($form->isSubmitted() && $form->isValid() && $this->storeLogo($form, $symaBusinessConfig)) {
            $entityManager->persist($symaBusinessConfig);
            $entityManager->flush();

            return $this->redirectToRoute('app_syma_business', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('syma_business_config/new.html.twig', [
            'syma_business_config' => $symaBusinessConfig,
            'form' => $form,
        ]);
    }

    #[Route('/lookup-company', name: 'app_syma_business_config_lookup_company', methods: ['GET'])]
    public function lookupCompany(Request $request, CompanyLookupService $companyLookup): JsonResponse
    {
        try {
            $company = $companyLookup->lookupBySiret($request->query->getString('siret'));
        } catch (CompanyLookupUnavailableException $exception) {
            return $this->json(['error' => $exception->getMessage()], Response::HTTP_SERVICE_UNAVAILABLE);
        } catch (CompanyLookupException $exception) {
            return $this->json(['error' => $exception->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $locality = trim(sprintf('%s %s', $company->postalCode, $company->city));
        $address = implode(', ', array_filter([$company->address, $locality, $company->country]));

        return $this->json([
            'company' => $company->legalName,
            'fields' => [
                'raisonSociale' => $company->legalName,
                'numeroDeRegistre' => $company->siren,
                'formeJuridique' => $company->legalForm,
                'codeApeNaf' => $company->activityCode,
                'numeroDeTvaIntracommunautaire' => $company->vatNumber,
                'numeroSiret' => $company->siret,
                'adresse' => $address,
            ],
        ]);
    }

    #[Route('/{id}', name: 'app_syma_business_config_show', methods: ['GET'])]
    public function show(SymaBusinessConfig $symaBusinessConfig): Response
    {
        return $this->render('syma_business_config/show.html.twig', [
            'syma_business_config' => $symaBusinessConfig,
        ]);
    }

    #[Route('/{id}/edit', name: 'app_syma_business_config_edit', methods: ['GET', 'POST'])]
    public function edit(
        Request $request,
        SymaBusinessConfig $symaBusinessConfig,
        EntityManagerInterface $entityManager,
        DatabaseResetPolicy $databaseResetPolicy,
        InvoiceNumberingService $invoiceNumbering,
    ): Response
    {
        $form = $this->createForm(SymaBusinessConfigType::class, $symaBusinessConfig);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $invoiceNumbering->validateConfiguration($symaBusinessConfig);
            } catch (\InvalidArgumentException $exception) {
                $form->addError(new FormError($exception->getMessage()));
            }
        }

        if ($form->isSubmitted() && $form->isValid() && $this->storeLogo($form, $symaBusinessConfig)) {
            $entityManager->flush();

            return $this->redirectToRoute('app_syma_business_config_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('syma_business_config/edit.html.twig', [
            'syma_business_config' => $symaBusinessConfig,
            'form' => $form,
            'database_reset_available' => $databaseResetPolicy->isEnabled(),
            'database_reset_groups' => DatabaseResetCatalog::groups(),
            'database_reset_defaults' => DatabaseResetCatalog::defaults(),
        ]);
    }

    #[Route(
        '/{id}/sim-types/import',
        name: 'app_syma_business_config_import_sim_types',
        methods: ['POST'],
        requirements: ['id' => '\\d+']
    )]
    public function importSimTypes(
        Request $request,
        int $id,
        SimTypeCatalogImporter $simTypeCatalogImporter
    ): Response {
        if (!$this->isCsrfTokenValid(
            'import_sim_types_' . $id,
            $request->getPayload()->getString('_token')
        )) {
            $this->addFlash('danger', 'La demande d’import a expiré. Veuillez réessayer.');

            return $this->redirectToRoute('app_syma_business_config_edit', [
                'id' => $id,
            ]);
        }

        $result = $simTypeCatalogImporter->importMissing();
        $createdCount = count($result['created']);

        if (0 === $createdCount) {
            $this->addFlash('info', 'Les cinq types de cartes SIM sont déjà présents. Aucun type n’a été modifié.');
        } else {
            $this->addFlash('success', sprintf(
                '%d type%s ajouté%s : %s. Les types existants ont été conservés sans modification.',
                $createdCount,
                $createdCount > 1 ? 's' : '',
                $createdCount > 1 ? 's' : '',
                implode(', ', $result['created'])
            ));
        }

        return $this->redirectToRoute('app_syma_business_config_edit', [
            'id' => $id,
        ]);
    }

    #[Route('/{id}', name: 'app_syma_business_config_delete', methods: ['POST'])]
    public function delete(Request $request, SymaBusinessConfig $symaBusinessConfig, EntityManagerInterface $entityManager): Response
    {
        if ($this->isCsrfTokenValid('delete' . $symaBusinessConfig->getId(), $request->getPayload()->getString('_token'))) {
            $entityManager->remove($symaBusinessConfig);
            $entityManager->flush();
        }

        return $this->redirectToRoute('app_syma_business_config_index', [], Response::HTTP_SEE_OTHER);
    }

    private function storeLogo(
        FormInterface $form,
        SymaBusinessConfig $config
    ): bool {
        $logoFile = $form->get('logoFile')->getData();

        if (!$logoFile instanceof UploadedFile) {
            return true;
        }

        try {
            $config->setLogoFilename($this->logoUploader->upload($logoFile));
        } catch (FileException) {
            $form->get('logoFile')->addError(new FormError(
                'Le logo n\'a pas pu être enregistré. Veuillez réessayer.'
            ));

            return false;
        }

        return true;
    }
}
