<?php

namespace App\Tests\Support;

use App\Entity\CarteSim;
use App\Entity\Chapelet;
use App\Entity\ChapeletCodeFormat;
use App\Entity\Commande;
use App\Entity\Commercial;
use App\Entity\Facture;
use App\Entity\Limitation;
use App\Entity\Quota;
use App\Entity\SimType;
use App\Entity\SymaBusinessConfig;
use App\Entity\Tournee;
use App\Entity\Zone;

use Doctrine\ORM\EntityManager;
use DateTimeImmutable;

final class AsyncUiEnvironment
{
    public static function seed(EntityManager $manager): array
    {
        $password = password_hash('Ajax-test-local-2026!', PASSWORD_BCRYPT);
        $admin = SurpriseGiftEnvironment::reseller($manager, 'admin-ajax@example.test')->setRoles(['ROLE_SUPER_ADMIN'])->setType('Administration')->setCodeClient('C12345678')->setNomResponsable('Admin test')->setPassword($password);
        $reseller = SurpriseGiftEnvironment::reseller($manager, 'client-ajax@example.test')->setCodeClient('C12345679')->setNomResponsable('Client test')->setNomSociete('Boutique AJAX')->setAdresse('12 rue des Tests')->setCodePostal('75001')->setVille('Paris')->setPays('France')->setPassword($password)->setLatitude(48.8566)->setLongitude(2.3522);
        SurpriseGiftEnvironment::reseller($manager, 'commercial-ajax@example.test')->setRoles(['ROLE_COMMERCIAL'])->setType('Commercial')->setCodeClient('C12345680')->setNomResponsable('Commercial test')->setPassword($password);
        $quota = (new Quota())->setNom('Quota démonstration')->setCode('AJAX')->setSim5Quota('100')->setSim10Quota('100')->setSim15Quota('100')->setSim20Quota('100');
        $manager->persist($quota);
        $reseller->setQuotas($quota);
        $config = (new SymaBusinessConfig())->setNomDuResponsable('Test')->setEmail('test@example.test')->setNumeroDeTelephone('0600000000')->setNumeroDeFixe('0100000000')
            ->setRaisonSociale('Symboost - Démonstration isolée')->setNumeroDeRegistre('TEST')->setFormeJuridique('SAS')->setCodeApeNaf('0000Z')->setCapitalSocial('1000')
            ->setNumeroDeTvaIntracommunautaire('FR00000000000')->setNumeroSiret('00000000000000')->setAdresse('Adresse de test');
        $manager->persist($config);
        $types = [];
        foreach ([5, 10, 15, 20] as $amount) {
            $type = (new SimType())->setNom('Carte Sim '.$amount)->setCode('cartesim'.str_pad((string) $amount, 2, '0', STR_PAD_LEFT))->setPrix('2.47');
            $manager->persist($type);
            $type->setQuotaLimit($quota, 100);
            $reseller->usageFor($type, true)->setUsed((int) $reseller->{'getSim'.$amount.'Usage'}());
            $types[] = $type;
        }
        $manager->persist((new Limitation())->setLimite(100)->setPrix(2.47)->setTypeCarte($types[0]));
        $manager->persist((new ChapeletCodeFormat())->setNom('Format démonstration')->setPrefixe('02GBA')->setNombreChiffres(9));
        for ($index = 1; $index <= 3; ++$index) {
            $chapelet = (new Chapelet())->setCodeChapelet('02GBA'.str_pad((string) $index, 9, '0', STR_PAD_LEFT))->setTypeCartes($types[0])->setReserved(false)->setCreatedAt(new DateTimeImmutable())->setUpdatedAt(new DateTimeImmutable());
            $manager->persist($chapelet);
            for ($cardIndex = 1; $cardIndex <= 5; ++$cardIndex) {
                $card = (new CarteSim())->setSerialNumber('8988000000000'.str_pad((string) ($index * 10 + $cardIndex), 6, '0', STR_PAD_LEFT))->setType($types[0])->setChapelet($chapelet)->setReserved(false);
                $manager->persist($card);
            }
        }
        for ($index = 1; $index <= 2; ++$index) {
            $order = (new Commande())->setNumero('AJAX-ORDER-'.$index)->setCodeClient('C12345679')->setUser($reseller)->setSimType('Carte Sim 5')->setTypeSim($types[0])->setQte(5)->setQtevalidee(0)->setTotal(12.35)->setMontantHt(10.29)->setStatus('en_attente')->setCanalVente(Commande::CANAL_CLIENT)->setCreatedAt(new DateTimeImmutable());
            $manager->persist($order);
            $invoice = (new Facture())->setNumeroFacture('AJAX-FACTURE-'.$index)->setClient($reseller)->setCreatedAt(new DateTimeImmutable())->setMontantHT(10)->setMontantTVA(2)->setMontantTTC(12)->setStatutPaiement('En attente')->setModePaiement('Non réglé')->setType('FAC');
            $manager->persist($invoice);
        }
        $commercial = (new Commercial())->setNom('Commercial test')->setEmail('commercial-ajax@example.test');
        $zone = (new Zone())->setCodeZone('AJAX-ZONE')->setNom('Zone démonstration')->setDescription('Zone de test')->setStatut('encours')->setLanced(true);
        $tour = (new Tournee())->setCommercial($commercial)->setZone($zone)->setCompleted(false)->setStatus('pending');
        $reseller->setCodeZone($zone)->setTournee($tour)->setDelivered(false);
        $manager->persist($commercial);
        $manager->persist($zone);
        $manager->persist($tour);
        $manager->flush();
        return compact('admin', 'reseller', 'quota', 'config', 'types', 'commercial', 'zone', 'tour');
    }
}
