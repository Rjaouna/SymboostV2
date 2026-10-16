<?php
declare(strict_types=1);
namespace Support;

final class Http
{
    public function __construct(public readonly array $config) {}
    public function headers(): void
    {
        header_remove('X-Powered-By'); header('X-Content-Type-Options: nosniff'); header('X-Frame-Options: SAMEORIGIN'); header('Referrer-Policy: same-origin'); header('Cache-Control: no-store, private');
    }
    public function session(): void
    {
        $dir=$this->config['sessions']; if (!is_dir($dir) && !mkdir($dir,0700,true) && !is_dir($dir)) throw new \RuntimeException('Stockage des sessions indisponible.');
        ini_set('session.use_strict_mode','1'); ini_set('session.use_only_cookies','1'); ini_set('session.gc_maxlifetime','43200');
        session_save_path($dir); session_name('support_php_session'); session_set_cookie_params(['lifetime'=>43200,'path'=>'/','secure'=>$this->config['secure_cookies'],'httponly'=>true,'samesite'=>'Lax']); session_start();
        if (($_SESSION['expires']??PHP_INT_MAX)<time()) { $_SESSION=[]; session_regenerate_id(true); }
    }
    public function csrf(): string { return $_SESSION['csrf']??=bin2hex(random_bytes(32)); }
    public function requireCsrf(): void
    {
        $token=$_SERVER['HTTP_X_CSRF_TOKEN']??'';
        if (!isset($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'],$token)) reject('Jeton de sécurité invalide.',403);
    }
    public function body(): array
    {
        $type=strtolower(explode(';',$_SERVER['CONTENT_TYPE']??'')[0]); $length=(int)($_SERVER['CONTENT_LENGTH']??0);
        if ($type==='application/json') {
            if ($length>102400) reject('La requête est trop volumineuse.',413);
            $raw=file_get_contents('php://input',false,null,0,102401); if (strlen($raw)>102400) reject('La requête est trop volumineuse.',413);
            try { $body=json_decode($raw ?: '{}',true,64,JSON_THROW_ON_ERROR); } catch (\JsonException) { reject('Le contenu JSON est invalide.',400); }
            if (!is_array($body) || (array_is_list($body) && $body!==[])) reject('Le contenu de la requête est invalide.',400); return $body;
        }
        if ($type==='multipart/form-data' || $type==='application/x-www-form-urlencoded') {
            if ($length>6*1024*1024) reject('L’image ne doit pas dépasser 5 Mo.',422);
            if ($_SERVER['REQUEST_METHOD']!=='POST') {
                try { [$_POST,$_FILES]=request_parse_body(['post_max_size'=>'6M','upload_max_filesize'=>'5M','max_file_uploads'=>1,'max_input_vars'=>200]); }
                catch (\RequestParseBodyException) { reject('Le formulaire ou le fichier est invalide.',422); }
            }
            if ($length && !$_POST && !$_FILES) reject('Le formulaire dépasse les limites du serveur.',422);
            if (count($_FILES)>1) reject('Un seul fichier image est autorisé.'); return $_POST;
        }
        return [];
    }
    public function image(string $field): ?array
    {
        if (!isset($_FILES[$field]) || $_FILES[$field]['error']===UPLOAD_ERR_NO_FILE) return null; $f=$_FILES[$field];
        if (!is_int($f['error']) || $f['error']!==UPLOAD_ERR_OK || $f['size']>5*1024*1024) reject('L’image ne doit pas dépasser 5 Mo.');
        if (!is_uploaded_file($f['tmp_name'])) reject('Le fichier envoyé est invalide.');
        $mime=(new \finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']); $types=['image/jpeg'=>'.jpg','image/png'=>'.png','image/webp'=>'.webp'];
        $info=@getimagesize($f['tmp_name']);
        if (!isset($types[$mime]) || !$info || $info['mime']!==$mime || $info[0]*$info[1]>40000000) reject('Format d’image non autorisé. Utilisez JPG, PNG ou WebP.');
        $filename=bin2hex(random_bytes(16)).$types[$mime]; $dir=$this->config['uploads']; if (!is_dir($dir) && !mkdir($dir,0700,true)) throw new \RuntimeException('Stockage des images indisponible.');
        $path=$dir.'/'.$filename; if (!move_uploaded_file($f['tmp_name'],$path)) throw new \RuntimeException('Enregistrement du fichier impossible.'); @chmod($path,0600);
        return ['filename'=>$filename,'path'=>$path,'originalname'=>basename(text($f['name'])),'mimetype'=>$mime];
    }
    public function file(?string $name,?string $mime): never
    {
        if (!$name || basename($name)!==$name || str_contains($name,'\\')) { http_response_code(404); exit; }
        $path=$this->config['uploads'].'/'.$name;
        if (!is_file($path) || !in_array($mime,['image/jpeg','image/png','image/webp'],true)) { http_response_code(404); exit; }
        session_write_close(); header('Content-Type: '.$mime); header('Content-Length: '.filesize($path)); readfile($path); exit;
    }
    public function respond(mixed $data,?string $message=null): never { $this->send(['success'=>true]+($message?['message'=>$message]:[])+['data'=>$data]); }
    public function send(array $payload,int $status=200): never { http_response_code($status); header('Content-Type: application/json; charset=utf-8'); echo json($payload); exit; }
    public function logout(): void
    {
        $_SESSION=[]; session_destroy(); setcookie(session_name(),'', ['expires'=>1,'path'=>'/','secure'=>$this->config['secure_cookies'],'httponly'=>true,'samesite'=>'Lax']);
    }
    public function loginLimit(Database $db): void
    {
        $key=hash('sha256',$_SERVER['REMOTE_ADDR']??'unknown'); $now=time();
        $attempts=$db->transaction(function() use($db,$key,$now) {
            $db->run('DELETE FROM php_login_attempts WHERE expires_at<=?',[$now]);
            $db->run('INSERT INTO php_login_attempts (fingerprint,attempts,expires_at) VALUES (?,1,?) ON CONFLICT(fingerprint) DO UPDATE SET attempts=attempts+1',[$key,$now+900]);
            return $db->one('SELECT attempts FROM php_login_attempts WHERE fingerprint=?',[$key])['attempts'];
        },true);
        if ($attempts>$this->config['login_limit']) { header('Retry-After: 900'); reject('Trop de tentatives de connexion. Réessayez dans 15 minutes.',429); }
    }
}
