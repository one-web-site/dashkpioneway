<?php
session_start();
if (empty($_SESSION['logado'])) { header('Location: index.php'); exit; }
if ($_SESSION['user_role'] !== 'admin') { header('Location: dashboard.php'); exit; }

require_once __DIR__ . '/db.php';
$db  = getDB();
$msg = '';
$msg_type = 'ok';
$tab = $_GET['tab'] ?? 'sites';

// ── Mensagem do callback OAuth ────────────────────────────
if (isset($_SESSION['oauth_msg'])) {
    $om = $_SESSION['oauth_msg'];
    $msg = $om['text'];
    $msg_type = $om['type'];
    unset($_SESSION['oauth_msg']);
}

// ── POST handlers ─────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'save_metas') {
        foreach ($_POST['meta'] as $chave => $valor) {
            $db->prepare("UPDATE metas SET valor=? WHERE chave=?")
               ->execute([str_replace(',', '.', trim($valor)), $chave]);
        }
        $msg = '✓ Metas salvas!'; $tab = 'metas';
    }
    if ($action === 'add_bm') {
        $db->prepare("INSERT IGNORE INTO bms (nome,bm_id,access_token) VALUES (?,?,?)")
           ->execute([trim($_POST['nome']),trim($_POST['bm_id']),trim($_POST['access_token'])]);
        $msg = '✓ BM adicionado!'; $tab = 'bms';
    }
    if ($action === 'toggle_bm') {
        $db->prepare("UPDATE bms SET ativo=CASE WHEN ativo=1 THEN 0 ELSE 1 END WHERE id=?")->execute([$_POST['bm_id_pk']]);
        $tab = 'bms';
    }
    if ($action === 'delete_bm') {
        $db->prepare("DELETE FROM bms WHERE id=?")->execute([$_POST['bm_id_pk']]);
        $msg = '✓ BM removido.'; $tab = 'bms';
    }
    if ($action === 'add_site') {
        $bm = $_POST['bm_id_fk'] !== '' ? (int)$_POST['bm_id_fk'] : null;
        $db->prepare("INSERT INTO sites (nome,dominio,bm_id,gam_network_code,ga4_property_id) VALUES (?,?,?,?,?)")
           ->execute([trim($_POST['nome']),trim($_POST['dominio']),$bm,trim($_POST['gam_network_code']),trim($_POST['ga4_property_id'])]);
        $msg = '✓ Site adicionado!'; $tab = 'sites';
    }
    if ($action === 'edit_site') {
        $bm = $_POST['bm_id_fk'] !== '' ? (int)$_POST['bm_id_fk'] : null;
        $db->prepare("UPDATE sites SET nome=?,dominio=?,bm_id=?,gam_network_code=?,ga4_property_id=? WHERE id=?")
           ->execute([trim($_POST['nome']),trim($_POST['dominio']),$bm,trim($_POST['gam_network_code']),trim($_POST['ga4_property_id']),(int)$_POST['site_id']]);
        $msg = '✓ Site atualizado!'; $tab = 'sites';
    }
    if ($action === 'toggle_site') {
        $db->prepare("UPDATE sites SET ativo=CASE WHEN ativo=1 THEN 0 ELSE 1 END WHERE id=?")->execute([$_POST['site_id']]);
        $tab = 'sites';
    }
    if ($action === 'delete_site') {
        $db->prepare("DELETE FROM sites WHERE id=?")->execute([$_POST['site_id']]);
        $msg = '✓ Site removido.'; $tab = 'sites';
    }
    if ($action === 'set_site_users') {
        $sid = (int)$_POST['site_id'];
        $db->prepare("DELETE FROM usuario_sites WHERE site_id=?")->execute([$sid]);
        foreach (($_POST['usuarios'] ?? []) as $uid) {
            $db->prepare("INSERT IGNORE INTO usuario_sites (usuario_id,site_id) VALUES (?,?)")->execute([(int)$uid,$sid]);
        }
        $msg = '✓ Acesso atualizado!'; $tab = 'sites';
    }
    if ($action === 'add_user') {
        $hash = password_hash(trim($_POST['senha']), PASSWORD_DEFAULT);
        $db->prepare("INSERT IGNORE INTO usuarios (nome,email,senha_hash,role) VALUES (?,?,?,?)")
           ->execute([trim($_POST['nome']),trim($_POST['email']),$hash,$_POST['role']]);
        $msg = '✓ Usuário criado!'; $tab = 'usuarios';
    }
    if ($action === 'toggle_user') {
        $db->prepare("UPDATE usuarios SET ativo=CASE WHEN ativo=1 THEN 0 ELSE 1 END WHERE id=? AND id!=?")
           ->execute([$_POST['user_id'],$_SESSION['user_id']]);
        $tab = 'usuarios';
    }
    if ($action === 'change_password') {
        $db->prepare("UPDATE usuarios SET senha_hash=? WHERE id=?")
           ->execute([password_hash(trim($_POST['nova_senha']),PASSWORD_DEFAULT),$_POST['user_id']]);
        $msg = '✓ Senha alterada!'; $tab = 'usuarios';
    }

    // ── OAuth App config ──────────────────────────────────
    if ($action === 'save_oauth_app') {
        $cid  = trim($_POST['client_id']);
        $csec = trim($_POST['client_secret']);
        $ruri = trim($_POST['redirect_uri']);
        $existing = $db->query("SELECT id FROM google_oauth_app LIMIT 1")->fetch();
        if ($existing) {
            $db->prepare("UPDATE google_oauth_app SET client_id=?,client_secret=?,redirect_uri=? WHERE id=?")
               ->execute([$cid,$csec,$ruri,$existing['id']]);
        } else {
            $db->prepare("INSERT INTO google_oauth_app (client_id,client_secret,redirect_uri) VALUES (?,?,?)")
               ->execute([$cid,$csec,$ruri]);
        }
        $msg = '✓ App OAuth salvo!'; $tab = 'oauth';
    }

    // ── Revogar token ─────────────────────────────────────
    if ($action === 'revoke_oauth') {
        $db->prepare("DELETE FROM site_google_auth WHERE site_id=? AND service=?")
           ->execute([(int)$_POST['site_id'], $_POST['service']]);
        $msg = '✓ Conexão ' . strtoupper($_POST['service']) . ' removida.'; $tab = 'sites';
    }

    header("Location: admin.php?tab=$tab" . ($msg ? '&msg=' . urlencode($msg) : '')); exit;
}

// ── OAuth start (GET) — gera URL e redireciona ────────────
if (isset($_GET['oauth_start'])) {
    $site_id = (int)($_GET['site_id'] ?? 0);
    $service = $_GET['service'] ?? '';
    if (!$site_id || !in_array($service, ['gam', 'ga4', 'both'])) {
        die('Parâmetros inválidos.');
    }
    $app = $db->query("SELECT * FROM google_oauth_app ORDER BY id DESC LIMIT 1")->fetch();
    if (!$app) {
        $_SESSION['oauth_msg'] = ['type' => 'erro', 'text' => 'Configure o App OAuth antes de conectar.'];
        header('Location: admin.php?tab=oauth'); exit;
    }
    $scopes = [
        'gam' => 'https://www.googleapis.com/auth/admanager',
        'ga4' => 'https://www.googleapis.com/auth/analytics.readonly',
    ];
    $csrf = bin2hex(random_bytes(16));
    $_SESSION['oauth_state'] = $csrf;
    $state = base64_encode(json_encode(['site_id' => $site_id, 'service' => $service, 'csrf' => $csrf]));
    $url = 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query([
        'client_id'     => $app['client_id'],
        'redirect_uri'  => $app['redirect_uri'],
        'response_type' => 'code',
        'scope'         => ($service === 'both' ? $scopes['gam'] . ' ' . $scopes['ga4'] : $scopes[$service]),
        'access_type'   => 'offline',
        'prompt'        => 'consent',
        'state'         => $state,
    ]);
    header('Location: ' . $url); exit;
}

if (isset($_GET['msg'])) $msg = htmlspecialchars($_GET['msg']);

// ── Carrega dados ─────────────────────────────────────────
$bms      = $db->query("SELECT * FROM bms ORDER BY nome")->fetchAll();
$sites    = $db->query("SELECT s.*, b.nome AS bm_nome FROM sites s LEFT JOIN bms b ON s.bm_id=b.id ORDER BY s.nome")->fetchAll();
$metas    = $db->query("SELECT * FROM metas ORDER BY chave")->fetchAll();
$usuarios = $db->query("SELECT * FROM usuarios ORDER BY nome")->fetchAll();
$oauth_app = $db->query("SELECT * FROM google_oauth_app ORDER BY id DESC LIMIT 1")->fetch();

$acesso_raw = $db->query("SELECT site_id, usuario_id FROM usuario_sites")->fetchAll();
$acesso_site = [];
foreach ($acesso_raw as $r) $acesso_site[$r['site_id']][] = (int)$r['usuario_id'];

// Status OAuth por site: [site_id => ['gam' => row, 'ga4' => row]]
$auths_raw = $db->query("SELECT * FROM site_google_auth")->fetchAll();
$auths = [];
foreach ($auths_raw as $a) $auths[$a['site_id']][$a['service']] = $a;
?><!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Insight UP — Admin</title>
<link href="https://fonts.googleapis.com/css2?family=DM+Mono:wght@400;500&family=DM+Sans:wght@300;400;500&display=swap" rel="stylesheet">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{--bg:#0c0d0f;--s1:#141518;--s2:#1a1b1f;--bd:rgba(255,255,255,.07);--bd2:rgba(255,255,255,.13);--text:#e8e6e1;--muted:#6b6966;--accent:#E8E6E1;--danger:#ff5f5f;--ok:#6fcf8a;--warn:#FBBF24;--sidebar:220px}
body{min-height:100vh;background:var(--bg);font-family:'DM Sans',sans-serif;color:var(--text);display:flex}
.sidebar{width:var(--sidebar);min-height:100vh;background:var(--s1);border-right:1px solid var(--bd);display:flex;flex-direction:column;position:fixed;top:0;left:0;z-index:100}
.sb-logo{display:flex;align-items:center;gap:10px;padding:1.25rem 1rem;border-bottom:1px solid var(--bd)}
.lm{width:30px;height:30px;background:var(--accent);border-radius:6px;display:flex;align-items:center;justify-content:center;flex-shrink:0}
.sb-brand{font-family:'DM Mono',monospace;font-size:13px;font-weight:500;color:#0c0d0f}
.sb-sub{font-size:10px;color:var(--muted)}
.sb-nav{flex:1;padding:.5rem 0;overflow-y:auto}
.sb-link{display:flex;align-items:center;gap:8px;padding:9px 1rem;font-size:13px;color:var(--muted);text-decoration:none;border-radius:5px;margin:1px 6px;transition:all .15s}
.sb-link:hover{background:var(--s2);color:var(--text)}
.sb-link.active{background:rgba(232,230,225,.1);color:var(--accent)}
.sb-sep{border-top:1px solid var(--bd);margin:8px 6px}
.sb-footer{padding:.75rem;border-top:1px solid var(--bd)}
.sb-footer a{display:flex;align-items:center;gap:6px;color:var(--muted);text-decoration:none;padding:5px 7px;border-radius:5px;font-size:12px;transition:all .15s}
.sb-footer a:hover{color:var(--danger)}
.main{margin-left:var(--sidebar);flex:1;min-width:0}
.topbar{display:flex;align-items:center;justify-content:space-between;padding:1rem 1.5rem;border-bottom:1px solid var(--bd);background:rgba(12,13,15,.95);backdrop-filter:blur(12px)}
.page-title{font-size:14px;font-weight:500}
.content{padding:1.5rem}
.msg{padding:10px 16px;border-radius:8px;font-size:13px;margin-bottom:1.25rem;border:1px solid}
.msg-ok{background:rgba(111,207,138,.1);border-color:rgba(111,207,138,.2);color:var(--ok)}
.msg-erro{background:rgba(255,95,95,.08);border-color:rgba(255,95,95,.2);color:var(--danger)}
.card{background:var(--s1);border:1px solid var(--bd);border-radius:10px;overflow:hidden;margin-bottom:1.5rem}
.card-head{padding:1rem 1.25rem;border-bottom:1px solid var(--bd);display:flex;align-items:center;justify-content:space-between}
.card-title{font-size:12px;font-family:'DM Mono',monospace;color:var(--muted);text-transform:uppercase;letter-spacing:.06em}
.card-body{padding:1.25rem}
table{width:100%;border-collapse:collapse;font-size:12px}
thead th{padding:6px 10px;text-align:left;font-size:10px;font-family:'DM Mono',monospace;color:var(--muted);border-bottom:1px solid var(--bd);font-weight:400;text-transform:uppercase}
tbody td{padding:9px 10px;border-bottom:1px solid rgba(255,255,255,.03)}
tbody tr:last-child td{border-bottom:none}
tbody tr:hover td{background:var(--s2)}
.badge{font-size:10px;padding:2px 7px;border-radius:4px;font-family:'DM Mono',monospace;white-space:nowrap}
.badge-ok{background:rgba(111,207,138,.1);color:var(--ok)}
.badge-off{background:rgba(107,105,102,.1);color:var(--muted)}
.badge-admin{background:rgba(232,230,225,.1);color:var(--accent)}
.badge-viewer{background:rgba(76,142,247,.1);color:#4c8ef7}
.badge-warn{background:rgba(251,191,36,.1);color:var(--warn)}
.btn{padding:5px 12px;border-radius:5px;font-size:11px;cursor:pointer;font-family:'DM Sans',sans-serif;border:1px solid;transition:all .15s;text-decoration:none;display:inline-flex;align-items:center;gap:4px}
.btn-primary{background:rgba(232,230,225,.1);border-color:rgba(232,230,225,.3);color:var(--accent)}
.btn-primary:hover{background:rgba(232,230,225,.2)}
.btn-danger{background:rgba(255,95,95,.08);border-color:rgba(255,95,95,.2);color:var(--danger)}
.btn-muted{background:transparent;border-color:var(--bd);color:var(--muted)}
.btn-muted:hover{border-color:var(--bd2);color:var(--text)}
.btn-google{background:rgba(76,142,247,.1);border-color:rgba(76,142,247,.3);color:#4c8ef7}
.btn-google:hover{background:rgba(76,142,247,.2)}
.btn-ok{background:rgba(111,207,138,.08);border-color:rgba(111,207,138,.2);color:var(--ok)}
.form-grid{display:grid;grid-template-columns:1fr 1fr;gap:10px}
.field{display:flex;flex-direction:column;gap:4px}
.field label{font-size:10px;font-family:'DM Mono',monospace;color:var(--muted);text-transform:uppercase;letter-spacing:.06em}
.field input,.field select,.field textarea{padding:8px 10px;background:var(--bg);border:1px solid var(--bd);border-radius:6px;color:var(--text);font-family:'DM Sans',sans-serif;font-size:12px;outline:none;transition:border-color .2s}
.field input:focus,.field select:focus,.field textarea:focus{border-color:var(--bd2)}
.field textarea{resize:vertical;min-height:60px;font-family:'DM Mono',monospace;font-size:11px}
.field small{font-size:10px;color:var(--muted)}
.meta-row{display:grid;grid-template-columns:180px 1fr 120px;gap:10px;align-items:center;padding:8px 0;border-bottom:1px solid var(--bd)}
.meta-row:last-child{border-bottom:none}
.meta-key{font-size:11px;font-family:'DM Mono',monospace;color:var(--accent)}
.meta-desc{font-size:11px;color:var(--muted)}
.meta-input{padding:6px 10px;background:var(--bg);border:1px solid var(--bd);border-radius:6px;color:var(--text);font-size:12px;font-family:'DM Mono',monospace;outline:none;width:100%}
.oauth-status{display:flex;align-items:center;gap:6px}
.oauth-dot{width:7px;height:7px;border-radius:50%;flex-shrink:0}
.oauth-dot-ok{background:var(--ok)}
.oauth-dot-off{background:var(--muted)}
.info-box{padding:12px 16px;background:rgba(76,142,247,.06);border:1px solid rgba(76,142,247,.15);border-radius:8px;font-size:12px;color:var(--muted);line-height:1.6;margin-bottom:1.25rem}
.info-box strong{color:var(--text)}
.info-box code{font-family:'DM Mono',monospace;font-size:11px;background:rgba(255,255,255,.05);padding:1px 5px;border-radius:3px;color:var(--accent)}
</style>
</head>
<body>
<aside class="sidebar">
  <div class="sb-logo">
    <div class="lm"><svg width="16" height="16" viewBox="0 0 20 20" fill="none"><path d="M10 2a5 5 0 0 0-2.5 9.33V13h5v-1.67A5 5 0 0 0 10 2z" fill="#0c0d0f"/><rect x="7.5" y="14" width="5" height="1.1" rx=".55" fill="#0c0d0f"/><rect x="8.1" y="15.7" width="3.8" height="1.1" rx=".55" fill="#0c0d0f"/><rect x="9" y="17.4" width="2" height=".9" rx=".45" fill="#0c0d0f"/></svg></div>
    <div><div class="sb-brand">Insight UP</div><div class="sb-sub">Administração</div></div>
  </div>
  <nav class="sb-nav">
    <a class="sb-link <?= $tab==='sites'?'active':'' ?>" href="?tab=sites">🌐 Sites</a>
    <a class="sb-link <?= $tab==='oauth'?'active':'' ?>" href="?tab=oauth">🔐 Google OAuth</a>
    <a class="sb-link <?= $tab==='bms'?'active':'' ?>" href="?tab=bms">🔑 BMs (Facebook)</a>
    <a class="sb-link <?= $tab==='usuarios'?'active':'' ?>" href="?tab=usuarios">👤 Usuários</a>
    <a class="sb-link <?= $tab==='metas'?'active':'' ?>" href="?tab=metas">⚙️ Metas</a>
    <a class="sb-link <?= $tab==='script'?'active':'' ?>" href="?tab=script">📋 Script LTV</a>
    <div class="sb-sep"></div>
    <a class="sb-link" href="dashboard.php">← Dashboard</a>
  </nav>
  <div class="sb-footer"><a href="logout.php">↩ Sair</a></div>
</aside>

<main class="main">
  <div class="topbar">
    <div class="page-title">Painel de Administração</div>
    <div style="font-size:11px;color:var(--muted)">Olá, <?= htmlspecialchars($_SESSION['user_nome']) ?></div>
  </div>
  <div class="content">
    <?php if ($msg): ?>
    <div class="msg msg-<?= $msg_type === 'erro' ? 'erro' : 'ok' ?>"><?= $msg ?></div>
    <?php endif; ?>

    <?php /* ═══ SITES ═══ */ if ($tab === 'sites'): ?>
    <div class="card">
      <div class="card-head">
        <span class="card-title">Sites cadastrados</span>
        <span style="font-size:11px;color:var(--muted)"><?= count($sites) ?> sites</span>
      </div>
      <table>
        <thead>
          <tr>
            <th>Nome</th><th>Domínio</th><th>BM</th><th>GAM</th><th>GA4</th>
            <th>Google Auth</th><th>Acesso</th><th>Status</th><th>Ações</th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($sites as $s):
            $sid      = $s['id'];
            $viewers  = array_filter($usuarios, fn($u) => $u['role'] !== 'admin');
            $n_acesso = count($acesso_site[$sid] ?? []);
            $gam_auth = $auths[$sid]['gam'] ?? null;
            $ga4_auth = $auths[$sid]['ga4'] ?? null;
        ?>
        <tr>
          <td><?= htmlspecialchars($s['nome']) ?></td>
          <td style="font-family:'DM Mono',monospace;font-size:11px"><?= htmlspecialchars($s['dominio']) ?></td>
          <td style="font-size:10px;color:var(--muted)"><?= htmlspecialchars($s['bm_nome'] ?? '—') ?></td>
          <td style="font-family:'DM Mono',monospace;font-size:10px;color:var(--muted)"><?= htmlspecialchars($s['gam_network_code'] ?: '—') ?></td>
          <td style="font-family:'DM Mono',monospace;font-size:10px;color:var(--muted)"><?= htmlspecialchars($s['ga4_property_id'] ?: '—') ?></td>
          <td>
            <div style="display:flex;flex-direction:column;gap:4px">
              <a class="btn btn-google" style="padding:3px 8px;font-size:10px;font-weight:600" href="?oauth_start=1&site_id=<?= $sid ?>&service=both">🔗 GAM + GA4</a>
              <?php if ($gam_auth): ?>
                <div class="oauth-status">
                  <span class="oauth-dot oauth-dot-ok"></span>
                  <span style="font-size:10px;color:var(--ok)">GAM</span>
                  <form method="POST" style="display:inline" onsubmit="return confirm('Remover conexão GAM?')">
                    <input type="hidden" name="action" value="revoke_oauth">
                    <input type="hidden" name="site_id" value="<?= $sid ?>">
                    <input type="hidden" name="service" value="gam">
                    <button class="btn btn-danger" style="padding:2px 6px;font-size:9px">✕</button>
                  </form>
                </div>
              <?php else: ?>
                <div class="oauth-status">
                  <span class="oauth-dot oauth-dot-off"></span>
                  <a class="btn btn-google" style="padding:3px 8px;font-size:10px" href="?oauth_start=1&site_id=<?= $sid ?>&service=gam">GAM</a>
                </div>
              <?php endif; ?>
              <?php if ($ga4_auth): ?>
                <div class="oauth-status">
                  <span class="oauth-dot oauth-dot-ok"></span>
                  <span style="font-size:10px;color:var(--ok)">GA4</span>
                  <form method="POST" style="display:inline" onsubmit="return confirm('Remover conexão GA4?')">
                    <input type="hidden" name="action" value="revoke_oauth">
                    <input type="hidden" name="site_id" value="<?= $sid ?>">
                    <input type="hidden" name="service" value="ga4">
                    <button class="btn btn-danger" style="padding:2px 6px;font-size:9px">✕</button>
                  </form>
                </div>
              <?php else: ?>
                <div class="oauth-status">
                  <span class="oauth-dot oauth-dot-off"></span>
                  <a class="btn btn-google" style="padding:3px 8px;font-size:10px" href="?oauth_start=1&site_id=<?= $sid ?>&service=ga4">GA4</a>
                </div>
              <?php endif; ?>
            </div>
          </td>
          <td>
            <button class="btn btn-muted" style="font-size:10px" onclick="toggleAccess(<?= $sid ?>)">
              <?= $n_acesso > 0 ? $n_acesso . ' user' . ($n_acesso > 1 ? 's' : '') : 'Definir' ?>
            </button>
          </td>
          <td><span class="badge <?= $s['ativo']?'badge-ok':'badge-off' ?>"><?= $s['ativo']?'ativo':'inativo' ?></span></td>
          <td style="display:flex;gap:5px;flex-wrap:wrap">
            <button class="btn btn-muted" onclick="toggleEdit(<?= $sid ?>)">Editar</button>
            <form method="POST" style="display:inline">
              <input type="hidden" name="action" value="toggle_site">
              <input type="hidden" name="site_id" value="<?= $sid ?>">
              <button class="btn btn-muted"><?= $s['ativo']?'Pausar':'Ativar' ?></button>
            </form>
            <form method="POST" style="display:inline" onsubmit="return confirm('Remover site?')">
              <input type="hidden" name="action" value="delete_site">
              <input type="hidden" name="site_id" value="<?= $sid ?>">
              <button class="btn btn-danger">✕</button>
            </form>
          </td>
        </tr>
        <tr id="edit_row_<?= $sid ?>" style="display:none;background:var(--s2)">
          <td colspan="9" style="padding:12px 16px">
            <form method="POST">
              <input type="hidden" name="action" value="edit_site">
              <input type="hidden" name="site_id" value="<?= $sid ?>">
              <div class="form-grid">
                <div class="field"><label>Nome</label><input type="text" name="nome" value="<?= htmlspecialchars($s['nome']) ?>" required></div>
                <div class="field"><label>Domínio</label><input type="text" name="dominio" value="<?= htmlspecialchars($s['dominio']) ?>"></div>
                <div class="field"><label>Business Manager (opcional)</label>
                  <select name="bm_id_fk">
                    <option value="">— nenhum —</option>
                    <?php foreach ($bms as $b): ?>
                    <option value="<?= $b['id'] ?>" <?= (int)$s['bm_id']===(int)$b['id']?'selected':'' ?>><?= htmlspecialchars($b['nome']) ?> (<?= $b['bm_id'] ?>)</option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="field"><label>GAM Network Code</label><input type="text" name="gam_network_code" value="<?= htmlspecialchars($s['gam_network_code']) ?>" placeholder="23328748952"></div>
                <div class="field"><label>GA4 Property ID</label><input type="text" name="ga4_property_id" value="<?= htmlspecialchars($s['ga4_property_id']) ?>" placeholder="536324624"></div>
              </div>
              <div style="margin-top:1rem;display:flex;gap:8px">
                <button class="btn btn-primary" type="submit">Salvar</button>
                <button class="btn btn-muted" type="button" onclick="toggleEdit(<?= $sid ?>)">Cancelar</button>
              </div>
            </form>
          </td>
        </tr>
        <tr id="access_row_<?= $sid ?>" style="display:none;background:var(--s2)">
          <td colspan="9" style="padding:12px 16px">
            <form method="POST" style="display:flex;flex-wrap:wrap;align-items:center;gap:12px">
              <input type="hidden" name="action" value="set_site_users">
              <input type="hidden" name="site_id" value="<?= $sid ?>">
              <span style="font-size:11px;color:var(--muted)">Acesso: <strong style="color:var(--accent)"><?= htmlspecialchars($s['nome']) ?></strong></span>
              <?php if (empty($viewers)): ?>
                <span style="font-size:11px;color:var(--muted)">Nenhum viewer cadastrado.</span>
              <?php else: foreach ($viewers as $u): ?>
                <label style="display:flex;align-items:center;gap:5px;font-size:12px;cursor:pointer">
                  <input type="checkbox" name="usuarios[]" value="<?= $u['id'] ?>" <?= in_array((int)$u['id'], $acesso_site[$sid] ?? []) ? 'checked' : '' ?>>
                  <?= htmlspecialchars($u['nome']) ?> <span style="font-size:10px;color:var(--muted)">(<?= $u['email'] ?>)</span>
                </label>
              <?php endforeach; endif; ?>
              <button class="btn btn-primary" type="submit" style="margin-left:auto">Salvar acesso</button>
            </form>
          </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <div class="card">
      <div class="card-head"><span class="card-title">Adicionar site</span></div>
      <div class="card-body">
        <form method="POST"><input type="hidden" name="action" value="add_site">
          <div class="form-grid">
            <div class="field"><label>Nome</label><input type="text" name="nome" required></div>
            <div class="field"><label>Domínio</label><input type="text" name="dominio" placeholder="meusite.com"></div>
            <div class="field"><label>Business Manager (opcional)</label>
              <select name="bm_id_fk">
                <option value="">— nenhum —</option>
                <?php foreach ($bms as $b): ?>
                <option value="<?= $b['id'] ?>"><?= htmlspecialchars($b['nome']) ?> (<?= $b['bm_id'] ?>)</option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="field"><label>GAM Network Code</label><input type="text" name="gam_network_code" placeholder="23328748952"><small>Após salvar, conecte o Google OAuth na linha do site.</small></div>
            <div class="field"><label>GA4 Property ID</label><input type="text" name="ga4_property_id" placeholder="536324624"></div>
          </div>
          <div style="margin-top:1rem"><button class="btn btn-primary" type="submit">+ Adicionar site</button></div>
        </form>
      </div>
    </div>

    <?php /* ═══ OAUTH ═══ */ elseif ($tab === 'oauth'): ?>
    <div class="info-box">
      <strong>Como configurar o Google OAuth2:</strong><br>
      1. Acesse <strong>console.cloud.google.com</strong> → APIs &amp; Services → Credentials<br>
      2. Crie um <strong>OAuth 2.0 Client ID</strong> do tipo <em>Web application</em><br>
      3. Adicione como Authorized redirect URI: <code><?= htmlspecialchars('https://insightupmidia.com/oauth_callback.php') ?></code><br>
      4. Ative as APIs: <strong>Google Ad Manager API</strong> e <strong>Google Analytics Data API</strong><br>
      5. Cole o Client ID e Secret abaixo e salve.
    </div>

    <div class="card">
      <div class="card-head">
        <span class="card-title">App OAuth Google</span>
        <?php if ($oauth_app): ?>
          <span class="badge badge-ok">Configurado</span>
        <?php else: ?>
          <span class="badge badge-warn">Não configurado</span>
        <?php endif; ?>
      </div>
      <div class="card-body">
        <form method="POST"><input type="hidden" name="action" value="save_oauth_app">
          <div class="form-grid">
            <div class="field" style="grid-column:1/-1">
              <label>Client ID</label>
              <input type="text" name="client_id" value="<?= htmlspecialchars($oauth_app['client_id'] ?? '') ?>" placeholder="000000000000-xxxxxxxxxxxxxxxx.apps.googleusercontent.com" required>
            </div>
            <div class="field" style="grid-column:1/-1">
              <label>Client Secret</label>
              <input type="text" name="client_secret" value="<?= htmlspecialchars($oauth_app['client_secret'] ?? '') ?>" placeholder="GOCSPX-..." required>
            </div>
            <div class="field" style="grid-column:1/-1">
              <label>Redirect URI (deve ser igual ao Google Console)</label>
              <input type="text" name="redirect_uri" value="<?= htmlspecialchars($oauth_app['redirect_uri'] ?? 'https://insightupmidia.com/oauth_callback.php') ?>" required>
            </div>
          </div>
          <div style="margin-top:1rem"><button class="btn btn-primary" type="submit">💾 Salvar App OAuth</button></div>
        </form>
      </div>
    </div>

    <?php if ($oauth_app): ?>
    <div class="card">
      <div class="card-head"><span class="card-title">Status de conexões por site</span></div>
      <table>
        <thead><tr><th>Site</th><th>GAM Network</th><th>Status GAM</th><th>GA4 Property</th><th>Status GA4</th><th>Ações</th></tr></thead>
        <tbody>
        <?php foreach ($sites as $s):
            $sid      = $s['id'];
            $gam_auth = $auths[$sid]['gam'] ?? null;
            $ga4_auth = $auths[$sid]['ga4'] ?? null;
        ?>
        <tr>
          <td><?= htmlspecialchars($s['nome']) ?></td>
          <td style="font-family:'DM Mono',monospace;font-size:10px;color:var(--muted)"><?= htmlspecialchars($s['gam_network_code'] ?: '—') ?></td>
          <td>
            <?php if ($gam_auth): ?>
              <span class="badge badge-ok">Conectado <?= $gam_auth['connected_at'] ? substr($gam_auth['connected_at'],0,10) : '' ?></span>
            <?php else: ?>
              <span class="badge badge-off">Pendente</span>
            <?php endif; ?>
          </td>
          <td style="font-family:'DM Mono',monospace;font-size:10px;color:var(--muted)"><?= htmlspecialchars($s['ga4_property_id'] ?: '—') ?></td>
          <td>
            <?php if ($ga4_auth): ?>
              <span class="badge badge-ok">Conectado <?= $ga4_auth['connected_at'] ? substr($ga4_auth['connected_at'],0,10) : '' ?></span>
            <?php else: ?>
              <span class="badge badge-off">Pendente</span>
            <?php endif; ?>
          </td>
          <td style="display:flex;gap:5px">
            <?php if (!$gam_auth): ?>
              <a class="btn btn-google" href="?oauth_start=1&site_id=<?= $sid ?>&service=gam">🔗 Conectar GAM</a>
            <?php else: ?>
              <form method="POST" style="display:inline" onsubmit="return confirm('Desconectar GAM?')">
                <input type="hidden" name="action" value="revoke_oauth">
                <input type="hidden" name="site_id" value="<?= $sid ?>">
                <input type="hidden" name="service" value="gam">
                <button class="btn btn-danger">Desconectar GAM</button>
              </form>
            <?php endif; ?>
            <?php if (!$ga4_auth): ?>
              <a class="btn btn-google" href="?oauth_start=1&site_id=<?= $sid ?>&service=ga4">🔗 Conectar GA4</a>
            <?php else: ?>
              <form method="POST" style="display:inline" onsubmit="return confirm('Desconectar GA4?')">
                <input type="hidden" name="action" value="revoke_oauth">
                <input type="hidden" name="site_id" value="<?= $sid ?>">
                <input type="hidden" name="service" value="ga4">
                <button class="btn btn-danger">Desconectar GA4</button>
              </form>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>

    <?php /* ═══ BMs ═══ */ elseif ($tab === 'bms'): ?>
    <div class="card">
      <div class="card-head"><span class="card-title">Business Managers (Facebook)</span><span style="font-size:11px;color:var(--muted)"><?= count($bms) ?> cadastrados</span></div>
      <table>
        <thead><tr><th>Nome</th><th>BM ID</th><th>Token (últimos 20)</th><th>Status</th><th>Ações</th></tr></thead>
        <tbody>
        <?php foreach ($bms as $b): ?>
        <tr>
          <td><?= htmlspecialchars($b['nome']) ?></td>
          <td style="font-family:'DM Mono',monospace;font-size:10px"><?= htmlspecialchars($b['bm_id']) ?></td>
          <td style="font-family:'DM Mono',monospace;font-size:10px;color:var(--muted)">…<?= htmlspecialchars(substr($b['access_token'],-20)) ?></td>
          <td><span class="badge <?= $b['ativo']?'badge-ok':'badge-off' ?>"><?= $b['ativo']?'ativo':'inativo' ?></span></td>
          <td style="display:flex;gap:5px">
            <form method="POST" style="display:inline"><input type="hidden" name="action" value="toggle_bm"><input type="hidden" name="bm_id_pk" value="<?= $b['id'] ?>"><button class="btn btn-muted"><?= $b['ativo']?'Pausar':'Ativar' ?></button></form>
            <form method="POST" style="display:inline" onsubmit="return confirm('Remover BM?')"><input type="hidden" name="action" value="delete_bm"><input type="hidden" name="bm_id_pk" value="<?= $b['id'] ?>"><button class="btn btn-danger">✕</button></form>
          </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="card">
      <div class="card-head"><span class="card-title">Adicionar Business Manager</span></div>
      <div class="card-body">
        <form method="POST"><input type="hidden" name="action" value="add_bm">
          <div class="form-grid">
            <div class="field"><label>Nome</label><input type="text" name="nome" required placeholder="Meu BM"></div>
            <div class="field"><label>BM ID</label><input type="text" name="bm_id" required placeholder="265220273275057"></div>
            <div class="field" style="grid-column:1/-1"><label>Access Token</label><input type="text" name="access_token" required placeholder="EAA..."></div>
          </div>
          <div style="margin-top:1rem"><button class="btn btn-primary" type="submit">+ Adicionar BM</button></div>
        </form>
      </div>
    </div>

    <?php /* ═══ USUÁRIOS ═══ */ elseif ($tab === 'usuarios'): ?>
    <div class="card">
      <div class="card-head"><span class="card-title">Usuários</span><span style="font-size:11px;color:var(--muted)"><?= count($usuarios) ?> cadastrados</span></div>
      <table>
        <thead><tr><th>Nome</th><th>Email</th><th>Perfil</th><th>Status</th><th>Desde</th><th>Ações</th></tr></thead>
        <tbody>
        <?php foreach ($usuarios as $u): ?>
        <tr>
          <td><?= htmlspecialchars($u['nome']) ?></td>
          <td style="font-family:'DM Mono',monospace;font-size:11px"><?= htmlspecialchars($u['email']) ?></td>
          <td><span class="badge <?= $u['role']==='admin'?'badge-admin':'badge-viewer' ?>"><?= $u['role'] ?></span></td>
          <td><span class="badge <?= $u['ativo']?'badge-ok':'badge-off' ?>"><?= $u['ativo']?'ativo':'inativo' ?></span></td>
          <td style="font-size:11px;color:var(--muted)"><?= substr($u['criado_em'],0,10) ?></td>
          <td style="display:flex;gap:5px;flex-wrap:wrap">
            <?php if ($u['id'] != $_SESSION['user_id']): ?>
            <form method="POST" style="display:inline"><input type="hidden" name="action" value="toggle_user"><input type="hidden" name="user_id" value="<?= $u['id'] ?>"><button class="btn btn-muted"><?= $u['ativo']?'Pausar':'Ativar' ?></button></form>
            <?php endif; ?>
            <button class="btn btn-muted" onclick="document.getElementById('pwd_<?= $u['id'] ?>').style.display='block'">Senha</button>
          </td>
        </tr>
        <tr id="pwd_<?= $u['id'] ?>" style="display:none"><td colspan="6" style="padding:10px">
          <form method="POST" style="display:flex;gap:8px;align-items:center">
            <input type="hidden" name="action" value="change_password"><input type="hidden" name="user_id" value="<?= $u['id'] ?>">
            <input type="password" name="nova_senha" placeholder="Nova senha" style="padding:6px 10px;background:var(--bg);border:1px solid var(--bd);border-radius:6px;color:var(--text);font-size:12px;outline:none" required>
            <button class="btn btn-primary" type="submit">Salvar</button>
          </form>
        </td></tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="card">
      <div class="card-head"><span class="card-title">Novo usuário</span></div>
      <div class="card-body">
        <form method="POST"><input type="hidden" name="action" value="add_user">
          <div class="form-grid">
            <div class="field"><label>Nome</label><input type="text" name="nome" required></div>
            <div class="field"><label>Email</label><input type="email" name="email" required></div>
            <div class="field"><label>Senha</label><input type="password" name="senha" required></div>
            <div class="field"><label>Perfil</label><select name="role"><option value="viewer">Viewer</option><option value="admin">Admin</option></select></div>
          </div>
          <div style="margin-top:1rem"><button class="btn btn-primary" type="submit">+ Criar</button></div>
        </form>
      </div>
    </div>

    <?php /* ═══ METAS ═══ */ elseif ($tab === 'metas'): ?>
    <div class="card">
      <div class="card-head"><span class="card-title">Parâmetros de alerta</span></div>
      <div class="card-body">
        <form method="POST"><input type="hidden" name="action" value="save_metas">
          <?php foreach ($metas as $m): ?>
          <div class="meta-row">
            <span class="meta-key"><?= htmlspecialchars($m['chave']) ?></span>
            <span class="meta-desc"><?= htmlspecialchars($m['descricao']) ?></span>
            <input class="meta-input" type="text" name="meta[<?= $m['chave'] ?>]" value="<?= htmlspecialchars($m['valor']) ?>">
          </div>
          <?php endforeach; ?>
          <div style="margin-top:1.25rem"><button class="btn btn-primary" type="submit">💾 Salvar metas</button></div>
        </form>
      </div>
    </div>
    <?php /* ═══ SCRIPT LTV ═══ */ elseif ($tab === 'script'): ?>
    <div class="card">
      <div class="card-head">
        <span class="card-title">Script de Tracking LTV</span>
        <button class="btn btn-primary" onclick="copyScript()">📋 Copiar script</button>
      </div>
      <div class="card-body">
        <div class="info-box" style="margin-bottom:1rem">
          Cole este script no <strong>&lt;head&gt;</strong> do seu site, <strong>após</strong> o tag do Google Analytics (<code>gtag.js</code>).
          O bloco 74 (<code>ltv_push_response</code>) está corrigido — só dispara para visitantes com push <strong>granted</strong>.
        </div>
        <textarea id="ltv-script" readonly style="width:100%;height:520px;background:var(--bg);border:1px solid var(--bd);border-radius:8px;color:var(--text);font-family:'DM Mono',monospace;font-size:10.5px;padding:12px;resize:vertical;outline:none;line-height:1.5"><?php echo htmlspecialchars(file_get_contents(__DIR__ . '/ltv_script.js')); ?></textarea>
      </div>
    </div>
    <?php endif; ?>
  </div>
</main>
<script>
function toggleAccess(id) {
  const r = document.getElementById('access_row_' + id);
  if (r) r.style.display = r.style.display === 'none' ? 'table-row' : 'none';
}
function toggleEdit(id) {
  const r = document.getElementById('edit_row_' + id);
  if (r) r.style.display = r.style.display === 'none' ? 'table-row' : 'none';
}
function copyScript() {
  const ta = document.getElementById('ltv-script');
  if (!ta) return;
  navigator.clipboard.writeText(ta.value).then(function () {
    const btn = document.querySelector('[onclick="copyScript()"]');
    if (btn) { const orig = btn.textContent; btn.textContent = '✓ Copiado!'; setTimeout(function () { btn.textContent = orig; }, 2000); }
  });
}
</script>
</body>
</html>
