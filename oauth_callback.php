<?php
session_start();
require_once __DIR__ . '/db.php';

// ── Valida estado CSRF ────────────────────────────────────
$state_param = $_GET['state'] ?? '';
if (!$state_param || !isset($_SESSION['oauth_state'])) {
    die('Estado OAuth inválido.');
}

$state = json_decode(base64_decode($state_param), true);
if (($state['csrf'] ?? '') !== $_SESSION['oauth_state']) {
    die('Token CSRF inválido.');
}

$site_id = (int)($state['site_id'] ?? 0);
$service = $state['service'] ?? '';

if (!$site_id || !in_array($service, ['gam', 'ga4', 'both'])) {
    die('Parâmetros inválidos.');
}

// ── Verifica erro do Google ───────────────────────────────
if (isset($_GET['error'])) {
    $_SESSION['oauth_msg'] = ['type' => 'erro', 'text' => 'Autorização negada: ' . htmlspecialchars($_GET['error'])];
    header('Location: admin.php?tab=sites');
    exit;
}

$code = $_GET['code'] ?? '';
if (!$code) {
    die('Código de autorização ausente.');
}

// ── Carrega app OAuth ─────────────────────────────────────
$db  = getDB();
$app = $db->query("SELECT * FROM google_oauth_app ORDER BY id DESC LIMIT 1")->fetch();
if (!$app) {
    die('App OAuth não configurado. Configure em Admin → OAuth.');
}

// ── Troca code por tokens ─────────────────────────────────
$ch = curl_init('https://oauth2.googleapis.com/token');
curl_setopt_array($ch, [
    CURLOPT_POST           => true,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POSTFIELDS     => http_build_query([
        'code'          => $code,
        'client_id'     => $app['client_id'],
        'client_secret' => $app['client_secret'],
        'redirect_uri'  => $app['redirect_uri'],
        'grant_type'    => 'authorization_code',
    ]),
]);
$resp   = curl_exec($ch);
$status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

$tokens = json_decode($resp, true);

if ($status !== 200 || empty($tokens['refresh_token'])) {
    $err = $tokens['error_description'] ?? $tokens['error'] ?? 'Resposta inválida do Google.';
    $_SESSION['oauth_msg'] = ['type' => 'erro', 'text' => 'Erro ao obter tokens: ' . $err];
    header('Location: admin.php?tab=sites');
    exit;
}

// ── Salva no banco ────────────────────────────────────────
$expiry = date('Y-m-d H:i:s', time() + (int)($tokens['expires_in'] ?? 3600));

$stmt = $db->prepare("
    INSERT INTO site_google_auth (site_id, service, refresh_token, access_token, token_expiry, connected_at)
    VALUES (?, ?, ?, ?, ?, NOW())
    ON DUPLICATE KEY UPDATE
        refresh_token = VALUES(refresh_token),
        access_token  = VALUES(access_token),
        token_expiry  = VALUES(token_expiry),
        connected_at  = NOW()
");
$svcs = $service === 'both' ? ['gam', 'ga4'] : [$service];
foreach ($svcs as $svc) {
    $stmt->execute([$site_id, $svc, $tokens['refresh_token'], $tokens['access_token'], $expiry]);
}

unset($_SESSION['oauth_state']);

// Apos conectar: revalida tokens (limpa o alerta na hora) e dispara o fetch em background
@shell_exec('/www/server/php/81/bin/php ' . __DIR__ . '/check_tokens.php > /dev/null 2>&1');
@shell_exec('nohup /www/server/php/81/bin/php ' . __DIR__ . '/fetch_data.php > /var/log/insightgroup-fetch.log 2>&1 &');

$label = $service === 'both' ? 'GAM + GA4' : strtoupper($service);
$_SESSION['oauth_msg'] = ['type' => 'ok', 'text' => "{$label} conectado com sucesso!"];
header('Location: admin.php?tab=sites');
exit;
