<?php
session_start();
if (empty($_SESSION['logado'])) { http_response_code(403); echo json_encode(['ok'=>false]); exit; }

header('Content-Type: application/json');

$db_r    = new PDO('sqlite:' . __DIR__ . '/database.sqlite');
$site_id = (int)($_GET['site'] ?? 1);
$bm = $db_r->query("
    SELECT b.bm_id, b.access_token
    FROM sites s JOIN bms b ON s.bm_id = b.id
    WHERE s.id = $site_id AND s.ativo = 1 AND b.ativo = 1
    LIMIT 1
")->fetch(PDO::FETCH_ASSOC);
if (!$bm) { echo json_encode(['ok'=>false,'error'=>'Site ou BM inativo']); exit; }
define('FB_TOKEN', $bm['access_token']);
define('FB_BM_ID', $bm['bm_id']);

$periodo = $_GET['periodo'] ?? '30';
$hoje    = date('Y-m-d');

if ($periodo === 'hoje')        $desde = $hoje;
elseif ($periodo === 'ontem') { $desde = date('Y-m-d', strtotime('-1 day')); $hoje = $desde; }
elseif ($periodo === 'mes')     $desde = date('Y-m-01');
elseif (is_numeric($periodo))   $desde = date('Y-m-d', strtotime('-'.$periodo.' days'));
else                            $desde = date('Y-m-d', strtotime('-30 days'));

function buscar_rank($account_id, $inicio, $fim): array {
    $url = "https://graph.facebook.com/v19.0/{$account_id}/insights"
         . "?fields=campaign_name,spend,ctr,cpc,cpm,clicks,impressions,actions"
         . "&time_range=" . urlencode(json_encode(['since'=>$inicio,'until'=>$fim]))
         . "&level=campaign&limit=50"
         . "&access_token=" . FB_TOKEN;
    $res = @file_get_contents($url);
    if (!$res) return [];
    $json = json_decode($res, true);
    $out  = [];
    foreach (($json['data'] ?? []) as $row) {
        $conv = 0;
        foreach (($row['actions'] ?? []) as $a) {
            if ($a['action_type'] === 'complete_registration') $conv += (int)$a['value'];
        }
        $spend = (float)($row['spend'] ?? 0);
        $out[] = [
            'nome' => $row['campaign_name'] ?? '—',
            'inv'  => round($spend, 2),
            'conv' => $conv,
            'cac'  => $conv > 0 ? round($spend / $conv, 2) : 0,
            'ctr'  => round((float)($row['ctr'] ?? 0) / 100, 4),
            'cpc'  => round((float)($row['cpc'] ?? 0), 2),
            'cpm'  => round((float)($row['cpm'] ?? 0), 2),
            'clq'  => (int)($row['clicks'] ?? 0),
        ];
    }
    return $out;
}

$bm_url = "https://graph.facebook.com/v19.0/" . FB_BM_ID . "/owned_ad_accounts?fields=name,account_id&limit=100&access_token=" . FB_TOKEN;
$contas  = json_decode(@file_get_contents($bm_url), true)['data'] ?? [];

$ranking = [];
foreach ($contas as $conta) {
    $r = buscar_rank($conta['id'], $desde, $hoje);
    foreach ($r as $camp) {
        $camp['account'] = $conta['name'];
        $ranking[] = $camp;
    }
}
$ranking = array_values(array_filter($ranking, fn($r) => ($r['inv']??0) > 0));
usort($ranking, fn($a,$b) => ($b['conv']??0) <=> ($a['conv']??0));
echo json_encode(['ok'=>true, 'data'=>array_slice($ranking,0,50), 'desde'=>$desde, 'ate'=>$hoje]);
