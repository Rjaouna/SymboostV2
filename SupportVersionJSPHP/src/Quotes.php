<?php
declare(strict_types=1);
namespace Support;

final class Quotes
{
    private readonly Database $db;
    public function __construct(private readonly App $app,private readonly Tasks $tasks) { $this->db=$app->db; }
    public function get(int $id): ?array
    {
        $q=$this->db->one('SELECT q.*,c.name AS client_name,c.discount_percent AS client_discount_percent FROM quick_quotes q JOIN clients c ON c.id=q.client_id WHERE q.id=?',[$id]); if (!$q) return null;
        $auto=(bool)$q['uses_standard_rate']; $rate=$auto?$this->app->rate($q['client_discount_percent']):(float)$q['rate_applied'];
        return ['id'=>$id,'clientId'=>$q['client_id'],'clientName'=>$q['client_name'],'status'=>$q['cancelled_at']?'CANCELLED':$q['status'],'rateApplied'=>$rate,'usesStandardRate'=>$auto,'discountPercent'=>(float)($auto?$q['client_discount_percent']:$q['discount_percent']),'estimatedMinutes'=>$q['estimated_minutes'],'estimatedAmount'=>$auto?money($q['estimated_minutes']/60*$rate):(float)$q['estimated_amount'],'createdAt'=>$q['created_at'],'convertedAt'=>$q['converted_at'],'cancelledAt'=>$q['cancelled_at'],'items'=>$this->db->all('SELECT id,title,estimated_minutes AS estimatedMinutes FROM quick_quote_items WHERE quote_id=? ORDER BY position,id',[$id])];
    }
    public function list(int $id): array { return array_map(fn($r)=>$this->get($r['id']),$this->db->all('SELECT id FROM quick_quotes WHERE client_id=? AND cancelled_at IS NULL ORDER BY created_at DESC,id DESC LIMIT 12',[$id])); }
    public function create(array $u,array $p): array
    {
        $id=(int)number($p['clientId']??0); $c=$this->db->one('SELECT * FROM clients WHERE id=? AND active=1',[$id]); if (!$c) reject('Sélectionnez un client actif pour le devis.');
        $items=$p['items']??[]; if (!is_array($items) || !array_is_list($items) || !count($items) || count($items)>40) reject('Ajoutez entre une et quarante lignes au devis.'); $normalized=[];
        foreach ($items as $item) { if (!is_array($item)) reject('Ligne de devis invalide.'); $minutes=number($item['estimatedMinutes']??null); if (!is_finite($minutes) || rounded($minutes)<5 || rounded($minutes)>28800) reject('Chaque durée estimée doit être comprise entre 5 minutes et 20 jours.'); $normalized[]=['title'=>requireText($item['title']??null,'Le nom de la tâche',3,160),'minutes'=>rounded($minutes)]; }
        $discount=max(0,min(100,(float)$c['discount_percent'])); $standard=$this->app->rate($discount);
        $submitted=!array_key_exists('rateApplied',$p) || $p['rateApplied']==='' ? null:number($p['rateApplied']); $auto=$submitted===null || abs($submitted-$standard)<.005; $rate=$auto?$standard:$submitted;
        if (!is_finite($rate) || $rate<0 || $rate>10000) reject('Le taux appliqué au devis est invalide.'); $minutes=array_sum(array_column($normalized,'minutes'));
        return $this->db->transaction(function() use($u,$id,$discount,$auto,$rate,$minutes,$normalized) {
            $quote=$this->db->insert("INSERT INTO quick_quotes (client_id,created_by,status,rate_applied,discount_percent,uses_standard_rate,estimated_minutes,estimated_amount,created_at) VALUES (?,?,'ESTIMATED',?,?,?,?,?,?)",[$id,$u['id'],money($rate),$discount,$auto?1:0,$minutes,money($minutes/60*$rate),now()]);
            foreach ($normalized as $i=>$item) $this->db->run('INSERT INTO quick_quote_items (quote_id,title,estimated_minutes,position) VALUES (?,?,?,?)',[$quote,$item['title'],$item['minutes'],$i+1]); return $this->get($quote);
        });
    }
    public function convert(int $id,array $u): array
    {
        return $this->db->transaction(function() use($id,$u) {
            $q=$this->get($id); if (!$q) reject('Devis introuvable.'); if ($q['status']!=='ESTIMATED') reject('Seul un devis à valider peut être intégré aux tâches.');
            $module=$this->app->modules($q['clientId'])[0]??null; $type=$this->db->one('SELECT id FROM task_types WHERE active=1 ORDER BY position,name LIMIT 1'); if (!$module || !$type) reject('Configurez au moins un module et un type avant de convertir ce devis.');
            foreach ($q['items'] as $item) { $t=$this->tasks->create($u,['clientId'=>$q['clientId'],'moduleId'=>$module['id'],'typeId'=>$type['id'],'title'=>$item['title'],'description'=>"À faire · issue du devis rapide #$id. Estimation initiale : {$item['estimatedMinutes']} min.",'priority'=>'NORMAL','workKind'=>'PLANNED']); $this->db->run('UPDATE tasks SET origin_quote_id=? WHERE id=?',[$id,$t['id']]); }
            $this->db->run("UPDATE quick_quotes SET status='CONVERTED',converted_at=? WHERE id=?",[now(),$id]); return $this->get($id);
        },true);
    }
    public function cancel(int $id): array
    {
        return $this->db->transaction(function() use($id) { $q=$this->get($id); if (!$q) reject('Devis introuvable.'); if ($q['status']!=='ESTIMATED') reject('Seul un devis à valider peut être annulé.'); $this->db->run("DELETE FROM quick_quotes WHERE id=? AND status='ESTIMATED' AND cancelled_at IS NULL",[$id]); return ['id'=>$id,'deleted'=>true]; },true);
    }
}
