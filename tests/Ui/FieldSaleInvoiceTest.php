<?php

namespace App\Tests\Ui;

use App\Entity\{Commande, Facture, FieldSaleInvoice, User};
use App\Service\InvoiceService;
use App\Tests\Support\{AsyncUiEnvironment, SurpriseGiftEnvironment};
use Doctrine\Common\EventManager;
use Doctrine\ORM\{EntityManager, EntityManagerInterface};
use Symfony\Bundle\FrameworkBundle\{KernelBrowser, Test\WebTestCase};

final class FieldSaleInvoiceTest extends WebTestCase
{
    private KernelBrowser $browser;
    private EntityManagerInterface $manager;
    private array $fixture;
    private User $seller;
    private array $headers;
    private string $base;

    protected function setUp(): void
    {
        $this->browser = static::createClient();
        $this->browser->disableReboot();
        $this->browser->catchExceptions(true);
        $this->manager = static::getContainer()->get(EntityManagerInterface::class);
        self::assertTrue($this->manager->getConnection()->getParams()['memory'] ?? false, 'Only an isolated SQLite memory database is allowed.');
        $isolated = SurpriseGiftEnvironment::manager($this->manager->getConnection());
        $isolated = new EntityManager($this->manager->getConnection(), $isolated->getConfiguration(), new EventManager());
        SurpriseGiftEnvironment::schema($isolated);
        $seed = AsyncUiEnvironment::seed($isolated);
        $this->fixture = ['reseller' => $this->manager->find(User::class, $seed['reseller']->getId()),
            'admin' => $this->manager->find(User::class, $seed['admin']->getId()),
            'type' => $this->manager->find(\App\Entity\SimType::class, $seed['types'][0]->getId())];
        $this->seller = $this->manager->getRepository(User::class)->findOneBy(['email' => 'commercial-ajax@example.test']);
        $this->browser->loginUser($this->seller);
        $clientId = $seed['reseller']->getId();
        $this->base = '/advinced/api/commandes/'.$clientId;
        $page = $this->browser->request('GET', '/management/advinced/list/commande/comptoir/s45'.$clientId.'214');
        self::assertResponseIsSuccessful();
        $this->headers = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_CSRF_TOKEN' => $page->filter('[data-delivery-scanner-token-value]')->attr('data-delivery-scanner-token-value')];
    }

    private function sale(string $number = 'FIELD-001', float $total = 12.35): Commande
    {
        $client = $this->manager->find(User::class, $this->fixture['reseller']->getId());
        $sale = (new Commande())->setNumero($number)->setUser($client)->setCodeClient($client->getCodeClient())
            ->setSimType('Carte Sim 5')->setTypeSim($this->manager->find(\App\Entity\SimType::class, $this->fixture['type']->getId()))->setQte(5)->setQtevalidee(5)
            ->setTotal($total)->setMontantHt($total)->setStatus('validee')->setCreatedAt(new \DateTimeImmutable())
            ->setCanalVente(Commande::CANAL_TERRAIN)->setSoldBy($this->seller->getNomResponsable())
            ->setFieldSeller($this->manager->find(User::class, $this->seller->getId()))->setFieldTour($client->getTournee());
        $this->manager->persist($sale);
        $this->manager->flush();
        return $sale;
    }

    private function preview(array $ids): array
    {
        $this->browser->request('GET', $this->base.'/facturation?'.http_build_query(['orders' => $ids]), [], [], $this->headers);
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('no-store', $this->browser->getResponse()->headers->get('Cache-Control'));
        return json_decode($this->browser->getResponse()->getContent(), true)['quote'];
    }

    private function data(array $ids): array
    {
        return ['operationId' => '11111111-1111-4111-8111-111111111111', 'orderIds' => $ids,
            'fingerprint' => $this->preview($ids)['fingerprint'], 'deliveryConfirmed' => true,
            'paymentMethod' => 'Espèces', 'paymentReceived' => true];
    }

    private function issue(array $data): array
    {
        $this->browser->request('POST', $this->base.'/valider-livraison', [], [], $this->headers, json_encode($data));
        return json_decode($this->browser->getResponse()->getContent(), true);
    }

    public function testPreviewIsReadOnlyAndFinalValidationCreatesPaidDeliveredInvoiceAndPdf(): void
    {
        $sale = $this->sale();
        $data = $this->data([$sale->getId()]);
        self::assertSame(2, $this->manager->getRepository(Facture::class)->count([]));
        self::assertSame(0, $this->manager->getRepository(FieldSaleInvoice::class)->count([]));
        $result = $this->issue($data);
        self::assertResponseIsSuccessful();
        self::assertTrue($result['completed']);
        self::assertTrue($result['visitCompleted']);
        $client = $this->manager->find(User::class, $this->fixture['reseller']->getId());
        self::assertNull($client->getTournee());
        self::assertTrue($client->isDelivered());
        self::assertNotNull($client->getLastVisite());
        self::assertSame(1, (int) $this->manager->getConnection()->fetchOne('SELECT completed FROM tournee WHERE id = ?', [$result['tourId']]));
        $dashboard = static::getContainer()->get(\App\Service\CommercialWorkspace::class)->dashboard($this->seller);
        self::assertSame(0, $dashboard['clients']);
        self::assertSame(0, $dashboard['active']);
        self::assertSame(1, $dashboard['completed']);
        self::assertSame([], $dashboard['next_clients']);
        self::assertSame(1482, $result['totalCents']);
        self::assertSame('Payé', $result['paymentStatus']);
        self::assertSame('Espèces', $result['paymentMethod']);
        $invoice = $this->manager->find(Facture::class, $result['invoiceId']);
        self::assertNotNull($invoice->getPaiementAt());
        self::assertSame(1, (int) $this->manager->getConnection()->fetchOne('SELECT factured FROM commande WHERE id = ?', [$sale->getId()]));
        self::assertSame('livree', $this->manager->getConnection()->fetchOne('SELECT status FROM commande WHERE id = ?', [$sale->getId()]));
        self::assertCount(1, $invoice->getOrderLinks());
        $link = $invoice->getOrderLinks()->first();
        self::assertSame(5, $link->getDeliveredQuantity());
        self::assertSame($this->seller->getEmail(), $link->getConfirmedBy());
        $this->browser->request('GET', $result['invoiceUrl']);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.sb-invoice-paper', 'Espèces');
        self::assertSelectorTextContains('.sb-invoice-paper-total-net', '0,00 €');
        self::assertSelectorExists('a[data-sb-download]');
        $this->browser->request('GET', $result['pdfUrl']);
        self::assertResponseIsSuccessful();
        self::assertStringStartsWith('%PDF-', $this->browser->getResponse()->getContent());
    }

    public function testLostResponseCanBeReadAfterClientLeavesTourAndReplayHasNoSideEffects(): void
    {
        $sale = $this->sale();
        $data = $this->data([$sale->getId()]);
        $first = $this->issue($data);
        self::assertResponseIsSuccessful();
        $this->manager->getConnection()->executeStatement('UPDATE user SET delivered = 1, tournee_id = NULL WHERE id = ?', [$this->fixture['reseller']->getId()]);
        $this->browser->request('GET', $this->base.'/facturation/'.$data['operationId']);
        self::assertResponseIsSuccessful();
        self::assertSame($first, json_decode($this->browser->getResponse()->getContent(), true));
        self::assertSame($first, $this->issue($data));
        self::assertResponseIsSuccessful();
        self::assertSame(3, $this->manager->getRepository(Facture::class)->count([]));
        self::assertSame(1, $this->manager->getRepository(FieldSaleInvoice::class)->count([]));
        $this->browser->request('GET', $first['invoiceUrl']);
        self::assertResponseIsSuccessful();
    }

    public function testChangedPaymentCannotReuseAReceiptAndAnotherKeyCannotRebillItsOrders(): void
    {
        $sale = $this->sale();
        $data = $this->data([$sale->getId()]);
        $first = $this->issue($data);
        self::assertResponseIsSuccessful();
        $changed = $data;
        $changed['paymentMethod'] = 'Virement';
        $this->issue($changed);
        self::assertResponseStatusCodeSame(409);
        $data['operationId'] = '22222222-2222-4222-8222-222222222222';
        $this->issue($data);
        self::assertResponseStatusCodeSame(409);
        self::assertSame(3, $this->manager->getRepository(Facture::class)->count([]));
        self::assertSame('Espèces', $this->manager->find(Facture::class, $first['invoiceId'])->getModePaiement());
    }

    public function testOnlySelectedSalesAreBilledAndAreExcludedFromMonthlyGeneration(): void
    {
        $first = $this->sale();
        $data = $this->data([$first->getId()]);
        $later = $this->sale('FIELD-LATER');
        $result = $this->issue($data);
        self::assertResponseIsSuccessful();
        self::assertFalse($result['visitCompleted']);
        self::assertNotNull($this->manager->find(User::class, $this->fixture['reseller']->getId())->getTournee());
        self::assertFalse($later->isFactured());
        $invoice = $this->manager->find(Facture::class, $result['invoiceId']);
        self::assertCount(1, $invoice->getOrderLinks());
        self::assertSame($first->getId(), $invoice->getOrderLinks()->first()->getOrder()->getId());
        static::getContainer()->get(InvoiceService::class)->generateSalesInvoicesForMonth(new \DateTimeImmutable());
        self::assertSame(1, (int) $this->manager->getConnection()->fetchOne('SELECT COUNT(*) FROM invoice_order_link WHERE order_id = ?', [$first->getId()]));
        self::assertSame(1, (int) $this->manager->getConnection()->fetchOne('SELECT factured FROM commande WHERE id = ?', [$later->getId()]));
    }

    public function testPendingTransferIsNotMarkedPaidAndZeroSaleNeedsNoCollection(): void
    {
        $sale = $this->sale();
        $data = $this->data([$sale->getId()]);
        $data['paymentMethod'] = 'Virement';
        $data['paymentReceived'] = false;
        $result = $this->issue($data);
        self::assertResponseIsSuccessful();
        $invoice = $this->manager->find(Facture::class, $result['invoiceId']);
        self::assertSame('Non payé', $invoice->getStatutPaiement());
        self::assertNull($invoice->getPaiementAt());
        self::assertTrue($result['visitCompleted']);
        $this->newVisit();
        $zero = $this->sale('FIELD-FREE', 0);
        $data = $this->data([$zero->getId()]);
        $data['operationId'] = '33333333-3333-4333-8333-333333333333';
        $data['paymentMethod'] = 'Sans paiement';
        $result = $this->issue($data);
        self::assertResponseIsSuccessful();
        self::assertSame(0, $result['totalCents']);
        self::assertSame('Payé', $result['paymentStatus']);
        self::assertTrue($result['visitCompleted']);
    }

    public function testAChangedSaleCannotBeIssuedWithAnOldPreview(): void
    {
        $sale = $this->sale();
        $data = $this->data([$sale->getId()]);
        $this->manager->getConnection()->executeStatement('UPDATE commande SET total = ? WHERE id = ?', ['99.00', $sale->getId()]);
        $result = $this->issue($data);
        self::assertResponseStatusCodeSame(409);
        self::assertStringContainsString('changé', $result['error']);
        self::assertSame(2, $this->manager->getRepository(Facture::class)->count([]));
        self::assertFalse($sale->isFactured());
    }

    public function testOfferedValueAndFullDiscountAppearOnTheInvoiceAndPdfWithoutACreditNote(): void
    {
        $gift = $this->sale('FIELD-OFFERED', 0)->setFieldGift(true)->setFieldReferenceCents(10000);
        $this->manager->flush();
        $paid = $this->sale('FIELD-PAID', 25);
        $data = $this->data([$gift->getId(), $paid->getId()]);
        $this->manager->getConnection()->executeStatement("UPDATE sim_type SET prix = '9999' WHERE id = ?", [$this->fixture['type']->getId()]);
        $result = $this->issue($data);
        self::assertResponseIsSuccessful();
        self::assertSame(3000, $result['totalCents']);
        self::assertSame(0, $this->manager->getRepository(Facture::class)->count(['type' => 'AVV']));
        $this->manager->clear();
        $invoice = $this->manager->find(Facture::class, $result['invoiceId']);
        self::assertSame(10000, $invoice->getOfferedDiscountHtCents());
        self::assertSame(125.0, $invoice->getGrossMontantHT());
        self::assertSame(25.0, $invoice->getMontantHT());
        $this->browser->request('GET', $result['invoiceUrl']);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.sb-invoice-paper-lines', 'Remise HT');
        self::assertSelectorTextContains('.sb-invoice-paper-lines', '100 %');
        self::assertSelectorTextContains('.sb-invoice-paper-lines del', '100,00 €');
        self::assertSelectorTextContains('.sb-invoice-paper-totals', '125,00 €');
        $pdfHtml = static::getContainer()->get('twig')->render('interfaces_users/factures/etats/factures_etat.html.twig', ['facture' => $invoice,
            'issuer' => ['company' => 'Test', 'address' => 'Test', 'phone' => 'Test', 'siren' => 'Test', 'siret' => 'Test', 'vat' => 'Test']]);
        self::assertStringContainsString('100 % - Offert', $pdfHtml);
        self::assertStringContainsString('125,00 €', $pdfHtml);
        self::assertStringContainsString('-100,00 €', $pdfHtml);
        $this->browser->request('GET', $result['pdfUrl']);
        self::assertResponseIsSuccessful();
        self::assertStringStartsWith('%PDF-', $this->browser->getResponse()->getContent());
    }

    public function testChangedGiftReferenceInvalidatesPreviewEvenWhenTheNetAmountStaysZero(): void
    {
        $gift = $this->sale('GIFT-REF', 0)->setFieldGift(true)->setFieldReferenceCents(10000);
        $this->manager->flush();
        $data = $this->data([$gift->getId()]);
        $this->manager->getConnection()->executeStatement('UPDATE commande SET field_reference_cents = 15000 WHERE id = ?', [$gift->getId()]);
        $this->issue($data);
        self::assertResponseStatusCodeSame(409);
        self::assertSame(0, $this->manager->getRepository(FieldSaleInvoice::class)->count([]));
    }

    public function testEntirelyOfferedInvoiceExplicitlyShowsNoAmountToPay(): void
    {
        $gift = $this->sale('FULL-GIFT', 0)->setFieldGift(true)->setFieldReferenceCents(10000);
        $this->manager->flush();
        $data = $this->data([$gift->getId()]);
        $data['paymentMethod'] = 'Sans paiement';
        $result = $this->issue($data);
        self::assertResponseIsSuccessful();
        self::assertSame(0, $result['totalCents']);
        self::assertSame(0, $this->manager->getRepository(Facture::class)->count(['type' => 'AVV']));
        $this->browser->request('GET', $result['invoiceUrl']);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.sb-invoice-paper-payment-note', 'Aucun montant à régler');
        self::assertSelectorTextContains('.sb-invoice-paper-totals', '100,00 €');
        self::assertSelectorTextContains('.sb-invoice-paper-total-net', '0,00 €');
    }

    public function testInvalidPaymentAndMissingConsentCannotMutateSales(): void
    {
        $sale = $this->sale();
        $data = $this->data([$sale->getId()]);
        foreach ([['paymentMethod' => 'Stripe'], ['paymentReceived' => 'true'], ['deliveryConfirmed' => false], ['orderIds' => [0]], ['orderIds' => ['1 OR 1=1']]] as $invalid) {
            $this->issue(array_replace($data, $invalid));
            self::assertResponseStatusCodeSame(409);
        }
        self::assertSame(2, $this->manager->getRepository(Facture::class)->count([]));
        self::assertFalse($sale->isFactured());
        $this->headers['HTTP_X_CSRF_TOKEN'] = 'invalid';
        $this->issue($data);
        self::assertResponseStatusCodeSame(403);
    }

    public function testForeignSellerAndClientCannotReadTheInvoiceReceiptOrPdf(): void
    {
        $sale = $this->sale();
        $data = $this->data([$sale->getId()]);
        $result = $this->issue($data);
        self::assertResponseIsSuccessful();
        $other = SurpriseGiftEnvironment::reseller($this->manager, 'other-seller@example.test')->setRoles(['ROLE_COMMERCIAL'])->setType('Commercial')->setNomResponsable('Other seller');
        $this->manager->flush();
        $this->browser->loginUser($other);
        foreach ([$result['invoiceUrl'], $result['pdfUrl'], $this->base.'/facturation/'.$data['operationId']] as $url) {
            $this->browser->request('GET', $url);
            self::assertResponseStatusCodeSame(403);
        }
        $this->browser->loginUser($this->fixture['reseller']);
        $this->browser->request('GET', $result['invoiceUrl']);
        self::assertResponseStatusCodeSame(403);
        $this->browser->request('GET', '/facture/client/'.$result['invoiceId']);
        self::assertResponseIsSuccessful();
    }

    public function testNumberingFailureRollsBackInvoiceSalesAndReceipt(): void
    {
        $sale = $this->sale();
        $data = $this->data([$sale->getId()]);
        $this->manager->getConnection()->executeStatement("UPDATE syma_business_config SET prefixe_facture = '!'");
        $this->issue($data);
        self::assertResponseStatusCodeSame(409);
        self::assertSame(2, $this->manager->getRepository(Facture::class)->count([]));
        self::assertSame(0, $this->manager->getRepository(FieldSaleInvoice::class)->count([]));
        self::assertSame(0, (int) $this->manager->getConnection()->fetchOne('SELECT factured FROM commande WHERE id = ?', [$sale->getId()]));
        self::assertNotNull($this->manager->find(User::class, $this->fixture['reseller']->getId())->getTournee());
        self::assertSame(0, (int) $this->manager->getConnection()->fetchOne('SELECT completed FROM tournee LIMIT 1'));
    }

    private function newVisit(): \App\Entity\Tournee
    {
        $previous = $this->manager->getRepository(\App\Entity\Tournee::class)->findOneBy([]);
        $tour = (new \App\Entity\Tournee())->setZone($previous->getZone())->setCommercial($previous->getCommercial())->setStatus('pending');
        $client = $this->manager->find(User::class, $this->fixture['reseller']->getId());
        $client->setTournee($tour)->setDelivered(false);
        $this->manager->persist($tour);
        $this->manager->flush();
        return $tour;
    }

    public function testReplayingOldReceiptCannotFinishANewVisit(): void
    {
        $data = $this->data([$this->sale()->getId()]);
        $first = $this->issue($data);
        self::assertResponseIsSuccessful();
        $tour = $this->newVisit();
        self::assertSame($first, $this->issue($data));
        self::assertSame($tour->getId(), (int) $this->manager->getConnection()->fetchOne('SELECT tournee_id FROM user WHERE id = ?', [$this->fixture['reseller']->getId()]));
        self::assertSame(0, (int) $this->manager->getConnection()->fetchOne('SELECT completed FROM tournee WHERE id = ?', [$tour->getId()]));
    }

    public function testReassignmentInvalidatesPreviewAndDoesNotInvoiceOldTourSales(): void
    {
        $data = $this->data([$this->sale()->getId()]);
        $this->newVisit();
        $this->issue($data);
        self::assertResponseStatusCodeSame(409);
        self::assertSame(0, $this->manager->getRepository(FieldSaleInvoice::class)->count([]));
    }

    public function testAStandalonePreviewMustBeConfirmedAgainAfterTourAssignment(): void
    {
        $client = $this->manager->find(User::class, $this->fixture['reseller']->getId());
        $client->setTournee(null);
        $this->manager->flush();
        $data = $this->data([$this->sale()->getId()]);
        $this->newVisit();
        $this->issue($data);
        self::assertResponseStatusCodeSame(409);
        self::assertSame(0, $this->manager->getRepository(FieldSaleInvoice::class)->count([]));
    }

    public function testAnotherClientKeepsTourOpenUntilTheirVisitIsFinished(): void
    {
        $client = $this->manager->find(User::class, $this->fixture['reseller']->getId());
        $tour = $client->getTournee();
        $other = SurpriseGiftEnvironment::reseller($this->manager, 'next-visit@example.test')->setTournee($tour)->setDelivered(false);
        $this->manager->flush();
        $result = $this->issue($this->data([$this->sale()->getId()]));
        self::assertResponseIsSuccessful();
        self::assertTrue($result['visitCompleted']);
        self::assertSame(0, (int) $this->manager->getConnection()->fetchOne('SELECT completed FROM tournee WHERE id = ?', [$tour->getId()]));
        static::getContainer()->get(\App\Service\CommercialVisitCompletion::class)->finish($this->manager->find(User::class, $other->getId()), $this->manager->find(\App\Entity\Tournee::class, $tour->getId()));
        self::assertSame(1, (int) $this->manager->getConnection()->fetchOne('SELECT completed FROM tournee WHERE id = ?', [$tour->getId()]));
    }

    public function testManualVisitCompletionCannotHideUnbilledSales(): void
    {
        $this->sale();
        $client = $this->manager->find(User::class, $this->fixture['reseller']->getId());
        try {
            static::getContainer()->get(\App\Service\CommercialVisitCompletion::class)->finish($client, $client->getTournee());
            self::fail('Unbilled sales must keep the visit open.');
        } catch (\DomainException $error) { self::assertStringContainsString('facturer', $error->getMessage()); }
        self::assertNotNull($client->getTournee());
        self::assertFalse($client->isDelivered());
    }

    public function testTheLastRemainingSaleFinishesAPartiallyInvoicedVisit(): void
    {
        $data = $this->data([$this->sale()->getId()]);
        $later = $this->sale('LATE-SCAN');
        self::assertFalse($this->issue($data)['visitCompleted']);
        self::assertResponseIsSuccessful();
        $last = $this->data([$later->getId()]);
        $last['operationId'] = '44444444-4444-4444-8444-444444444444';
        self::assertTrue($this->issue($last)['visitCompleted']);
        self::assertResponseIsSuccessful();
        self::assertNull($this->manager->getConnection()->fetchOne('SELECT tournee_id FROM user WHERE id = ?', [$this->fixture['reseller']->getId()]));
        // The first receipt keeps its original outcome, rather than describing a later visit.
        self::assertFalse($this->issue($data)['visitCompleted']);
        self::assertResponseIsSuccessful();
    }

    public function testFailureWhileSavingVisitRollsBackInvoiceNumberSalesAndReceipt(): void
    {
        $data = $this->data([$this->sale()->getId()]);
        $db = $this->manager->getConnection();
        $db->executeStatement("CREATE TRIGGER reject_visit BEFORE UPDATE OF delivered ON user WHEN NEW.delivered = 1 BEGIN SELECT RAISE(ABORT, 'audit failure'); END");
        $this->issue($data);
        self::assertResponseStatusCodeSame(503);
        self::assertSame(2, (int) $db->fetchOne('SELECT COUNT(*) FROM facture'));
        self::assertSame(0, (int) $db->fetchOne('SELECT COUNT(*) FROM field_sale_invoice'));
        self::assertSame(0, (int) $db->fetchOne('SELECT factured FROM commande WHERE numero = ?', ['FIELD-001']));
        self::assertNotNull($db->fetchOne('SELECT tournee_id FROM user WHERE id = ?', [$this->fixture['reseller']->getId()]));
        self::assertSame(0, (int) $db->fetchOne('SELECT completed FROM tournee LIMIT 1'));
    }

    public function testTwoCommercialsWithTheSameNameCannotInvoiceEachOthersSales(): void
    {
        $sale = $this->sale();
        $other = SurpriseGiftEnvironment::reseller($this->manager, 'namesake@example.test')->setRoles(['ROLE_COMMERCIAL'])->setType('Commercial')->setNomResponsable($this->seller->getNomResponsable());
        $this->manager->persist($other);
        $this->manager->flush();
        $data = $this->data([$sale->getId()]);
        self::assertSame([$sale->getId()], $data['orderIds']);
        $this->manager->getConnection()->executeStatement('UPDATE commande SET field_seller_id = ? WHERE id = ?', [$other->getId(), $sale->getId()]);
        $this->issue($data);
        self::assertResponseStatusCodeSame(409);
        self::assertSame(2, $this->manager->getRepository(Facture::class)->count([]));
        $this->manager->getConnection()->executeStatement('UPDATE commande SET field_seller_id = NULL WHERE id = ?', [$sale->getId()]);
        $this->issue($data);
        self::assertResponseStatusCodeSame(409);
    }
}
