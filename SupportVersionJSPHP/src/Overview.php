<?php
declare(strict_types=1);
namespace Support;
use DateTimeImmutable;
use DateTimeZone;
use Collator;

final class Overview
{
    public function __construct(private readonly App $app,private readonly Finance $finance) {}
    public static function status(int $seconds,int $target,bool $future=false): string { return $future?'FUTURE':($seconds>$target?'OVER':($seconds===$target?'COMPLETE':($seconds?'INCOMPLETE':'EMPTY'))); }
    private function seconds(array $e,DateTimeImmutable $from,DateTimeImmutable $to,DateTimeImmutable $at): float
    {
        $start=millis(instant($e['started_at'])); $end=millis($e['ended_at']?instant($e['ended_at']):$at); if ($end<=$start) return 0;
        $duration=$e['duration_seconds']??floor(($end-$start)/1000); if ($duration<0) return 0;
        $overlap=max(0,min($end,millis($to),millis($at))-max($start,millis($from))); return $duration*$overlap/($end-$start);
    }
    public function get(array $u,array $filters=[],?DateTimeImmutable $at=null): array
    {
        if ($u['role']!=='ADMIN') reject('Acces reserve aux administrateurs.',403); $at??=instant(); $zone=($filters['timeZone']??null)?:'Europe/Paris';
        try { if (!is_string($zone) || strlen($zone)>80) throw new \Exception(); $tz=new DateTimeZone($zone); } catch (\Throwable) { reject('Le fuseau horaire est invalide.'); }
        $today=$at->setTimezone($tz)->format('Y-m-d'); $month=($filters['month']??null)?:substr($today,0,7); if (!is_string($month) || !preg_match('/^[1-9]\d{3}-(0[1-9]|1[0-2])$/',$month)) reject('La periode est invalide.');
        $midnight=fn(string $key)=>new DateTimeImmutable($key.' 00:00:00',$tz); $shift=fn(string $key,int $days)=>instant($key)->modify("$days days")->format('Y-m-d');
        $first=$month.'-01'; $dayCount=(int)instant($first)->format('t');
        return $this->app->db->transaction(function() use($u,$at,$zone,$today,$month,$midnight,$shift,$first,$dayCount) {
            $db=$this->app->db; $hours=(float)$this->app->settings()['daily_work_hours']; $target=rounded($hours*3600);
            $entries=$db->all('SELECT e.*,t.client_id,c.name AS client_name,c.discount_percent FROM task_time_entries e JOIN tasks t ON t.id=e.task_id LEFT JOIN clients c ON c.id=t.client_id');
            $mine=array_values(array_filter($entries,fn($e)=>$e['created_by']===$u['id']));
            $counts=array_column($db->all("SELECT client_id,COUNT(*) AS total,SUM(CASE WHEN status='PENDING' THEN 1 ELSE 0 END) AS pending,SUM(CASE WHEN status='IN_PROGRESS' THEN 1 ELSE 0 END) AS in_progress FROM tasks WHERE status!='CANCELLED' GROUP BY client_id"),null,'client_id');
            $financials=[]; $projects=[];
            foreach ($db->all('SELECT * FROM clients ORDER BY name') as $c) {
                $f=$this->finance->get($c['id'],false,$at); $financials[$c['id']]=$f; $startKey=substr($f['contractStartedAt']??'',0,10); $endKey=substr($f['contractEndsAt']??'',0,10);
                $status=!$c['active']?'SUSPENDED':(!$f['configured']?'UNCONFIGURED':($startKey>$today?'UPCOMING':($endKey<$today?'ENDED':'CURRENT')));
                $start=$f['configured']?instant($f['contractStartedAt']):instant('@0'); $end=$f['configured']?instant($shift($endKey,1)):$at; $seconds=0;
                foreach ($entries as $e) if ($e['client_id']===$c['id']) $seconds+=$this->seconds($e,$start,$end,$at);
                $count=$counts[$c['id']]??[]; $budget=$f['totals']['revenue']; $consumed=$f['totals']['cost'];
                $projects[]=['id'=>$c['id'],'name'=>$c['name'],'primaryColor'=>$c['primary_color'],'logoUrl'=>$c['logo_filename']?"/api/clients/{$c['id']}/logo":null,'status'=>$status,'configured'=>$f['configured'],'startsAt'=>$f['contractStartedAt'],'endsAt'=>$f['contractEndsAt'],'budget'=>$budget,'consumed'=>$consumed,'remaining'=>(rounded($budget*100)-rounded($consumed*100))/100,'durationSeconds'=>rounded($seconds),'hourlyRate'=>$f['clientHourlyRate'],'percentage'=>$budget>0?$consumed/$budget*100:0,'pendingTasks'=>(int)($count['pending']??0),'inProgressTasks'=>(int)($count['in_progress']??0),'totalTasks'=>(int)($count['total']??0)];
            }
            $rank=['CURRENT','UPCOMING','UNCONFIGURED','ENDED','SUSPENDED']; $collator=new Collator('fr'); usort($projects,fn($a,$b)=>(array_search($a['status'],$rank)<=>array_search($b['status'],$rank))?:$collator->compare($a['name'],$b['name']));
            $measure=fn($from,$to)=>rounded(array_sum(array_map(fn($e)=>$this->seconds($e,$from,$to,$at),$mine)));
            $startToday=$midnight($today); $weekStart=$midnight($shift($today,-((int)instant($today)->format('N')-1))); $todaySeconds=$measure($startToday,$at); $days=[];
            for ($i=0;$i<$dayCount;$i++) {
                $key=$shift($first,$i); $start=$midnight($key); $end=$midnight($shift($key,1)); $byProject=[];
                foreach ($mine as $e) { $seconds=$this->seconds($e,$start,$end,$at); if (!$seconds) continue; $id=$e['client_id']; $byProject[$id]??=['clientId'=>$id,'name'=>$e['client_name']?:'Sans client','durationSeconds'=>0]; $byProject[$id]['durationSeconds']+=$seconds; }
                $duration=rounded(array_sum(array_column($byProject,'durationSeconds'))); $rows=array_values($byProject); foreach ($rows as &$r) $r['durationSeconds']=rounded($r['durationSeconds']); unset($r); usort($rows,fn($a,$b)=>$b['durationSeconds']<=>$a['durationSeconds']);
                $days[]=['key'=>$key,'day'=>$i+1,'weekday'=>(int)instant($key)->format('w'),'durationSeconds'=>$duration,'targetSeconds'=>$target,'percentage'=>$duration/$target*100,'remainingSeconds'=>max(0,$target-$duration),'overSeconds'=>max(0,$duration-$target),'today'=>$key===$today,'status'=>self::status($duration,$target,$key>$today),'projects'=>$rows];
            }
            $future=array_values(array_filter($projects,fn($p)=>in_array($p['status'],['CURRENT','UPCOMING'],true))); $forecast=[];
            for ($i=0;$i<6;$i++) {
                $date=addMonths(instant($today),$i); $key=$date->format('Y-m'); $last=(int)$date->format('t'); $capacity=$i?$last*$target:max(0,$last-(int)substr($today,8))*$target+max(0,$target-$todaySeconds);
                $budget=0; $consumed=0; $expected=0; $unknown=0; $projectCount=0;
                foreach ($future as $p) { $period=null; foreach ($financials[$p['id']]['monthly'] as $r) if ($r['key']===$key) { $period=$r; break; } if (!$period) continue;
                    $projectCount++; $budget+=rounded($period['revenue']*100); $consumed+=rounded($period['cost']*100); $remaining=max(0,$period['revenue']-$period['cost']);
                    if ($remaining && $p['hourlyRate']>0) $expected+=$remaining/$p['hourlyRate']*3600; elseif ($remaining) $unknown++;
                }
                $forecast[]=['key'=>$key,'budget'=>$budget/100,'consumed'=>$consumed/100,'expectedSeconds'=>rounded($expected),'capacitySeconds'=>$capacity,'unestimatedProjects'=>$unknown,'projectCount'=>$projectCount,'status'=>$unknown?'UNKNOWN':($expected>$capacity?'OVER':($projectCount?'AVAILABLE':'EMPTY'))];
            }
            $budget=array_sum(array_map(fn($p)=>rounded($p['budget']*100),$projects)); $consumed=array_sum(array_map(fn($p)=>rounded($p['consumed']*100),$projects)); $reference=array_sum(array_map(fn($p)=>rounded($p['budget']*100),$future));
            $totals=['budget'=>$budget/100,'consumed'=>$consumed/100,'remaining'=>($budget-$consumed)/100,'durationSeconds'=>array_sum(array_column(array_filter($projects,fn($p)=>$p['configured']),'durationSeconds')),'projectCount'=>count($projects)];
            foreach (['current'=>'CURRENT','upcoming'=>'UPCOMING','ended'=>'ENDED','unconfigured'=>'UNCONFIGURED','suspended'=>'SUSPENDED'] as $k=>$s) $totals[$k]=count(array_filter($projects,fn($p)=>$p['status']===$s));
            return ['generatedAt'=>iso($at),'month'=>$month,'timeZone'=>$zone,'todayKey'=>$today,'dailyWorkHours'=>$hours,'targetSeconds'=>$target,'projects'=>$projects,'forecast'=>$forecast,'days'=>$days,'revenue'=>['referenceBudget'=>$reference/100,'monthlyAverage'=>rounded($reference/12)/100,'projectCount'=>count($future),'divisor'=>12],'totals'=>$totals,'work'=>['userId'=>$u['id'],'userName'=>$u['name'],'todaySeconds'=>$todaySeconds,'weekSeconds'=>$measure($weekStart,$at),'monthSeconds'=>$measure($midnight($first),$midnight($shift($first,$dayCount))),'totalSeconds'=>$measure(instant('@0'),$at),'status'=>self::status($todaySeconds,$target),'remainingSeconds'=>max(0,$target-$todaySeconds),'overSeconds'=>max(0,$todaySeconds-$target),'activeTimers'=>count(array_filter($mine,fn($e)=>!$e['ended_at'] && instant($e['started_at'])<=$at))]];
        });
    }
}
