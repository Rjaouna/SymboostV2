<?php

require dirname(__DIR__, 2).'/vendor/autoload.php';

use App\Entity\User;
use App\Tests\Support\{FieldSaleEnvironment, SurpriseGiftEnvironment};
use Doctrine\DBAL\DriverManager;

$parameters = json_decode(base64_decode((string) getenv('AUDIT_WORKER_DB')), true, flags: JSON_THROW_ON_ERROR);
if (!preg_match('/^symboost_audit_test_[a-f0-9]{12}$/D', $parameters['dbname'] ?? '') || !in_array($parameters['host'] ?? '', ['localhost', '127.0.0.1'], true)) exit(2);
$manager = SurpriseGiftEnvironment::manager(DriverManager::getConnection($parameters));
while (microtime(true) < (float) $argv[4]) usleep(1000);
try {
    if ($argv[1] === 'monthly') {
        SurpriseGiftEnvironment::invoices($manager)->generateSalesInvoicesForMonth(new DateTimeImmutable());
        echo json_encode(['monthly' => true]);
    } else {
        $seller = $manager->find(User::class, (int) $argv[3]);
        $data = json_decode((string) getenv('FIELD_INVOICE_DATA'), true, flags: JSON_THROW_ON_ERROR);
        $receipt = FieldSaleEnvironment::service($manager, $seller)->issue($manager->find(User::class, (int) $argv[2]), $seller, $data);
        echo json_encode(['invoice' => $receipt->getInvoice()->getId()]);
    }
} catch (DomainException|\Symfony\Component\Security\Core\Exception\AccessDeniedException) { echo json_encode(['denied' => true]); }
catch (Throwable $error) { echo json_encode(['error' => get_class($error), 'message' => $error->getMessage()]); exit(2); }
finally { $manager->getConnection()->close(); }
