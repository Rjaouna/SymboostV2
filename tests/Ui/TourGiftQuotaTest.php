<?php

namespace App\Tests\Ui;

use App\Entity\{CarteSim, Chapelet, Commande, Facture, SimType, Tournee, Usage, User};
use App\Tests\Support\{AsyncUiEnvironment, SurpriseGiftEnvironment};
use Doctrine\Common\EventManager;
use Doctrine\ORM\{EntityManager, EntityManagerInterface};
use Symfony\Bundle\FrameworkBundle\{KernelBrowser, Test\WebTestCase};

final class TourGiftQuotaTest extends WebTestCase
{
    private KernelBrowser $browser;
    private EntityManagerInterface $manager;
    private int $clientId;
    private int $typeId;
    private int $sellerId;
    private int $tourId;
    private array $headers;
    private int $bundleIndex = 100;

    protected function setUp(): void
    {
        $this->browser = static::createClient();
        $this->browser->disableReboot();
        $this->browser->catchExceptions(true);
        $this->manager = static::getContainer()->get(EntityManagerInterface::class);
        self::assertTrue($this->manager->getConnection()->getParams()['memory'] ?? false);
        $isolated = SurpriseGiftEnvironment::manager($this->manager->getConnection());
        $isolated = new EntityManager($this->manager->getConnection(), $isolated->getConfiguration(), new EventManager());
        SurpriseGiftEnvironment::schema($isolated);
        $fixture = AsyncUiEnvironment::seed($isolated);
        $this->clientId = $fixture['reseller']->getId();
        $this->tourId = $fixture['tour']->getId();
        $seller = $this->manager->getRepository(User::class)->findOneBy(['email' => 'commercial-ajax@example.test']);
        $this->sellerId = $seller->getId();
        $type = (new SimType())->setNom('Carte de tournée')->setCode('tour-gift')->setPrix('10')->setCardsPerBundle(10)->setQuotaSimOffertes(4)->setGiftOnly(false);
        $this->manager->persist($type);
        $this->manager->flush();
        $this->typeId = $type->getId();
        $this->browser->loginUser($seller);
        $page = $this->browser->request('GET', '/management/advinced/list/commande/comptoir/s45'.$this->clientId.'214');
        self::assertResponseIsSuccessful();
        $this->headers = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_CSRF_TOKEN' => $page->filter('[data-delivery-scanner-token-value]')->attr('data-delivery-scanner-token-value')];
    }

    private function bundle(?int $typeId = null): string
    {
        $index = ++$this->bundleIndex;
        $type = $this->manager->find(SimType::class, $typeId ?? $this->typeId);
        $code = '02GBA'.str_pad((string) $index, 9, '0', STR_PAD_LEFT);
        $bundle = (new Chapelet())->setCodeChapelet($code)->setTypeCartes($type)->setReserved(false)->setCreatedAt(new \DateTimeImmutable())->setUpdatedAt(new \DateTimeImmutable());
        $this->manager->persist($bundle);
        for ($i = 1; $i <= $type->getCardsPerBundle(); ++$i) {
            $this->manager->persist((new CarteSim())->setSerialNumber('898899'.str_pad((string) $index, 8, '0', STR_PAD_LEFT).str_pad((string) $i, 4, '0', STR_PAD_LEFT))->setType($type)->setChapelet($bundle)->setReserved(false));
        }
        $this->manager->flush();
        return $code;
    }

    private function scan(string $code): array
    {
        $this->browser->request('POST', '/advinced/api/comptoir/'.$this->clientId, [], [], $this->headers, json_encode(['chapeletCode' => $code]));
        return json_decode($this->browser->getResponse()->getContent(), true);
    }

    private function sales(): array
    {
        $this->browser->request('GET', '/advinced/api/commandes/'.$this->clientId);
        self::assertResponseIsSuccessful();
        return json_decode($this->browser->getResponse()->getContent(), true);
    }

    public function testFirstFourBundlesAreFreeThenTheFifthIsPaidAndInvoiceKeepsSeparateLines(): void
    {
        for ($i = 1; $i <= 5; ++$i) {
            $payload = $this->scan($this->bundle());
            self::assertResponseIsSuccessful();
            self::assertNull($payload['tariff']); // Gifts and catalogue-only paid scans never claim a tier.
            if ($i <= 4) {
                self::assertSame(4 - $i, $payload['gift']['remainingChapelets']);
                self::assertStringContainsString('Chapelet offert', $payload['success']);
            } else self::assertNull($payload['gift']);
        }
        $sales = $this->sales();
        self::assertCount(5, $sales);
        self::assertCount(4, array_filter($sales, fn (array $sale): bool => $sale['offered']));
        self::assertEquals(100, array_sum(array_column($sales, 'total')));
        foreach ($sales as $sale) self::assertSame(10000, $sale['referenceCents']);
        $orders = $this->manager->getConnection()->fetchAllAssociative('SELECT field_tour_id, field_gift, total FROM commande WHERE field_tour_id = ?', [$this->tourId]);
        self::assertCount(5, $orders);
        self::assertEquals(4, array_sum(array_column($orders, 'field_gift')));
        self::assertSame(40, (int) $this->manager->getConnection()->fetchOne('SELECT COUNT(*) FROM lignes_commande l JOIN commande o ON l.commande_id = o.id WHERE o.field_gift = 1 AND CAST(l.prix_unitaire AS DECIMAL) = 0'));
        $ids = array_column($sales, 'id');
        $this->browser->request('GET', '/advinced/api/commandes/'.$this->clientId.'/facturation?'.http_build_query(['orders' => $ids]));
        self::assertResponseIsSuccessful();
        $quote = json_decode($this->browser->getResponse()->getContent(), true)['quote'];
        self::assertSame(12000, $quote['totalCents']);
        self::assertCount(2, $quote['lines']);
        // A later scan is outside the frozen selection, keeping this visit open.
        self::assertNull($this->scan($this->bundle())['gift']);
        $data = ['operationId' => '11111111-1111-4111-8111-111111111111', 'orderIds' => $ids, 'fingerprint' => $quote['fingerprint'],
            'deliveryConfirmed' => true, 'paymentMethod' => 'Espèces', 'paymentReceived' => true];
        $this->browser->request('POST', '/advinced/api/commandes/'.$this->clientId.'/valider-livraison', [], [], $this->headers, json_encode($data));
        self::assertResponseIsSuccessful();
        $invoiceId = json_decode($this->browser->getResponse()->getContent(), true)['invoiceId'];
        $invoice = $this->manager->find(Facture::class, $invoiceId);
        self::assertCount(2, $invoice->getLigneFactures());
        $gifts = $invoice->getLigneFactures()->filter(fn ($line) => $line->getDescription() === 'Offert en tournée');
        self::assertCount(1, $gifts);
        self::assertSame(40, $gifts->first()->getQuantite());
        self::assertSame(0.0, $gifts->first()->getMontantTotalHT());
        self::assertSame(100.0, $invoice->getMontantHT());
        self::assertSame(40000, $invoice->getOfferedDiscountHtCents());
        self::assertSame(500.0, $invoice->getGrossMontantHT());
        self::assertSame(400.0, $gifts->first()->getGrossMontantHT());
        self::assertSame(10.0, $gifts->first()->getDisplayUnitPriceHT());
        // Billing must not restore the four used gifts.
        self::assertNull($this->scan($this->bundle())['gift']);
        self::assertResponseIsSuccessful();
    }

    public function testGiftTakesPriorityAndOnlyTheFollowingPaidScanShowsTheTier(): void
    {
        $type = $this->manager->find(SimType::class, $this->typeId);
        $type->setQuotaSimOffertes(1);
        $this->manager->persist((new \App\Entity\Limitation())->setTypeCarte($type)->setLimite(30)->setPrix(1));
        $this->manager->flush();
        $gift = $this->scan($this->bundle());
        self::assertResponseIsSuccessful();
        self::assertNotNull($gift['gift']);
        self::assertNull($gift['tariff']);
        $paid = $this->scan($this->bundle());
        self::assertResponseIsSuccessful();
        self::assertNull($paid['gift']);
        self::assertSame(1000, $paid['tariff']['totalCents']);
        self::assertSame(11, $paid['tariff']['tiers'][0]['from']);
        foreach ($this->sales() as $sale) {
            self::assertSame($sale['offered'], $sale['tariff'] === null);
        }
    }

    public function testANewTourRestartsTheAllowanceDespiteHistoricalUsageAndInvoices(): void
    {
        $this->manager->getConnection()->executeStatement('UPDATE sim_type SET quota_sim_offertes = 1 WHERE id = ?', [$this->typeId]);
        self::assertNotNull($this->scan($this->bundle())['gift']);
        self::assertResponseIsSuccessful();
        self::assertNull($this->scan($this->bundle())['gift']);
        self::assertResponseIsSuccessful();
        $old = $this->manager->find(Tournee::class, $this->tourId);
        $new = (new Tournee())->setCommercial($old->getCommercial())->setZone($old->getZone())->setStatus('pending');
        $this->manager->persist($new);
        $this->manager->flush();
        $this->manager->getConnection()->executeStatement('UPDATE user SET tournee_id = ?, delivered = 0 WHERE id = ?', [$new->getId(), $this->clientId]);
        self::assertNotNull($this->scan($this->bundle())['gift']);
        self::assertResponseIsSuccessful();
        self::assertSame(2, (int) $this->manager->getConnection()->fetchOne('SELECT COUNT(*) FROM commande WHERE field_gift = 1'));
    }

    public function testOtherClientsAndTypesHaveIndependentAllowances(): void
    {
        $this->manager->getConnection()->executeStatement('UPDATE sim_type SET quota_sim_offertes = 1 WHERE id = ?', [$this->typeId]);
        self::assertNotNull($this->scan($this->bundle())['gift']);
        $type = (new SimType())->setNom('Second type')->setCode('tour-other')->setPrix('2')->setQuotaSimOffertes(1);
        $this->manager->persist($type);
        $this->manager->flush();
        self::assertNotNull($this->scan($this->bundle($type->getId()))['gift']);
        $client = SurpriseGiftEnvironment::reseller($this->manager, 'other-tour-client@example.test')
            ->setTournee($this->manager->find(Tournee::class, $this->tourId));
        $this->manager->flush();
        $this->clientId = $client->getId();
        $page = $this->browser->request('GET', '/management/advinced/list/commande/comptoir/s45'.$this->clientId.'214');
        $this->headers['HTTP_X_CSRF_TOKEN'] = $page->filter('[data-delivery-scanner-token-value]')->attr('data-delivery-scanner-token-value');
        self::assertNotNull($this->scan($this->bundle())['gift']);
        self::assertResponseIsSuccessful();
    }

    public function testDuplicateScanDoesNotConsumeAnotherGift(): void
    {
        $code = $this->bundle();
        $this->scan($code);
        self::assertResponseIsSuccessful();
        $this->scan($code);
        self::assertResponseStatusCodeSame(400);
        $payload = $this->scan($this->bundle());
        self::assertResponseIsSuccessful();
        self::assertSame(2, $payload['gift']['remainingChapelets']);
        self::assertSame(2, (int) $this->manager->getConnection()->fetchOne('SELECT COUNT(*) FROM commande WHERE field_gift = 1'));
    }

    public function testReferencePriceIsFrozenWhenTheCatalogueChangesAfterTheGift(): void
    {
        $this->scan($this->bundle());
        self::assertResponseIsSuccessful();
        $this->manager->getConnection()->executeStatement("UPDATE sim_type SET prix = '20' WHERE id = ?", [$this->typeId]);
        $sales = $this->sales();
        self::assertSame(10000, $sales[0]['referenceCents']);
        self::assertEquals(0, $sales[0]['total']);
        self::assertTrue($sales[0]['offered']);
    }

    public function testOldUnscopedUsageDoesNotReduceANewToursAllowance(): void
    {
        $usage = (new Usage())->setUser($this->manager->find(User::class, $this->clientId))->setType($this->manager->find(SimType::class, $this->typeId))->setConsomation(999);
        $this->manager->persist($usage);
        $this->manager->flush();
        self::assertSame(3, $this->scan($this->bundle())['gift']['remainingChapelets']);
        self::assertResponseIsSuccessful();
    }

    public function testInvalidStockRollsBackWithoutConsumingTheAllowance(): void
    {
        $code = $this->bundle();
        $this->manager->getConnection()->executeStatement('DELETE FROM carte_sim WHERE id = (SELECT id FROM carte_sim WHERE chapelet_id = (SELECT id FROM chapelet WHERE code_chapelet = ?) LIMIT 1)', [$code]);
        $this->scan($code);
        self::assertResponseStatusCodeSame(400);
        self::assertSame(0, (int) $this->manager->getConnection()->fetchOne('SELECT COUNT(*) FROM commande WHERE field_tour_id IS NOT NULL'));
        self::assertSame(0, (int) $this->manager->getConnection()->fetchOne('SELECT reserved FROM chapelet WHERE code_chapelet = ?', [$code]));
    }

    public function testClosedTourCannotGrantAnotherGift(): void
    {
        $code = $this->bundle();
        $this->manager->getConnection()->executeStatement("UPDATE tournee SET status = 'closed' WHERE id = ?", [$this->tourId]);
        $this->manager->clear();
        $result = $this->scan($code);
        self::assertResponseIsSuccessful();
        self::assertNull($result['gift']);
        self::assertSame(0, (int) $this->manager->getConnection()->fetchOne('SELECT COUNT(*) FROM commande WHERE field_tour_id IS NOT NULL'));
        self::assertSame(1, (int) $this->manager->getConnection()->fetchOne('SELECT reserved FROM chapelet WHERE code_chapelet = ?', [$code]));
    }

    public function testStandaloneSaleChargesNormallyAndInvoicesWithoutChangingAnyTour(): void
    {
        $db = $this->manager->getConnection();
        $db->executeStatement('UPDATE user SET tournee_id = NULL, delivered = 1 WHERE id = ?', [$this->clientId]);
        $this->manager->clear();
        $db->executeStatement("INSERT INTO limitation (type_carte_id, limite, prix) VALUES (?, 100, 1)", [$this->typeId]);
        self::assertNull($this->scan($this->bundle())['gift']);
        self::assertResponseIsSuccessful();
        $sale = $this->sales()[0];
        self::assertFalse($sale['offered']);
        self::assertEquals(100, $sale['total']);
        self::assertSame(0, (int) $db->fetchOne('SELECT COUNT(*) FROM usage WHERE user_id = ? AND type_id = ?', [$this->clientId, $this->typeId]));
        self::assertSame(0, (int) $db->fetchOne('SELECT COUNT(*) FROM commande WHERE field_tour_id IS NOT NULL'));
        $this->browser->request('GET', '/advinced/api/commandes/'.$this->clientId.'/facturation?'.http_build_query(['orders' => [$sale['id']]]));
        self::assertResponseIsSuccessful();
        $quote = json_decode($this->browser->getResponse()->getContent(), true)['quote'];
        self::assertNull($quote['tourId']);
        $data = ['operationId' => '77777777-7777-4777-8777-777777777777', 'orderIds' => [$sale['id']], 'fingerprint' => $quote['fingerprint'],
            'deliveryConfirmed' => true, 'paymentMethod' => 'Espèces', 'paymentReceived' => true];
        $url = '/advinced/api/commandes/'.$this->clientId.'/valider-livraison';
        $this->browser->request('POST', $url, [], [], $this->headers, json_encode($data));
        self::assertResponseIsSuccessful();
        $result = json_decode($this->browser->getResponse()->getContent(), true);
        self::assertNull($result['tourId']);
        self::assertFalse($result['visitCompleted']);
        self::assertSame(12000, $result['totalCents']);
        self::assertSame(0, (int) $db->fetchOne('SELECT completed FROM tournee WHERE id = ?', [$this->tourId]));
        self::assertSame(1, (int) $db->fetchOne('SELECT delivered FROM user WHERE id = ?', [$this->clientId]));
        $this->browser->request('POST', $url, [], [], $this->headers, json_encode($data));
        self::assertResponseIsSuccessful();
        self::assertSame($result, json_decode($this->browser->getResponse()->getContent(), true));
        $this->browser->request('GET', $result['invoiceUrl']);
        self::assertResponseIsSuccessful();
        $this->browser->request('GET', $result['pdfUrl']);
        self::assertResponseIsSuccessful();
        self::assertStringStartsWith('%PDF-', $this->browser->getResponse()->getContent());
        // Further ordinary sales remain possible after invoicing.
        self::assertNull($this->scan($this->bundle())['gift']);
        self::assertResponseIsSuccessful();
    }

    public function testStandaloneScansDoNotConsumeTheNextToursGiftAllowance(): void
    {
        $db = $this->manager->getConnection();
        $db->executeStatement('UPDATE user SET tournee_id = NULL WHERE id = ?', [$this->clientId]);
        $this->manager->clear();
        self::assertNull($this->scan($this->bundle())['gift']);
        self::assertResponseIsSuccessful();
        $db->executeStatement('UPDATE user SET tournee_id = ? WHERE id = ?', [$this->tourId, $this->clientId]);
        $this->manager->clear();
        self::assertSame(3, $this->scan($this->bundle())['gift']['remainingChapelets']);
        self::assertResponseIsSuccessful();
    }

    public function testStandaloneZeroPriceIsAllowedWithoutBeingMarkedAsATourGift(): void
    {
        $db = $this->manager->getConnection();
        $db->executeStatement('UPDATE user SET tournee_id = NULL WHERE id = ?', [$this->clientId]);
        $db->executeStatement("UPDATE sim_type SET prix = '0' WHERE id = ?", [$this->typeId]);
        $this->manager->clear();
        self::assertNull($this->scan($this->bundle())['gift']);
        self::assertResponseIsSuccessful();
        self::assertEquals(0, $this->sales()[0]['total']);
        self::assertFalse($this->sales()[0]['offered']);
    }

    public function testGiftOnlyTypeCannotBeScannedOutsideATour(): void
    {
        $db = $this->manager->getConnection();
        $db->executeStatement('UPDATE user SET tournee_id = NULL WHERE id = ?', [$this->clientId]);
        $db->executeStatement('UPDATE sim_type SET gift_only = 1 WHERE id = ?', [$this->typeId]);
        $this->manager->clear();
        $code = $this->bundle();
        $this->scan($code);
        self::assertResponseStatusCodeSame(400);
        self::assertSame(0, (int) $db->fetchOne('SELECT reserved FROM chapelet WHERE code_chapelet = ?', [$code]));
    }

    public function testGiftOnlyTypeIsFreeEvenWithAPositivePriceAndCannotBeSoldBeyondItsLimit(): void
    {
        $this->manager->getConnection()->executeStatement('UPDATE sim_type SET quota_sim_offertes = 1, gift_only = 1 WHERE id = ?', [$this->typeId]);
        self::assertNotNull($this->scan($this->bundle())['gift']);
        self::assertResponseIsSuccessful();
        self::assertSame('0.00', $this->manager->getConnection()->fetchOne('SELECT total FROM commande WHERE field_gift = 1'));
        self::assertSame($this->tourId, (int) $this->manager->getConnection()->fetchOne('SELECT tournee_id FROM user WHERE id = ?', [$this->clientId]));
        self::assertSame(0, (int) $this->manager->getConnection()->fetchOne('SELECT completed FROM tournee WHERE id = ?', [$this->tourId]));
        $next = $this->bundle();
        $this->scan($next);
        self::assertResponseStatusCodeSame(400);
        self::assertSame(0, (int) $this->manager->getConnection()->fetchOne('SELECT reserved FROM chapelet WHERE code_chapelet = ?', [$next]));
    }

    public function testARegularZeroPriceTypeWithoutAnOfferRemainsAllowed(): void
    {
        $this->manager->getConnection()->executeStatement("UPDATE sim_type SET quota_sim_offertes = 0, prix = '0' WHERE id = ?", [$this->typeId]);
        self::assertNull($this->scan($this->bundle())['gift']);
        self::assertResponseIsSuccessful();
        self::assertSame('0.00', $this->manager->getConnection()->fetchOne('SELECT total FROM commande WHERE field_tour_id IS NOT NULL'));
        self::assertSame(0, (int) $this->manager->getConnection()->fetchOne('SELECT field_gift FROM commande WHERE field_tour_id IS NOT NULL'));
    }
}
