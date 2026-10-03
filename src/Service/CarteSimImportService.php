<?php

namespace App\Service;

use App\Entity\CarteSim;
use App\Entity\Chapelet;
use App\Entity\PendingSimCards;
use App\Entity\SimType;
use Doctrine\ORM\EntityManagerInterface;

final class CarteSimImportService
{
    private const MAX_REPORTED_ERRORS = 20;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ChapeletCodeFormatValidator $codeFormatValidator,
    ) {
    }

    public function importFromCsvWithSimType(string $filePath, SimType $simType): CarteSimImportResult
    {
        $rows = $this->readRows($filePath);

        if (is_string($rows)) {
            return new CarteSimImportResult(0, 0, [$rows]);
        }

        [$records, $errors] = $this->validateRows($rows);

        if ($records === []) {
            return new CarteSimImportResult(0, 0, $errors ?: ['Le fichier ne contient aucune carte a importer.']);
        }

        if ($errors !== []) {
            return new CarteSimImportResult(0, 0, $errors);
        }

        $existingChapelets = $this->indexByChapeletCode(array_map(
            static fn (array $record): string => $record['chapeletCode'],
            $records,
        ));
        $existingPendingCards = $this->indexBySerial($this->entityManager->getRepository(PendingSimCards::class)->findBy([
            'serialNumber' => array_map(static fn (array $record): string => $record['serialNumber'], $records),
        ]));
        $existingProductionCards = $this->indexBySerial($this->entityManager->getRepository(CarteSim::class)->findBy([
            'serialNumber' => array_map(static fn (array $record): string => $record['serialNumber'], $records),
        ]));

        foreach ($records as $record) {
            $line = $record['line'];
            $serialNumber = $record['serialNumber'];
            $chapeletCode = $record['chapeletCode'];

            if (isset($existingPendingCards[$serialNumber])) {
                $this->addError($errors, sprintf('Ligne %d : le numero de serie %s existe deja en preproduction.', $line, $serialNumber));
            }

            if (isset($existingProductionCards[$serialNumber])) {
                $this->addError($errors, sprintf('Ligne %d : le numero de serie %s existe deja dans le stock de production.', $line, $serialNumber));
            }

            $existingChapelet = $existingChapelets[$chapeletCode] ?? null;
            if ($existingChapelet !== null && $existingChapelet->getTypeCartes()?->getId() !== $simType->getId()) {
                $this->addError($errors, sprintf('Ligne %d : le chapelet %s est deja associe a un autre type de carte.', $line, $chapeletCode));
            }
        }

        if ($errors !== []) {
            return new CarteSimImportResult(0, 0, $errors);
        }

        $connection = $this->entityManager->getConnection();
        $connection->beginTransaction();

        try {
            $createdChapelets = 0;

            foreach ($records as $record) {
                $chapeletCode = $record['chapeletCode'];
                $chapelet = $existingChapelets[$chapeletCode] ?? null;

                if ($chapelet === null) {
                    $chapelet = (new Chapelet())
                        ->setCodeChapelet($chapeletCode)
                        ->setReserved(false)
                        ->setTypeCartes($simType);
                    $this->entityManager->persist($chapelet);
                    $existingChapelets[$chapeletCode] = $chapelet;
                    ++$createdChapelets;
                }

                $pendingCard = (new PendingSimCards())
                    ->setSerialNumber($record['serialNumber'])
                    ->setType($simType)
                    ->setChapelet($chapelet)
                    ->setImportedCsv(true);
                $this->entityManager->persist($pendingCard);
            }

            $this->entityManager->flush();
            $connection->commit();

            return new CarteSimImportResult(count($records), $createdChapelets);
        } catch (\Throwable $exception) {
            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }

            throw $exception;
        }
    }

    /**
     * @return list<array{line: int, serialNumber: string, chapeletCode: string}>|string
     */
    private function readRows(string $filePath): array|string
    {
        $handle = fopen($filePath, 'rb');

        if ($handle === false) {
            return 'Impossible d\'ouvrir le fichier CSV.';
        }

        $firstLine = fgets($handle);
        if ($firstLine === false) {
            fclose($handle);

            return [];
        }

        $delimiter = substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',';
        rewind($handle);

        $rows = [];
        $lineNumber = 0;

        while (($columns = fgetcsv($handle, 0, $delimiter)) !== false) {
            ++$lineNumber;
            $columns = array_map(static fn (?string $value): string => trim((string) $value), $columns);

            if ($lineNumber === 1) {
                $columns[0] = preg_replace('/^\xEF\xBB\xBF/', '', $columns[0]) ?? $columns[0];
            }

            if ($columns === [] || $columns === ['']) {
                continue;
            }

            $rows[] = ['line' => $lineNumber, 'columns' => $columns];
        }

        fclose($handle);

        if ($rows !== [] && $this->isHeaderRow($rows[0]['columns'])) {
            array_shift($rows);
        }

        return $rows;
    }

    /**
     * @param list<array{line: int, columns: list<string>}> $rows
     * @return array{0: list<array{line: int, serialNumber: string, chapeletCode: string}>, 1: list<string>}
     */
    private function validateRows(array $rows): array
    {
        $records = [];
        $errors = [];
        $serialNumbers = [];

        foreach ($rows as $row) {
            $line = $row['line'];
            $columns = $row['columns'];

            if (count($columns) < 2 || array_filter(array_slice($columns, 2), static fn (string $value): bool => $value !== '') !== []) {
                $this->addError($errors, sprintf('Ligne %d : deux colonnes sont requises (numero de serie, code chapelet).', $line));
                continue;
            }

            $serialNumber = $columns[0];
            $chapeletCode = $this->codeFormatValidator->normalize($columns[1]);

            if (preg_match('/^\d{19}$/', $serialNumber) !== 1) {
                $this->addError($errors, sprintf('Ligne %d : le numero de serie doit contenir exactement 19 chiffres.', $line));
                continue;
            }

            try {
                $this->codeFormatValidator->validate($chapeletCode);
            } catch (\InvalidArgumentException $exception) {
                $this->addError($errors, sprintf('Ligne %d : %s', $line, $exception->getMessage()));
                continue;
            }

            if (isset($serialNumbers[$serialNumber])) {
                $this->addError($errors, sprintf('Ligne %d : le numero de serie %s est duplique dans le fichier (deja vu ligne %d).', $line, $serialNumber, $serialNumbers[$serialNumber]));
                continue;
            }

            $serialNumbers[$serialNumber] = $line;
            $records[] = [
                'line' => $line,
                'serialNumber' => $serialNumber,
                'chapeletCode' => $chapeletCode,
            ];
        }

        return [$records, $errors];
    }

    /** @param list<string> $errors */
    private function addError(array &$errors, string $error): void
    {
        if (count($errors) < self::MAX_REPORTED_ERRORS) {
            $errors[] = $error;
        }
    }

    /** @param list<string> $columns */
    private function isHeaderRow(array $columns): bool
    {
        $first = strtolower(str_replace([' ', '_', '-'], '', $columns[0] ?? ''));
        $second = strtolower(str_replace([' ', '_', '-'], '', $columns[1] ?? ''));

        return in_array($first, ['serial', 'serialnumber', 'numerodeserie'], true)
            && in_array($second, ['chapelet', 'codechapelet'], true);
    }

    /** @param list<string> $codes @return array<string, Chapelet> */
    private function indexByChapeletCode(array $codes): array
    {
        $chapelets = $this->entityManager->getRepository(Chapelet::class)->findBy(['codeChapelet' => array_values(array_unique($codes))]);
        $indexed = [];

        foreach ($chapelets as $chapelet) {
            $code = $chapelet->getCodeChapelet();
            if ($code !== null) {
                $indexed[$code] = $chapelet;
            }
        }

        return $indexed;
    }

    /** @param list<PendingSimCards|CarteSim> $cards @return array<string, PendingSimCards|CarteSim> */
    private function indexBySerial(array $cards): array
    {
        $indexed = [];

        foreach ($cards as $card) {
            $serialNumber = $card->getSerialNumber();
            if ($serialNumber !== null) {
                $indexed[$serialNumber] = $card;
            }
        }

        return $indexed;
    }
}
