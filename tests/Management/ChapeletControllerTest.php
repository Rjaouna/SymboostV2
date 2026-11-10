<?php

namespace App\Tests\Management;

use App\Controller\Management\ChapeletController;
use App\Entity\Chapelet;
use App\Entity\ChapeletCodeFormat;
use App\Entity\SimType;
use App\Repository\CarteSimRepository;
use App\Repository\ChapeletRepository;
use App\Repository\SimTypeRepository;
use App\Service\ChapeletCodeFormatValidator;
use App\Service\ChapeletScanDetailsPresenter;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final class ChapeletControllerTest extends TestCase
{
    public function testScannerViewLoadsOnlyTheLatestTwentyBundles(): void
    {
        $simTypes = [(new SimType())->setNom('Carte Sim 5')->setCode('cartesim05')->setPrix('3.00')];
        $recentChapelets = [(new Chapelet())->setCodeChapelet('SBL12345678901')];
        $simTypeRepository = $this->createMock(SimTypeRepository::class);
        $simTypeRepository->expects(self::once())->method('findAll')->willReturn($simTypes);
        $chapeletRepository = $this->createMock(ChapeletRepository::class);
        $chapeletRepository
            ->expects(self::once())
            ->method('findBy')
            ->with([], ['createdAt' => 'DESC', 'id' => 'DESC'], 20)
            ->willReturn($recentChapelets);
        $controller = new class extends ChapeletController {
            /** @var array<string, mixed> */
            public array $renderedParameters = [];

            protected function render(string $view, array $parameters = [], ?Response $response = null): Response
            {
                TestCase::assertSame('chapelet/scan.html.twig', $view);
                $this->renderedParameters = $parameters;

                return $response ?? new Response();
            }
        };

        $response = $controller->scanChapeletView($simTypeRepository, $chapeletRepository);

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertSame($simTypes, $controller->renderedParameters['simTypes']);
        self::assertSame($recentChapelets, $controller->renderedParameters['recentChapelets']);
        self::assertSame(20, $controller->renderedParameters['recentScanLimit']);
    }

    public function testDuplicateScanNormalizesTheCodeBeforeLookup(): void
    {
        $existingChapelet = (new Chapelet())->setCodeChapelet('SBL23213131325');
        $chapeletRepository = $this->createMock(ChapeletRepository::class);
        $chapeletRepository
            ->expects(self::once())
            ->method('findOneBy')
            ->with(['codeChapelet' => 'SBL23213131325'])
            ->willReturn($existingChapelet);

        $response = $this->scanner()->scanChapelet(
            $this->jsonRequest([
                'codeChapelet' => ' sbl23213131325 ',
                'typeCarteId' => 4,
            ]),
            $chapeletRepository,
            $this->createMock(CarteSimRepository::class),
            $this->createMock(SimTypeRepository::class),
			$this->createMock(EntityManagerInterface::class),
			$this->validCodeFormatValidator(),
            new ChapeletScanDetailsPresenter(),
        );

        self::assertSame(Response::HTTP_CONFLICT, $response->getStatusCode());
        self::assertSame(
            'Ce chapelet existe déjà dans la base de données.',
            json_decode($response->getContent(), true, 512, JSON_THROW_ON_ERROR)['message'],
        );
    }

    public function testValidScanCreatesOneBundleAndFiveCards(): void
    {
        $simType = (new SimType())
            ->setNom('Carte Sim 5')
            ->setCode('cartesim05')
            ->setPrix('3.00');
        $chapeletRepository = $this->createMock(ChapeletRepository::class);
        $chapeletRepository->method('findOneBy')->willReturn(null);
        $carteSimRepository = $this->createMock(CarteSimRepository::class);
        $carteSimRepository->method('findOneBy')->willReturn(null);
        $simTypeRepository = $this->createMock(SimTypeRepository::class);
        $simTypeRepository
            ->expects(self::once())
            ->method('find')
            ->with(4)
            ->willReturn($simType);
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::exactly(6))->method('persist');
        $entityManager->expects(self::once())->method('flush');
        $entityManager->expects(self::once())->method('refresh')->with($simType, \Doctrine\DBAL\LockMode::PESSIMISTIC_READ);
        $entityManager->expects(self::once())->method('wrapInTransaction')->willReturnCallback(static function (callable $operation) use ($entityManager) {
            $result = $operation();
            $entityManager->flush();
            return $result;
        });

        $response = $this->scanner()->scanChapelet(
            $this->jsonRequest([
                'codeChapelet' => 'SBL12345678901',
                'typeCarteId' => 4,
            ]),
            $chapeletRepository,
            $carteSimRepository,
            $simTypeRepository,
			$entityManager,
			$this->validCodeFormatValidator(),
            new ChapeletScanDetailsPresenter(),
        );
        $payload = json_decode($response->getContent(), true, 512, JSON_THROW_ON_ERROR);

        self::assertSame(Response::HTTP_CREATED, $response->getStatusCode());
        self::assertSame('SBL12345678901', $payload['chapelet']['codeChapelet']);
        self::assertSame('Carte Sim 5', $payload['chapelet']['type']['nom']);
        self::assertSame('cartesim05', $payload['chapelet']['type']['code']);
        self::assertSame(5, $payload['chapelet']['cardCount']);
        self::assertNotFalse(\DateTimeImmutable::createFromFormat(\DateTimeInterface::ATOM, $payload['chapelet']['createdAt']));
        self::assertCount(5, $payload['cartes']);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function jsonRequest(array $payload): Request
    {
        return Request::create(
            '/api/scan-chapelet',
            'POST',
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json'],
            json_encode($payload, JSON_THROW_ON_ERROR),
        );
    }

    private function scanner(): ChapeletController
    {
        return new class extends ChapeletController {
            protected function isCsrfTokenValid(string $id, ?string $token): bool { return true; }
        };
    }

    private function validCodeFormatValidator(): ChapeletCodeFormatValidator
    {
        $format = (new ChapeletCodeFormat())
            ->setNom('Syma')
            ->setPrefixe('SBL')
            ->setNombreChiffres(11);
        $validator = $this->createMock(ChapeletCodeFormatValidator::class);
        $validator->method('normalize')->willReturnCallback(static fn (string $code): string => strtoupper(trim($code)));
        $validator->method('validate')->willReturn($format);

        return $validator;
    }
}
