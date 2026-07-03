<?php
/**
 * fetch_data.php — Cron job de coleta de dados
 * Rode via cron: 0 * * * * php /caminho/para/fetch_data.php
 *
 * Quando as APIs estiverem prontas, substitua cada seção
 * pelos tokens reais e descomente o código.
 */

// ─── CONFIGURAÇÕES DAS APIS (preencher depois) ────────────
define('FB_ACCESS_TOKEN',    'SEU_TOKEN_AQUI');
define('FB_ACCOUNT_ID',      'act_XXXXXXXXX');
define('GAM_JSON_KEY_PATH',  '/caminho/para/service-account.json');
define('GAM_NETWORK_CODE',   '00000000');
define('GA4_PROPERTY_ID',    'properties/XXXXXXXXX');
define('TAXA_CAMBIO_API',    'https://economia.awesomeapi.com.br/json/last/USD-BRL');
// ─────────────────────────────────────────────────────────

$hoje  = date('Y-m-d');
$inicio = date('Y-m-d', strtotime('-30 days'));

$dados = [];

// ── 1. FACEBOOK ADS ──────────────────────────────────────
/*
$url = "https://graph.facebook.com/v19.0/" . FB_ACCOUNT_ID
     . "/insights?fields=spend,ctr,cpc,cpm,clicks,actions"
     . "&time_range={\"since\":\"$inicio\",\"until\":\"$hoje\"}"
     . "&time_increment=1"
     . "&access_token=" . FB_ACCESS_TOKEN;

$fb = json_decode(file_get_contents($url), true);

foreach ($fb['data'] as $row) {
    $data  = $row['date_start'];
    $conv  = 0;
    foreach (($row['actions'] ?? []) as $a) {
        if ($a['action_type'] === 'offsite_conversion.fb_pixel_purchase') {
            $conv = (int)$a['value'];
        }
    }
    $dados[$data]['inv']  = (float)$row['spend'];
    $dados[$data]['ctr']  = (float)$row['ctr'] / 100;
    $dados[$data]['cpc']  = (float)$row['cpc'];
    $dados[$data]['cpm']  = (float)$row['cpm'];
    $dados[$data]['clq']  = (int)$row['clicks'];
    $dados[$data]['conv'] = $conv;
    $dados[$data]['cac']  = $conv > 0 ? (float)$row['spend'] / $conv : 0;
}
*/

// ── 2. CÂMBIO USD→BRL ────────────────────────────────────
/*
$cambio = json_decode(file_get_contents(TAXA_CAMBIO_API), true);
$usd_brl = (float)$cambio['USDBRL']['bid'];
*/

// ── 3. GOOGLE AD MANAGER ─────────────────────────────────
/*
  Requer Google Ads API PHP client library.
  Instale via composer: composer require googleads/google-ads-php
  Consulte: https://developers.google.com/ad-manager/api/start
*/

// ── 4. GA4 ───────────────────────────────────────────────
/*
  Requer Google Analytics Data API PHP client library.
  Instale via composer: composer require google/analytics-data
  Consulte: https://developers.google.com/analytics/devguides/reporting/data/v1
*/

// ── SALVA CACHE ───────────────────────────────────────────
// Quando as APIs estiverem integradas, substitua os dados simulados abaixo:

$cache_file = __DIR__ . '/cache.json';
$cache = json_decode(file_get_contents($cache_file), true);
$cache['updated_at'] = date('Y-m-d H:i:s');
// $cache['days'] = array_values($dados);  // ← descomentar quando APIs estiverem prontas

file_put_contents($cache_file, json_encode($cache, JSON_PRETTY_PRINT));

echo "[" . date('Y-m-d H:i:s') . "] cache.json atualizado.\n";
