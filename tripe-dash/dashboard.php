<?php
session_start();
if (empty($_SESSION['logado'])) {
    header('Location: index.php');
    exit;
}

$cache = json_decode(file_get_contents(__DIR__ . '/cache.json'), true);
$days  = $cache['days'] ?? [];
$upd   = $cache['updated_at'] ?? '—';

// parâmetros (futuramente editáveis via painel)
$P = ['cacMeta' => 17, 'rpmMin' => 120, 'bounceMax' => 0.60, 'ctrMin' => 0.025];

// helpers
function avg(array $d, string $k): float {
    return array_sum(array_column($d, $k)) / max(count($d), 1);
}
function soma(array $d, string $k): float {
    return array_sum(array_column($d, $k));
}

$all = $days;
$last7 = array_slice($days, -7);

function kpis(array $d, array $P): array {
    return [
        'inv'     => soma($d, 'inv'),
        'cac'     => avg($d, 'cac'),
        'ctr'     => avg($d, 'ctr'),
        'cpc'     => avg($d, 'cpc'),
        'conv'    => soma($d, 'conv'),
        'recBRL'  => soma($d, 'recBRL'),
        'rpm'     => avg($d, 'rpm'),
        'ctrGam'  => avg($d, 'ctrGam'),
        'cpmGam'  => avg($d, 'cpmGam'),
        'vis'     => avg($d, 'vis'),
        'bounce'  => avg($d, 'bounce'),
        'sess'    => avg($d, 'sess'),
        'pag'     => avg($d, 'pag'),
        'scroll'  => avg($d, 'scroll'),
        'impTot'  => avg($d, 'impTot'),
    ];
}

$km  = kpis($all, $P);
$km7 = kpis($last7, $P);

$jsonAll  = json_encode($all);
$jsonLast = json_encode($last7);
$jsonP    = json_encode($P);
?><!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Trípode — Dashboard</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=DM+Mono:wght@400;500&family=DM+Sans:wght@300;400;500&display=swap" rel="stylesheet">
<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.js"></script>
<style>
*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

:root {
  --bg:       #0c0d0f;
  --s1:       #141518;
  --s2:       #1a1b1f;
  --bd:       rgba(255,255,255,0.07);
  --bd2:      rgba(255,255,255,0.13);
  --text:     #e8e6e1;
  --muted:    #6b6966;
  --dim:      #3a3835;
  --accent:   #c8f135;
  --acc-dk:   #a3c926;
  --danger:   #ff5f5f;
  --warn:     #f5a623;
  --ok:       #6fcf8a;
  --fb:       #4c8ef7;
  --gam:      #7b9fff;
  --ga4:      #6fcf8a;
  --sidebar:  220px;
}

html { scroll-behavior: smooth; }

body {
  min-height: 100vh;
  background: var(--bg);
  font-family: 'DM Sans', sans-serif;
  color: var(--text);
  display: flex;
}

/* ── SIDEBAR ── */
.sidebar {
  width: var(--sidebar);
  min-height: 100vh;
  background: var(--s1);
  border-right: 1px solid var(--bd);
  display: flex;
  flex-direction: column;
  position: fixed;
  top: 0; left: 0;
  z-index: 100;
}

.sb-logo {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 1.5rem 1.25rem 1.25rem;
  border-bottom: 1px solid var(--bd);
}

.lm {
  width: 32px; height: 32px;
  background: var(--accent);
  border-radius: 7px;
  display: flex; align-items: center; justify-content: center;
  flex-shrink: 0;
}

.sb-brand { font-family: 'DM Mono', monospace; font-size: 13px; font-weight: 500; }
.sb-sub   { font-size: 10px; color: var(--muted); margin-top: 1px; }

.sb-section {
  padding: 1.25rem 1rem 0.5rem;
  font-size: 10px;
  font-family: 'DM Mono', monospace;
  color: var(--muted);
  text-transform: uppercase;
  letter-spacing: 0.1em;
}

.sb-nav { flex: 1; overflow-y: auto; }

.sb-link {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 9px 1rem;
  font-size: 13px;
  color: var(--muted);
  text-decoration: none;
  border-radius: 6px;
  margin: 1px 8px;
  transition: background 0.15s, color 0.15s;
  cursor: pointer;
}

.sb-link:hover  { background: var(--s2); color: var(--text); }
.sb-link.active { background: rgba(200,241,53,0.1); color: var(--accent); }

.sb-link .ico {
  width: 16px; height: 16px;
  border-radius: 4px;
  flex-shrink: 0;
  display: flex; align-items: center; justify-content: center;
}

.sb-sources {
  padding: 1rem;
  border-top: 1px solid var(--bd);
}

.src-row {
  display: flex;
  align-items: center;
  gap: 8px;
  padding: 5px 0;
  font-size: 11px;
}

.src-dot { width: 6px; height: 6px; border-radius: 50%; flex-shrink: 0; }
.src-name { color: var(--muted); flex: 1; }
.src-ok   { font-size: 10px; font-family: 'DM Mono', monospace; }

.sb-footer {
  padding: 1rem;
  border-top: 1px solid var(--bd);
  font-size: 11px;
  color: var(--muted);
}

.sb-footer a {
  display: flex;
  align-items: center;
  gap: 6px;
  color: var(--muted);
  text-decoration: none;
  padding: 6px 8px;
  border-radius: 6px;
  transition: background 0.15s;
}
.sb-footer a:hover { background: var(--s2); color: var(--danger); }

/* ── MAIN ── */
.main {
  margin-left: var(--sidebar);
  flex: 1;
  min-width: 0;
}

.topbar {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 1.25rem 2rem;
  border-bottom: 1px solid var(--bd);
  position: sticky;
  top: 0;
  background: rgba(12,13,15,0.92);
  backdrop-filter: blur(12px);
  z-index: 50;
}

.page-title { font-size: 15px; font-weight: 500; }
.page-sub   { font-size: 12px; color: var(--muted); margin-top: 2px; }

.tb-right { display: flex; align-items: center; gap: 10px; }

.period-btn {
  padding: 6px 14px;
  background: transparent;
  border: 1px solid var(--bd);
  border-radius: 6px;
  color: var(--muted);
  font-family: 'DM Sans', sans-serif;
  font-size: 12px;
  cursor: pointer;
  transition: all 0.15s;
}
.period-btn:hover  { border-color: var(--bd2); color: var(--text); }
.period-btn.active { background: rgba(200,241,53,0.1); border-color: rgba(200,241,53,0.3); color: var(--accent); }

.upd-badge {
  font-size: 10px;
  font-family: 'DM Mono', monospace;
  color: var(--muted);
  padding: 5px 10px;
  border: 1px solid var(--bd);
  border-radius: 6px;
}

.content { padding: 2rem; }

/* ── SECTION HEADERS ── */
.sec-head {
  display: flex;
  align-items: center;
  gap: 12px;
  margin-bottom: 1rem;
}

.sec-label {
  font-size: 11px;
  font-family: 'DM Mono', monospace;
  font-weight: 500;
  text-transform: uppercase;
  letter-spacing: 0.1em;
}

.sec-tag {
  font-size: 10px;
  padding: 2px 8px;
  border-radius: 4px;
  font-family: 'DM Mono', monospace;
  border: 1px solid;
}

.sec-line { flex: 1; height: 1px; background: var(--bd); }

/* ── KPI GRID ── */
.kpi-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
  gap: 10px;
  margin-bottom: 1.5rem;
}

.kpi {
  background: var(--s1);
  border: 1px solid var(--bd);
  border-radius: 10px;
  padding: 14px 16px;
  position: relative;
  overflow: hidden;
  transition: border-color 0.2s;
}
.kpi:hover { border-color: var(--bd2); }

.kpi.kpi-alert { border-left: 2px solid var(--danger); }
.kpi.kpi-warn  { border-left: 2px solid var(--warn); }
.kpi.kpi-ok    { border-left: 2px solid var(--dim); }

.kpi-lbl {
  font-size: 11px;
  color: var(--muted);
  margin-bottom: 6px;
  font-family: 'DM Mono', monospace;
}

.kpi-val {
  font-size: 22px;
  font-weight: 500;
  line-height: 1;
  color: var(--text);
}

.kpi-sub {
  font-size: 11px;
  color: var(--muted);
  margin-top: 5px;
}

.kpi-flag {
  display: inline-block;
  font-size: 10px;
  font-family: 'DM Mono', monospace;
  margin-top: 6px;
  padding: 2px 7px;
  border-radius: 4px;
}

.flag-alert { background: rgba(255,95,95,0.12); color: var(--danger); }
.flag-warn  { background: rgba(245,166,35,0.12); color: var(--warn); }
.flag-ok    { background: rgba(111,207,138,0.1); color: var(--ok); }

/* ── CHARTS ── */
.chart-row {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 12px;
  margin-bottom: 1.5rem;
}

.chart-card {
  background: var(--s1);
  border: 1px solid var(--bd);
  border-radius: 10px;
  padding: 1.25rem;
}

.chart-ttl {
  font-size: 12px;
  font-family: 'DM Mono', monospace;
  color: var(--muted);
  margin-bottom: 1rem;
  text-transform: uppercase;
  letter-spacing: 0.06em;
}

.chart-wrap {
  position: relative;
  height: 190px;
}

/* ── TABLE ── */
.tbl-card {
  background: var(--s1);
  border: 1px solid var(--bd);
  border-radius: 10px;
  overflow: hidden;
  margin-bottom: 1.5rem;
}

.tbl-head {
  padding: 1rem 1.25rem 0.75rem;
  border-bottom: 1px solid var(--bd);
  font-size: 12px;
  font-family: 'DM Mono', monospace;
  color: var(--muted);
  text-transform: uppercase;
  letter-spacing: 0.06em;
}

.tbl-wrap { overflow-x: auto; }

table {
  width: 100%;
  border-collapse: collapse;
  font-size: 12px;
  min-width: 800px;
}

thead th {
  padding: 8px 12px;
  text-align: left;
  font-size: 10px;
  font-family: 'DM Mono', monospace;
  color: var(--muted);
  border-bottom: 1px solid var(--bd);
  white-space: nowrap;
  font-weight: 400;
  text-transform: uppercase;
  letter-spacing: 0.05em;
}

tbody td {
  padding: 9px 12px;
  border-bottom: 1px solid rgba(255,255,255,0.03);
  white-space: nowrap;
}

tbody tr:last-child td { border-bottom: none; }
tbody tr:hover td { background: var(--s2); }

.tag {
  font-size: 10px;
  font-family: 'DM Mono', monospace;
  padding: 2px 7px;
  border-radius: 4px;
  display: inline-block;
}

.tag-ok    { background: rgba(111,207,138,0.1);  color: var(--ok); }
.tag-alert { background: rgba(255,95,95,0.1);    color: var(--danger); }
.tag-warn  { background: rgba(245,166,35,0.1);   color: var(--warn); }

/* ── DIVIDER ── */
.divider { height: 1px; background: var(--bd); margin: 1.5rem 0; }

/* ── RESPONSIVE ── */
@media (max-width: 900px) {
  :root { --sidebar: 0px; }
  .sidebar { display: none; }
  .chart-row { grid-template-columns: 1fr; }
}
</style>
</head>
<body>

<!-- SIDEBAR -->
<aside class="sidebar">
  <div class="sb-logo">
    <div class="lm">
      <svg width="18" height="18" viewBox="0 0 20 20" fill="none">
        <path d="M10 2L17 6v8l-7 4-7-4V6l7-4z" fill="#0c0d0f"/>
      </svg>
    </div>
    <div>
      <div class="sb-brand">TRÍPODE</div>
      <div class="sb-sub">Performance</div>
    </div>
  </div>

  <nav class="sb-nav">
    <div class="sb-section">Visão</div>
    <a class="sb-link active" href="#compra">
      <span class="ico" style="background:rgba(76,142,247,0.15)">
        <svg width="10" height="10" viewBox="0 0 10 10" fill="none">
          <circle cx="5" cy="5" r="4" stroke="#4c8ef7" stroke-width="1.2"/>
        </svg>
      </span>
      Compra
    </a>
    <a class="sb-link" href="#venda">
      <span class="ico" style="background:rgba(123,159,255,0.15)">
        <svg width="10" height="10" viewBox="0 0 10 10" fill="none">
          <rect x="1.5" y="1.5" width="7" height="7" rx="1.5" stroke="#7b9fff" stroke-width="1.2"/>
        </svg>
      </span>
      Venda
    </a>
    <a class="sb-link" href="#comportamento">
      <span class="ico" style="background:rgba(111,207,138,0.15)">
        <svg width="10" height="10" viewBox="0 0 10 10" fill="none">
          <path d="M2 7l2-3 2 2 2-4" stroke="#6fcf8a" stroke-width="1.2" stroke-linecap="round" stroke-linejoin="round"/>
        </svg>
      </span>
      Comportamento
    </a>
    <a class="sb-link" href="#tabela">
      <span class="ico" style="background:rgba(255,255,255,0.05)">
        <svg width="10" height="10" viewBox="0 0 10 10" fill="none">
          <path d="M1 3h8M1 6h8M1 9h8M1 1v8" stroke="#6b6966" stroke-width="1.2" stroke-linecap="round"/>
        </svg>
      </span>
      Tabela
    </a>

    <div class="sb-section" style="margin-top:0.75rem">Fontes</div>
  </nav>

  <div class="sb-sources">
    <div class="src-row">
      <span class="src-dot" style="background:var(--fb)"></span>
      <span class="src-name">Facebook Ads</span>
      <span class="src-ok" style="color:var(--ok)">● sim</span>
    </div>
    <div class="src-row">
      <span class="src-dot" style="background:var(--gam)"></span>
      <span class="src-name">Ad Manager</span>
      <span class="src-ok" style="color:var(--ok)">● sim</span>
    </div>
    <div class="src-row">
      <span class="src-dot" style="background:var(--ga4)"></span>
      <span class="src-name">GA4</span>
      <span class="src-ok" style="color:var(--ok)">● sim</span>
    </div>
  </div>

  <div class="sb-footer">
    <a href="logout.php">
      <svg width="12" height="12" viewBox="0 0 12 12" fill="none">
        <path d="M5 2H2a1 1 0 00-1 1v6a1 1 0 001 1h3M8 9l3-3-3-3M11 6H5" stroke="currentColor" stroke-width="1.2" stroke-linecap="round" stroke-linejoin="round"/>
      </svg>
      Sair
    </a>
  </div>
</aside>

<!-- MAIN -->
<main class="main">
  <div class="topbar">
    <div>
      <div class="page-title">Dashboard</div>
      <div class="page-sub">Maio 2025</div>
    </div>
    <div class="tb-right">
      <button class="period-btn" id="btn7" onclick="setPeriod(7)">7 dias</button>
      <button class="period-btn active" id="btn31" onclick="setPeriod(31)">Mês todo</button>
      <div class="upd-badge">⟳ <?= htmlspecialchars($upd) ?></div>
    </div>
  </div>

  <div class="content">

    <!-- ── COMPRA ── -->
    <div id="compra" class="sec-head">
      <span class="sec-label" style="color:var(--fb)">Compra</span>
      <span class="sec-tag" style="color:var(--fb); border-color:rgba(76,142,247,0.25); background:rgba(76,142,247,0.07)">FB Ads + Google Ads</span>
      <span class="sec-line"></span>
    </div>

    <div class="kpi-grid" id="kpi-compra"></div>

    <div class="chart-row">
      <div class="chart-card">
        <div class="chart-ttl">Investimento (R$) × Conversões</div>
        <div class="chart-wrap"><canvas id="c-inv" role="img" aria-label="Investimento diário vs conversões"></canvas></div>
      </div>
      <div class="chart-card">
        <div class="chart-ttl">CAC diário — meta R$ 17</div>
        <div class="chart-wrap"><canvas id="c-cac" role="img" aria-label="CAC diário com linha de meta"></canvas></div>
      </div>
    </div>

    <div class="divider"></div>

    <!-- ── VENDA ── -->
    <div id="venda" class="sec-head">
      <span class="sec-label" style="color:var(--gam)">Venda</span>
      <span class="sec-tag" style="color:var(--gam); border-color:rgba(123,159,255,0.25); background:rgba(123,159,255,0.07)">Google Ad Manager</span>
      <span class="sec-line"></span>
    </div>

    <div class="kpi-grid" id="kpi-venda"></div>

    <div class="chart-row">
      <div class="chart-card">
        <div class="chart-ttl">Receita BRL (R$)</div>
        <div class="chart-wrap"><canvas id="c-rec" role="img" aria-label="Receita BRL diária"></canvas></div>
      </div>
      <div class="chart-card">
        <div class="chart-ttl">RPM (R$) — mínimo R$ 120</div>
        <div class="chart-wrap"><canvas id="c-rpm" role="img" aria-label="RPM diário com linha mínima"></canvas></div>
      </div>
    </div>

    <div class="divider"></div>

    <!-- ── COMPORTAMENTO ── -->
    <div id="comportamento" class="sec-head">
      <span class="sec-label" style="color:var(--ga4)">Comportamento</span>
      <span class="sec-tag" style="color:var(--ga4); border-color:rgba(111,207,138,0.25); background:rgba(111,207,138,0.07)">GA4 + Clarity</span>
      <span class="sec-line"></span>
    </div>

    <div class="kpi-grid" id="kpi-comp"></div>

    <div class="chart-row">
      <div class="chart-card">
        <div class="chart-ttl">Bounce rate diário</div>
        <div class="chart-wrap"><canvas id="c-bounce" role="img" aria-label="Bounce rate diário"></canvas></div>
      </div>
      <div class="chart-card">
        <div class="chart-ttl">Sessões/Usuário × Páginas/Sessão</div>
        <div class="chart-wrap"><canvas id="c-eng" role="img" aria-label="Engajamento diário"></canvas></div>
      </div>
    </div>

    <div class="divider"></div>

    <!-- ── TABELA ── -->
    <div id="tabela" class="tbl-card">
      <div class="tbl-head">Detalhe por campanha</div>
      <div class="tbl-wrap">
        <table>
          <thead>
            <tr>
              <th>Data</th>
              <th>Invest.</th>
              <th>CAC</th>
              <th>CTR</th>
              <th>CPC</th>
              <th>Conv.</th>
              <th>Receita</th>
              <th>RPM</th>
              <th>CTR GAM</th>
              <th>Bounce</th>
              <th>Sess/Usr</th>
              <th>Pág/Sess</th>
              <th>Status</th>
            </tr>
          </thead>
          <tbody id="tbl-body"></tbody>
        </table>
      </div>
    </div>

  </div><!-- /content -->
</main>

<script>
const ALL   = <?= $jsonAll ?>;
const LAST7 = <?= $jsonLast ?>;
const P     = <?= $jsonP ?>;

let currentData = ALL;
let charts = {};

function setPeriod(n) {
  currentData = n === 7 ? LAST7 : ALL;
  document.getElementById('btn7').classList.toggle('active', n === 7);
  document.getElementById('btn31').classList.toggle('active', n === 31);
  renderAll();
}

function f2(v)  { return parseFloat(v).toFixed(2); }
function f1(v)  { return parseFloat(v).toFixed(1); }
function fR(v)  { return 'R$ ' + parseFloat(v).toLocaleString('pt-BR', {minimumFractionDigits:2, maximumFractionDigits:2}); }
function fRs(v) { return 'R$ ' + parseFloat(v).toFixed(0); }
function pct(v) { return f1(v*100) + '%'; }

function avg(k) { return currentData.reduce((a,r) => a+r[k], 0) / currentData.length; }
function sum(k) { return currentData.reduce((a,r) => a+r[k], 0); }

function kpi(lbl, val, sub, status) {
  const cls = status === 'alert' ? 'kpi-alert' : status === 'warn' ? 'kpi-warn' : 'kpi-ok';
  const flagCls = status === 'alert' ? 'flag-alert' : status === 'warn' ? 'flag-warn' : 'flag-ok';
  const flagTxt = status === 'alert' ? '⚠ alerta' : status === 'warn' ? '~ atenção' : '✓ ok';
  return `<div class="kpi ${cls}">
    <div class="kpi-lbl">${lbl}</div>
    <div class="kpi-val">${val}</div>
    <div class="kpi-sub">${sub}</div>
    <span class="kpi-flag ${flagCls}">${flagTxt}</span>
  </div>`;
}

function renderKPIs() {
  const aCAC    = avg('cac');
  const aCTR    = avg('ctr');
  const aRPM    = avg('rpm');
  const aBounce = avg('bounce');
  const aVis    = avg('vis');

  document.getElementById('kpi-compra').innerHTML = [
    kpi('Invest. total',  fR(sum('inv')),           'mês completo',                         'ok'),
    kpi('CAC médio',      'R$ ' + f2(aCAC),          'meta R$ ' + P.cacMeta,                aCAC > P.cacMeta ? 'alert' : 'ok'),
    kpi('CTR médio',      pct(aCTR),                  'meta ≥ ' + pct(P.ctrMin),             aCTR < P.ctrMin ? 'warn' : 'ok'),
    kpi('CPC médio',      'R$ ' + f2(avg('cpc')),    avg('clq').toFixed(0) + ' cliques/dia', 'ok'),
    kpi('Conversões',     sum('conv').toFixed(0),    (sum('conv')/currentData.length).toFixed(1) + '/dia', 'ok'),
    kpi('CPA desejado',  'R$ 17,00',                 'parâmetro fixo',                       'ok'),
  ].join('');

  document.getElementById('kpi-venda').innerHTML = [
    kpi('Receita BRL',    fR(sum('recBRL')),          'mês completo',                        'ok'),
    kpi('RPM médio',      fRs(aRPM),                  'mín R$ ' + P.rpmMin,                 aRPM < P.rpmMin ? 'alert' : 'ok'),
    kpi('CTR GAM',        pct(avg('ctrGam')),          'benchmark 0,45-0,65%',               'ok'),
    kpi('CPM GAM',        'R$ ' + f2(avg('cpmGam')),  'custo por mil impressões',            'ok'),
    kpi('Visibilidade',  pct(aVis),                    'benchmark ≥ 70%',                    aVis < 0.7 ? 'warn' : 'ok'),
    kpi('Impr. médias',  Math.round(avg('impTot')).toLocaleString('pt-BR'), 'por dia',       'ok'),
  ].join('');

  document.getElementById('kpi-comp').innerHTML = [
    kpi('Bounce médio',  pct(aBounce),                'máx ' + pct(P.bounceMax),            aBounce > P.bounceMax ? 'alert' : 'ok'),
    kpi('Sess/Usuário',  f2(avg('sess')) + 'x',       'engajamento',                        avg('sess') < 1.4 ? 'warn' : 'ok'),
    kpi('Pág/Sessão',   f2(avg('pag')) + 'x',         'profundidade',                       'ok'),
    kpi('Scroll médio', pct(avg('scroll')),            '% da página rolada',                 'ok'),
  ].join('');
}

function destroyAll() {
  Object.values(charts).forEach(c => c.destroy());
  charts = {};
}

const GRID  = 'rgba(255,255,255,0.05)';
const MUTED = '#4a4845';
const TICK  = { color: '#4a4845', font: { size: 10, family: 'DM Mono' } };
const baseOpts = {
  responsive: true,
  maintainAspectRatio: false,
  plugins: { legend: { display: false } },
  scales: {
    x: { ticks: { ...TICK, maxRotation: 45, autoSkip: true, maxTicksLimit: 10 }, grid: { display: false }, border: { color: MUTED } },
    y: { ticks: TICK, grid: { color: GRID }, border: { color: MUTED } }
  }
};

function renderCharts() {
  destroyAll();
  const d = currentData;
  const labels = d.map(r => r.d);

  charts.inv = new Chart(document.getElementById('c-inv'), {
    type: 'bar',
    data: { labels, datasets: [
      { label: 'Invest.', data: d.map(r => +r.inv.toFixed(2)), backgroundColor: 'rgba(76,142,247,0.5)', borderRadius: 3, yAxisID: 'y' },
      { label: 'Conv.', data: d.map(r => r.conv), type: 'line', borderColor: '#c8f135', backgroundColor: 'rgba(200,241,53,0.08)', tension: 0.3, pointRadius: 2, yAxisID: 'y2' }
    ]},
    options: { ...baseOpts,
      scales: { ...baseOpts.scales,
        y:  { ...baseOpts.scales.y, ticks: { ...TICK, callback: v => 'R$' + v } },
        y2: { position: 'right', ticks: { ...TICK }, grid: { drawOnChartArea: false }, border: { color: MUTED } }
      }
    }
  });

  charts.cac = new Chart(document.getElementById('c-cac'), {
    type: 'line',
    data: { labels, datasets: [
      { label: 'CAC', data: d.map(r => +r.cac.toFixed(2)), borderColor: '#ff5f5f', backgroundColor: 'rgba(255,95,95,0.07)', tension: 0.3, pointRadius: 2, fill: true },
      { label: 'Meta', data: d.map(() => P.cacMeta), borderColor: '#c8f135', borderDash: [4,3], pointRadius: 0, borderWidth: 1.5 }
    ]},
    options: { ...baseOpts,
      scales: { ...baseOpts.scales, y: { ...baseOpts.scales.y, ticks: { ...TICK, callback: v => 'R$' + v } } }
    }
  });

  charts.rec = new Chart(document.getElementById('c-rec'), {
    type: 'bar',
    data: { labels, datasets: [
      { label: 'Receita', data: d.map(r => +r.recBRL.toFixed(0)),
        backgroundColor: d.map(r => r.recBRL < 500 ? 'rgba(255,95,95,0.5)' : 'rgba(123,159,255,0.5)'),
        borderRadius: 3 }
    ]},
    options: { ...baseOpts,
      scales: { ...baseOpts.scales, y: { ...baseOpts.scales.y, ticks: { ...TICK, callback: v => 'R$' + v } } }
    }
  });

  charts.rpm = new Chart(document.getElementById('c-rpm'), {
    type: 'line',
    data: { labels, datasets: [
      { label: 'RPM', data: d.map(r => r.rpm), borderColor: '#7b9fff', backgroundColor: 'rgba(123,159,255,0.07)', tension: 0.3, pointRadius: 2, fill: true },
      { label: 'Mín', data: d.map(() => P.rpmMin), borderColor: '#ff5f5f', borderDash: [4,3], pointRadius: 0, borderWidth: 1.5 }
    ]},
    options: { ...baseOpts,
      scales: { ...baseOpts.scales, y: { ...baseOpts.scales.y, min: 50, ticks: { ...TICK, callback: v => 'R$' + v } } }
    }
  });

  charts.bounce = new Chart(document.getElementById('c-bounce'), {
    type: 'line',
    data: { labels, datasets: [
      { label: 'Bounce', data: d.map(r => +(r.bounce*100).toFixed(1)), borderColor: '#f5a623', backgroundColor: 'rgba(245,166,35,0.07)', tension: 0.3, pointRadius: 2, fill: true },
      { label: 'Máx', data: d.map(() => P.bounceMax*100), borderColor: '#ff5f5f', borderDash: [4,3], pointRadius: 0, borderWidth: 1.5 }
    ]},
    options: { ...baseOpts,
      scales: { ...baseOpts.scales, y: { ...baseOpts.scales.y, ticks: { ...TICK, callback: v => v + '%' } } }
    }
  });

  charts.eng = new Chart(document.getElementById('c-eng'), {
    type: 'line',
    data: { labels, datasets: [
      { label: 'Sess/Usr', data: d.map(r => +r.sess.toFixed(2)), borderColor: '#6fcf8a', tension: 0.3, pointRadius: 2 },
      { label: 'Pág/Sess', data: d.map(r => +r.pag.toFixed(2)),  borderColor: '#c8f135', borderDash: [3,3], tension: 0.3, pointRadius: 2 }
    ]},
    options: { ...baseOpts,
      scales: { ...baseOpts.scales, y: { ...baseOpts.scales.y, ticks: { ...TICK, callback: v => v + 'x' } } }
    }
  });
}

function renderTable() {
  const d = currentData;
  const tbody = document.getElementById('tbl-body');
  tbody.innerHTML = '';
  d.forEach(r => {
    const alerts = [];
    if (r.cac   > P.cacMeta)    alerts.push(['alert', 'CAC alto']);
    if (r.rpm   < P.rpmMin)     alerts.push(['alert', 'RPM baixo']);
    if (r.bounce > P.bounceMax) alerts.push(['warn',  'Bounce']);

    let tag = alerts.length
      ? `<span class="tag tag-${alerts[0][0]}">${alerts[0][1]}</span>`
      : `<span class="tag tag-ok">ok</span>`;

    tbody.innerHTML += `<tr>
      <td style="font-family:'DM Mono',monospace;font-size:11px;color:var(--muted)">${r.d}</td>
      <td>${fR(r.inv)}</td>
      <td style="color:${r.cac > P.cacMeta ? 'var(--danger)' : 'var(--ok)'}">R$ ${f2(r.cac)}</td>
      <td>${pct(r.ctr)}</td>
      <td>R$ ${f2(r.cpc)}</td>
      <td>${r.conv}</td>
      <td style="color:${r.recBRL < 500 ? 'var(--danger)' : 'var(--text)'}">R$ ${f2(r.recBRL)}</td>
      <td style="color:${r.rpm < P.rpmMin ? 'var(--danger)' : 'var(--text)'}">R$ ${r.rpm.toFixed(0)}</td>
      <td>${pct(r.ctrGam)}</td>
      <td style="color:${r.bounce > P.bounceMax ? 'var(--warn)' : 'var(--text)'}">${pct(r.bounce)}</td>
      <td>${f2(r.sess)}x</td>
      <td>${f2(r.pag)}x</td>
      <td>${tag}</td>
    </tr>`;
  });
}

function renderAll() {
  renderKPIs();
  renderCharts();
  renderTable();
}

renderAll();
</script>
</body>
</html>
