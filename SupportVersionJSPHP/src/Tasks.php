<?php
declare(strict_types=1);
namespace Support;

final class Tasks
{
    private const SELECT = 'SELECT t.*,m.name AS module_name,tt.name AS type_name,u.id AS creator_id,u.display_name AS creator_name,u.role AS creator_role,c.name AS client_name,c.primary_color AS client_color,c.discount_percent AS client_discount_percent FROM tasks t JOIN modules m ON m.id=t.module_id JOIN task_types tt ON tt.id=t.type_id JOIN users u ON u.id=t.created_by JOIN clients c ON c.id=t.client_id';
    private readonly Database $db;
    public function __construct(private readonly App $app) { $this->db=$app->db; }
    public function get(int $id): ?array { return $this->hydrate($this->db->one(self::SELECT.' WHERE t.id=?',[$id])); }
    private function hydrate(?array $r): ?array
    {
        if (!$r) return null;
        $entries=$this->db->all('SELECT * FROM task_time_entries WHERE task_id=? ORDER BY started_at',[$r['id']]);
        $duration=array_sum(array_map(fn($e)=>$e['duration_seconds'] ?? durationBetween($e['started_at']),$entries));
        $rate=$this->app->rate($r['client_discount_percent']);
        $active=array_values(array_filter($entries,fn($e)=>!$e['ended_at']));
        $attachments=$this->db->all('SELECT id,phase,original_filename AS originalFilename,mime_type AS mimeType,created_at AS createdAt FROM task_attachments WHERE task_id=? ORDER BY id',[$r['id']]);
        return ['id'=>$r['id'],'title'=>$r['title'],'description'=>$r['description'],'priority'=>$r['priority'],'status'=>$r['status'],'pinned'=>(bool)$r['pinned'],'workKind'=>$r['work_kind'] ?: 'INTERVENTION','serviceCode'=>$r['service_code'] ?: null,'reviewCount'=>(int)$r['review_count'],'createdAt'=>$r['created_at'],'updatedAt'=>$r['updated_at'],'startedAt'=>$r['started_at'],'completedAt'=>$r['completed_at'],'fromQuote'=>(bool)$r['origin_quote_id'],'originQuoteId'=>$r['origin_quote_id'] ?: null,
            'module'=>['id'=>$r['module_id'],'name'=>$r['module_name']],'type'=>['id'=>$r['type_id'],'name'=>$r['type_name']],'client'=>['id'=>$r['client_id'],'name'=>$r['client_name'],'primaryColor'=>$r['client_color']],'creator'=>['id'=>$r['creator_id'],'name'=>$r['creator_name'],'role'=>$r['creator_role']],
            'durationSeconds'=>$duration,'durationLabel'=>durationLabel($duration),'hourlyRate'=>$rate,'cost'=>money($duration/3600*$rate),'activeTimer'=>(bool)$active,'activeStartedAt'=>$active[0]['started_at'] ?? null,'attachments'=>array_map(fn($a)=>$a+['url'=>"/api/attachments/{$a['id']}"],$attachments)];
    }
    public function list(array $user,array $f=[]): array
    {
        $conditions=[]; $values=[];
        if ($user['role']==='CLIENT') { if (!$user['clientId']) return []; $conditions[]='t.client_id=?'; $values[]=$user['clientId']; }
        elseif (!empty($f['clientId']) && filter_var($f['clientId'],FILTER_VALIDATE_INT)!==false) { $conditions[]='t.client_id=?'; $values[]=(int)$f['clientId']; }
        if (($f['creatorRole'] ?? '') === 'CLIENT') {
            $conditions[] = 'u.role = ?';
            $values[] = 'CLIENT';
        }
        if (in_array($f['status']??'', ['PENDING','IN_PROGRESS','DONE','CANCELLED'],true)) { $conditions[]='t.status=?'; $values[]=$f['status']; }
        foreach (['moduleId'=>'module_id','typeId'=>'type_id'] as $key=>$col) if (!empty($f[$key]) && filter_var($f[$key],FILTER_VALIDATE_INT)!==false) { $conditions[]="t.$col=?"; $values[]=(int)$f[$key]; }
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/',text($f['month']??''))) { $conditions[]='substr(t.created_at,1,7)=?'; $values[]=$f['month']; }
        if (trim(text($f['search']??''))!=='') { $conditions[]='(lower(t.title) LIKE ? OR lower(t.description) LIKE ?)'; $needle='%'.mb_strtolower(trim(text($f['search']))).'%'; $values[]=$needle; $values[]=$needle; }
        $where=$conditions ? ' WHERE '.implode(' AND ',$conditions):'';
        return array_map(fn($r)=>$this->hydrate($r),$this->db->all(self::SELECT.$where." ORDER BY t.pinned DESC,CASE t.status WHEN 'IN_PROGRESS' THEN 0 WHEN 'PENDING' THEN 1 ELSE 2 END,t.created_at DESC",$values));
    }
    public function page(array $user,array $f): array
    {
        $limit=max(6,min(40,(int)($f['limit']??12) ?: 12)); $offset=max(0,(int)($f['offset']??0)); $all=$this->list($user,$f); $items=array_slice($all,$offset,$limit);
        $seconds=array_sum(array_column($all,'durationSeconds'));
        return ['items'=>$items,'nextOffset'=>$offset+count($items),'hasMore'=>$offset+count($items)<count($all),'total'=>count($all),'summary'=>['total'=>count($all),'durationSeconds'=>$seconds,'durationLabel'=>durationLabel($seconds),'cost'=>money(array_sum(array_column($all,'cost')))]];
    }
    public function accessible(?array $task,array $user): bool { return $task && ($user['role']==='ADMIN' || $task['client']['id']===$user['clientId']); }
    public function history(int $id): array { return $this->db->all('SELECT h.action,h.detail,h.created_at AS createdAt,u.display_name AS actor FROM task_history h JOIN users u ON u.id=h.actor_id WHERE h.task_id=? ORDER BY h.created_at DESC,h.id DESC',[$id]); }
    private function record(int $id,int $actor,string $action,string $detail): void { $this->db->run('INSERT INTO task_history (task_id,actor_id,action,detail,created_at) VALUES (?,?,?,?,?)',[$id,$actor,$action,$detail,now()]); }
    private function attachment(int $id,int $actor,string $phase,?array $file): void
    {
        if ($file) $this->db->run('INSERT INTO task_attachments (task_id,phase,stored_filename,original_filename,mime_type,created_by,created_at) VALUES (?,?,?,?,?,?,?)',[$id,$phase,$file['filename'],$file['originalname'],$file['mimetype'],$actor,now()]);
    }
    public function create(array $u,array $p,?array $file=null): array
    {
        $module=(int)number($p['moduleId']??null); $type=(int)number($p['typeId']??null);
        if (!$this->db->one('SELECT id FROM modules WHERE id=? AND active=1',[$module]) || !$this->db->one('SELECT id FROM task_types WHERE id=? AND active=1',[$type])) reject('Le module ou le type de demande est indisponible.');
        $title=requireText($p['title']??null,'Le titre',3,160); $description=requireText($p['description']??null,'La description',5,5000);
        $priority=in_array($p['priority']??'', ['NORMAL','IMPORTANTE','URGENTE'],true)?$p['priority']:'NORMAL';
        $client=$u['role']==='CLIENT' ? $u['clientId'] : (int)number($p['clientId']??null);
        if (!$this->db->one('SELECT id FROM clients WHERE id=? AND active=1',[$client])) reject('Sélectionnez un client actif pour cette demande.');
        if (!in_array($module,array_column($this->app->modules($client),'id'),true)) reject('Ce module ne fait pas partie des prestations configurées pour ce client.');
        $kind=$u['role']==='ADMIN' && in_array($p['workKind']??'', ['INTERVENTION','PLANNED','REVIEW_RESPONSE'],true)?$p['workKind']:'INTERVENTION';
        $service=$u['role']==='ADMIN' && in_array($p['serviceCode']??'', $this->app->services($client),true)?$p['serviceCode']:null;
        $reviews=$kind==='REVIEW_RESPONSE'?max(0,min(9999,(int)floor(number($p['reviewCount']??0)))):0;
        return $this->db->transaction(function() use($u,$file,$module,$type,$title,$description,$priority,$client,$kind,$service,$reviews) {
            $at=now(); $id=$this->db->insert('INSERT INTO tasks (module_id,created_by,type_id,client_id,title,description,priority,work_kind,service_code,review_count,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',[$module,$u['id'],$type,$client,$title,$description,$priority,$kind,$service,$reviews,$at,$at]);
            $this->record($id,$u['id'],'CREATION','Demande créée.'); $this->attachment($id,$u['id'],'REQUEST',$file); return $this->get($id);
        });
    }
    public function update(int $id,array $u,array $p): array
    {
        $c=$this->db->one('SELECT * FROM tasks WHERE id=?',[$id]); if (!$c) reject('Tâche introuvable.');
        if ($u['role']==='CLIENT' && $c['client_id']!==$u['clientId']) reject('Vous ne pouvez modifier que les demandes de votre organisation.');
        if ($u['role']==='CLIENT' && $c['status']!=='PENDING') reject('Une demande ne peut plus être modifiée après sa prise en charge.');
        $title=array_key_exists('title',$p)?requireText($p['title'],'Le titre',3,160):$c['title']; $description=array_key_exists('description',$p)?requireText($p['description'],'La description',5,5000):$c['description'];
        $priority=in_array($p['priority']??'', ['NORMAL','IMPORTANTE','URGENTE'],true)?$p['priority']:$c['priority'];
        $kind=$u['role']==='ADMIN' && in_array($p['workKind']??'', ['INTERVENTION','PLANNED','REVIEW_RESPONSE'],true)?$p['workKind']:$c['work_kind'];
        $service=$u['role']==='ADMIN' && in_array($p['serviceCode']??'', $this->app->services($c['client_id']),true)?$p['serviceCode']:$c['service_code'];
        $reviews=$kind==='REVIEW_RESPONSE' ? ($u['role']==='ADMIN' && isset($p['reviewCount']) ? max(0,min(9999,(int)floor(number($p['reviewCount'])))) : $c['review_count']) : 0;
        return $this->db->transaction(function() use($id,$u,$title,$description,$priority,$kind,$service,$reviews) {
            $this->db->run('UPDATE tasks SET title=?,description=?,priority=?,work_kind=?,service_code=?,review_count=?,updated_at=? WHERE id=?',[$title,$description,$priority,$kind,$service,$reviews,now(),$id]); $this->record($id,$u['id'],'MODIFICATION','Demande mise à jour.'); return $this->get($id);
        });
    }
    public function pin(int $id,array $u): array
    {
        return $this->db->transaction(function() use($id,$u) {
            $t=$this->db->one('SELECT pinned FROM tasks WHERE id=?',[$id]); if (!$t) reject('Tâche introuvable.'); $pin=$t['pinned']?0:1;
            $this->db->run('UPDATE tasks SET pinned=?,updated_at=? WHERE id=?',[$pin,now(),$id]); $this->record($id,$u['id'],$pin?'EPINGLAGE':'DES_EPINGLAGE',$pin?'Tâche épinglée en haut de la liste.':'Tâche retirée des éléments épinglés.'); return $this->get($id);
        },true);
    }
    public function start(int $id,array $u): array
    {
        return $this->db->transaction(function() use($id,$u) {
            $t=$this->db->one('SELECT * FROM tasks WHERE id=?',[$id]); if (!$t) reject('Tâche introuvable.'); if ($t['status']!=='PENDING') reject('Seule une tâche en attente peut être démarrée.');
            $existing=$this->db->one('SELECT task_id FROM task_time_entries WHERE created_by=? AND ended_at IS NULL',[$u['id']]);
            if ($existing) reject("La tâche #{$existing['task_id']} est déjà en cours. Terminez-la avant d'en démarrer une autre.");
            $at=now(); $this->db->run('INSERT INTO task_time_entries (task_id,started_at,hourly_rate,created_by) VALUES (?,?,?,?)',[$id,$at,$this->app->rate(),$u['id']]);
            $this->db->run("UPDATE tasks SET status='IN_PROGRESS',started_at=?,updated_at=? WHERE id=?",[$at,$at,$id]); $this->record($id,$u['id'],'DEMARRAGE','Suivi du temps démarré.'); return $this->get($id);
        },true);
    }
    public function completed(array $u,array $p): array
    {
        try { if (!trim(text($p['completedAt']??''))) throw new \Exception(); $end=instant(text($p['completedAt'])); } catch (\Exception) { reject('La date de réalisation est invalide.'); }
        if (millis($end)>millis(instant())+60000) reject('La date de réalisation est invalide.');
        $minutes=number($p['durationMinutes']??null); if (!is_finite($minutes) || rounded($minutes)<1 || rounded($minutes)>44640) reject('Le temps passé doit être compris entre 1 minute et 31 jours.'); $minutes=rounded($minutes);
        return $this->db->transaction(function() use($u,$p,$end,$minutes) {
            $t=$this->create($u,$p); $finish=iso($end); $start=iso($end->modify('-'.$minutes.' minutes'));
            $this->db->run('INSERT INTO task_time_entries (task_id,started_at,ended_at,duration_seconds,hourly_rate,created_by) VALUES (?,?,?,?,?,?)',[$t['id'],$start,$finish,$minutes*60,$this->app->rate(),$u['id']]);
            $this->db->run("UPDATE tasks SET status='DONE',started_at=?,completed_at=?,created_at=?,updated_at=? WHERE id=?",[$start,$finish,$finish,$finish,$t['id']]); $this->record($t['id'],$u['id'],'SAISIE_RETROSPECTIVE',"Tâche réalisée saisie avec $minutes minutes."); return $this->get($t['id']);
        },true);
    }
    public function complete(int $id,array $u,?array $file=null): array
    {
        return $this->db->transaction(function() use($id,$u,$file) {
            $t=$this->db->one('SELECT * FROM tasks WHERE id=?',[$id]); if (!$t) reject('Tâche introuvable.'); if ($t['status']!=='IN_PROGRESS') reject('Seule une tâche en cours peut être terminée.');
            $e=$this->db->one('SELECT * FROM task_time_entries WHERE task_id=? AND ended_at IS NULL',[$id]); if (!$e) reject('Aucun suivi de temps actif n’a été trouvé pour cette tâche.');
            $at=now(); $seconds=durationBetween($e['started_at'],$at); $this->db->run('UPDATE task_time_entries SET ended_at=?,duration_seconds=? WHERE id=?',[$at,$seconds,$e['id']]);
            $this->db->run("UPDATE tasks SET status='DONE',completed_at=?,updated_at=? WHERE id=?",[$at,$at,$id]); $this->record($id,$u['id'],'CLOTURE',"Tâche terminée après $seconds secondes."); $this->attachment($id,$u['id'],'RESOLUTION',$file); return $this->get($id);
        },true);
    }
    public function entries(int $id): array
    {
        $c=$this->db->one('SELECT c.discount_percent FROM tasks t JOIN clients c ON c.id=t.client_id WHERE t.id=?',[$id]); $rate=$this->app->rate($c['discount_percent']??0);
        $rows=$this->db->all('SELECT e.id,e.started_at AS startedAt,e.ended_at AS endedAt,e.duration_seconds AS durationSeconds,e.hourly_rate AS hourlyRate,u.display_name AS recordedBy FROM task_time_entries e JOIN users u ON u.id=e.created_by WHERE e.task_id=? ORDER BY e.started_at DESC,e.id DESC',[$id]);
        return array_map(function($e) use($rate) { $e['durationSeconds']??=durationBetween($e['startedAt']); $e['hourlyRate']=$rate; return $e+['durationLabel'=>durationLabel($e['durationSeconds']),'cost'=>money($e['durationSeconds']/3600*$rate),'editable'=>(bool)$e['endedAt']]; },$rows);
    }
    public function updateEntry(int $id,int $entryId,array $u,array $p): array
    {
        $e=$this->db->one('SELECT * FROM task_time_entries WHERE id=? AND task_id=?',[$entryId,$id]); if (!$e) reject('Saisie de temps introuvable.'); if (!$e['ended_at']) reject('Terminez d’abord le chronomètre actif avant de modifier sa durée.');
        $duration=number($p['durationMinutes']??null)*60; if (!is_finite($duration) || rounded($duration)<60 || rounded($duration)>2678400) reject('La durée doit être comprise entre 1 minute et 31 jours.'); $duration=rounded($duration);
        return $this->db->transaction(function() use($id,$entryId,$u,$duration) { $this->db->run('UPDATE task_time_entries SET duration_seconds=? WHERE id=?',[$duration,$entryId]); $this->db->run('UPDATE tasks SET updated_at=? WHERE id=?',[now(),$id]); $this->record($id,$u['id'],'AJUSTEMENT_TEMPS','Temps ajusté à '.durationLabel($duration).'.'); return $this->get($id)+['timeEntries'=>$this->entries($id)]; });
    }
}
