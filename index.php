<?php
session_start();

require_once __DIR__ . '/db.php';

$erro = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $senha = trim($_POST['senha'] ?? '');
    
    if ($email && $senha) {
        $db   = getDB();
        $stmt = $db->prepare("SELECT * FROM usuarios WHERE email = ? AND ativo = 1");
        $stmt->execute([$email]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($user && password_verify($senha, $user['senha_hash'])) {
            $_SESSION['logado']   = true;
            $_SESSION['user_id']  = $user['id'];
            $_SESSION['user_nome']= $user['nome'];
            $_SESSION['user_role']= $user['role'];
            header('Location: dashboard.php');
            exit;
        }
        $erro = 'Email ou senha incorretos.';
    }
}

if (!empty($_SESSION['logado'])) {
    header('Location: dashboard.php');
    exit;
}
?><!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Insight UP — Acesso</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=DM+Mono:wght@400;500&family=DM+Sans:wght@300;400;500&display=swap" rel="stylesheet">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{--bg:#0c0d0f;--surface:#141518;--border:rgba(255,255,255,0.07);--text:#e8e6e1;--muted:#6b6966;--accent:#E8E6E1;--danger:#ff5f5f;--fb:#4c8ef7;--gam:#7b9fff;--ga4:#6fcf8a}
html,body{height:100%;background:var(--bg);font-family:'DM Sans',sans-serif;color:var(--text)}
body{display:flex;align-items:center;justify-content:center;min-height:100vh;position:relative;overflow:hidden}
body::before{content:'';position:fixed;inset:0;background-image:linear-gradient(rgba(232,230,225,0.03) 1px,transparent 1px),linear-gradient(90deg,rgba(232,230,225,0.03) 1px,transparent 1px);background-size:48px 48px;pointer-events:none}
body::after{content:'';position:fixed;top:-20%;left:50%;transform:translateX(-50%);width:600px;height:600px;background:radial-gradient(ellipse,rgba(232,230,225,0.06) 0%,transparent 70%);pointer-events:none}
.card{position:relative;width:100%;max-width:400px;padding:2.5rem;background:var(--surface);border:1px solid var(--border);border-radius:16px;animation:fadeUp .5s ease both}
@keyframes fadeUp{from{opacity:0;transform:translateY(20px)}to{opacity:1;transform:translateY(0)}}
.logo{display:flex;align-items:center;gap:10px;margin-bottom:2rem}
.logo-mark{width:36px;height:36px;background:var(--accent);border-radius:8px;display:flex;align-items:center;justify-content:center}
.logo-text{font-family:'DM Mono',monospace;font-size:15px;font-weight:500}
.logo-sub{font-size:11px;color:var(--muted);margin-top:2px}
.sources{display:flex;gap:6px;margin-bottom:2rem}
.src{font-size:10px;font-family:'DM Mono',monospace;padding:3px 8px;border-radius:4px;border:1px solid}
.src-fb{color:var(--fb);border-color:rgba(76,142,247,.25);background:rgba(76,142,247,.08)}
.src-gam{color:var(--gam);border-color:rgba(123,159,255,.25);background:rgba(123,159,255,.08)}
.src-ga4{color:var(--ga4);border-color:rgba(111,207,138,.25);background:rgba(111,207,138,.08)}
h1{font-size:20px;font-weight:500;margin-bottom:6px}
.subtitle{font-size:13px;color:var(--muted);margin-bottom:2rem}
.field{margin-bottom:1rem}
label{display:block;font-size:11px;font-family:'DM Mono',monospace;color:var(--muted);text-transform:uppercase;letter-spacing:.08em;margin-bottom:6px}
input{width:100%;padding:11px 14px;background:var(--bg);border:1px solid var(--border);border-radius:8px;color:var(--text);font-family:'DM Sans',sans-serif;font-size:14px;outline:none;transition:border-color .2s}
input:focus{border-color:rgba(255,255,255,.15)}
.erro{display:flex;align-items:center;gap:8px;padding:10px 14px;background:rgba(255,95,95,.08);border:1px solid rgba(255,95,95,.2);border-radius:8px;font-size:13px;color:var(--danger);margin-bottom:1rem}
button[type=submit]{width:100%;padding:12px;background:var(--accent);color:#0c0d0f;border:none;border-radius:8px;font-family:'DM Sans',sans-serif;font-size:14px;font-weight:500;cursor:pointer;transition:all .2s;margin-top:.5rem}
button:hover{background:#c8c6c1}
button:active{transform:scale(.98)}
.footer{text-align:center;font-size:11px;color:var(--muted);margin-top:2rem;font-family:'DM Mono',monospace}
</style>
</head>
<body>
<div class="card">
  <div class="logo">
    <div class="logo-mark"><svg width="20" height="20" viewBox="0 0 20 20" fill="none"><path d="M10 2a5 5 0 0 0-2.5 9.33V13h5v-1.67A5 5 0 0 0 10 2z" fill="#0c0d0f"/><rect x="7.5" y="14" width="5" height="1.1" rx=".55" fill="#0c0d0f"/><rect x="8.1" y="15.7" width="3.8" height="1.1" rx=".55" fill="#0c0d0f"/><rect x="9" y="17.4" width="2" height=".9" rx=".45" fill="#0c0d0f"/></svg></div>
    <div><div class="logo-text">Insight UP</div><div class="logo-sub">Dashboard de performance</div></div>
  </div>
  <div class="sources">
    <span class="src src-fb">FB Ads</span>
    <span class="src src-gam">Ad Manager</span>
    <span class="src src-ga4">GA4</span>
  </div>
  <h1>Acesso restrito</h1>
  <p class="subtitle">Entre com suas credenciais para continuar.</p>
  <?php if ($erro): ?>
  <div class="erro">⚠ <?= htmlspecialchars($erro) ?></div>
  <?php endif; ?>
  <form method="POST" autocomplete="off">
    <div class="field">
      <label for="email">Email</label>
      <input type="email" id="email" name="email" placeholder="seu@email.com" autofocus required>
    </div>
    <div class="field">
      <label for="senha">Senha</label>
      <input type="password" id="senha" name="senha" placeholder="••••••••" required>
    </div>
    <button type="submit">Entrar →</button>
  </form>
  <div class="footer">Insight UP · v2.0</div>
</div>
</body>
</html>