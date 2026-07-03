<?php
/**
 * fetch_roas.php — ROAS por criativo (ad_id): gasto FB (CA02) × receita GAM (utm_content) × leads do chatbot.
 * php82 (mbstring). Uso: php82 fetch_roas.php [dias]
 */
require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/db.php';
use Google\AdsApi\AdManager\AdManagerSessionBuilder;
use Google\AdsApi\AdManager\AdManagerServices;
use Google\AdsApi\AdManager\v202505\CustomTargetingService;
use Google\AdsApi\AdManager\v202505\{ReportService,ReportQuery,ReportJob,DateRangeType,ExportFormat,ReportJobStatus,Date as GDate};
use Google\AdsApi\AdManager\Util\v202505\StatementBuilder;
use Google\Auth\Credentials\UserRefreshCredentials;

const KEY_UTM_CONTENT = 19385284; // chave utm_content (=ad_id) no GAM
function lg($m){ echo '['.date('H:i:s')."] $m\n"; }
function gdate($d){ $p=explode('-',$d); $x=new GDate(); $x->setYear((int)$p[0]); $x->setMonth((int)$p[1]); $x->setDay((int)$p[2]); return $x; }
function http_get($url){ $ch=curl_init($url); curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>1,CURLOPT_TIMEOUT=>60]); $r=curl_exec($ch); curl_close($ch); return $r; }

$DIAS = max(1,(int)($argv[1] ?? 30));
$inicio = date('Y-m-d', strtotime("-$DIAS day"));
$fim    = date('Y-m-d'); // inclui hoje
$db = getDB();

$db->exec("CREATE TABLE IF NOT EXISTS roas_metricas (
  data DATE NOT NULL, ad_id VARCHAR(64) NOT NULL, ad_name VARCHAR(255) NULL,
  spend DECIMAL(14,4) DEFAULT 0, fb_results INT DEFAULT 0, fb_clicks INT DEFAULT 0, fb_impr BIGINT DEFAULT 0,
  gam_rev_micros BIGINT DEFAULT 0, gam_impr BIGINT DEFAULT 0, gam_clicks INT DEFAULT 0, leads INT DEFAULT 0,
  PRIMARY KEY (data, ad_id), KEY idx_ad (ad_id))");

$agg = []; // data|ad_id => row
function &slot(&$agg,$data,$ad){ $k="$data|$ad"; if(!isset($agg[$k])) $agg[$k]=['data'=>$data,'ad_id'=>$ad,'ad_name'=>null,'spend'=>0,'fb_results'=>0,'fb_clicks'=>0,'fb_impr'=>0,'gam_rev'=>0,'gam_impr'=>0,'gam_clicks'=>0,'leads'=>0]; return $agg[$k]; }

// ── credenciais ─────────────────────────────────────────
$app  = $db->query("SELECT * FROM google_oauth_app ORDER BY id DESC LIMIT 1")->fetch();
$site = $db->query("SELECT id,gam_network_code,fb_account_id FROM sites WHERE gam_network_code<>'' ORDER BY id LIMIT 1")->fetch();
$gc   = $db->prepare("SELECT * FROM site_google_auth WHERE site_id=? AND service='gam'"); $gc->execute([$site['id']]); $gc=$gc->fetch();
$bm   = $db->query("SELECT bm_id,access_token FROM bms WHERE ativo=1 LIMIT 1")->fetch();
$ACCT = 'act_' . $site['fb_account_id']; // conta travada (CA02)

// ── 1. FB ad-level (gasto/resultados por ad_id) ─────────
lg("FB ad-level $ACCT ($inicio..$fim)...");
$fields = 'ad_id,ad_name,spend,impressions,inline_link_clicks,actions';
$url = "https://graph.facebook.com/v19.0/{$ACCT}/insights?level=ad&time_increment=1&limit=500"
     . "&time_range=" . urlencode(json_encode(['since'=>$inicio,'until'=>$fim]))
     . "&fields={$fields}&access_token=" . urlencode($bm['access_token']);
$nfb=0; $guard=0;
while ($url && $guard<60) {
  $res = http_get($url); if(!$res) break; $j=json_decode($res,true);
  foreach (($j['data'] ?? []) as $r) {
    $data = $r['date_start']; $ad = (string)($r['ad_id'] ?? ''); if($ad==='') continue;
    $row = &slot($agg,$data,$ad);
    $row['ad_name'] = $r['ad_name'] ?? $row['ad_name'];
    $row['spend']  += (float)($r['spend'] ?? 0);
    $row['fb_impr']+= (int)($r['impressions'] ?? 0);
    $row['fb_clicks']+= (int)($r['inline_link_clicks'] ?? 0);
    foreach (($r['actions'] ?? []) as $a) {
      if (in_array($a['action_type'], ['onsite_conversion.messaging_conversation_started_7d','onsite_conversion.messaging_first_reply','lead'])) $row['fb_results'] += (int)$a['value'];
    }
    unset($row); $nfb++;
  }
  $url = $j['paging']['next'] ?? null; $guard++;
}
lg("FB linhas: $nfb");

// ── 2. GAM utm_content (receita por ad_id) ──────────────
lg("GAM utm_content...");
$cred=new UserRefreshCredentials('https://www.googleapis.com/auth/admanager',['client_id'=>$app['client_id'],'client_secret'=>$app['client_secret'],'refresh_token'=>$gc['refresh_token']]);
$sess=(new AdManagerSessionBuilder())->withNetworkCode($site['gam_network_code'])->withApplicationName('Insight UP ROAS')->withOAuth2Credential($cred)->build();
$svcs=new AdManagerServices();
$ct=$svcs->get($sess,CustomTargetingService::class);
$vmap=[]; $sb=(new StatementBuilder())->where('customTargetingKeyId = :k')->withBindVariableValue('k',KEY_UTM_CONTENT)->orderBy('id ASC')->limit(500);
do{ $pg=$ct->getCustomTargetingValuesByStatement($sb->toStatement()); foreach(($pg->getResults()??[]) as $v) $vmap[(string)$v->getId()]=$v->getName(); $sb->increaseOffsetBy(500); }while($pg->getTotalResultSetSize()>$sb->getOffset());
$rep=$svcs->get($sess,ReportService::class);
$rq=new ReportQuery();
$rq->setDimensions(['DATE','CUSTOM_TARGETING_VALUE_ID']);
$rq->setColumns(['AD_EXCHANGE_LINE_ITEM_LEVEL_REVENUE','TOTAL_LINE_ITEM_LEVEL_IMPRESSIONS','AD_EXCHANGE_LINE_ITEM_LEVEL_CLICKS']);
$rq->setDateRangeType(DateRangeType::CUSTOM_DATE); $rq->setStartDate(gdate($inicio)); $rq->setEndDate(gdate($fim));
$job=new ReportJob(); $job->setReportQuery($rq); $job=$rep->runReportJob($job);
$t=0; do{ sleep(5); $stt=$rep->getReportJobStatus($job->getId()); $t++; }while($stt!==ReportJobStatus::COMPLETED && $stt!==ReportJobStatus::FAILED && $t<30);
$ngam=0;
if($stt===ReportJobStatus::COMPLETED){
  $csv=@gzdecode(@file_get_contents($rep->getReportDownloadURL($job->getId(),ExportFormat::CSV_DUMP)))?:'';
  $lines=explode("\n",trim($csv)); $h=str_getcsv(array_shift($lines)); $i=array_flip($h);
  foreach($lines as $l){ if(trim($l)==='')continue; $r=str_getcsv($l); if(count($r)!==count($h))continue;
    $vid=(string)$r[$i['Dimension.CUSTOM_TARGETING_VALUE_ID']]; if(!isset($vmap[$vid]))continue;
    $ad=$vmap[$vid]; $data=substr($r[$i['Dimension.DATE']],0,10);
    $row=&slot($agg,$data,$ad);
    $row['gam_rev']   += (int)$r[$i['Column.AD_EXCHANGE_LINE_ITEM_LEVEL_REVENUE']];
    $row['gam_impr']  += (int)$r[$i['Column.TOTAL_LINE_ITEM_LEVEL_IMPRESSIONS']];
    $row['gam_clicks']+= (int)$r[$i['Column.AD_EXCHANGE_LINE_ITEM_LEVEL_CLICKS']];
    unset($row); $ngam++;
  }
} else lg("GAM report status=$stt");
lg("GAM linhas: $ngam");

// ── 3. leads do chatbot (insightchat 3307) ──────────────
lg("Leads do chatbot...");
$nl=0;
try {
  $cb=new PDO('mysql:host=127.0.0.1;port=3307;dbname=insightchat;charset=utf8mb4','insightchat','3c433e585087f7d1d62448e08e1c8b964f812cf0');
  $cb->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
  $q=$cb->prepare("SELECT DATE(created_at - INTERVAL 3 HOUR) d, ad_id, COUNT(*) n FROM leads WHERE ad_id<>'' AND ad_id IS NOT NULL AND created_at >= ? GROUP BY d, ad_id");
  $q->execute([date('Y-m-d 00:00:00', strtotime("-$DIAS day"))]);
  foreach($q->fetchAll() as $r){ $row=&slot($agg,$r['d'],(string)$r['ad_id']); $row['leads'] += (int)$r['n']; unset($row); $nl++; }
} catch (\Throwable $e) { lg("Leads erro: ".$e->getMessage()); }
lg("Leads linhas: $nl");

// ── grava ───────────────────────────────────────────────
$db->beginTransaction();
$up=$db->prepare("REPLACE INTO roas_metricas (data,ad_id,ad_name,spend,fb_results,fb_clicks,fb_impr,gam_rev_micros,gam_impr,gam_clicks,leads) VALUES (?,?,?,?,?,?,?,?,?,?,?)");
foreach($agg as $a) $up->execute([$a['data'],$a['ad_id'],$a['ad_name'],$a['spend'],$a['fb_results'],$a['fb_clicks'],$a['fb_impr'],$a['gam_rev'],$a['gam_impr'],$a['gam_clicks'],$a['leads']]);
$db->commit();
lg("Gravado: ".count($agg)." linhas (data|ad_id). Concluído.");
