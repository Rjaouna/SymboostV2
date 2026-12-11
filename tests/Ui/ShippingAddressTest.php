<?php

namespace App\Tests\Ui;

use App\Entity\{Commande, OrderCheckout, ShippingAddress, User};
use App\Tests\Support\{AsyncUiEnvironment, SurpriseGiftEnvironment};
use Doctrine\Common\EventManager;
use Doctrine\ORM\{EntityManager, EntityManagerInterface};
use Symfony\Bundle\FrameworkBundle\{KernelBrowser, Test\WebTestCase};

final class ShippingAddressTest extends WebTestCase
{
    private KernelBrowser $browser;
    private EntityManagerInterface $manager;
    private array $fixture;

    protected function setUp(): void
    {
        $this->browser = static::createClient(); $this->browser->disableReboot(); $this->browser->catchExceptions(true);
        $this->manager = static::getContainer()->get(EntityManagerInterface::class);
        self::assertTrue($this->manager->getConnection()->getParams()['memory'] ?? false);
        $isolated = SurpriseGiftEnvironment::manager($this->manager->getConnection());
        $isolated = new EntityManager($this->manager->getConnection(), $isolated->getConfiguration(), new EventManager());
        SurpriseGiftEnvironment::schema($isolated);
        $this->fixture = AsyncUiEnvironment::seed($isolated);
        $this->browser->loginUser($this->fixture['reseller']);
    }

    private function address(?User $owner = null): ShippingAddress
    {
        $address = new ShippingAddress($this->manager->find(User::class, ($owner ?? $this->fixture['reseller'])->getId()));
        $address->label = 'Dépôt'; $address->recipient = 'Service réception'; $address->addressLine1 = '8 avenue du Dépôt';
        $address->postalCode = '59000'; $address->city = 'Lille'; $address->countryCode = 'FR';
        $this->manager->persist($address); $this->manager->flush();
        return $address;
    }

    public function testResellerCannotForgeCompanyAccountAddressOrEmailButCanUpdateContact(): void
    {
        $page = $this->browser->request('GET', '/client/profile/edit');
        self::assertResponseIsSuccessful();
        foreach (['nomSociete', 'numeroSiret', 'adresse', 'ville', 'pays', 'email'] as $name) self::assertSelectorExists('[name="profile['.$name.']"][disabled]');
        $values = $page->filter('#main-content form')->form()->getPhpValues();
        $values['profile'] = array_replace($values['profile'], ['nomSociete' => 'Fausse société', 'numeroSiret' => '12345678901234',
            'adresse' => 'Adresse falsifiée', 'ville' => 'Autre ville', 'pays' => 'Autre pays', 'email' => 'intrus@example.test',
            'nomResponsable' => 'Contact modifié', 'telephoneMobile' => '0612345678']);
        $this->browser->request('POST', '/client/profile/edit', $values);
        self::assertResponseRedirects('/client/profile');
        $this->manager->clear();
        $user = $this->manager->find(User::class, $this->fixture['reseller']->getId());
        self::assertSame('Boutique AJAX', $user->getNomSociete()); self::assertSame('12 rue des Tests', $user->getAdresse());
        self::assertSame('Paris', $user->getVille()); self::assertSame('France', $user->getPays());
        self::assertSame('client-ajax@example.test', $user->getEmail());
        self::assertSame('Contact modifié', $user->getNomResponsable()); self::assertSame('0612345678', $user->getTelephoneMobile());
    }

    public function testAddressCanBeCreatedEditedAndArchivedWithoutChangingTheAccountOrAnOrder(): void
    {
        $page = $this->browser->request('GET', '/client/adresses-livraison/nouvelle');
        self::assertResponseIsSuccessful();
        $this->browser->submit($page->filter('#main-content form')->form([
            'shipping_address[label]' => 'Entrepôt', 'shipping_address[recipient]' => 'Réception', 'shipping_address[addressLine1]' => '15 rue du Stock',
            'shipping_address[postalCode]' => '59100', 'shipping_address[city]' => 'Roubaix', 'shipping_address[countryCode]' => 'FR',
            'shipping_address[isDefault]' => '1',
        ]));
        self::assertResponseRedirects('/client/adresses-livraison');
        $address = $this->manager->getRepository(ShippingAddress::class)->findOneBy(['label' => 'Entrepôt']);
        self::assertNotNull($address); self::assertTrue($address->isDefault);
        $snapshot = $address->snapshot();
        $order = $this->manager->getRepository(Commande::class)->findOneBy(['user' => $this->manager->find(User::class, $this->fixture['reseller']->getId())]);
        $order->setShippingAddressSnapshot($snapshot); $this->manager->flush();
        $page = $this->browser->request('GET', '/client/adresses-livraison/'.$address->getId().'/modifier');
        $this->browser->submit($page->filter('#main-content form')->form(['shipping_address[addressLine1]' => '20 rue du Nouveau Stock']));
        self::assertResponseRedirects('/client/adresses-livraison');
        $page = $this->browser->request('GET', '/client/adresses-livraison');
        $delete = $page->filter('form[action$="/'.$address->getId().'/supprimer"]')->form()->getPhpValues();
        $this->browser->request('POST', '/client/adresses-livraison/'.$address->getId().'/supprimer', $delete);
        self::assertResponseRedirects('/client/adresses-livraison');
        $orderId = $order->getId(); $addressId = $address->getId(); $this->manager->clear();
        self::assertFalse($this->manager->find(ShippingAddress::class, $addressId)->isActive());
        self::assertSame($snapshot, $this->manager->find(Commande::class, $orderId)->getShippingAddressSnapshot());
        self::assertSame('12 rue des Tests', $this->manager->find(User::class, $this->fixture['reseller']->getId())->getAdresse());
    }

    public function testForeignAddressesAndUnconfirmedDeletionAreRejected(): void
    {
        $foreign = $this->address($this->fixture['admin']);
        $this->browser->request('GET', '/client/adresses-livraison/'.$foreign->getId().'/modifier'); self::assertResponseStatusCodeSame(404);
        $this->browser->request('POST', '/client/adresses-livraison/'.$foreign->getId().'/supprimer', ['_token' => 'invalid']); self::assertResponseStatusCodeSame(404);
        $own = $this->address();
        $this->browser->request('POST', '/client/adresses-livraison/'.$own->getId().'/supprimer', ['_token' => 'invalid']); self::assertResponseStatusCodeSame(403);
        self::assertTrue($own->isActive());
    }

    public function testOrderConfirmsTheSelectedAddressAndCannotSubstituteAnotherAccountsAddress(): void
    {
        $own = $this->address(); $foreign = $this->address($this->fixture['admin']);
        $type = $this->manager->find(\App\Entity\SimType::class, $this->fixture['types'][0]->getId()); $type->setPrix('0'); $this->manager->flush();
        $page = $this->browser->request('GET', '/user/commande/new', ['step' => 2, 'quantities' => [$type->getId() => 1], 'shippingAddress' => $own->getId()]);
        self::assertResponseIsSuccessful(); self::assertSelectorTextContains('.sb-shipping-address-lines', '8 avenue du Dépôt');
        $values = $page->filter('#order-step form')->form(['confirmed' => '1'])->getPhpValues();
        $forged = $values; $forged['shippingAddress'] = (string) $foreign->getId();
        $this->browser->request('POST', '/user/commande/new', $forged, [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']); self::assertResponseStatusCodeSame(422);
        self::assertSame(0, $this->manager->getRepository(OrderCheckout::class)->count([]));
        $this->browser->request('POST', '/user/commande/new', $values, [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']); self::assertResponseIsSuccessful();
        $checkout = $this->manager->getRepository(OrderCheckout::class)->findOneBy([]);
        self::assertSame('paid', $checkout->getStatus()); self::assertSame($own->snapshot(), $checkout->getShippingAddressSnapshot());
        self::assertSame($own->snapshot(), $checkout->getOrder()->getShippingAddressSnapshot());
        $this->browser->request('GET', '/commandes/'.$checkout->getOrder()->getNumero().'/lignes');
        self::assertResponseIsSuccessful(); self::assertSelectorTextContains('.sb-shipping-address-lines', '8 avenue du Dépôt');
        $this->browser->loginUser($this->fixture['admin']);
        $this->browser->request('GET', '/management/admin/users-with-orders');
        self::assertResponseIsSuccessful(); self::assertSelectorTextContains('#main-content', '8 avenue du Dépôt');
    }

    public function testAFormCannotRedirectToAnExternalReturnUrl(): void
    {
        $page = $this->browser->request('GET', '/client/adresses-livraison/nouvelle?returnTo=https%3A%2F%2Fexample.invalid');
        $this->browser->submit($page->filter('#main-content form')->form(['shipping_address[label]' => 'Dépôt', 'shipping_address[recipient]' => 'Client',
            'shipping_address[addressLine1]' => '1 rue du Test', 'shipping_address[postalCode]' => '75001', 'shipping_address[city]' => 'Paris']));
        self::assertResponseRedirects('/client/adresses-livraison');
    }

    public function testAddingAnAddressFromTheWizardReturnsToTheSameCartAndOnlyOneAddressIsDefault(): void
    {
        $first = $this->address(); $first->isDefault = true; $this->manager->flush();
        $return = '/user/commande/new?'.http_build_query(['_draft' => str_repeat('b', 32), 'quantities' => [1 => 2], 'step' => 1]);
        $page = $this->browser->request('GET', '/client/adresses-livraison/nouvelle', ['returnTo' => $return]);
        $this->browser->submit($page->filter('#main-content form')->form(['shipping_address[label]' => 'Deuxième dépôt', 'shipping_address[recipient]' => 'Client',
            'shipping_address[addressLine1]' => '1 rue du Test', 'shipping_address[postalCode]' => '75001', 'shipping_address[city]' => 'Paris', 'shipping_address[isDefault]' => '1']));
        self::assertResponseStatusCodeSame(303);
        $second = $this->manager->getRepository(ShippingAddress::class)->findOneBy(['label' => 'Deuxième dépôt']);
        parse_str(parse_url($this->browser->getResponse()->headers->get('Location'), PHP_URL_QUERY), $params);
        self::assertSame(str_repeat('b', 32), $params['_draft']); self::assertSame(['1' => '2'], $params['quantities']);
        self::assertSame((string) $second->getId(), $params['shippingAddress']);
        $this->manager->clear();
        self::assertFalse($this->manager->find(ShippingAddress::class, $first->getId())->isDefault);
        self::assertTrue($this->manager->find(ShippingAddress::class, $second->getId())->isDefault);
    }
}
