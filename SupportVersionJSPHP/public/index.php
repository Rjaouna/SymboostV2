<?php
declare(strict_types=1);

ini_set('display_errors','0');
$root=dirname(__DIR__);
$http=null;
$config=[];
try {
    require $root.'/src/bootstrap.php';
    $config=require $root.'/config.php';
    if (is_file($root.'/config.local.php')) $config=array_replace($config,require $root.'/config.local.php');
    $http=new Support\Http($config);
    $path=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH);
    if (!is_string($path) || !str_starts_with($path,'/api/')) { http_response_code(404); exit; }
    $db=new Support\Database($config['database']);
    (new Support\Api(new Support\App($db),$http))->dispatch(substr($path,4),$_SERVER['REQUEST_METHOD']);
} catch (Throwable $e) {
    $constraint=$e instanceof PDOException && (string)$e->getCode()==='23000';
    $status=$e instanceof Support\Problem?$e->status:($constraint?422:500);
    if ($status===500) {
        $dir=$config['logs']??$root.'/private/logs'; if (!is_dir($dir)) @mkdir($dir,0700,true);
        error_log('['.gmdate('c').'] '.get_class($e).': '.$e->getMessage()."\n",3,$dir.'/application.log');
    }
    $message=$constraint?'Enregistrement refusé : les données ne sont plus disponibles ou sont déjà utilisées.':($status===500?'Une erreur interne est survenue. Consultez le journal privé du serveur.':$e->getMessage());
    if ($http) { $http->headers(); $http->send(['success'=>false,'message'=>$message],$status); }
    http_response_code(500); header('Content-Type: application/json; charset=utf-8'); echo '{"success":false,"message":"Configuration PHP indisponible. Consultez le journal du serveur."}';
}
