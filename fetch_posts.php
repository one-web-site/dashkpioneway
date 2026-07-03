<?php
/**
 * fetch_posts.php — Relatório de métricas GAM por POST/URL (chave id_post_wp)
 * Rodar com php82 (a lib do Google precisa de mbstring). Uso: php82 fetch_posts.php [dias]
 */
require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/db.php';

use Google\AdsApi\AdManager\AdManagerSessionBuilder;
use Google\AdsApi\AdManager\AdManagerServices;
use Google\AdsApi\AdManager\v202505\CustomTargetingService;
use Google\AdsApi\AdManager\v202505\ReportService;
use Google\AdsApi\AdManager\v202505\ReportQuery;
use Google\AdsApi\AdManager\v202505\ReportJob;
use Google\AdsApi\AdManager\v202505\DateRangeType;
use Google\AdsApi\AdManager\v202505\ExportFormat;
use Google\AdsApi\AdManager\v202505\ReportJobStatus;
use Google\AdsApi\AdManager\v202505\Date as GDate;
use Google\AdsApi\AdManager\Util\v202505\StatementBuilder;
use Google\Auth\Credentials\UserRefreshCredentials;

const KEY_ID_POST = 19397448; // chave 'id_post_wp' (PREDEFINED) na rede do Jit Viral

$WP_DB = [
  'news'     => ['dom' => 'news.jitviral.xyz', 'db' => 'news_jitviral_x', 'user' => 'news_jitviral_x', 'pass' => 'mcnTNKmhQc'],
  'blog'     => ['dom' => 'blog.jitviral.xyz', 'db' => 'blog_jitviral_x', 'user' => 'blog_jitviral_x', 'pass' => 'wepry43tZ3'],
  'jitviral' => ['dom' => 'jitviral.xyz',      'db' => 'jitviral_xyz',    'user' => 'jitviral_xyz',    'pass' => 'RfmkGMHHkd'],
];

function lg(string $m): void { echo '[' . date('H:i:s') . "] $m\n"; }
function gdate(string $d): GDate { $p = explode('-', $d); $x = new GDate(); $x->setYear((int)$p[0]); $x->setMonth((int)$p[1]); $x->setDay((int)$p[2]); return $x; }
function site_de_adunit(string $name): string {
  $n = strtolower($name);
  if (strpos($n, 'news') !== false) return 'news';
  if (strpos($n, 'blog') !== false) return 'blog';
  return 'jitviral';
}

$DIAS = max(1, (int)($argv[1] ?? 35));
$db = getDB();

// ── schema ──────────────────────────────────────────────
$db->exec("CREATE TABLE IF NOT EXISTS gam_post_valuemap (
  value_id BIGINT PRIMARY KEY, post_id INT NOT NULL, atualizado_em DATETIME DEFAULT CURRENT_TIMESTAMP)");
$db->exec("CREATE TABLE IF NOT EXISTS gam_post_metricas (
  data DATE NOT NULL, site VARCHAR(40) NOT NULL, post_id INT NOT NULL,
  impressoes BIGINT DEFAULT 0, unfilled BIGINT DEFAULT 0, clicks BIGINT DEFAULT 0,
  revenue_micros BIGINT DEFAULT 0, adx_impr BIGINT DEFAULT 0,
  viewable_impr BIGINT DEFAULT 0, measurable_impr BIGINT DEFAULT 0, code_served BIGINT DEFAULT 0,
  PRIMARY KEY (data, site, post_id), KEY idx_sp (site, post_id))");
$db->exec("CREATE TABLE IF NOT EXISTS gam_post_slugs (
  site VARCHAR(40) NOT NULL, post_id INT NOT NULL, slug VARCHAR(255), url VARCHAR(500),
  titulo VARCHAR(500), post_type VARCHAR(40), atualizado_em DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (site, post_id))");

// ── credenciais GAM (1ª site com network) ───────────────
$app  = $db->query("SELECT * FROM google_oauth_app ORDER BY id DESC LIMIT 1")->fetch();
$site = $db->query("SELECT id, gam_network_code FROM sites WHERE gam_network_code<>'' ORDER BY id LIMIT 1")->fetch();
if (!$site) { lg('Sem site com gam_network_code. Abortando.'); exit(1); }
$cstmt = $db->prepare("SELECT * FROM site_google_auth WHERE site_id=? AND service='gam'");
$cstmt->execute([$site['id']]); $cred = $cstmt->fetch();
if (!$cred) { lg('Sem token GAM. Abortando.'); exit(1); }
$NET = $site['gam_network_code'];

$credentials = new UserRefreshCredentials('https://www.googleapis.com/auth/admanager', [
  'client_id' => $app['client_id'], 'client_secret' => $app['client_secret'], 'refresh_token' => $cred['refresh_token']]);
$session = (new AdManagerSessionBuilder())->withNetworkCode($NET)
  ->withApplicationName('Insight UP Posts')->withOAuth2Credential($credentials)->build();
$svcs = new AdManagerServices();

// ── 1. atualiza mapa value_id → post_id ─────────────────
$vmap = [];
$nomap = (($argv[2] ?? '') === 'nomap');
$jaCnt = (int)$db->query("SELECT COUNT(*) FROM gam_post_valuemap")->fetchColumn();
if ($nomap && $jaCnt > 0) {
  foreach ($db->query("SELECT value_id, post_id FROM gam_post_valuemap") as $r) $vmap[(string)$r['value_id']] = (int)$r['post_id'];
  lg("Mapa (cache DB): " . count($vmap) . " valores.");
  goto pos_mapa;
}
lg("Atualizando mapa value_id->post_id (chave " . KEY_ID_POST . ")...");
$ct = $svcs->get($session, CustomTargetingService::class);
$sb = (new StatementBuilder())->where('customTargetingKeyId = :kid')
  ->withBindVariableValue('kid', KEY_ID_POST)->orderBy('id ASC')->limit(StatementBuilder::SUGGESTED_PAGE_LIMIT);
$ins = $db->prepare("INSERT INTO gam_post_valuemap (value_id, post_id) VALUES (?,?)
  ON DUPLICATE KEY UPDATE post_id=VALUES(post_id), atualizado_em=NOW()");
$nv = 0;
do {
  $page = $ct->getCustomTargetingValuesByStatement($sb->toStatement());
  foreach (($page->getResults() ?? []) as $v) {
    $pid = (int)$v->getName();
    $vmap[(string)$v->getId()] = $pid;
    $ins->execute([$v->getId(), $pid]); $nv++;
  }
  $sb->increaseOffsetBy(StatementBuilder::SUGGESTED_PAGE_LIMIT);
} while ($page->getTotalResultSetSize() > $sb->getOffset());
lg("Mapa: $nv valores.");
pos_mapa:

// ── 2. roda o report por dia ────────────────────────────
$inicio = date('Y-m-d', strtotime("-$DIAS day"));
$fim    = date('Y-m-d', strtotime('-1 day'));
lg("Report GAM $inicio..$fim (rede $NET)...");
$rep = $svcs->get($session, ReportService::class);
$rq = new ReportQuery();
$rq->setDimensions(['DATE', 'AD_UNIT_NAME', 'CUSTOM_TARGETING_VALUE_ID']);
$rq->setAdUnitView('TOP_LEVEL');
$rq->setColumns([
  'TOTAL_LINE_ITEM_LEVEL_IMPRESSIONS', 'TOTAL_INVENTORY_LEVEL_UNFILLED_IMPRESSIONS',
  'AD_EXCHANGE_LINE_ITEM_LEVEL_CLICKS', 'AD_EXCHANGE_LINE_ITEM_LEVEL_REVENUE',
  'AD_EXCHANGE_LINE_ITEM_LEVEL_IMPRESSIONS', 'TOTAL_ACTIVE_VIEW_VIEWABLE_IMPRESSIONS',
  'TOTAL_ACTIVE_VIEW_MEASURABLE_IMPRESSIONS', 'TOTAL_CODE_SERVED_COUNT']);
$rq->setDateRangeType(DateRangeType::CUSTOM_DATE);
$rq->setStartDate(gdate($inicio)); $rq->setEndDate(gdate($fim));
$job = new ReportJob(); $job->setReportQuery($rq); $job = $rep->runReportJob($job);
$try = 0;
do { sleep(5); $st = $rep->getReportJobStatus($job->getId()); $try++; }
while ($st !== ReportJobStatus::COMPLETED && $st !== ReportJobStatus::FAILED && $try < 30);
if ($st !== ReportJobStatus::COMPLETED) { lg("Report falhou (status=$st)."); exit(1); }

$raw = @file_get_contents($rep->getReportDownloadURL($job->getId(), ExportFormat::CSV_DUMP));
$csv = @gzdecode($raw) ?: $raw;
$linhas = explode("\n", trim($csv));
$header = str_getcsv(array_shift($linhas));
$idx = array_flip($header);
$col = fn($r, $k) => $r[$idx['Column.' . $k] ?? -1] ?? 0;
$dim = fn($r, $k) => $r[$idx['Dimension.' . $k] ?? -1] ?? '';

// agrega em memória por (data|site|post_id)
$agg = []; $semmap = 0;
foreach ($linhas as $l) {
  if (trim($l) === '') continue;
  $r = str_getcsv($l);
  if (count($r) !== count($header)) continue;
  $vid = (string)$dim($r, 'CUSTOM_TARGETING_VALUE_ID');
  if (!isset($vmap[$vid])) { $semmap++; continue; }
  $pid  = $vmap[$vid];
  $data = substr($dim($r, 'DATE'), 0, 10);
  $sk   = site_de_adunit($dim($r, 'AD_UNIT_NAME'));
  $key  = "$data|$sk|$pid";
  if (!isset($agg[$key])) $agg[$key] = ['data'=>$data,'site'=>$sk,'pid'=>$pid,'imp'=>0,'unf'=>0,'clk'=>0,'rev'=>0,'aimp'=>0,'vimp'=>0,'mimp'=>0,'cod'=>0];
  $agg[$key]['imp']  += (int)$col($r, 'TOTAL_LINE_ITEM_LEVEL_IMPRESSIONS');
  $agg[$key]['unf']  += (int)$col($r, 'TOTAL_INVENTORY_LEVEL_UNFILLED_IMPRESSIONS');
  $agg[$key]['clk']  += (int)$col($r, 'AD_EXCHANGE_LINE_ITEM_LEVEL_CLICKS');
  $agg[$key]['rev']  += (int)$col($r, 'AD_EXCHANGE_LINE_ITEM_LEVEL_REVENUE');
  $agg[$key]['aimp'] += (int)$col($r, 'AD_EXCHANGE_LINE_ITEM_LEVEL_IMPRESSIONS');
  $agg[$key]['vimp'] += (int)$col($r, 'TOTAL_ACTIVE_VIEW_VIEWABLE_IMPRESSIONS');
  $agg[$key]['mimp'] += (int)$col($r, 'TOTAL_ACTIVE_VIEW_MEASURABLE_IMPRESSIONS');
  $agg[$key]['cod']  += (int)$col($r, 'TOTAL_CODE_SERVED_COUNT');
}
lg('Linhas agregadas: ' . count($agg) . " (sem post_id no mapa: $semmap)");

// grava (REPLACE = sobrescreve o dia, idempotente)
$db->beginTransaction();
$up = $db->prepare("REPLACE INTO gam_post_metricas
  (data,site,post_id,impressoes,unfilled,clicks,revenue_micros,adx_impr,viewable_impr,measurable_impr,code_served)
  VALUES (?,?,?,?,?,?,?,?,?,?,?)");
$post_por_site = [];
foreach ($agg as $a) {
  $up->execute([$a['data'],$a['site'],$a['pid'],$a['imp'],$a['unf'],$a['clk'],$a['rev'],$a['aimp'],$a['vimp'],$a['mimp'],$a['cod']]);
  $post_por_site[$a['site']][$a['pid']] = true;
}
$db->commit();

// ── 3. resolve slugs faltantes nos WPs ──────────────────
lg('Resolvendo slugs...');
$jaTem = $db->query("SELECT CONCAT(site,'|',post_id) FROM gam_post_slugs")->fetchAll(PDO::FETCH_COLUMN);
$jaTem = array_flip($jaTem);
$upslug = $db->prepare("REPLACE INTO gam_post_slugs (site,post_id,slug,url,titulo,post_type) VALUES (?,?,?,?,?,?)");
$novos = 0;
foreach ($post_por_site as $sk => $pids) {
  $faltam = [];
  foreach (array_keys($pids) as $pid) if (!isset($jaTem["$sk|$pid"])) $faltam[] = (int)$pid;
  if (!$faltam) continue;
  $cfg = $WP_DB[$sk];
  try {
    $wp = new PDO("mysql:host=127.0.0.1;dbname={$cfg['db']};charset=utf8mb4", $cfg['user'], $cfg['pass']);
    $wp->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    foreach (array_chunk($faltam, 500) as $chunk) {
      $in = implode(',', array_fill(0, count($chunk), '?'));
      $q = $wp->prepare("SELECT ID,post_name,post_title,post_type FROM wp_posts WHERE ID IN ($in)");
      $q->execute($chunk);
      $achados = [];
      foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $p) {
        $achados[(int)$p['ID']] = $p;
        $url = ($p['post_name'] ?? '') !== '' ? "https://{$cfg['dom']}/{$p['post_name']}/" : "https://{$cfg['dom']}/?p={$p['ID']}";
        $upslug->execute([$sk, (int)$p['ID'], $p['post_name'], $url, mb_substr($p['post_title'] ?? '', 0, 500), $p['post_type']]);
        $novos++;
      }
      foreach ($chunk as $pid) if (!isset($achados[$pid])) {
        $upslug->execute([$sk, $pid, null, '', "(post $pid não encontrado)", '']);
        $novos++;
      }
    }
  } catch (\Throwable $e) { lg("WP $sk erro: " . $e->getMessage()); }
}
lg("Slugs novos: $novos");
lg('Concluído.');
