<?php

namespace App\Tests\Email;

use App\Entity\{EmailTemplate, EmailDeliveryLog, User};
use App\Tests\Support\{AsyncUiEnvironment, SurpriseGiftEnvironment};
use Doctrine\Common\EventManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class EmailAdminTest extends WebTestCase
{
    public function testAdminCanPublishAndCommercialCannotAccess(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $application = static::getContainer()->get(EntityManagerInterface::class);
        $connection = $application->getConnection();
        self::assertSame('pdo_sqlite', $connection->getParams()['driver']);
        self::assertTrue($connection->getParams()['memory'] ?? false);
        $base = SurpriseGiftEnvironment::manager($connection);
        $manager = new EntityManager($connection, $base->getConfiguration(), new EventManager());
        SurpriseGiftEnvironment::schema($manager);
        $connection->executeStatement('CREATE TABLE tournee_client_history (id INTEGER PRIMARY KEY AUTOINCREMENT, tournee_id INTEGER NOT NULL, client_id INTEGER DEFAULT NULL, client_name VARCHAR(170) NOT NULL, company_name VARCHAR(50), client_code VARCHAR(50), city VARCHAR(50), visited BOOLEAN DEFAULT 0 NOT NULL, visited_at DATETIME, recorded_at DATETIME NOT NULL, visit_reason VARCHAR(80), visit_comment TEXT, UNIQUE(tournee_id, client_id))');
        $fixture = AsyncUiEnvironment::seed($manager);
        $client->loginUser($fixture['admin']);
        $crawler = $client->request('GET', '/admin/gestion-email?modele=bonus.granted');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('#email-visual');
        $token = $crawler->filter('#email-form input[name="_token"]')->attr('value');
        $client->request('POST', '/admin/gestion-email/bonus.granted', [
            '_token' => $token, 'action' => 'publish', 'subject' => 'Bonus personnalisé',
            'preview' => '', 'html' => '<p>Bonjour {{ nom }}, bonus {{ montant }}</p>',
        ]);
        self::assertResponseRedirects();
        $row = $application->find(EmailTemplate::class, 'bonus.granted');
        self::assertSame('Bonus personnalisé', $row->published['subject']);
        $client->request('POST', '/admin/gestion-email/bonus.granted', ['action' => 'publish']);
        self::assertResponseStatusCodeSame(403);
        $command = new \App\Command\InitializeEmailTemplatesCommand($application, new \App\Email\EmailContent());
        $runner = new \Symfony\Component\Console\Tester\CommandTester($command);
        $runner->execute([]);
        $runner->execute([]);
        self::assertStringContainsString('0 modèle(s)', $runner->getDisplay());
        self::assertSame('Bonus personnalisé', $row->published['subject']);
        $commercial = $application->getRepository(User::class)->findOneBy(['email' => 'commercial-ajax@example.test']);
        $client->loginUser($commercial);
        $client->request('GET', '/admin/gestion-email');
        self::assertResponseStatusCodeSame(403);
    }
}
