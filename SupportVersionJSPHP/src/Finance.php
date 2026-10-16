<?php
declare(strict_types=1);
namespace Support;
use DateTimeImmutable;

final class Finance
{
    private readonly Database $db;
    public function __construct(private readonly App $app,private readonly Tasks $tasks) { $this->db=$app->db; }
    public function consumption(int $id,DateTimeImmutable $from,DateTimeImmutable $to,float $rate): float
    {
        $entries=$this->db->all('SELECT e.* FROM task_time_entries e JOIN tasks t ON t.id=e.task_id WHERE t.client_id=?',[$id]);
        $total=0; $from=millis($from); $to=millis($to);
        foreach ($entries as $e) {
            $start=millis(instant($e['started_at'])); $end=millis(instant($e['ended_at']));
            if ($end<=$from || $start>=$to) continue;
            $actual=max(1,$end-$start); $recorded=$e['duration_seconds'] ?? floor($actual/1000);
            $overlap=max(0,min($end,$to)-max($start,$from)); $total+=$recorded*$overlap/$actual/3600*$rate;
        }
        return money($total);
    }
    public function activity(int $id,DateTimeImmutable $from,DateTimeImmutable $to): array
    {
        $values=[$id,iso($from),iso($to)];
        $r=$this->db->one("SELECT COUNT(*) AS task_count,SUM(CASE WHEN work_kind='INTERVENTION' AND status='DONE' THEN 1 ELSE 0 END) AS intervention_count,SUM(CASE WHEN work_kind='PLANNED' THEN 1 ELSE 0 END) AS planned_count,SUM(CASE WHEN work_kind='REVIEW_RESPONSE' AND status='DONE' THEN review_count ELSE 0 END) AS review_count FROM tasks WHERE client_id=? AND status!='CANCELLED' AND created_at>=? AND created_at<?",$values);
        $services=[];
        foreach ($this->db->all("SELECT service_code,COUNT(*) AS task_count,SUM(CASE WHEN work_kind='REVIEW_RESPONSE' AND status='DONE' THEN review_count ELSE 0 END) AS review_count FROM tasks WHERE client_id=? AND status!='CANCELLED' AND created_at>=? AND created_at<? AND service_code IS NOT NULL GROUP BY service_code",$values) as $row) $services[$row['service_code']]=['tasks'=>(int)$row['task_count'],'reviews'=>(int)$row['review_count']];
        return ['interventions'=>(int)($r['intervention_count']??0),'tasks'=>(int)($r['task_count']??0),'planned'=>(int)($r['planned_count']??0),'reviews'=>(int)($r['review_count']??0),'services'=>(object)$services];
    }
    private function status(float $margin): string { return $margin<-.005?'LOSS':($margin>.005?'PROFIT':'NEUTRAL'); }
    public function get(int $id,bool $includeActivity=true,?DateTimeImmutable $at=null): ?array
    {
        $c=$this->db->one('SELECT * FROM clients WHERE id=?',[$id]); if (!$c) return null; $at??=instant();
        $start=$c['contract_started_at']?instant($c['contract_started_at']):null;
        $end=$c['contract_ends_at']?instant($c['contract_ends_at']):null;
        $mode=$c['billing_mode']?:'UNCONFIGURED'; $rate=$this->app->rate($c['discount_percent']);
        $stored=$this->db->all('SELECT month_key,amount FROM client_contract_months WHERE client_id=? ORDER BY month_key',[$id]); $services=$this->app->services($id);
        $revision=hash('sha256',json([$mode,$c['contract_started_at'],$c['contract_ends_at'],$c['budget_initial'],$c['contract_duration_months'],$c['monthly_amount'],$c['discount_percent'],$stored,$services]));
        $base=['clientId'=>$id,'clientName'=>$c['name'],'mode'=>$mode,'contractStartedAt'=>$c['contract_started_at'],'contractEndsAt'=>$c['contract_ends_at'],'durationMonths'=>$c['contract_duration_months'],'developerHourlyRate'=>$this->app->rate(),'discountPercent'=>(float)$c['discount_percent'],'clientHourlyRate'=>$rate,'budgetInitial'=>$c['budget_initial'],'monthlyAmount'=>$c['monthly_amount'],'revision'=>$revision,'hasMonthlySchedule'=>$mode==='PACKAGE' && count($stored)>0,'configured'=>false,'monthly'=>[],'current'=>['revenue'=>0,'cost'=>0,'margin'=>0,'status'=>'NEUTRAL'],'totals'=>['revenue'=>0,'paidToDate'=>0,'cost'=>0,'margin'=>0],'consumption'=>['total'=>0,'month'=>0,'week'=>0,'day'=>0,'percentage'=>0],'alert'=>null,'services'=>$services];
        $legacy=in_array($mode,['PACKAGE','ANNUAL_VARIABLE'],true)?(int)$c['contract_duration_months']:($mode==='ANNUAL_FIXED'?12:0);
        if (!$end && $start && $legacy>0) $end=addMonths($start,$legacy)->modify('-1 day');
        $duration=$start && $end && $end>=$start ? monthCount($start,$end) : 0;
        if (!$duration) return $base;
        $amounts=array_column($stored,'amount','month_key'); $cents=rounded((float)$c['budget_initial']*100);
        $monthlyCents=$duration>1?min(rounded($cents/$duration),(int)floor($cents/($duration-1))):$cents;
        $exclusive=$end->setTime(0,0)->modify('+1 day'); $currentMonth=monthStart($at); $monthly=[]; $current=null;
        for ($i=0;$i<$duration;$i++) {
            $periodStart=addMonths($start,$i); $periodEnd=addMonths($periodStart,1); $key=$periodStart->format('Y-m');
            $revenue=$mode==='PACKAGE' && !$base['hasMonthlySchedule'] ? ($i===$duration-1 ? $cents-$monthlyCents*$i : $monthlyCents)/100 : ($mode==='ANNUAL_FIXED'?(float)$c['monthly_amount']:(float)($amounts[$key]??0));
            $effectiveStart=max($start,$periodStart); $effectiveEnd=min($periodEnd,$exclusive,$at);
            $cost=$effectiveEnd>$effectiveStart?$this->consumption($id,$effectiveStart,$effectiveEnd,$rate):0;
            $margin=money($revenue-$cost);
            $row=['key'=>$key,'startsAt'=>iso($periodStart),'endsAt'=>iso($periodEnd),'revenue'=>money($revenue),'cost'=>$cost,'margin'=>$margin,'status'=>$this->status($margin),'current'=>$key===$currentMonth->format('Y-m')];
            if ($includeActivity) $row['activity']=$this->activity($id,$periodStart,$periodEnd);
            $monthly[]=$row; if ($row['current']) $current=$row;
        }
        if (!$current) { $cost=$this->consumption($id,$currentMonth,$at,$rate); $current=['revenue'=>0,'cost'=>$cost,'margin'=>money(-$cost),'status'=>$this->status(-$cost)]; if ($includeActivity) $current['activity']=$this->activity($id,$currentMonth,addMonths($currentMonth,1)); }
        $consumptionEnd=min($at,$exclusive); $day=$at->setTimezone(utc())->setTime(0,0); $week=$day->modify('-'.((int)$day->format('N')-1).' days');
        $consumption=[];
        foreach (['total'=>$start,'month'=>$currentMonth,'week'=>$week,'day'=>$day] as $key=>$from) $consumption[$key]=$consumptionEnd>$from?$this->consumption($id,max($start,$from),$consumptionEnd,$rate):0;
        $total=money(array_sum(array_column($monthly,'revenue'))); $paid=money(array_sum(array_column(array_filter($monthly,fn($r)=>instant($r['startsAt'])<=$at),'revenue')));
        $totals=['revenue'=>$total,'paidToDate'=>$paid,'cost'=>$consumption['total'],'margin'=>money($total-$consumption['total'])];
        $consumption['percentage']=$total>0?money(min(100,$consumption['total']/$total*100)):0;
        $days=(int)ceil((millis($exclusive)-millis($at))/86400000); $alert=$days<0?['level'=>'EXPIRED','message'=>'Le contrat est arrivé à son terme.']:($days<=30?['level'=>'WARNING','message'=>"Le contrat se termine dans $days jour".($days>1?'s':'').'.']:null);
        return array_replace($base,['configured'=>true,'contractEndsAt'=>iso($end),'endsAt'=>iso($end),'durationMonths'=>$duration,'monthly'=>$monthly,'current'=>$current,'totals'=>$totals,'consumption'=>$consumption,'alert'=>$alert]);
    }
    public function dashboard(array $u,array $filters=[]): array
    {
        $tasks=$this->tasks->list($u,$filters); $seconds=array_sum(array_column($tasks,'durationSeconds'));
        $base=['stats'=>['pending'=>count(array_filter($tasks,fn($t)=>$t['status']==='PENDING')),'inProgress'=>count(array_filter($tasks,fn($t)=>$t['status']==='IN_PROGRESS')),'done'=>count(array_filter($tasks,fn($t)=>$t['status']==='DONE')),'total'=>count($tasks),'durationSeconds'=>$seconds,'durationLabel'=>durationLabel($seconds),'cost'=>money(array_sum(array_column($tasks,'cost')))],'recentTasks'=>array_slice($tasks,0,5)];
        $id=$u['role']==='CLIENT'?$u['clientId']:(int)($filters['clientId']??0); $f=$id>0?$this->get($id):null;
        if ($u['role']!=='CLIENT') return $base+['financial'=>$f];
        $contract=$f?['configured'=>$f['configured'],'mode'=>$f['mode'],'contractStartedAt'=>$f['contractStartedAt'],'durationMonths'=>$f['durationMonths'],'totalAmount'=>$f['totals']['revenue'],'standardHourlyRate'=>$f['developerHourlyRate'],'discountPercent'=>$f['discountPercent'],'clientHourlyRate'=>$f['clientHourlyRate'],'remaining'=>money($f['totals']['revenue']-$f['consumption']['total']),'consumption'=>['total'=>$f['consumption']['total'],'month'=>$f['consumption']['month'],'percentage'=>$f['totals']['revenue']>0?money($f['consumption']['total']/$f['totals']['revenue']*100):0],'current'=>['key'=>$f['current']['key']??null,'amount'=>$f['current']['revenue']??0],'alert'=>$f['alert'],'services'=>$f['services']]:null;
        if ($f && isset($f['endsAt'])) $contract['endsAt']=$f['endsAt'];
        $month=monthStart(instant()); return $base+['contract'=>$contract,'activity'=>$this->activity($id,$month,addMonths($month,1))];
    }
    private function date(mixed $value,string $label): DateTimeImmutable
    {
        $text=trim(text($value)); if (!preg_match('/^\d{4}-\d{2}-\d{2}$/',$text)) reject("La date de $label de contrat est obligatoire.");
        $date=DateTimeImmutable::createFromFormat('!Y-m-d',$text,utc()); if (!$date || $date->format('Y-m-d')!==$text) reject("La date de $label de contrat est invalide."); return $date;
    }
    private function amount(mixed $v,string $label): float { $v=number($v); if (!is_finite($v) || $v<0 || $v*100>9007199254740991) reject("$label doit être un montant positif."); return money($v); }
    public function save(int $id,array $p): array
    {
        if (!$this->db->one('SELECT id FROM clients WHERE id=?',[$id])) reject('Client introuvable.');
        $mode=trim(text($p['billingMode']??'')); if (!in_array($mode,['PACKAGE','ANNUAL_FIXED','ANNUAL_VARIABLE'],true)) reject('Choisissez un type de contrat.');
        $start=$this->date($p['contractStartedAt']??null,'début'); $discount=number($p['discountPercent']??0);
        if (!is_finite($discount) || $discount<0 || $discount>100) reject('La réduction commerciale doit être comprise entre 0 et 100 %.');
        $services=$p['services']??[];
        if (!is_array($services) || !array_is_list($services)) reject('Les prestations sélectionnées sont invalides.');
        $services=array_values(array_unique(array_map(fn($s)=>text($s),$services)));
        foreach ($services as $s) if ($s==='GENERAL_SUPPORT' || !isset(App::SERVICES[$s])) reject('Une prestation sélectionnée est invalide.');
        $monthly=null; $schedule=[];
        if (!empty($p['contractEndsAt'])) {
            $end=$this->date($p['contractEndsAt'],'fin'); $duration=monthCount($start,$end);
            if ($end<$start || $duration>60) reject('La fin du contrat doit suivre son début, dans une limite de 60 mois.');
            $mode='PACKAGE'; $budget=$this->amount($p['totalAmount']??null,'Le budget total HT');
        } else {
            $duration=$mode==='ANNUAL_FIXED'?12:number($p['durationMonths']??($mode==='ANNUAL_VARIABLE'?12:0));
            if (!is_finite($duration) || floor($duration)!=$duration || $duration<($mode==='ANNUAL_VARIABLE'?12:1) || $duration>60) reject('La durée du contrat doit être comprise entre 1 et 60 mois.'); $duration=(int)$duration;
            $end=addMonths($start,$duration)->modify('-1 day');
            if ($mode==='PACKAGE') $budget=$this->amount($p['totalAmount']??null,'Le montant du forfait');
            elseif ($mode==='ANNUAL_FIXED') { $monthly=$this->amount($p['monthlyAmount']??null,'Le montant mensuel'); $budget=money($monthly*12); }
            else {
                $values=$p['monthlyAmounts']??null; if (is_string($values)) { try { $values=json_decode($values,true,512,JSON_THROW_ON_ERROR); } catch (\Throwable) { reject('La répartition mensuelle est invalide.'); } }
                if (!is_array($values) || !array_is_list($values)) reject('Renseignez les montants des 12 mois.'); $map=[];
                foreach ($values as $v) { if (!is_array($v)) reject('La répartition mensuelle est invalide.'); $map[text($v['monthKey']??'')]=$this->amount($v['amount']??null,'Le montant mensuel'); }
                for ($i=0;$i<$duration;$i++) { $key=addMonths($start,$i)->format('Y-m'); if (!array_key_exists($key,$map)) reject('Renseignez les montants des 12 mois du contrat annuel.'); $schedule[$key]=$map[$key]; }
                $budget=money(array_sum($schedule));
            }
        }
        return $this->db->transaction(function() use($id,$p,$mode,$start,$end,$duration,$discount,$budget,$monthly,$schedule,$services) {
            $current=$this->get($id); if (array_key_exists('revision',$p) && $p['revision']!==$current['revision']) reject('Ce contrat a changé. Actualisez la page avant de l’enregistrer.',409);
            $preserve=$current['hasMonthlySchedule'] && $mode==='PACKAGE' && iso($start)===$current['contractStartedAt'] && iso($end)===$current['contractEndsAt'] && rounded($budget*100)===rounded($current['budgetInitial']*100);
            $this->db->run('UPDATE clients SET contract_started_at=?,contract_ends_at=?,budget_initial=?,discount_percent=?,billing_mode=?,contract_duration_months=?,monthly_amount=?,updated_at=? WHERE id=?',[iso($start),iso($end),$budget,$discount,$mode,$duration,$monthly,now(),$id]);
            if (!$preserve) $this->db->run('DELETE FROM client_contract_months WHERE client_id=?',[$id]);
            foreach ($schedule as $key=>$amount) $this->db->run('INSERT INTO client_contract_months (client_id,month_key,amount) VALUES (?,?,?)',[$id,$key,$amount]);
            $this->db->run('DELETE FROM client_services WHERE client_id=?',[$id]); foreach ($services as $s) $this->db->run('INSERT INTO client_services (client_id,service_code) VALUES (?,?)',[$id,$s]); $this->app->ensureModules(); return $this->get($id);
        },true);
    }
    public static function nextEnd(string $value): string
    {
        $end=instant($value); $next=addMonths($end,1); $day=(int)$end->format('j'); $last=(int)$end->format('t');
        return iso($next->setDate((int)$next->format('Y'),(int)$next->format('n'),$day===$last?(int)$next->format('t'):min($day,(int)$next->format('t'))));
    }
    private function cents(mixed $value): int
    {
        if ((!is_int($value) && !is_float($value) && !is_string($value)) || !preg_match('/^\d+(?:\.\d{1,2})?$/',trim(text($value)))) reject('Renseignez un montant HT positif ou nul, avec deux decimales au maximum.');
        $n=number($value)*100; if (!is_finite($n) || $n>9007199254740991) reject('Le montant HT est trop eleve ou invalide.'); return rounded($n);
    }
    public function extend(int $id,array $p): array
    {
        return $this->db->transaction(function() use($id,$p) {
            $f=$this->get($id); if (!$f) reject('Client introuvable.',404); if (!$f['configured']) reject('Enregistrez un contrat avant de le prolonger.');
            if (!is_string($p['revision']??null) || $p['revision']!==$f['revision']) reject('Ce contrat a change. Actualisez la page avant de confirmer la prolongation.',409);
            if ($f['durationMonths']>=60) reject('Un contrat ne peut pas depasser 60 mois.'); if (!in_array($p['pricingMode']??null,['SAME','CUSTOM'],true)) reject('Choisissez le prix du mois ajoute.');
            $last=$f['monthly'][count($f['monthly'])-1]; $added=$this->cents($p['pricingMode']==='SAME'?$last['revenue']:($p['amount']??null));
            $previous=array_sum(array_map(fn($r)=>$this->cents($r['revenue']),$f['monthly'])); $total=$previous+$added; if ($total>9007199254740991) reject('Le budget total est trop eleve.');
            $end=self::nextEnd($f['contractEndsAt']); $key=substr($end,0,7);
            if ($this->db->one('SELECT id FROM client_contract_months WHERE client_id=? AND month_key=?',[$id,$key])) reject('Ce mois est deja configure. Actualisez le contrat.',409);
            foreach ($f['monthly'] as $r) $this->db->run('INSERT OR IGNORE INTO client_contract_months (client_id,month_key,amount) VALUES (?,?,?)',[$id,$r['key'],$r['revenue']]);
            $this->db->run('INSERT INTO client_contract_months (client_id,month_key,amount) VALUES (?,?,?)',[$id,$key,$added/100]);
            $this->db->run("UPDATE clients SET contract_ends_at=?,budget_initial=?,billing_mode='PACKAGE',contract_duration_months=?,monthly_amount=NULL,updated_at=? WHERE id=?",[$end,$total/100,$f['durationMonths']+1,now(),$id]); return $this->get($id);
        },true);
    }
}
