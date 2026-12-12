<?php

// Exhaustive safe GET rendering check against a fresh in-memory fixture, never the configured database.
if (PHP_SAPI !== 'cli') exit(1);
$root = dirname(__DIR__);
foreach (['DATABASE_URL' => 'sqlite:///:memory:', 'APP_ENV' => 'test', 'APP_DEBUG' => '1', 'MAILER_DSN' => 'null://null', 'MESSENGER_TRANSPORT_DSN' => 'in-memory://'] as $name => $value) {
    putenv($name.'='.$value); $_ENV[$name] = $_SERVER[$name] = $value;
}
require $root.'/vendor/autoload.php';
(new Symfony\Component\Dotenv\Dotenv())->bootEnv($root.'/.env');
$kernel = new App\Kernel('test', true);
$kernel->boot();
$container = $kernel->getContainer()->get('test.service_container');
$manager = $container->get(Doctrine\ORM\EntityManagerInterface::class);
$db = $manager->getConnection();
if ($db->getParams()['driver'] !== 'pdo_sqlite' || !($db->getParams()['memory'] ?? false)) throw new RuntimeException('An isolated in-memory database is required.');
$fixtures = App\Tests\Support\SurpriseGiftEnvironment::manager($db);
$fixtures = new Doctrine\ORM\EntityManager($db, $fixtures->getConfiguration(), new Doctrine\Common\EventManager());
App\Tests\Support\SurpriseGiftEnvironment::schema($fixtures);
$fixture = App\Tests\Support\AsyncUiEnvironment::seed($fixtures);
$fixtures->persist((new App\Entity\Bonus())->setUser($fixture['reseller'])->setValeur('10')->setmotif('Audit UI isolé')->setUsed(false)->setCreatedAt(new DateTimeImmutable()));
$fixtures->persist((new App\Entity\Banner())->setNom('Audit UI')->setImage('ui-preview.svg'));
$fixtures->persist((new App\Entity\PendingSimCards())->setType($fixture['types'][0])->setChapelet($fixtures->find(App\Entity\Chapelet::class, 1))->setSerialNumber('8988000000000999999')->setMigrated(false)->setImportedCsv(true)->setCreatedAt(new DateTimeImmutable())->setUpdatedAt(new DateTimeImmutable()));
$fixtures->persist((new App\Entity\SurpriseCampaign())->setName('Audit UI isolé')->setSimType($fixture['types'][0])->setCompletedStep(4)->setStartsAt(new DateTimeImmutable('+1 day'))->setEndsAt(new DateTimeImmutable('+2 days')));
$fixtures->flush();
$container->get(App\Service\ShippingAddressBook::class)->savePrimary($manager->find(App\Entity\User::class, $fixture['reseller']->getId()), '12 rue de la Démonstration, 75001 Paris');
$browser = new Symfony\Bundle\FrameworkBundle\KernelBrowser($kernel);
$browser->disableReboot();
$inventory = json_decode(file_get_contents($root.'/docs/UI_UX_INVENTORY.json'), true, flags: JSON_THROW_ON_ERROR);
$router = $container->get('router');
$proof = file_exists($root.'/var/tmp/ui-verification.json') ? json_decode(file_get_contents($root.'/var/tmp/ui-verification.json'), true) : [];
$results = [];
$public = ['app_register', 'app_register_check_email', 'app_register_verify_email', 'app_register_company', 'app_register_details', 'app_register_complete', 'app_forgot_password_request', 'app_check_email', 'app_reset_password', 'app_login', 'error_404', 'access_denied'];
$reseller = ['app_profile', 'app_profile_edit', 'shipping_address_index', 'app_user_Bonus_Controller', 'cartesim_purchased', 'user_app_commande_index', 'user_app_commande_attente', 'user_app_commande_encours', 'user_app_commande_new', 'lignes_commande_show', 'app_facture_client', 'facture_client_detail', 'surprise_history', 'app_espace_users'];
$activeRole = null;
foreach ($inventory['routes'] as $route) {
    if (!$route['templates'] || !array_intersect(['GET', 'ANY'], $route['methods'])) continue;
    if ($route['name'] === 'app_invoice_pdf_processor') continue; // Document, covered by invoice tests, not an interactive screen.
    $role = in_array($route['name'], $public) ? 'public' : (in_array($route['name'], $reseller) || str_starts_with($route['name'], 'shipping_address_') ? 'reseller' : 'admin');
    if ($role !== $activeRole) {
        $browser->restart();
        if ($role !== 'public') $browser->loginUser($fixture[$role]);
        $activeRole = $role;
    }
    $id = str_starts_with($route['name'], 'app_user_') && !str_contains($route['name'], 'Bonus') ? 2 : 1;
    $params = ['id' => $route['name'] === 'reseller_checkout_status' ? str_repeat('a', 32) : $id, 'clientId' => 2, 'code' => 'cartesim05', 'prefix' => '02GBA', 'numeroCommande' => 'AJAX-ORDER-1', 'token' => str_repeat('a', 48), 'step' => 1];
    try {
        $required = $router->getRouteCollection()->get($route['name'])->compile()->getVariables();
        $url = $router->generate($route['name'], array_intersect_key($params, array_flip($required)));
        $page = $browser->request('GET', $url);
        $response = $browser->getResponse();
        $status = $response->getStatusCode();
        $heading = $page->filter('#main-content h1')->count() ? trim($page->filter('#main-content h1')->first()->text()) : '';
        $error = $response->headers->get('X-Debug-Exception');
        $state = $status === 200 ? 'GET 200 : rendu vérifié ('.$role.')' : ($status < 400 ? 'Redirection : prérequis de parcours / session' : 'HTTP '.$status.' : '.($status === 404 ? 'fixture / jeton manquant' : 'à analyser'));
        $proof[$route['name']]['functional'] = $state;
        $results[] = ['route' => $route['name'], 'url' => $url, 'role' => $role, 'status' => $status, 'heading' => $heading, 'error' => $error];
    } catch (Throwable $error) {
        $results[] = ['route' => $route['name'], 'status' => 500, 'error' => $error->getMessage()];
        $proof[$route['name']]['functional'] = 'Exception : '.substr($error->getMessage(), 0, 120);
    }
}
file_put_contents($root.'/var/tmp/ui-verification.json', json_encode($proof, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");
file_put_contents($root.'/var/tmp/ui-smoke-results.json', json_encode($results, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");
$counts = array_count_values(array_column($results, 'status'));
echo count($results).' routes GET vérifiées : '.json_encode($counts)."\n";
foreach ($results as $result) if ($result['status'] >= 500) echo $result['route'].' : '.substr(urldecode($result['error'] ?? ''),0,220)."\n";
$kernel->shutdown();
