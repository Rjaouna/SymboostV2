<?php

namespace App\Tests\Ui;

use App\Entity\{Quota, SimType, User};
use App\Tests\Support\{AsyncUiEnvironment, SurpriseGiftEnvironment};
use Doctrine\ORM\{EntityManager, EntityManagerInterface};
use Doctrine\Common\EventManager;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class DynamicQuotaWorkspaceTest extends WebTestCase
{
    private \Symfony\Bundle\FrameworkBundle\KernelBrowser $browser;
    private EntityManagerInterface $manager;
    private array $fixture;
    protected function setUp(): void
    {
        $this->browser = static::createClient();
        $this->browser->disableReboot();
        $this->browser->catchExceptions(false);
        $this->manager = static::getContainer()->get(EntityManagerInterface::class);
        self::assertTrue($this->manager->getConnection()->getParams()['memory'] ?? false);
        $fixture = SurpriseGiftEnvironment::manager($this->manager->getConnection());
        $fixture = new EntityManager($this->manager->getConnection(), $fixture->getConfiguration(), new EventManager());
        SurpriseGiftEnvironment::schema($fixture);
        $this->fixture = AsyncUiEnvironment::seed($fixture);
        $this->browser->loginUser($this->fixture['admin']);
    }

    public function testAnAdminConfiguresAProfileAndCustomTypeAndTheResellerSeesItsOwnDiscountAndAllTypes(): void
    {
        $page = $this->browser->request('GET', '/quota/new');
        self::assertSelectorNotExists('[name="quota[code]"]');
        $this->browser->submit($page->filter('#main-content form')->form(['quota[nom]' => 'Partenaires 2026', 'quota[discountPercentage]' => '20']));
        self::assertResponseRedirects('/quota', 303);
        $profile = $this->manager->getRepository(Quota::class)->findOneBy(['nom' => 'Partenaires 2026']);
        self::assertSame(2000, $profile->getDiscountBasisPoints());
        $page = $this->browser->request('GET', '/sim/type/new');
        self::assertSelectorNotExists('[name="sim_type[code]"]');
        $values = $page->filter('#main-content form')->form()->getPhpValues();
        $values['sim_type']['nom'] = 'Forfait Data 25';
        $values['sim_type']['operator'] = (string) $this->manager->getRepository(\App\Entity\ChapeletCodeFormat::class)->findOneBy([])->getId();
        $values['sim_type']['prix'] = '3.00';
        $values['sim_type']['limit_'.$profile->getId()] = '4';
        $values['sim_type']['limit_'.$this->fixture['quota']->getId()] = '2';
        $this->browser->request('POST', '/sim/type/new', $values, [], ['HTTP_X_SB_ASYNC' => '1']);
        self::assertResponseRedirects('/sim/type', 303);
        $type = $this->manager->getRepository(SimType::class)->findOneBy(['nom' => 'Forfait Data 25']);
        self::assertMatchesRegularExpression('/^SIM-[A-F0-9]{32}$/D', $type->getCode());
        self::assertSame(4, $type->limitFor($profile)->getChapelets());
        self::assertSame(2, $type->limitFor($this->fixture['quota'])->getChapelets());
        $this->manager->createQuery('UPDATE '.User::class.' u SET u.quotas = :quota WHERE u.id = :id')->setParameters(['quota' => $profile, 'id' => $this->fixture['reseller']->getId()])->execute();
        $this->manager->clear();
        $this->browser->loginUser($this->fixture['reseller']);
        $page = $this->browser->request('GET', '/user/commande/new');
        self::assertResponseIsSuccessful();
        self::assertSelectorCount(5, '#simType .sb-order-cart-item');
        self::assertSelectorCount(4, '#simType .sb-order-cart-item.is-unavailable');
        self::assertSame((string) $type->getId(), $page->filter('#simType .sb-order-cart-item')->first()->attr('data-id'));
        // The approved catalogue displays the bundle price; its unit quote stays per SIM.
        self::assertSelectorTextContains('#simType .sb-order-cart-item:not(.is-unavailable)', '12,00 € TTC');
        self::assertSame('240', $page->filter('#simType .sb-order-cart-item:not(.is-unavailable)')->attr('data-unit-price-cents'));
        self::assertSelectorTextContains('#simType .sb-order-cart-item.is-unavailable', 'Quota non attribué pour ce type');
        self::assertSame('2000', $page->filter('#simType .sb-order-cart-item:not(.is-unavailable)')->attr('data-discount-basis-points'));
    }

    public function testAResellerCanSelectConfirmAndOrderAFreeTypeWithinItsQuota(): void
    {
        $quota = $this->manager->find(Quota::class, $this->fixture['quota']->getId());
        $type = (new SimType())->setNom('Cartes gratuites')->setPrix('0.00')->setQuotaLimit($quota, 3);
        $this->manager->persist($type);
        $this->manager->flush();
        $id = $type->getId();
        $this->browser->loginUser($this->fixture['reseller']);

        $page = $this->browser->request('GET', '/user/commande/new');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('#simType .sb-order-cart-item[data-id="'.$id.'"]:not(.is-unavailable)');
        self::assertSelectorExists('#quantity-'.$id.':not([disabled])');
        self::assertSelectorTextContains('#simType [data-id="'.$id.'"]', '0,00 € TTC / SIM');
        $input = $page->filter('#order-step form')->form()->getPhpValues();
        $input['quantities'][$id] = '2';
        $page = $this->browser->request('GET', '/user/commande/new', $input);
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('#order-step[data-step="2"]');
        self::assertSelectorTextContains('[data-order-form-target="previewTotal"]', '0,00 €');
        $confirmation = $page->filter('#order-step form')->form(['confirmed' => '1'])->getPhpValues();
        $this->browser->request('POST', '/user/commande/new', $confirmation, [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
        self::assertResponseIsSuccessful();
        self::assertTrue(json_decode($this->browser->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['success']);
        self::assertSame(2, (int) $this->manager->getConnection()->fetchOne('SELECT used FROM user_sim_usage WHERE user_id = ? AND sim_type_id = ?', [$this->fixture['reseller']->getId(), $id]));
        self::assertSame(1, (int) $this->manager->getConnection()->fetchOne('SELECT COUNT(*) FROM commande_item WHERE sim_type_id = ? AND unit_price_cents = 0 AND quantity = 10', [$id]));
    }

    public function testAnInvalidPercentageIsAFormErrorAndLeavesTheExistingProfileUntouched(): void
    {
        $page = $this->browser->request('GET', '/quota/'.$this->fixture['quota']->getId().'/edit');
        $this->browser->submit($page->filter('#main-content form')->form(['quota[discountPercentage]' => '101']));
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorExists('#main-content .is-invalid');
        self::assertSame('0', (string) $this->manager->getConnection()->fetchOne('SELECT discount_percentage FROM quota WHERE id = ?', [$this->fixture['quota']->getId()]));
    }

    public function testAChangedPriceCannotBeChargedWithoutConfirmingANewRecap(): void
    {
        $this->browser->loginUser($this->fixture['reseller']);
        $page = $this->browser->request('GET', '/user/commande/new');
        $input = $page->filter('#order-step form')->form()->getPhpValues();
        $input['quantities'][$this->fixture['types'][0]->getId()] = '1';
        $page = $this->browser->request('GET', '/user/commande/new', $input);
        $confirmation = $page->filter('#order-step form')->form(['confirmed' => '1'])->getPhpValues();
        $this->manager->getConnection()->update('quota', ['discount_percentage' => '20.00'], ['id' => $this->fixture['quota']->getId()]);
        $this->browser->request('POST', '/user/commande/new', $confirmation, [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('réduction ont changé', json_decode($this->browser->getResponse()->getContent(), true)['message']);
        self::assertSame(0, (int) $this->manager->getConnection()->fetchOne('SELECT COUNT(*) FROM commande_item'));
    }

    public function testBothOrderStepsShowCatalogueTotalQuotaSavingsAndNetTotalWithUnitRounding(): void
    {
        $quota = $this->manager->find(Quota::class, $this->fixture['quota']->getId());
        $quota->setDiscountPercentage('20');
        $type = (new SimType())->setNom('Carte Découverte')->setPrix('3.00')->setQuotaLimit($quota, 4);
        $this->manager->persist($type);
        $this->manager->flush();
        $this->browser->loginUser($this->fixture['reseller']);
        $page = $this->browser->request('GET', '/user/commande/new');
        $input = $page->filter('#order-step form')->form()->getPhpValues();
        $input['quantities'][$this->fixture['types'][0]->getId()] = '2';
        $input['quantities'][$type->getId()] = '1';
        foreach ([1, 2] as $step) {
            $input['step'] = (string) $step;
            $this->browser->request('GET', '/user/commande/new', $input);
            self::assertResponseIsSuccessful();
            self::assertSelectorExists('[data-order-form-target="previewPricing"]:not([hidden])');
            self::assertSelectorTextContains('[data-order-form-target="previewBaseTotal"]', '39,70 €');
            self::assertSelectorTextContains('[data-order-form-target="previewDiscount"]', '−7,90 €');
            self::assertSelectorTextContains('[data-order-form-target="previewDiscountLabel"]', '20,00 %');
            self::assertSelectorTextContains('[data-order-form-target="previewTotalLabel"]', 'Total TTC après remise');
            self::assertSelectorTextContains('[data-order-form-target="previewTotal"]', '31,80 €');
        }
    }

    public function testAnUnusedTypeCanBeDeletedWithAnEmptyInitializedCounter(): void
    {
        $type = (new SimType())->setNom('Type inutilisé')->setPrix('3.00')->setQuotaLimit($this->manager->find(Quota::class, $this->fixture['quota']->getId()), 2);
        $this->manager->persist($type);
        $user = $this->manager->find(User::class, $this->fixture['reseller']->getId());
        $user->usageFor($type, true);
        $this->manager->flush();
        $id = $type->getId();
        $page = $this->browser->request('GET', '/sim/type/'.$id.'/edit');
        $values = $page->filter('form[action="/sim/type/'.$id.'"]')->form()->getPhpValues();
        $this->browser->request('POST', '/sim/type/'.$id, $values);
        self::assertResponseRedirects('/sim/type', 303);
        self::assertSame(0, (int) $this->manager->getConnection()->fetchOne('SELECT COUNT(*) FROM sim_type WHERE id = ?', [$id]));
    }

    public function testGiftOnlyTypesAreAbsentFromOrdersAndQuotaDetailsWhileRestrictedTypesStayVisible(): void
    {
        $quota = $this->manager->find(Quota::class, $this->fixture['quota']->getId());
        $gift = (new SimType())->setNom('Cadeau exclusif')->setPrix('3.00')->setGiftOnly(true)->setQuotaLimit($quota, 25);
        $restricted = (new SimType())->setNom('Type ordinaire sans quota')->setPrix('4.00');
        $this->manager->persist($gift);
        $this->manager->persist($restricted);
        $this->manager->flush();
        $this->browser->loginUser($this->fixture['reseller']);
        $this->browser->request('GET', '/user/commande/new');
        self::assertResponseIsSuccessful();
        self::assertSelectorCount(5, '#simType .sb-order-cart-item');
        self::assertSelectorNotExists('#simType .sb-order-cart-item[data-id="'.$gift->getId().'"]');
        self::assertSelectorExists('#simType .sb-order-cart-item.is-unavailable[data-id="'.$restricted->getId().'"]');
        $this->browser->request('GET', '/api/user/quota');
        $data = json_decode($this->browser->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertNotContains($gift->getId(), array_column($data['rows'], 'id'));
        self::assertContains($restricted->getId(), array_column($data['rows'], 'id'));
    }

    public function testGiftOnlySettingsHideAndIgnoreQuotasAndSwitchingBackPreservesThem(): void
    {
        $id = $this->fixture['types'][0]->getId();
        $key = 'limit_'.$this->fixture['quota']->getId();
        $path = '/sim/type/'.$id.'/edit';
        $page = $this->browser->request('GET', $path);
        self::assertSelectorExists('form[data-controller="sim-type-settings"] fieldset:not([hidden])');
        $values = $page->filter('#main-content form')->form()->getPhpValues();
        $originalLimit = $values['sim_type'][$key];
        $values['sim_type']['operator'] = (string) $this->manager->getRepository(\App\Entity\ChapeletCodeFormat::class)->findOneBy([])->getId();
        $values['sim_type']['giftOnly'] = '1';
        $values['sim_type'][$key] = 'invalid hidden value';
        $this->browser->request('POST', $path, $values);
        self::assertResponseRedirects('/sim/type', 303);
        $this->manager->clear();
        $type = $this->manager->find(SimType::class, $id);
        self::assertTrue($type->isGiftOnly());
        self::assertSame((int) $originalLimit, $type->limitFor($this->manager->find(Quota::class, $this->fixture['quota']->getId()))->getChapelets());

        $page = $this->browser->request('GET', $path);
        self::assertSelectorExists('fieldset[data-sim-type-settings-target="quotas"][hidden][disabled]');
        $values = $page->filter('#main-content form')->form()->getPhpValues();
        unset($values['sim_type']['giftOnly']);
        $values['sim_type'][$key] = '7';
        $this->browser->request('POST', $path, $values);
        self::assertResponseRedirects('/sim/type', 303);
        $this->manager->clear();
        $type = $this->manager->find(SimType::class, $id);
        self::assertFalse($type->isGiftOnly());
        self::assertSame(7, $type->limitFor($this->manager->find(Quota::class, $this->fixture['quota']->getId()))->getChapelets());
        $this->browser->request('GET', $path);
        self::assertSelectorExists('fieldset[data-sim-type-settings-target="quotas"]:not([hidden]):not([disabled])');
    }
}
