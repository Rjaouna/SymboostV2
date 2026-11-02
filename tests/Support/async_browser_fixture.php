<?php

// Explicit opt-in, isolated fixture. Never reads .env or the application database.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__, 2).'/vendor/autoload.php';

use App\Tests\Support\AsyncUiEnvironment;
use App\Tests\Support\SurpriseGiftEnvironment;
use Doctrine\DBAL\DriverManager;

$path = $argv[1] ?? dirname(__DIR__, 2).'/var/tmp/ajax-browser.sqlite';
if (file_exists($path)) throw new RuntimeException('The isolated AJAX fixture already exists; choose a fresh fixture before recreating it.');
$manager = SurpriseGiftEnvironment::manager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'path' => $path]));
SurpriseGiftEnvironment::schema($manager);
AsyncUiEnvironment::seed($manager);
$manager->getConnection()->close();
echo "Isolated AJAX browser fixture created. No application data was used.\n";
