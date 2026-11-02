<?php

// Test server only: php -S 127.0.0.1:8057 -t public tests/Support/async_browser_router.php
if (PHP_SAPI !== 'cli-server') { http_response_code(404); exit; }
$root = dirname(__DIR__, 2);
$public = realpath($root.'/public');
$file = realpath($public.'/'.parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
if ($file && str_starts_with($file, $public.DIRECTORY_SEPARATOR) && is_file($file) && pathinfo($file, PATHINFO_EXTENSION) !== 'php') return false;
$fixturePath = getenv('SB_BROWSER_DATABASE') ?: $root.'/var/tmp/ajax-browser.sqlite';
if (!is_file($fixturePath)) { http_response_code(503); exit('Create the isolated fixture first.'); }
$environment = [
    'APP_ENV' => 'dev', 'APP_DEBUG' => '1', 'APP_SECRET' => 'isolated-ajax-browser-only',
    'DATABASE_URL' => 'sqlite:///'.str_replace('\\', '/', $fixturePath),
    'MAILER_DSN' => 'null://null', 'MESSENGER_TRANSPORT_DSN' => 'in-memory://',
    'COMPANY_LOOKUP_BASE_URL' => 'http://127.0.0.1:1/disabled-in-browser-fixture',
    'DEV_LOGIN_EMAIL' => '', 'DEV_LOGIN_PASSWORD' => '',
];
foreach ($environment as $name => $value) { putenv($name.'='.$value); $_ENV[$name] = $_SERVER[$name] = $value; }
require $root.'/vendor/autoload.php';
$kernel = new class('dev', true) extends App\Kernel {
    public function getProjectDir(): string { return dirname(__DIR__, 2); }
    public function getCacheDir(): string { return $this->getProjectDir().'/var/tmp/ajax-browser-cache-v2'; }
    public function getLogDir(): string { return $this->getProjectDir().'/var/tmp/ajax-browser-logs'; }
    private function configureContainer(Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator $container): void
    {
        $config = $this->getProjectDir().'/config';
        $container->import($config.'/{packages}/*.{php,yaml}');
        $container->import($config.'/{packages}/dev/*.{php,yaml}');
        $container->import($config.'/services.yaml');
        $container->extension('framework', ['session' => ['name' => 'SB_AJAX_TEST', 'save_path' => $this->getProjectDir().'/var/tmp/ajax-browser-sessions']]);
        $container->extension('security', ['firewalls' => ['main' => ['remember_me' => ['name' => 'SB_AJAX_TEST_REMEMBER']]]]);
        $container->extension('web_profiler', ['toolbar' => false]);
    }
};
$request = Symfony\Component\HttpFoundation\Request::createFromGlobals();
$response = $kernel->handle($request);
$response->send();
$kernel->terminate($request, $response);
