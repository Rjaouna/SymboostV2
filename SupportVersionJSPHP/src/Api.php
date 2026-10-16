<?php
declare(strict_types=1);
namespace Support;

final class Api
{
    private readonly Tasks $tasks;
    private readonly Finance $finance;
    private readonly Quotes $quotes;
    private readonly Overview $overview;
    private readonly Database $db;
    public function __construct(private readonly App $app,private readonly Http $http)
    {
        $this->db=$app->db; $this->tasks=new Tasks($app); $this->finance=new Finance($app,$this->tasks); $this->quotes=new Quotes($app,$this->tasks); $this->overview=new Overview($app,$this->finance);
    }
    private function color(mixed $value): string { $v=trim(text($value)); if (!preg_match('/^#[0-9a-fA-F]{6}$/',$v)) reject('La couleur principale doit être au format #RRGGBB.'); return strtolower($v); }
    private function username(mixed $v): string { return mb_strtolower(requireText($v,'L’identifiant',3,160)); }
    private function password(mixed $v): string
    {
        $v=text($v); if (mb_strlen($v)<8 || mb_strlen($v)>200 || str_contains($v,"\0")) reject('Le mot de passe doit contenir entre 8 et 200 caractères.');
        // Preserve the source application's bcrypt 72-byte semantics for existing accounts.
        return password_hash(substr($v,0,72),PASSWORD_BCRYPT,['cost'=>12]);
    }
    public function dispatch(string $path,string $method): never
    {
        $h=$this->http; $db=$this->db; $app=$this->app; $h->headers(); $h->session();
        if ($method==='GET' && $path==='/auth/csrf') $h->respond(['csrfToken'=>$h->csrf()]);
        if ($method==='GET' && $path==='/public-settings') { $settings=$app->presentSettings(); $settings['logoUrl']=$settings['logoUrl']?'/api/public-settings/logo':null; $h->respond($settings); }
        if ($method==='GET' && $path==='/public-settings/logo') { $s=$app->settings(); $h->file($s['logo_filename'],$s['logo_mime_type']); }
        if ($method==='POST' && $path==='/auth/login') {
            $h->loginLimit($db); $h->requireCsrf(); $p=$h->body();
            $u=$db->one('SELECT u.*,c.active AS client_active FROM users u LEFT JOIN clients c ON c.id=u.client_id WHERE lower(u.username)=?',[mb_strtolower(trim(text($p['username']??'')))]);
            $hash=$u['password_hash']??'$2y$12$ZpEKha1JMVmOfv72pD1r.OdwwkhTFVvsmWRlGgFGz7OKfLuVqb/JK';
            if (!password_verify(substr(text($p['password']??''),0,72),$hash) || !$u) reject('Identifiants incorrects.',401);
            if ($u['role']==='CLIENT' && !$u['client_active']) reject('Cet espace client est désactivé.',403);
            $db->run('UPDATE users SET last_login_at=? WHERE id=?',[now(),$u['id']]); session_regenerate_id(true); $_SESSION=['user_id'=>$u['id'],'expires'=>time()+43200]; $h->respond(['user'=>$app->presentUser($u),'csrfToken'=>$h->csrf()]);
        }
        $raw=isset($_SESSION['user_id'])?$db->one('SELECT * FROM users WHERE id=?',[$_SESSION['user_id']]):null;
        if (!$raw) reject('Authentification requise.',401); $u=$app->presentUser($raw);
        if ($u['role']==='CLIENT' && !($u['client']['active']??false)) { $h->logout(); reject('Cet espace client est désactivé.',403); }
        if ($method==='GET' && $path==='/auth/me') $h->respond(['user'=>$u,'csrfToken'=>$h->csrf()]);
        if ($method==='POST' && $path==='/auth/logout') { $h->requireCsrf(); $h->logout(); $h->send(['success'=>true,'message'=>'Déconnexion effectuée.']); }
        $isAdmin=$u['role']==='ADMIN';
        $adminOnly=preg_match('~^/(settings$|overview$|quotes(?:/|$)|clients/\d+/contract(?:/|$)|modules(?:/|$))~',$path) && !($method==='GET' && in_array($path,['/settings','/modules'],true));
        $adminOnly=$adminOnly || ($path==='/clients' && $method!=='GET') || (preg_match('~^/clients/\d+$~',$path) && $method!=='GET') || ($path==='/tasks/completed') || preg_match('~^/tasks/\d+/(pin|start|complete|time-entries)(?:/|$)~',$path);
        if ($adminOnly && !$isAdmin) reject('Accès non autorisé.',403);
        $p=[]; if (in_array($method,['POST','PATCH','PUT','DELETE'],true)) { $h->requireCsrf(); $p=$h->body(); }
        if ($path==='/settings' && $method==='GET') $h->respond($app->presentSettings($isAdmin));
        if ($path==='/settings/logo' && $method==='GET') { $s=$app->settings(); $h->file($s['logo_filename'],$s['logo_mime_type']); }
        if ($path==='/settings' && $method==='PATCH') {
            $file=$h->image('appLogo');
            try {
                $c=$app->settings(); $name=array_key_exists('applicationName',$p)?requireText($p['applicationName'],'Le nom de l’application',2,80):$c['application_name']; $color=array_key_exists('primaryColor',$p)?$this->color($p['primaryColor']):$c['primary_color'];
                $rate=array_key_exists('developerHourlyRate',$p)?number($p['developerHourlyRate']):(float)$c['developer_hourly_rate']; if (!is_finite($rate) || $rate<0 || $rate>90071992547409) reject('Le taux standard développeur doit être un montant positif.');
                $hours=array_key_exists('dailyWorkHours',$p)?number($p['dailyWorkHours']):(float)$c['daily_work_hours']; if (!is_finite($hours) || $hours<=0 || $hours>24 || money($hours)!=$hours) reject('L’objectif quotidien doit être compris entre 0,01 et 24 heures, avec deux décimales au maximum.');
                $db->run('UPDATE app_settings SET application_name=?,primary_color=?,developer_hourly_rate=?,daily_work_hours=?,logo_filename=?,logo_mime_type=?,updated_at=? WHERE id=1',[$name,$color,money($rate),$hours,$file['filename']??$c['logo_filename'],$file['mimetype']??$c['logo_mime_type'],now()]);
            } catch (\Throwable $e) { if ($file) @unlink($file['path']); throw $e; }
            $h->respond($app->presentSettings(true),'Configuration de l’application enregistrée.');
        }
        if ($path==='/dashboard' && $method==='GET') $h->respond($this->finance->dashboard($u,$_GET));
        if ($path==='/overview' && $method==='GET') $h->respond($this->overview->get($u,$_GET));
        if ($path==='/clients' && $method==='GET') { $rows=$isAdmin?$db->all('SELECT * FROM clients ORDER BY active DESC,name'):[$db->one('SELECT * FROM clients WHERE id=?',[$u['clientId']])]; $h->respond(array_map(fn($c)=>$app->presentClient($c),array_values(array_filter($rows)))); }
        if (($path==='/clients' && $method==='POST') || (preg_match('~^/clients/(\d+)$~',$path,$m) && $method==='PATCH')) {
            $id=$method==='PATCH'?(int)$m[1]:null; $file=$h->image('logo');
            try { $result=$this->saveClient($id,$p,$file); } catch (\Throwable $e) { if ($file) @unlink($file['path']); throw $e; }
            $h->respond($result,$id?'Client mis à jour.':'Client créé.');
        }
        if (preg_match('~^/clients/(\d+)/contract(/extend)?$~',$path,$m)) {
            $id=(int)$m[1];
            if ($method==='GET' && empty($m[2])) { $f=$this->finance->get($id); if (!$f) reject('Client introuvable.',404); $h->respond($f); }
            if ($method==='PATCH' && empty($m[2])) $h->respond($this->finance->save($id,$p),'Contrat et réduction commerciale enregistrés.');
            if ($method==='POST' && !empty($m[2])) $h->respond($this->finance->extend($id,$p),'Contrat prolongé d’un mois.');
        }
        if (preg_match('~^/clients/(\d+)/logo$~',$path,$m) && $method==='GET') { $c=$db->one('SELECT * FROM clients WHERE id=?',[(int)$m[1]]); if (!$c || (!$isAdmin && $u['clientId']!==$c['id'])) reject('Client introuvable.',404); $h->file($c['logo_filename'],$c['logo_mime_type']); }
        if ($path==='/task-types' && $method==='GET') $h->respond($db->all('SELECT id,name FROM task_types WHERE active=1 ORDER BY position,name'));
        if ($path==='/modules' && $method==='GET') { $id=$isAdmin?(int)($_GET['clientId']??0):$u['clientId']; $h->respond($id>0?$app->modules($id):$db->all('SELECT id,name,active,position FROM modules WHERE is_contract_module=0 ORDER BY position,name')); }
        if ($path==='/modules' && $method==='POST') { $name=requireText($p['name']??null,'Le nom du module',2,80); $pos=$db->one('SELECT COALESCE(MAX(position),0)+1 AS value FROM modules')['value']; $id=$db->insert('INSERT INTO modules (name,position) VALUES (?,?)',[$name,$pos]); $h->respond($db->one('SELECT id,name,active,position FROM modules WHERE id=?',[$id]),'Module ajouté.'); }
        if ($path==='/modules/reorder' && $method==='POST') { if (!is_array($p['ids']??null) || !array_is_list($p['ids'])) reject('Ordre invalide.'); $db->transaction(function() use($db,$p) { foreach ($p['ids'] as $i=>$id) $db->run('UPDATE modules SET position=? WHERE id=?',[$i+1,(int)number($id)]); }); $h->respond(null,'Ordre des modules mis à jour.'); }
        if (preg_match('~^/modules/(\d+)$~',$path,$m) && $method==='PATCH') { $id=(int)$m[1]; $c=$db->one('SELECT * FROM modules WHERE id=?',[$id]); if (!$c) reject('Module introuvable.'); $name=array_key_exists('name',$p)?requireText($p['name'],'Le nom du module',2,80):$c['name']; $active=array_key_exists('active',$p)?($p['active']?1:0):$c['active']; $db->run('UPDATE modules SET name=?,active=?,updated_at=? WHERE id=?',[$name,$active,now(),$id]); $h->respond($db->one('SELECT id,name,active,position FROM modules WHERE id=?',[$id]),'Module mis à jour.'); }
        if ($path==='/tasks' && $method==='GET') $h->respond(!empty($_GET['limit'])?$this->tasks->page($u,$_GET):$this->tasks->list($u,$_GET));
        if ($path==='/tasks' && $method==='POST') { $file=$h->image('requestPhoto'); try { $t=$this->tasks->create($u,$p,$file); } catch (\Throwable $e) { if ($file) @unlink($file['path']); throw $e; } $h->respond($t,'Tâche créée.'); }
        if ($path==='/tasks/completed' && $method==='POST') $h->respond($this->tasks->completed($u,$p),'Tâche réalisée enregistrée.');
        if (preg_match('~^/tasks/(\d+)(?:/(pin|start|complete|history|time-entries)(?:/(\d+))?)?$~',$path,$m)) {
            $id=(int)$m[1]; $action=$m[2]??'';
            if (!$action && $method==='GET') { $task=$this->tasks->get($id); if (!$this->tasks->accessible($task,$u)) reject('Tâche introuvable.',404); $h->respond($task); }
            if (!$action && $method==='PATCH') $h->respond($this->tasks->update($id,$u,$p),'Tâche mise à jour.');
            if ($action==='pin' && $method==='POST') $h->respond($this->tasks->pin($id,$u),'Épinglage mis à jour.');
            if ($action==='start' && $method==='POST') $h->respond($this->tasks->start($id,$u),'Suivi du temps démarré.');
            if ($action==='complete' && $method==='POST') { $file=$h->image('resolutionPhoto'); try { $t=$this->tasks->complete($id,$u,$file); } catch (\Throwable $e) { if ($file) @unlink($file['path']); throw $e; } $h->respond($t,'Tâche terminée.'); }
            if ($action==='history' && $method==='GET') { $task=$this->tasks->get($id); if (!$this->tasks->accessible($task,$u)) reject('Tâche introuvable.',404); $h->respond($this->tasks->history($id)); }
            if ($action==='time-entries' && $method==='GET' && empty($m[3])) { $task=$this->tasks->get($id); if (!$task) reject('Tâche introuvable.',404); $h->respond(['task'=>$task,'entries'=>$this->tasks->entries($id)]); }
            if ($action==='time-entries' && $method==='PATCH' && !empty($m[3])) $h->respond($this->tasks->updateEntry($id,(int)$m[3],$u,$p),'Temps enregistré mis à jour.');
        }
        if ($path==='/quotes' && $method==='GET') { $id=filter_var($_GET['clientId']??null,FILTER_VALIDATE_INT); if (!$id || $id<1) reject('Sélectionnez un client.'); $h->respond($this->quotes->list($id)); }
        if ($path==='/quotes' && $method==='POST') $h->respond($this->quotes->create($u,$p),'Devis rapide estimé.');
        if (preg_match('~^/quotes/(\d+)/(convert|cancel)$~',$path,$m) && $method==='POST') $h->respond($m[2]==='convert'?$this->quotes->convert((int)$m[1],$u):$this->quotes->cancel((int)$m[1]),$m[2]==='convert'?'Devis intégré aux tâches à faire.':'Devis annulé.');
        if (preg_match('~^/attachments/(\d+)$~',$path,$m) && $method==='GET') { $a=$db->one('SELECT a.*,t.client_id FROM task_attachments a JOIN tasks t ON t.id=a.task_id WHERE a.id=?',[(int)$m[1]]); if (!$a || (!$isAdmin && $u['clientId']!==$a['client_id'])) reject('Pièce jointe introuvable.',404); $h->file($a['stored_filename'],$a['mime_type']); }
        reject('Ressource introuvable.',404);
    }
    private function saveClient(?int $id,array $p,?array $file): array
    {
        $db=$this->db; $c=$id?$db->one('SELECT * FROM clients WHERE id=?',[$id]):null; if ($id && !$c) reject('Client introuvable.');
        $name=array_key_exists('name',$p)?requireText($p['name'],'Le nom du client',2,100):($c['name']??''); if (!$name) reject('Le nom du client doit contenir entre 2 et 100 caractères.');
        $color=array_key_exists('primaryColor',$p)?$this->color($p['primaryColor']):($c['primary_color']??$this->color(null));
        $active=array_key_exists('active',$p)?(number($p['active'])?1:0):($c['active']??1); $account=$id?$this->app->account($id):null;
        $username=array_key_exists('username',$p)?trim(text($p['username'])):($account['username']??''); $password=text($p['password']??'');
        if (!$account && (($username && !$password) || (!$username && $password))) reject('Renseignez ensemble l’identifiant et le mot de passe du compte client, ou laissez les deux champs vides.');
        $normalized=($account || $username)?$this->username($username):null; $hash=$password?$this->password($password):null;
        return $db->transaction(function() use($db,$id,$c,$name,$color,$active,$file,$account,$normalized,$hash) {
            if ($db->one('SELECT id FROM clients WHERE name=? AND id!=?',[$name,$id??0])) reject('Ce nom de client est déjà utilisé.');
            if ($normalized && $db->one('SELECT id FROM users WHERE lower(username)=? AND id!=?',[$normalized,$account['id']??0])) reject('Cet identifiant est déjà utilisé.');
            if ($id) $db->run('UPDATE clients SET name=?,primary_color=?,active=?,logo_filename=?,logo_mime_type=?,updated_at=? WHERE id=?',[$name,$color,$active,$file['filename']??$c['logo_filename'],$file['mimetype']??$c['logo_mime_type'],now(),$id]);
            else $id=$db->insert('INSERT INTO clients (name,primary_color,logo_filename,logo_mime_type,created_at,updated_at) VALUES (?,?,?,?,?,?)',[$name,$color,$file['filename']??null,$file['mimetype']??null,now(),now()]);
            if ($account) { $hash??=$db->one('SELECT password_hash FROM users WHERE id=?',[$account['id']])['password_hash']; $db->run('UPDATE users SET username=?,display_name=?,password_hash=? WHERE id=?',[$normalized,$name,$hash,$account['id']]); }
            elseif ($normalized) $db->run("INSERT INTO users (username,display_name,password_hash,role,client_id) VALUES (?,?,?,'CLIENT',?)",[$normalized,$name,$hash,$id]);
            return $this->app->presentClient($db->one('SELECT * FROM clients WHERE id=?',[$id]));
        },true);
    }
}
