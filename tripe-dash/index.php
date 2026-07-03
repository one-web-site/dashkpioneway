<?php
session_start();

// ─── CONFIGURAÇÃO ────────────────────────────────────────
define('DASH_USER', 'admin');
define('DASH_PASS', 'tripe2025');   // ← troque aqui
// ─────────────────────────────────────────────────────────

$erro = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $u = trim($_POST['usuario'] ?? '');
    $p = trim($_POST['senha']   ?? '');
    if ($u === DASH_USER && $p === DASH_PASS) {
        $_SESSION['logado'] = true;
        header('Location: dashboard.php');
        exit;
    }
    $erro = 'Usuário ou senha incorretos.';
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
<title>Trípode — Acesso</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=DM+Mono:wght@400;500&family=DM+Sans:wght@300;400;500&display=swap" rel="stylesheet">
<style>
*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

:root {
  --bg:        #0c0d0f;
  --surface:   #141518;
  --border:    rgba(255,255,255,0.07);
  --border-hi: rgba(255,255,255,0.15);
  --text:      #e8e6e1;
  --muted:     #6b6966;
  --accent:    #c8f135;
  --accent-dk: #a3c926;
  --danger:    #ff5f5f;
  --fb:        #4c8ef7;
  --gam:       #7b9fff;
  --ga4:       #6fcf8a;
}

html, body {
  height: 100%;
  background: var(--bg);
  font-family: 'DM Sans', sans-serif;
  color: var(--text);
}

body {
  display: flex;
  align-items: center;
  justify-content: center;
  min-height: 100vh;
  position: relative;
  overflow: hidden;
}

/* grade de fundo */
body::before {
  content: '';
  position: fixed;
  inset: 0;
  background-image:
    linear-gradient(rgba(200,241,53,0.03) 1px, transparent 1px),
    linear-gradient(90deg, rgba(200,241,53,0.03) 1px, transparent 1px);
  background-size: 48px 48px;
  pointer-events: none;
}

/* brilho central */
body::after {
  content: '';
  position: fixed;
  top: -20%;
  left: 50%;
  transform: translateX(-50%);
  width: 600px;
  height: 600px;
  background: radial-gradient(ellipse, rgba(200,241,53,0.06) 0%, transparent 70%);
  pointer-events: none;
}

.card {
  position: relative;
  width: 100%;
  max-width: 400px;
  padding: 2.5rem;
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: 16px;
  animation: fadeUp 0.5s ease both;
}

@keyframes fadeUp {
  from { opacity: 0; transform: translateY(20px); }
  to   { opacity: 1; transform: translateY(0); }
}

.logo {
  display: flex;
  align-items: center;
  gap: 10px;
  margin-bottom: 2rem;
}

.logo-mark {
  width: 36px;
  height: 36px;
  background: var(--accent);
  border-radius: 8px;
  display: flex;
  align-items: center;
  justify-content: center;
}

.logo-mark svg { display: block; }

.logo-text {
  font-family: 'DM Mono', monospace;
  font-size: 15px;
  font-weight: 500;
  letter-spacing: 0.04em;
  color: var(--text);
}

.logo-sub {
  font-size: 11px;
  color: var(--muted);
  margin-top: 2px;
  font-weight: 300;
}

.sources {
  display: flex;
  gap: 6px;
  margin-bottom: 2rem;
}

.src {
  font-size: 10px;
  font-family: 'DM Mono', monospace;
  padding: 3px 8px;
  border-radius: 4px;
  border: 1px solid;
}

.src-fb  { color: var(--fb);  border-color: rgba(76,142,247,0.25); background: rgba(76,142,247,0.08); }
.src-gam { color: var(--gam); border-color: rgba(123,159,255,0.25); background: rgba(123,159,255,0.08); }
.src-ga4 { color: var(--ga4); border-color: rgba(111,207,138,0.25); background: rgba(111,207,138,0.08); }

h1 {
  font-size: 20px;
  font-weight: 500;
  margin-bottom: 6px;
}

.subtitle {
  font-size: 13px;
  color: var(--muted);
  margin-bottom: 2rem;
  font-weight: 300;
}

.field {
  margin-bottom: 1rem;
}

label {
  display: block;
  font-size: 11px;
  font-family: 'DM Mono', monospace;
  color: var(--muted);
  text-transform: uppercase;
  letter-spacing: 0.08em;
  margin-bottom: 6px;
}

input[type="text"],
input[type="password"] {
  width: 100%;
  padding: 11px 14px;
  background: var(--bg);
  border: 1px solid var(--border);
  border-radius: 8px;
  color: var(--text);
  font-family: 'DM Sans', sans-serif;
  font-size: 14px;
  outline: none;
  transition: border-color 0.2s;
}

input:focus {
  border-color: var(--border-hi);
}

.erro {
  display: flex;
  align-items: center;
  gap: 8px;
  padding: 10px 14px;
  background: rgba(255,95,95,0.08);
  border: 1px solid rgba(255,95,95,0.2);
  border-radius: 8px;
  font-size: 13px;
  color: var(--danger);
  margin-bottom: 1rem;
}

button[type="submit"] {
  width: 100%;
  padding: 12px;
  background: var(--accent);
  color: #0c0d0f;
  border: none;
  border-radius: 8px;
  font-family: 'DM Sans', sans-serif;
  font-size: 14px;
  font-weight: 500;
  cursor: pointer;
  transition: background 0.2s, transform 0.1s;
  margin-top: 0.5rem;
}

button:hover  { background: var(--accent-dk); }
button:active { transform: scale(0.98); }

.footer {
  text-align: center;
  font-size: 11px;
  color: var(--muted);
  margin-top: 2rem;
  font-family: 'DM Mono', monospace;
}
</style>
</head>
<body>

<div class="card">
  <div class="logo">
    <div class="logo-mark">
      <svg width="20" height="20" viewBox="0 0 20 20" fill="none">
        <path d="M10 2L17 6v8l-7 4-7-4V6l7-4z" fill="#0c0d0f"/>
      </svg>
    </div>
    <div>
      <div class="logo-text">TRÍPODE</div>
      <div class="logo-sub">Dashboard de performance</div>
    </div>
  </div>

  <div class="sources">
    <span class="src src-fb">FB Ads</span>
    <span class="src src-gam">Ad Manager</span>
    <span class="src src-ga4">GA4</span>
  </div>

  <h1>Acesso restrito</h1>
  <p class="subtitle">Entre com suas credenciais para continuar.</p>

  <?php if ($erro): ?>
    <div class="erro">
      <svg width="14" height="14" viewBox="0 0 14 14" fill="none">
        <circle cx="7" cy="7" r="6.5" stroke="#ff5f5f"/>
        <path d="M7 4v3M7 9.5v.5" stroke="#ff5f5f" stroke-width="1.5" stroke-linecap="round"/>
      </svg>
      <?= htmlspecialchars($erro) ?>
    </div>
  <?php endif; ?>

  <form method="POST" autocomplete="off">
    <div class="field">
      <label for="usuario">Usuário</label>
      <input type="text" id="usuario" name="usuario" placeholder="seu usuário" autofocus>
    </div>
    <div class="field">
      <label for="senha">Senha</label>
      <input type="password" id="senha" name="senha" placeholder="••••••••">
    </div>
    <button type="submit">Entrar →</button>
  </form>

  <div class="footer">v1.0 · dados simulados</div>
</div>

</body>
</html>
