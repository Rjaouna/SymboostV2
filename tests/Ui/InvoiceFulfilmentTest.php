<?php

namespace App\Tests\Ui;

use App\Entity\{Commande, Facture, InvoiceOrderLink, User};
use App\Service\{InvoiceFulfilment, InvoiceService};
use App\Tests\Support\{AsyncUiEnvironment, SurpriseGiftEnvironment};
use Doctrine\Common\EventManager;
use Doctrine\DBAL\Logging\DebugStack;
use Doctrine\ORM\{EntityManager, EntityManagerInterface};
use Symfony\Bundle\FrameworkBundle\{KernelBrowser, Test\WebTestCase};

final class InvoiceFulfilmentTest extends WebTestCase
{
    private KernelBrowser $browser;
    private EntityManagerInterface $manager;
    private array $fixture;
    private Facture $invoice;
    private Commande $order;

    protected function setUp(): void
    {
        $this->browser = static::createClient();
        $this->browser->disableReboot();
        $this->browser->catchExceptions(true);
        $this->manager = static::getContainer()->get(EntityManagerInterface::class);
        self::assertTrue($this->manager->getConnection()->getParams()['memory'] ?? false);
        $fixtures = SurpriseGiftEnvironment::manager($this->manager->getConnection());
        $fixtures = new EntityManager($this->manager->getConnection(), $fixtures->getConfiguration(), new EventManager());
        SurpriseGiftEnvironment::schema($fixtures);
        $this->fixture = AsyncUiEnvironment::seed($fixtures);
        $this->order = $this->manager->getRepository(Commande::class)->findOneBy(['numero' => 'AJAX-ORDER-1']);
        $this->invoice = (new Facture())->setClient($this->order->getUser())->setType('FAC')->setNumeroFacture('TRACK-001')->setStatutPaiement('Payé')->setModePaiement('Stripe');
        static::getContainer()->get(InvoiceService::class)->addSalesOrders($this->invoice, [$this->order]);
        $this->manager->persist($this->invoice);
        $this->manager->flush();
        $this->browser->loginUser($this->fixture['admin']);
    }

    private function linkId(): int { return (int) $this->manager->getConnection()->fetchOne('SELECT id FROM invoice_order_link WHERE invoice_id = ?', [$this->invoice->getId()]); }

    public function testAdminColumnsAndLiveCountersAreExcludedFromTheClient(): void
    {
        $this->browser->request('GET', '/app/factures');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('thead', 'Cartes pointées');
        self::assertSelectorTextContains('thead', 'Cartes livrées');
        self::assertSelectorTextContains('#facture-row-'.$this->invoice->getId().' [data-invoice-pointed]', 'À pointer');
        self::assertSelectorTextContains('#facture-row-'.$this->invoice->getId().' [data-invoice-delivered]', 'À livrer');
        $this->manager->getConnection()->executeStatement("UPDATE commande SET qtevalidee = 3, status = 'en_cours' WHERE id = ?", [$this->order->getId()]);
        $this->browser->request('GET', '/app/factures/liste');
        $html = json_decode($this->browser->getResponse()->getContent(), true)['html'];
        self::assertStringContainsString('Pointage partiel', $html);
        self::assertStringContainsString('--sb-progress: 60%', $html);
        $this->browser->loginUser($this->fixture['reseller']);
        $this->browser->request('GET', '/factures/client');
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('[data-invoice-pointed], [data-invoice-delivered]');
        self::assertSelectorTextNotContains('thead', 'Cartes pointées');
        self::assertSelectorTextNotContains('thead', 'Cartes livrées');
        $this->browser->request('GET', '/facture/'.$this->invoice->getId().'/livraison');
        self::assertResponseStatusCodeSame(403);
    }

    public function testPartialDeliveryAndRepeatedSubmissionPreserveBillingAndRecordTheActor(): void
    {
        $this->manager->getConnection()->executeStatement("UPDATE commande SET qtevalidee = 5, status = 'validee' WHERE id = ?", [$this->order->getId()]);
        $before = $this->manager->getConnection()->fetchAssociative('SELECT montant_ttc, statut_paiement, numero_facture FROM facture WHERE id = ?', [$this->invoice->getId()]);
        $page = $this->browser->request('GET', '/facture/'.$this->invoice->getId().'/livraison');
        $data = $page->filter('form[method="post"]')->form()->getPhpValues();
        $data['confirmed'] = '1';
        $data['delivered'][$this->linkId()] = '2';
        $path = '/facture/'.$this->invoice->getId().'/livraison';
        $this->browser->request('POST', $path, $data);
        self::assertResponseRedirects('/app/factures', 303);
        $this->browser->request('POST', $path, $data);
        self::assertResponseRedirects('/app/factures', 303);
        $row = $this->manager->getConnection()->fetchAssociative('SELECT delivered_quantity, confirmed_at, confirmed_by FROM invoice_order_link WHERE id = ?', [$this->linkId()]);
        self::assertSame(2, (int) $row['delivered_quantity']);
        self::assertNotNull($row['confirmed_at']);
        self::assertSame('admin-ajax@example.test', $row['confirmed_by']);
        self::assertSame($before, $this->manager->getConnection()->fetchAssociative('SELECT montant_ttc, statut_paiement, numero_facture FROM facture WHERE id = ?', [$this->invoice->getId()]));
        $data['delivered'][$this->linkId()] = '5';
        $this->browser->request('POST', $path, $data);
        self::assertResponseRedirects('/app/factures', 303);
        self::assertSame('livree', $this->manager->getConnection()->fetchOne('SELECT status FROM commande WHERE id = ?', [$this->order->getId()]));
    }

    public function testOverDeliveryRegressionAndMissingConfirmationCannotChangeQuantities(): void
    {
        $this->manager->getConnection()->executeStatement("UPDATE commande SET qtevalidee = 3, status = 'en_cours' WHERE id = ?", [$this->order->getId()]);
        $path = '/facture/'.$this->invoice->getId().'/livraison';
        $page = $this->browser->request('GET', $path);
        $data = $page->filter('form[method="post"]')->form()->getPhpValues();
        $data['delivered'][$this->linkId()] = '4'; $data['confirmed'] = '1';
        $this->browser->request('POST', $path, $data);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, (int) $this->manager->getConnection()->fetchOne('SELECT delivered_quantity FROM invoice_order_link WHERE id = ?', [$this->linkId()]));
        $data['delivered'][$this->linkId()] = '2'; unset($data['confirmed']);
        $this->browser->request('POST', $path, $data);
        self::assertResponseStatusCodeSame(422);
        $data['confirmed'] = '1';
        $this->browser->request('POST', $path, $data);
        self::assertResponseRedirects('/app/factures', 303);
        $data['delivered'][$this->linkId()] = '1';
        $this->browser->request('POST', $path, $data);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(2, (int) $this->manager->getConnection()->fetchOne('SELECT delivered_quantity FROM invoice_order_link WHERE id = ?', [$this->linkId()]));
        $data['_token'] = 'invalid';
        $this->browser->request('POST', $path, $data);
        self::assertResponseStatusCodeSame(403);
    }

    public function testHistoryWithoutAnExplicitLinkIsNotInventedAndSummaryUsesTwoQueries(): void
    {
        $legacy = $this->manager->getRepository(Facture::class)->findOneBy(['numeroFacture' => 'AJAX-FACTURE-1']);
        $logger = new DebugStack();
        $config = $this->manager->getConnection()->getConfiguration(); $previous = $config->getSQLLogger();
        $config->setSQLLogger($logger);
        try { $summary = static::getContainer()->get(InvoiceFulfilment::class)->summaries([$legacy, $this->invoice]); }
        finally { $config->setSQLLogger($previous); }
        self::assertCount(2, $logger->queries);
        self::assertFalse($summary[$legacy->getId()]['linked']);
        self::assertTrue($summary[$this->invoice->getId()]['linked']);
        self::assertSame(5, $summary[$this->invoice->getId()]['total']);
        $this->browser->request('GET', '/app/factures');
        self::assertSelectorTextContains('#facture-row-'.$legacy->getId().' [data-invoice-pointed]', 'Non renseigné');
    }

    public function testTheOrderDossierHasAReadableProgressAndPreservesItsActions(): void
    {
        $this->browser->request('GET', '/commande/'.$this->order->getId());
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('.sb-order-overview');
        self::assertSelectorExists('.sb-order-amount');
        self::assertSelectorExists('[role="progressbar"][aria-valuenow="0"]');
        self::assertSelectorExists('a[href*="orders%5B0%5D="]');
        self::assertSelectorTextContains('.sb-order-articles', 'Carte Sim 5');
        self::assertSelectorTextContains('.sb-order-client-card', 'Client test');
        self::assertSelectorExists('.sb-order-amount a[href="/facture/'.$this->invoice->getId().'"]');
    }
}
