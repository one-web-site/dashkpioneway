<?php
/**
 * fetch_broadcast.php — receita/impressões por template de broadcast (utm_source=broad_bcNN) no GAM.
 * php82. Uso: php82 fetch_broadcast.php [dias]
 */
require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/db.php';
use Google\AdsApi\AdManager\AdManagerSessionBuilder;
use Google\AdsApi\AdManager\AdManagerServices;
use Google\AdsApi\AdManager\v202505\CustomTargetingService;
use Google\AdsApi\AdManager\v202505\{ReportService,ReportQuery,ReportJob,DateRangeType,ExportFormat,ReportJobStatus,Date as GDate};
use Google\AdsApi\AdManager\Util\v202505\StatementBuilder;
use Google\Auth\Credentials\UserRefreshCredentials;

const KEY_UTM_SOURCE = 19419893;
function lg($m){ echo '['.date('H:i:s')."] $m\n"; }
function gd($d){$x=new GDate();$p=explode('-',$d);$x->setYear((int)$p[0]);$x->setMonth((int)$p[1]);$x->setDay((int)$p[2]);return $x;}

$DIAS = max(1,(int)($argv[1] ?? 35));
$db = getDB();
$db->exec("CREATE TABLE IF NOT EXISTS broadcast_metricas (
  data DATE NOT NULL, src VARCHAR(30) NOT NULL,
  impressoes BIGINT DEFAULT 0, clicks BIGINT DEFAULT 0, revenue_micros BIGINT DEFAULT 0, adx_impr BIGINT DEFAULT 0,
  PRIMARY KEY (data, src))");

$app=$db->query("SELECT * FROM google_oauth_app ORDER BY id DESC LIMIT 1")->fetch();
$site=$db->query("SELECT id,gam_network_code FROM sites WHERE gam_network_code<>'' ORDER BY id LIMIT 1")->fetch();
$gc=$db->prepare("SELECT * FROM site_google_auth WHERE site_id=? AND service='gam'");$gc->execute([$site['id']]);$gc=$gc->fetch();
$cred=new UserRefreshCredentials('https://www.googleapis.com/auth/admanager',['client_id'=>$app['client_id'],'client_secret'=>$app['client_secret'],'refresh_token'=>$gc['refresh_token']]);
$sess=(new AdManagerSessionBuilder())->withNetworkCode($site['gam_network_code'])->withApplicationName('Insight UP BC')->withOAuth2Credential($cred)->build();
$svcs=new AdManagerServices();

// mapa value_id -> nome (só broad_bc*)
$ct=$svcs->get($sess,CustomTargetingService::class);
$sb=(new StatementBuilder())->where('customTargetingKeyId = :k')->withBindVariableValue('k',KEY_UTM_SOURCE)->orderBy('id ASC')->limit(500);
$vmap=[];
do{ $pg=$ct->getCustomTargetingValuesByStatement($sb->toStatement()); foreach(($pg->getResults()??[]) as $v){ $nm=$v->getName(); if(strpos($nm,'broad_bc')===0) $vmap[(string)$v->getId()]=$nm; } $sb->increaseOffsetBy(500); }while($pg->getTotalResultSetSize()>$sb->getOffset());
lg("Valores broad_bc no GAM: ".count($vmap));

$rep=$svcs->get($sess,ReportService::class);
$rq=new ReportQuery();
$rq->setDimensions(['DATE','CUSTOM_TARGETING_VALUE_ID']);
$rq->setColumns(['TOTAL_LINE_ITEM_LEVEL_IMPRESSIONS','AD_EXCHANGE_LINE_ITEM_LEVEL_REVENUE','AD_EXCHANGE_LINE_ITEM_LEVEL_CLICKS','AD_EXCHANGE_LINE_ITEM_LEVEL_IMPRESSIONS']);
$rq->setDateRangeType(DateRangeType::CUSTOM_DATE);
$rq->setStartDate(gd(date('Y-m-d',strtotime("-$DIAS day")))); $rq->setEndDate(gd(date('Y-m-d')));
$job=new ReportJob(); $job->setReportQuery($rq); $job=$rep->runReportJob($job);
$t=0; do{ sleep(5); $st=$rep->getReportJobStatus($job->getId()); $t++; }while($st!==ReportJobStatus::COMPLETED && $st!==ReportJobStatus::FAILED && $t<30);
if($st!==ReportJobStatus::COMPLETED){ lg("Report status=$st"); exit(1); }

$csv=@gzdecode(@file_get_contents($rep->getReportDownloadURL($job->getId(),ExportFormat::CSV_DUMP)))?:'';
$lines=explode("\n",trim($csv)); $h=str_getcsv(array_shift($lines)); $i=array_flip($h);
$agg=[]; $n=0;
foreach($lines as $l){ if(trim($l)==='')continue; $r=str_getcsv($l); if(count($r)!==count($h))continue;
  $vid=(string)$r[$i['Dimension.CUSTOM_TARGETING_VALUE_ID']]; if(!isset($vmap[$vid]))continue;
  $data=substr($r[$i['Dimension.DATE']],0,10); $src=$vmap[$vid]; $k="$data|$src";
  if(!isset($agg[$k])) $agg[$k]=['data'=>$data,'src'=>$src,'imp'=>0,'rev'=>0,'clk'=>0,'aimp'=>0];
  $agg[$k]['imp']+=(int)$r[$i['Column.TOTAL_LINE_ITEM_LEVEL_IMPRESSIONS']];
  $agg[$k]['rev']+=(int)$r[$i['Column.AD_EXCHANGE_LINE_ITEM_LEVEL_REVENUE']];
  $agg[$k]['clk']+=(int)$r[$i['Column.AD_EXCHANGE_LINE_ITEM_LEVEL_CLICKS']];
  $agg[$k]['aimp']+=(int)$r[$i['Column.AD_EXCHANGE_LINE_ITEM_LEVEL_IMPRESSIONS']];
  $n++;
}
$up=$db->prepare("REPLACE INTO broadcast_metricas (data,src,impressoes,clicks,revenue_micros,adx_impr) VALUES (?,?,?,?,?,?)");
foreach($agg as $a) $up->execute([$a['data'],$a['src'],$a['imp'],$a['clk'],$a['rev'],$a['aimp']]);
lg("Gravado: ".count($agg)." linhas (data|src), $n linhas-GAM. Concluído.");
