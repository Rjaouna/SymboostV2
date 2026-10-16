<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
require dirname(__DIR__).'/src/bootstrap.php';
$config=require dirname(__DIR__).'/config.php';
if (is_file(dirname(__DIR__).'/config.local.php')) $config=array_replace($config,require dirname(__DIR__).'/config.local.php');
$db=new Support\Database($config['database']);
if ($db->one('PRAGMA integrity_check')['integrity_check']!=='ok' || $db->all('PRAGMA foreign_key_check')) throw new RuntimeException('La base SQLite est invalide.');
foreach (['uploads','sessions'] as $key) if (!is_dir($config[$key]) || !is_writable($config[$key])) throw new RuntimeException('Dossier non accessible en ecriture : '.$key);
foreach ($db->all('SELECT logo_filename AS filename FROM clients WHERE logo_filename IS NOT NULL UNION SELECT logo_filename FROM app_settings WHERE logo_filename IS NOT NULL UNION SELECT stored_filename FROM task_attachments') as $row) if (!is_file($config['uploads'].'/'.$row['filename'])) throw new RuntimeException('Une image referencee est absente.');
echo Support\json(['php'=>PHP_VERSION,'integrity'=>'ok','foreignKeys'=>'ok','clients'=>$db->one('SELECT COUNT(*) AS n FROM clients')['n'],'tasks'=>$db->one('SELECT COUNT(*) AS n FROM tasks')['n'],'uploads'=>'ok']).PHP_EOL;
