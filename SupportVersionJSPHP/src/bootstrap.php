<?php
declare(strict_types=1);

if (PHP_VERSION_ID < 80400) throw new RuntimeException('PHP 8.4 ou plus recent est requis.');
foreach (['pdo_sqlite','fileinfo','mbstring','intl'] as $extension) if (!extension_loaded($extension)) throw new RuntimeException('Extension PHP manquante : '.$extension);
date_default_timezone_set('UTC');
foreach (['Core','Tasks','Finance','Quotes','Overview','Http','Api'] as $file) require_once __DIR__.'/'.$file.'.php';
