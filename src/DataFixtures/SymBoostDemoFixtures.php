<?php

namespace App\DataFixtures;

use App\Entity\{Banner, Bonus, CarteSim, Chapelet, ChapeletCodeFormat, ClientFinal, Commande, CommandeItem, Commercial, EmailTemplate, Facture, FieldSaleInvoice, LigneFacture, LignesCommande, Limitation, OrderCheckout, PendingSimCards, Quota, SimType, SurpriseCampaign, Tournee, Usage, User, Zone, ShippingAddress, SymaBusinessConfig};
use App\Email\{EmailCatalog, EmailContent};
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Bundle\FixturesBundle\FixtureGroupInterface;
use Doctrine\Persistence\ObjectManager;
use Doctrine\ORM\EntityManagerInterface;
use App\Service\{SimPricing, TourneeHistoryRecorder};
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/** Optional sample business data, identified by reserved demo codes and addresses. */
final class SymBoostDemoFixtures extends Fixture implements FixtureGroupInterface
{
    public function __construct(private readonly UserPasswordHasherInterface $hasher, private readonly KernelInterface $kernel) {}

    public static function getGroups(): array { return ['symboost-demo']; }

    public function load(ObjectManager $manager): void
    {
        $password = $_SERVER['SYMBOOST_DEMO_PASSWORD'] ?? $_ENV['SYMBOOST_DEMO_PASSWORD'] ?? getenv('SYMBOOST_DEMO_PASSWORD');
        // Loading the ordinary fixture collection must not add demo accounts by default.
        if ($password === false || $password === '') return;
        if (!in_array($this->kernel->getEnvironment(), ['dev', 'test'], true)) {
            throw new \LogicException('Les données de démonstration sont réservées aux environnements dev et test.');
        }
        if (!is_string($password) || strlen($password) < 8) {
            throw new \LogicException('Définissez SYMBOOST_DEMO_PASSWORD (8 caractères minimum) pour les comptes de démonstration.');
        }
        if (!$manager instanceof EntityManagerInterface) throw new \LogicException('Un gestionnaire Doctrine ORM est nécessaire.');
        $manager->wrapInTransaction(function () use ($manager, $password): void {
            $this->populate($manager, $password);
        });
    }

    private function populate(ObjectManager $manager, string $password): void
    {
        $content = new EmailContent();
        foreach (array_keys(EmailCatalog::all()) as $key) {
            if (!$manager->find(EmailTemplate::class, $key)) $manager->persist(new EmailTemplate($key, $content->original($key)));
        }
        if (!$manager->getRepository(Banner::class)->findOneBy(['nom' => 'Démo SymBoost'])) {
            $manager->persist((new Banner())->setNom('Démo SymBoost')->setImage('symboost-demo.svg'));
        }
        if (!$manager->getRepository(SymaBusinessConfig::class)->findOneBy([])) {
            $manager->persist((new SymaBusinessConfig())->setNomDuResponsable('Administration démo')->setEmail('admin@example.test')
                ->setNumeroDeTelephone('0000000000')->setNumeroDeFixe('0000000000')->setRaisonSociale('SymBoost Démo')
                ->setAdresse('10 rue de démonstration, 59000 Lille')->setNumeroDeRegistre('000000000')
                ->setFormeJuridique('SARL')->setCodeApeNaf('47.42Z')->setCapitalSocial('1000')
                ->setNumeroDeTvaIntracommunautaire('FR00000000000')->setNumeroSiret('00000000000000')
                ->setPrefixeFacture('SB')->setPrefixeAvoir('AV')->setFormatDateFacture('DDMMYYYY')
                ->setLongueurCompteurFacture(3)->setFormatNomFichierFacture('{type}_{reference}_{client}'));
        }
        $manager->flush();

        $quotas = [];
        foreach (['Starter' => ['first', 10], 'Advanced' => ['second', 20], 'Premium' => ['third', 30], 'Supreme' => ['fourth', 40]] as $name => [$code, $discount]) {
            $quota = $manager->getRepository(Quota::class)->findOneBy(['nom' => $name]);
            if (!$quota) {
                $legacyLimit = (string) (20 + ($discount / 10 - 1) * 10);
                $quota = (new Quota())->setNom($name)->setCode($code)->setDiscountPercentage((string) $discount)
                    ->setSim5Quota($legacyLimit)->setSim10Quota($legacyLimit)->setSim15Quota($legacyLimit)->setSim20Quota($legacyLimit);
                $manager->persist($quota);
                $manager->flush();
            }
            $quotas[] = $quota;
        }
        $formats = $types = [];
        foreach (['991' => 'SYM DEMO'] as $prefix => $name) {
            $format = $manager->getRepository(ChapeletCodeFormat::class)->findOneBy(['prefixe' => (string) $prefix]);
            if (!$format) {
                $format = (new ChapeletCodeFormat())->setNom($name)->setPrefixe((string) $prefix)->setNombreChiffres(12)->setActif(true);
                $manager->persist($format);
                $manager->flush();
            } elseif ($format->getNom() !== $name || $format->getNombreChiffres() !== 12 || !$format->isActif()) {
                throw new \LogicException('Le préfixe 991 est déjà utilisé par un autre format.');
            }
            $formats[] = $format;
        }
        foreach (['DEMO-SYMA-5' => ['SYMA 5 · Démo', '3.00'], 'DEMO-SYMA-10' => ['SYMA 10 · Démo', '5.00'],
            'DEMO-SYMA-15' => ['SYMA 15 · Démo', '7.00'], 'DEMO-SYMA-20' => ['SYMA 20 · Démo', '12.00'],
            'DEMO-SYMA-CADEAU' => ['SYMA cadeau · Démo', '1.50']] as $code => [$name, $price]) {
            $type = $manager->getRepository(SimType::class)->findOneBy(['code' => $code]);
            if (!$type) {
                $giftOnly = $code === 'DEMO-SYMA-CADEAU';
                $type = (new SimType())->setNom($name)->setCode($code)->setPrix($price)->setCardsPerBundle(5)
                    ->setChapeletCodeFormat($formats[0])->setGiftOnly($giftOnly)->setQuotaSimOffertes($giftOnly ? 2 : 0)
                    ->setDisplayPosition(count($types) + 1);
                if (!$type->isGiftOnly()) foreach ($quotas as $index => $quota) $type->setQuotaLimit($quota, ($index + 1) * 5);
                $manager->persist($type);
                $manager->flush();
            } elseif ($type->getNom() !== $name) throw new \LogicException('Un code de type de démonstration est déjà utilisé.');
            $types[] = $type;
        }
        foreach ([10 => 2.50, 25 => 2.75] as $limit => $price) {
            if (!$manager->getRepository(Limitation::class)->findOneBy(['typeCarte' => $types[0], 'limite' => $limit])) {
                $manager->persist((new Limitation())->setTypeCarte($types[0])->setLimite($limit)->setPrix($price));
            }
        }
        $manager->flush();
        $zones = $sales = $clients = $newTours = [];
        foreach (['Lille', 'Roubaix', 'Tourcoing'] as $index => $city) {
            $zone = $manager->getRepository(Zone::class)->findOneBy(['codeZone' => 'DEMO-Z'.$index]);
            if (!$zone) {
                $zone = (new Zone())->setCodeZone('DEMO-Z'.$index)->setNom($city.' · Démo')->setStatut('encours')->setLanced(true);
                $manager->persist($zone);
                $manager->flush();
            } elseif ($zone->getNom() !== $city.' · Démo') throw new \LogicException('Un code de zone de démonstration est déjà utilisé.');
            $zones[] = $zone;
            $sales[] = $this->user($manager, $password, 'commercial'.$index.'@example.test', 'Commercial démo '.$city, true);
            for ($n = 0; $n < 2; ++$n) {
                $client = $this->user($manager, $password, 'revendeur'.$index.$n.'@example.test', 'Responsable démo '.$city.' '.$n, false);
                if ($client->getCodeClient() !== null && $client->getCodeClient() !== 'C990000'.$index.$n) throw new \LogicException('Un compte utilise déjà une adresse de démonstration.');
                if (!$client->getCodeZone()) {
                    $client->setCodeClient('C990000'.$index.$n)->setNomSociete('Boutique démo '.$city.' '.$n)
                        ->setCodeZone($zone)->setQuotas($quotas[$index])->setAdresse('10 rue de démonstration')
                        ->setVille($city)->setCodePostal(['59000', '59100', '59200'][$index])->setPays('France')
                        ->setSim5Usage(0)->setSim10Usage(0)->setSim15Usage(0)->setSim20Usage(0)->setTotalBonus('0.00');
                }
                $clients[] = $client;
            }
        }
        $manager->flush();
        foreach ($zones as $index => $zone) {
            $seller = $manager->getRepository(Commercial::class)->findOneBy(['email' => 'commercial'.$index.'@example.test']);
            if (!$seller) {
                $seller = (new Commercial())->setNom($sales[$index]->getNomResponsable())->setEmail('commercial'.$index.'@example.test');
                $manager->persist($seller);
                $manager->flush();
            }
            $tour = $manager->getRepository(Tournee::class)->findOneBy(['zone' => $zone, 'commercial' => $seller]);
            if (!$tour) {
                $tour = (new Tournee())->setZone($zone)->setCommercial($seller)->setStatus('pending')
                    ->setCompleted(false)->setStartedAt(new \DateTimeImmutable());
                $manager->persist($tour);
                $newTours[$index] = $tour;
                foreach (array_slice($clients, $index * 2, 2) as $client) {
                    if ($client->getTournee() !== null) throw new \LogicException('Un client de démonstration appartient déjà à une tournée.');
                    $tour->addClient($client);
                }
            }
        }
        $manager->flush();
        if ($manager instanceof EntityManagerInterface) {
            $history = new TourneeHistoryRecorder($manager);
            foreach ($zones as $index => $zone) {
                $seller = $manager->getRepository(Commercial::class)->findOneBy(['email' => 'commercial'.$index.'@example.test']);
                $tour = $manager->getRepository(Tournee::class)->findOneBy(['zone' => $zone, 'commercial' => $seller]);
                if (!$tour) continue;
                $exists = $manager->getConnection()->fetchOne('SELECT id FROM tournee_client_history WHERE tournee_id = ?', [$tour->getId()]);
                if ($exists === false) $history->recordAssignments($tour, array_slice($clients, $index * 2, 2));
            }
        }
        foreach ($clients as $client) {
            if (!$manager->getRepository(ShippingAddress::class)->findOneBy(['owner' => $client])) {
                $address = new ShippingAddress($client);
                $address->addressLine1 = $client->getAdresse();
                $address->postalCode = $client->getCodePostal();
                $address->city = $client->getVille();
                $address->isDefault = true;
                $manager->persist($address);
            }
        }
        foreach ($types as $index => $type) {
            for ($bundle = 1; $bundle <= 3; ++$bundle) {
                $code = '991'.sprintf('%012d', 900000 + $index * 100 + $bundle);
                if ($manager->getRepository(Chapelet::class)->findOneBy(['codeChapelet' => $code])) continue;
                $chapelet = (new Chapelet())->setCodeChapelet($code)->setTypeCartes($type)->setReserved(false);
                $manager->persist($chapelet);
                for ($card = 0; $card < $chapelet->getCardsPerBundle(); ++$card) {
                    $serial = sprintf('990%016d', ($index + 1) * 10000 + $bundle * 100 + $card);
                    if ($manager->getRepository(CarteSim::class)->findOneBy(['serialNumber' => $serial]) || $manager->getRepository(PendingSimCards::class)->findOneBy(['serialNumber' => $serial])) throw new \LogicException('Collision de numéro de série de démonstration.');
                    $manager->persist((new CarteSim())->setSerialNumber($serial)->setType($type)->setChapelet($chapelet)->setReserved(false));
                }
                $manager->flush();
            }
        }
        $pendingCode = '991'.sprintf('%012d', 900999);
        if (!$manager->getRepository(Chapelet::class)->findOneBy(['codeChapelet' => $pendingCode])) {
            $bundle = (new Chapelet())->setCodeChapelet($pendingCode)->setTypeCartes($types[1])->setReserved(false);
            $manager->persist($bundle);
            for ($n = 0; $n < $bundle->getCardsPerBundle(); ++$n) {
                $serial = sprintf('990%016d', 99900 + $n);
                if ($manager->getRepository(CarteSim::class)->findOneBy(['serialNumber' => $serial]) || $manager->getRepository(PendingSimCards::class)->findOneBy(['serialNumber' => $serial])) throw new \LogicException('Collision de série de préproduction.');
                $manager->persist((new PendingSimCards())->setSerialNumber($serial)->setType($types[1])->setChapelet($bundle)->setImportedCsv(false));
            }
            $manager->flush();
        }
        foreach ($clients as $index => $client) {
            $number = 'DEMO-C'.sprintf('%06d', $index + 1);
            if ($manager->getRepository(Commande::class)->findOneBy(['numero' => $number])) continue;
            $type = $types[$index % 2];
            $quantity = $type->getCardsPerBundle();
            $price = (new SimPricing())->forUser($client, $type);
            if ($index === 3) {
                $price['unitPriceCents'] = $price['baseUnitPriceCents'];
                $price['discountBasisPoints'] = 0;
            }
            $unit = $price['unitPriceCents'];
            $status = ['en_attente', 'en_cours', 'validee', 'validee', 'livree', 'annulee'][$index];
            $order = (new Commande())->setNumero($number)->setUser($client)->setCodeClient($client->getCodeClient())
                ->setCanalVente($index === 3 ? Commande::CANAL_COMPTOIR : Commande::CANAL_CLIENT)
                ->setPriceBasis('ht')->setQte($quantity)->setQtevalidee(0)
                ->setStatus($status === 'annulee' ? 'annulee' : 'en_attente')->setTypeSim($type)->setSimType($type->getNom())->setTotal(number_format($unit * $quantity / 100, 2, '.', ''))
                ->setMontantHt($unit * $quantity / 100)->setFactured(false);
            $order->addRequestedItem(new CommandeItem($order, $type, $quantity, $unit, $price['baseUnitPriceCents'], $price['discountBasisPoints']));
            if ($index !== 3 && $status !== 'annulee') $client->usageFor($type, true)->consume(1);
            $manager->persist($order);
            $manager->flush();
            if (in_array($status, ['en_cours', 'validee', 'livree'], true)) {
                $bundleIndex = match ($index) { 1, 2 => 1, 3, 4 => 2 };
                $typeIndex = $index % 2;
                $bundleCode = '991'.sprintf('%012d', 900000 + $typeIndex * 100 + $bundleIndex);
                $bundle = $manager->getRepository(Chapelet::class)->findOneBy(['codeChapelet' => $bundleCode]);
                $cards = $manager->getRepository(CarteSim::class)->findBy(['chapelet' => $bundle], ['id' => 'ASC']);
                if ($status === 'en_cours') $cards = array_slice($cards, 0, 1);
                if (!$bundle || count($cards) !== ($status === 'en_cours' ? 1 : $quantity)) throw new \LogicException('Stock de démonstration incomplet.');
                foreach ($cards as $card) {
                    if ($card->isReserved() || $card->getPurchasedBy()) throw new \LogicException('Carte de démonstration déjà utilisée.');
                    $card->setReserved(true)->setPurchasedBy($client)->setUser($client)->setCanalVente('Vente via Application');
                    $line = (new LignesCommande())->setCommande($order)->setNumeroCommande($number)->setCartesSims($card)
                        ->setTypeSim($type)->setPrixUnitaire(number_format($unit / 100, 2, '.', ''))->setSerialNumber($card->getSerialNumber());
                    $order->addLignesCommande($line);
                    $manager->persist($line);
                }
                if ($status !== 'en_cours') $bundle->setReserved(true);
                $order->recordPrepared($type, count($cards));
                if ($status === 'livree') $order->setStatus('livree');
            }
        }
        $manager->flush();
        foreach ([0 => [0, 3, false], 1 => [4, 1, true]] as $index => [$typeIndex, $bundleIndex, $gift]) {
            $number = 'DEMO-T'.sprintf('%06d', $index + 1);
            if ($manager->getRepository(Commande::class)->findOneBy(['numero' => $number])) continue;
            $client = $clients[$index];
            $tour = $client->getTournee();
            $seller = $sales[0];
            $type = $types[$typeIndex];
            $bundleCode = '991'.sprintf('%012d', 900000 + $typeIndex * 100 + $bundleIndex);
            $bundle = $manager->getRepository(Chapelet::class)->findOneBy(['codeChapelet' => $bundleCode]);
            if (!$tour || !$bundle || $bundle->isReserved()) throw new \LogicException('Tournée ou stock de démonstration indisponible.');
            $cards = $manager->getRepository(CarteSim::class)->findBy(['chapelet' => $bundle], ['id' => 'ASC']);
            if (count($cards) !== $bundle->getCardsPerBundle()) throw new \LogicException('Chapelet de démonstration incomplet.');
            // These demo types have no prior field sales for this client. The first
            // configured tier applies to the first five SIMs of the normal sale.
            $unitCents = $gift ? (int) round((float) $type->getPrix() * 100) : 250;
            $reference = $unitCents * count($cards);
            $total = $gift ? 0 : $reference;
            $tariff = $gift ? null : ['version' => 1, 'totalCents' => $total,
                'tiers' => [['from' => 1, 'to' => count($cards), 'quantity' => count($cards), 'unitPriceCents' => $unitCents]],
                'catalogueQuantity' => 0, 'catalogueUnitPriceCents' => (int) round((float) $type->getPrix() * 100)];
            $order = (new Commande())->setNumero($number)->setUser($client)->setCodeClient($client->getCodeClient())
                ->setCanalVente(Commande::CANAL_TERRAIN)->setPriceBasis('ht')->setQte(count($cards))->setQtevalidee(count($cards))
                ->setStatus('validee')->setTypeSim($type)->setSimType($type->getNom())->setTotal(number_format($total / 100, 2, '.', ''))
                ->setMontantHt($total / 100)->setFactured(false)->setFieldSeller($seller)->setFieldTour($tour)
                ->setSoldBy($seller->getNomResponsable())->setFieldGift($gift)->setFieldReferenceCents($reference)->setFieldCounterGeneration(0)->setFieldTariff($tariff);
            $manager->persist($order);
            foreach ($cards as $card) {
                if ($card->isReserved() || $card->getPurchasedBy()) throw new \LogicException('Carte de démonstration déjà utilisée.');
                $card->setReserved(true)->setPurchasedBy($client)->setUser($client)->setCanalVente('Vente Terrain')->setSoldBy($seller->getNomResponsable());
                $line = (new LignesCommande())->setCommande($order)->setNumeroCommande($number)->setCartesSims($card)
                    ->setTypeSim($type)->setPrixUnitaire(number_format($total / count($cards) / 100, 2, '.', ''))->setSerialNumber($card->getSerialNumber());
                $order->addLignesCommande($line);
                $manager->persist($line);
            }
            $bundle->setReserved(true)->setSoldBy($seller->getNomResponsable());
            $usage = $manager->getRepository(Usage::class)->findOneBy(['user' => $client, 'type' => $type]);
            if (!$usage) $usage = (new Usage())->setUser($client)->setType($type)->setConsomation(0);
            $usage->setConsomation($usage->getConsomation() + count($cards));
            $manager->persist($usage);
        }
        $manager->flush();
        foreach (['DEMO-T000001' => 'DEMO-F000007', 'DEMO-C000003' => 'DEMO-F000003', 'DEMO-C000005' => 'DEMO-F000005'] as $orderNumber => $number) {
            if ($manager->getRepository(Facture::class)->findOneBy(['numeroFacture' => $number])) continue;
            $order = $manager->getRepository(Commande::class)->findOneBy(['numero' => $orderNumber]);
            if (!$order || $order->isFactured()) continue;
            $client = $order->getUser();
            $ht = $order->getDisplayHtCents() / 100;
            $invoice = (new Facture())->setNumeroFacture($number)->setType('FAC')->setClient($client)
                ->setMontantHT($ht)->setMontantTVA(round($ht * .2, 2))->setMontantTTC(round($ht * 1.2, 2))
                ->setStatutPaiement('Non payé')->setModePaiement('Non défini');
            if ($orderNumber === 'DEMO-C000005') $invoice->setStatutPaiement('Payé')->setModePaiement('Virement')->setPaiementAt(new \DateTimeImmutable());
            $invoice->addOrder($order);
            if ($order->isVenteTerrain()) $invoice->getOrderLinks()->first()->confirm($order->getQte(), $sales[0]->getUserIdentifier());
            $line = (new LigneFacture())->setDescription($order->getSimType())->setTypeCarteSim(mb_substr($order->getSimType(), 0, 20))
                ->setQuantite($order->getQte())->setPrixUnitaireHT($ht / $order->getQte())->setMontantTotalHT($ht);
            if ($order->isFieldGift()) $line->setOfferedDiscountHtCents($order->getFieldReferenceCents() ?? 0)->setDescription('Offert en tournée');
            $invoice->addLigneFacture($line);
            $order->setFactured(true);
            $manager->persist($invoice);
        }
        $manager->flush();
        $receiptId = '00000000-0000-4000-8000-000000000001';
        if (!$manager->find(FieldSaleInvoice::class, $receiptId)) {
            $invoice = $manager->getRepository(Facture::class)->findOneBy(['numeroFacture' => 'DEMO-F000007']);
            if ($invoice) {
                $receipt = new FieldSaleInvoice($receiptId, $clients[0], $sales[0], $invoice, hash('sha256', 'symboost-demo-field-sale'));
                $receipt->recordVisit($clients[0]->getTournee()?->getId() ?? 0, false);
                $manager->persist($receipt);
            }
        }
        // One newly created tour illustrates the awaiting-closure state.
        if (isset($newTours[2]) && $manager instanceof EntityManagerInterface) {
            $history = new TourneeHistoryRecorder($manager);
            $now = new \DateTimeImmutable();
            foreach (array_slice($clients, 4, 2) as $client) {
                $history->recordVisit($newTours[2], $client, $now);
                $client->setDelivered(true)->setLastVisite($now)->setTournee(null);
            }
            $newTours[2]->setCompleted(true);
        }
        $delivered = $manager->getRepository(Commande::class)->findOneBy(['numero' => 'DEMO-C000005']);
        if ($delivered && $delivered->getStatus() === 'livree') {
            foreach (array_slice($delivered->getLignesCommandes()->toArray(), 0, 2) as $index => $line) {
                $serial = $line->getSerialNumber();
                if ($serial && !$manager->getRepository(ClientFinal::class)->findOneBy(['serialNumber' => $serial])) {
                    $manager->persist((new ClientFinal())->setSerialNumber($serial)->setNom('Client final démo '.($index + 1))
                        ->setEmail('clientfinal'.$index.'@example.test')->setTelephone('0600000000')->setAdresse('10 rue de démonstration'));
                }
            }
        }
        foreach ($clients as $index => $client) {
            $motif = 'Bonus de démonstration '.($index + 1);
            if (!$manager->getRepository(Bonus::class)->findOneBy(['user' => $client, 'motif' => $motif])) {
                $bonus = (new Bonus())->setUser($client)->setValeur('50')->setmotif($motif)->setCreatedAt(new \DateTimeImmutable());
                $bonus->startConsumptionTracking();
                $client->setTotalBonus(number_format(((float) $client->getTotalBonus()) + 50, 2, '.', ''));
                $manager->persist($bonus);
            }
        }
        $manager->flush();
        if (!$manager->getRepository(Facture::class)->findOneBy(['numeroFacture' => 'DEMO-A000005'])) {
            $client = $clients[4];
            $bonus = $manager->getRepository(Bonus::class)->findOneBy(['user' => $client, 'motif' => 'Bonus de démonstration 5']);
            $origin = $manager->getRepository(Facture::class)->findOneBy(['numeroFacture' => 'DEMO-F000005']);
            if ($bonus && $origin) {
                $price = (new SimPricing())->forUser($client, $types[0]);
                $htCents = $price['unitPriceCents'] * $types[0]->getCardsPerBundle();
                $ttcCents = $htCents + intdiv($htCents + 2, 5);
                $bonus->consume($ttcCents);
                $client->setTotalBonus(number_format(((float) $client->getTotalBonus()) - $ttcCents / 100, 2, '.', ''));
                $usage = $client->usageFor($types[0], true);
                $usage->redeem(1, $ttcCents);
                $credit = (new Facture())->setNumeroFacture('DEMO-A000005')->setType('AVV')->setClient($client)
                    ->setStatutPaiement('Non payé')->setModePaiement('Bonus')->setFactureOrigine($origin)
                    ->setMontantHT(-$htCents / 100)->setMontantTVA(-($ttcCents - $htCents) / 100)->setMontantTTC(-$ttcCents / 100);
                $credit->addLigneFacture((new LigneFacture())->setTypeCarteSim(mb_substr($types[0]->getNom(), 0, 20))
                    ->setDescription('Échange de bonus · Démo')->setQuantite($types[0]->getCardsPerBundle())
                    ->setPrixUnitaireHT(-$price['unitPriceCents'] / 100)->setMontantTotalHT(-$htCents / 100));
                $usage->clearBonus();
                $manager->persist($credit);
            }
        }
        foreach ([0, 1] as $index) {
            $draft = str_repeat((string) ($index + 1), 32);
            if ($manager->getRepository(OrderCheckout::class)->findOneBy(['draft' => $draft])) continue;
            $type = $types[0];
            $price = (new SimPricing())->forUser($clients[$index], $type);
            $line = ['type' => $type, 'quantity' => 1, 'cardsPerBundle' => $type->getCardsPerBundle(),
                'unitPriceCents' => $price['unitPriceCents'], 'baseUnitPriceCents' => $price['baseUnitPriceCents'],
                'discountBasisPoints' => $price['discountBasisPoints'], 'totalCents' => $price['unitPriceCents'] * $type->getCardsPerBundle()];
            $checkout = new OrderCheckout($clients[$index], $draft, [$line], false);
            if ($index === 1) $checkout->expire();
            $manager->persist($checkout);
        }
        if (!$manager->getRepository(SurpriseCampaign::class)->findOneBy(['name' => 'Campagne démo'])) {
            $manager->persist((new SurpriseCampaign())->setName('Campagne démo')->setSimType($types[4])
                ->setQuantity(1)->setUnitPriceCents(0)->setAudience('selected')->setResellers($clients)
                ->setStartsAt(new \DateTimeImmutable('tomorrow'))->setEndsAt(new \DateTimeImmutable('+7 days'))->setStatus('draft'));
        }
        $manager->flush();
    }

    private function user(ObjectManager $manager, string $password, string $email, string $name, bool $commercial): User
    {
        $user = $manager->getRepository(User::class)->findOneBy(['email' => $email]);
        if ($user instanceof User) {
            if ($user->getNomResponsable() !== $name || $user->getType() !== ($commercial ? 'Commercial' : 'Revendeur')) {
                throw new \LogicException('Une adresse de démonstration est déjà utilisée par un autre compte.');
            }
            return $user;
        }
        $user = (new User())->setEmail($email)->setNomResponsable($name)->setTelephoneMobile('0600000000')
            ->setRoles($commercial ? ['ROLE_COMMERCIAL', 'ROLE_USER'] : ['ROLE_USER'])->setIsCommercial($commercial)
            ->setType($commercial ? 'Commercial' : 'Revendeur')->setVerified(true)->setMustChangePassword(false)
            ->setSim5Usage(0)->setSim10Usage(0)->setSim15Usage(0)->setSim20Usage(0);
        if ($commercial) {
            $modules = match ($email) {
                'commercial0@example.test' => ['pointage', 'tournees', 'hors_tournee'],
                'commercial1@example.test' => ['pointage'],
                default => ['tournees', 'hors_tournee'],
            };
            $user->setCommercialModules($modules);
        }
        $user->setPassword($this->hasher->hashPassword($user, $password));
        $manager->persist($user);
        $manager->flush();
        return $user;
    }
}
