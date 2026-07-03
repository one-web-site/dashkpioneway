<?php
/**
 * fetch_joinads.php — sync diário da API JoinAds (earnings por domínio) -> tabela joinads_earnings.
 * Uso: php82 fetch_joinads.php [dias]   (default 7)
 */
chdir('/www/wwwroot/insightupmidia.com'); require 'db.php';
$cfg = require '/www/wwwroot/insightupmidia.com/joinads.config.php';
$db = getDB();
$DIAS = max(1, (int)($argv[1] ?? 7));
function lg($m){ echo '['.date('H:i:s')."] $m\n"; }

$db->exec("CREATE TABLE IF NOT EXISTS joinads_earnings (
  data DATE NOT NULL, domain VARCHAR(60) NOT NULL,
  impressions INT DEFAULT 0, requests_served INT DEFAULT 0, unfilled INT DEFAULT 0,
  revenue DECIMAL(10,2) DEFAULT 0, revenue_client DECIMAL(10,2) DEFAULT 0,
  ecpm DECIMAL(8,2) DEFAULT 0, pmr DECIMAL(6,2) DEFAULT 0, active_view DECIMAL(6,2) DEFAULT 0,
  clicks INT DEFAULT 0, ctr DECIMAL(6,2) DEFAULT 0, fill_rate DECIMAL(6,2) DEFAULT 0,
  atualizado_em DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (data, domain))");

function ja_get($cfg,$path,$params){
  $qs = http_build_query($params);
  // http_build_query gera domain[0]=, mas a API quer domain[]= -> normaliza
  $qs = preg_replace('/domain%5B\d+%5D/','domain%5B%5D',$qs);
  $ch = curl_init($cfg['base'].$path.'?'.$qs);
  curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>1,CURLOPT_TIMEOUT=>30,
    CURLOPT_HTTPHEADER=>['Accept: application/json','Authorization: Bearer '.$cfg['token']]]);
  $r = curl_exec($ch); $code=curl_getinfo($ch,CURLINFO_HTTP_CODE); curl_close($ch);
  return [$code, json_decode($r,true)];
}

$up = $db->prepare("INSERT INTO joinads_earnings
  (data,domain,impressions,requests_served,unfilled,revenue,revenue_client,ecpm,pmr,active_view,clicks,ctr,fill_rate)
  VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)
  ON DUPLICATE KEY UPDATE impressions=VALUES(impressions),requests_served=VALUES(requests_served),
  unfilled=VALUES(unfilled),revenue=VALUES(revenue),revenue_client=VALUES(revenue_client),
  ecpm=VALUES(ecpm),pmr=VALUES(pmr),active_view=VALUES(active_view),clicks=VALUES(clicks),
  ctr=VALUES(ctr),fill_rate=VALUES(fill_rate)");

$tot=0;
for($i=1;$i<=$DIAS;$i++){
  $d = date('Y-m-d', strtotime("-$i day"));
  foreach($cfg['domains'] as $dom){
    [$code,$j] = ja_get($cfg,'/earnings',['start_date'=>$d,'end_date'=>$d,'domain'=>[$dom]]);
    if($code!==200 || ($j['code']??'')!=='success'){ continue; }
    foreach(($j['data']??[]) as $row){
      $req=(int)($row['requests_served']??0); $unf=(int)($row['unfilled_impressions']??0);
      $fill = $req>0 ? round(100*($req-$unf)/$req,2) : 0;
      $up->execute([$d,$dom,(int)($row['impressions']??0),$req,$unf,
        (float)($row['revenue']??0),(float)($row['revenue_client']??0),
        round((float)($row['ecpm']??0),2),(float)($row['pmr']??0),(float)($row['active_view']??0),
        (int)($row['clicks']??0),(float)($row['ctr']??0),$fill]);
      $tot++;
    }
  }
}
lg("Linhas upsertadas: $tot");
echo "\n=== joinads_earnings (jitviral.xyz, por dia) ===\n";
foreach($db->query("SELECT data,impressions imp,revenue rev,ecpm,active_view av,pmr,fill_rate fill,ctr FROM joinads_earnings WHERE domain='jitviral.xyz' ORDER BY data DESC LIMIT 8") as $r)
  printf("  %s | imp=%-5s rev=\$%-6s ecpm=\$%-5s view=%s%% pmr=%s%% fill=%s%% ctr=%s%%\n",$r['data'],$r['imp'],$r['rev'],$r['ecpm'],$r['av'],$r['pmr'],$r['fill'],$r['ctr']);
