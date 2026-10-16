<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
require dirname(__DIR__).'/src/bootstrap.php';
$input=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
if ($input['action']==='nextEnd') { echo Support\json(Support\Finance::nextEnd($input['value'])); exit; }
if ($input['action']==='workStatus') { echo Support\json(Support\Overview::status($input['seconds'],$input['target'],$input['future']??false)); exit; }
$db=new Support\Database($input['database']); $app=new Support\App($db); $finance=new Support\Finance($app,new Support\Tasks($app));
$at=isset($input['at'])?Support\instant($input['at']):null;
echo Support\json(match($input['action']) {
    'finance'=>$finance->get($input['clientId'],$input['includeActivity']??true,$at),
    'overview'=>(new Support\Overview($app,$finance))->get($input['user'],$input['filters']??[],$at),
    default=>throw new RuntimeException('Unknown test action'),
});
