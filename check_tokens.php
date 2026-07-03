<?php
// Verifica tokens (Google OAuth por servico + FB System User dos BMs).
// Grava em metas['auth_alertas'] um JSON dos que falharam, lido pela dashboard.
require __DIR__ . '/db.php';
$db = getDB();

function setMeta(\PDO $db, string $k, string $v): void {
    $ex = $db->prepare("SELECT 1 FROM metas WHERE chave=?"); $ex->execute([$k]);
    if ($ex->fetchColumn()) $db->prepare("UPDATE metas SET valor=? WHERE chave=?")->execute([$v, $k]);
    else $db->prepare("INSERT INTO metas (chave,valor) VALUES (?,?)")->execute([$k, $v]);
}

$alertas = [];

// Google (GAM/GA4) — testa o refresh_token
$app = $db->query("SELECT * FROM google_oauth_app ORDER BY id DESC LIMIT 1")->fetch();
if ($app) {
    $rows = $db->query("SELECT a.*, s.nome AS site FROM site_google_auth a JOIN sites s ON s.id=a.site_id WHERE a.refresh_token<>''")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as $r) {
        $ch = curl_init('https://oauth2.googleapis.com/token');
        curl_setopt_array($ch, [CURLOPT_POST=>1, CURLOPT_RETURNTRANSFER=>1, CURLOPT_TIMEOUT=>15,
            CURLOPT_POSTFIELDS=>http_build_query([
                'client_id'=>$app['client_id'], 'client_secret'=>$app['client_secret'],
                'refresh_token'=>$r['refresh_token'], 'grant_type'=>'refresh_token'])]);
        $resp = json_decode(curl_exec($ch), true); $st = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        if (!($st == 200 && !empty($resp['access_token']))) {
            $alertas[] = ['s'=>$r['site'], 'svc'=>strtoupper($r['service'])];
        }
    }
}

// FB — valida o System User token de cada BM
foreach ($db->query("SELECT * FROM bms WHERE access_token<>''") as $b) {
    $ch = curl_init('https://graph.facebook.com/v19.0/me?fields=id&access_token=' . urlencode($b['access_token']));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1); curl_setopt($ch, CURLOPT_TIMEOUT, 15);
    $resp = json_decode(curl_exec($ch), true); curl_close($ch);
    if (empty($resp['id'])) $alertas[] = ['s'=>$b['nome'], 'svc'=>'FB'];
}

$json = json_encode($alertas, JSON_UNESCAPED_UNICODE);
if (strlen($json) > 255) $json = json_encode(array_slice($alertas, 0, 8), JSON_UNESCAPED_UNICODE);
setMeta($db, 'auth_alertas', $json);
setMeta($db, 'auth_check_em', date('Y-m-d H:i:s'));

echo date('Y-m-d H:i:s') . " check_tokens: " . count($alertas) . " alerta(s) -> $json\n";
