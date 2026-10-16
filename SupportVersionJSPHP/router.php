<?php
declare(strict_types=1);

// Development server: php -S 127.0.0.1:3012 -t public router.php
$public=__DIR__.'/public';
$path=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH);
if (!is_string($path)) { http_response_code(400); exit; }
if (str_starts_with($path,'/api/')) { require $public.'/index.php'; return true; }
$decoded=rawurldecode($path);
if (str_contains($decoded,"\0") || str_contains($decoded,'\\') || preg_match('~(?:^|/)\.~',$decoded)) { http_response_code(404); exit; }
$file=realpath($public.($decoded==='/'?'/index.html':$decoded));
$prefix=realpath($public).DIRECTORY_SEPARATOR;
if (!$file || !str_starts_with($file,$prefix) || !is_file($file) || strtolower(pathinfo($file,PATHINFO_EXTENSION))==='php') { http_response_code(404); exit; }
header('X-Content-Type-Options: nosniff');
if ($decoded==='/' || $decoded==='/index.html') { header('Content-Type: text/html; charset=utf-8'); readfile($file); return true; }
return false;
