<?php
session_start();
if (empty($_SESSION['logado'])) { header('Location: index.php'); exit; }

require_once __DIR__ . '/db.php';
$db2 = getDB();
$metas_raw = $db2->query("SELECT chave, valor FROM metas")->fetchAll(PDO::FETCH_KEY_PAIR);
$P = [
    'cacMeta'    => (float)($metas_raw['cac_meta'] ?? 17),
    'rpmMin'     => (float)($metas_raw['rpm_min'] ?? 120),
    'bounceMax'  => (float)($metas_raw['bounce_max'] ?? 0.60),
    'ctrMin'     => (float)($metas_raw['ctr_min'] ?? 0.025),
    'pushOptMin' => (int)($metas_raw['push_opt_min'] ?? 12),
    'roiMin'     => (float)($metas_raw['roi_min'] ?? 0.30),
];
$sites_list  = $db2->query("SELECT * FROM sites WHERE ativo=1 ORDER BY nome")->fetchAll(PDO::FETCH_ASSOC);
$site_id_sel = (int)($_GET['site'] ?? ($sites_list[0]['id'] ?? 1));

$cache_file = __DIR__ . '/cache_' . $site_id_sel . '.json';
$cache = file_exists($cache_file) ? json_decode(file_get_contents($cache_file), true) : [];
$days  = $cache['days'] ?? [];
$upd   = $cache['updated_at'] ?? '—';

$hoje      = date('Y-m-d');
$all       = $days;
$last7     = array_slice($days, -7);
$today     = array_values(array_filter($days, fn($d) => ($d['data']??'') === $hoje));
if (empty($today)) $today = array_slice($days, -1);
$ontem     = date('Y-m-d', strtotime('-1 day'));
$yesterday = array_values(array_filter($days, fn($d) => ($d['data']??'') === $ontem));
if (empty($yesterday)) $yesterday = array_slice($days, -2, 1);
$mes_atual = date('Y-m');
$thismonth = array_values(array_filter($days, fn($d) => isset($d['data']) && substr($d['data'],0,7) === $mes_atual));

$jsonAll       = json_encode(array_values($all));
$jsonLast7     = json_encode(array_values($last7));
$jsonToday     = json_encode(array_values($today));
$jsonYesterday = json_encode(array_values($yesterday));
$jsonThisMonth = json_encode(array_values($thismonth));
$jsonP         = json_encode($P);
?><!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Insight UP — Dashboard</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=DM+Mono:wght@400;500&family=DM+Sans:wght@300;400;500&display=swap" rel="stylesheet">
<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.js"></script>
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{
  --bg:#0c0d0f;--s1:#141518;--s2:#1a1b1f;
  --bd:rgba(255,255,255,0.07);--bd2:rgba(255,255,255,0.13);
  --text:#e8e6e1;--muted:#6b6966;--dim:#3a3835;
  --accent:#c8f135;--danger:#ff5f5f;--warn:#f5a623;--ok:#6fcf8a;
  --fb:#4c8ef7;--gam:#7b9fff;--ga4:#6fcf8a;--res:#f0c040;
  --sidebar:220px;
}
html{scroll-behavior:smooth}
body{min-height:100vh;background:var(--bg);font-family:'DM Sans',sans-serif;color:var(--text);display:flex}
.sidebar{width:var(--sidebar);min-height:100vh;background:var(--s1);border-right:1px solid var(--bd);display:flex;flex-direction:column;position:fixed;top:0;left:0;z-index:100;overflow-y:auto}
.sb-logo{display:flex;align-items:center;gap:10px;padding:1.25rem 1rem;border-bottom:1px solid var(--bd)}
.lm{width:30px;height:30px;background:var(--accent);border-radius:6px;display:flex;align-items:center;justify-content:center;flex-shrink:0}
.sb-brand{font-family:'DM Mono',monospace;font-size:13px;font-weight:500}
.sb-sub{font-size:10px;color:var(--muted);margin-top:1px}
.sb-sec{padding:.75rem 1rem .25rem;font-size:10px;font-family:'DM Mono',monospace;color:var(--muted);text-transform:uppercase;letter-spacing:.1em}
.sb-link{display:flex;align-items:center;gap:8px;padding:8px 1rem;font-size:12px;color:var(--muted);text-decoration:none;border-radius:5px;margin:1px 6px;transition:all .15s;cursor:pointer}
.sb-link:hover{background:var(--s2);color:var(--text)}
.sb-link.active{background:rgba(200,241,53,.1);color:var(--accent)}
.sb-ico{width:14px;height:14px;flex-shrink:0;display:flex;align-items:center;justify-content:center}
.sb-sources{padding:.75rem;border-top:1px solid var(--bd)}
.src-row{display:flex;align-items:center;gap:6px;padding:4px 0;font-size:11px}
.src-dot{width:5px;height:5px;border-radius:50%;flex-shrink:0}
.src-name{color:var(--muted);flex:1}
.sb-footer{padding:.75rem;border-top:1px solid var(--bd)}
.sb-footer a{display:flex;align-items:center;gap:6px;color:var(--muted);text-decoration:none;padding:5px 7px;border-radius:5px;font-size:12px;transition:all .15s}
.sb-footer a:hover{background:var(--s2);color:var(--danger)}
.btn-refresh{width:100%;display:flex;align-items:center;gap:6px;color:var(--accent);background:rgba(200,241,53,.08);border:1px solid rgba(200,241,53,.2);padding:7px 10px;border-radius:6px;font-size:12px;cursor:pointer;font-family:'DM Sans',sans-serif;transition:all .15s}
.btn-refresh:hover{background:rgba(200,241,53,.15)}

.main{margin-left:var(--sidebar);flex:1;min-width:0}
.topbar{display:flex;align-items:center;justify-content:space-between;padding:1rem 1.5rem;border-bottom:1px solid var(--bd);position:sticky;top:0;background:rgba(12,13,15,.95);backdrop-filter:blur(12px);z-index:50;flex-wrap:wrap;gap:8px}
.page-title{font-size:14px;font-weight:500}
.page-sub{font-size:11px;color:var(--muted);margin-top:1px}
.tb-right{display:flex;align-items:center;gap:6px;flex-wrap:wrap}
.pbtn{padding:5px 12px;background:transparent;border:1px solid var(--bd);border-radius:5px;color:var(--muted);font-family:'DM Sans',sans-serif;font-size:11px;cursor:pointer;transition:all .15s}
.pbtn:hover{border-color:var(--bd2);color:var(--text)}
.pbtn.active{background:rgba(200,241,53,.1);border-color:rgba(200,241,53,.3);color:var(--accent)}
.date-range{display:flex;align-items:center;gap:5px}
.date-input{font-size:11px;padding:4px 8px;border-radius:5px;background:var(--s2);border:1px solid var(--bd);color:var(--text);font-family:'DM Sans',sans-serif;cursor:pointer}
.date-input:focus{outline:none;border-color:var(--bd2)}
.btn-apply{padding:5px 10px;background:rgba(200,241,53,.1);border:1px solid rgba(200,241,53,.3);border-radius:5px;color:var(--accent);font-size:11px;cursor:pointer;font-family:'DM Sans',sans-serif}

.content{padding:1.5rem}
.sec-head{display:flex;align-items:center;gap:10px;margin-bottom:.85rem}
.sec-label{font-size:10px;font-family:'DM Mono',monospace;font-weight:500;text-transform:uppercase;letter-spacing:.1em}
.sec-tag{font-size:9px;padding:2px 7px;border-radius:3px;font-family:'DM Mono',monospace;border:1px solid}
.sec-line{flex:1;height:1px;background:var(--bd)}

.kpi-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(135px,1fr));gap:8px;margin-bottom:1.25rem}
.kpi{background:var(--s1);border:1px solid var(--bd);border-radius:8px;padding:11px 13px;transition:border-color .2s}
.kpi:hover{border-color:var(--bd2)}
.kpi.alert{border-left:2px solid var(--danger)}
.kpi.warn{border-left:2px solid var(--warn)}
.kpi.ok{border-left:2px solid var(--dim)}
.kpi.pending{border-left:2px solid var(--muted);opacity:.6}
.kpi-lbl{font-size:10px;color:var(--muted);margin-bottom:4px;font-family:'DM Mono',monospace;line-height:1.3}
.kpi-val{font-size:18px;font-weight:500;line-height:1;color:var(--text)}
.kpi-sub{font-size:10px;color:var(--muted);margin-top:3px}
.kpi-desc{font-size:10px;color:var(--muted);margin-top:5px;padding-top:5px;border-top:1px solid rgba(255,255,255,0.06);font-style:italic;line-height:1.4}
.kpi-flag{display:inline-block;font-size:9px;font-family:'DM Mono',monospace;margin-top:4px;padding:1px 5px;border-radius:3px}
.f-alert{background:rgba(255,95,95,.12);color:var(--danger)}
.f-warn{background:rgba(245,166,35,.12);color:var(--warn)}
.f-ok{background:rgba(111,207,138,.1);color:var(--ok)}
.f-pend{background:rgba(107,105,102,.12);color:var(--muted)}

.resultado-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:10px;margin-bottom:1.25rem}
.res-card{border-radius:10px;padding:16px 18px;border:1px solid}
.res-card.pos{background:rgba(111,207,138,.06);border-color:rgba(111,207,138,.2)}
.res-card.neg{background:rgba(255,95,95,.06);border-color:rgba(255,95,95,.2)}
.res-card.neu{background:rgba(240,192,64,.06);border-color:rgba(240,192,64,.2)}
.res-card-lbl{font-size:10px;font-family:'DM Mono',monospace;color:var(--muted);text-transform:uppercase;letter-spacing:.08em;margin-bottom:6px}
.res-card-val{font-size:26px;font-weight:500;line-height:1}
.res-card-sub{font-size:11px;color:var(--muted);margin-top:4px}

.chart-row{display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-bottom:1.25rem}
.chart-card{background:var(--s1);border:1px solid var(--bd);border-radius:8px;padding:1rem}
.chart-ttl{font-size:10px;font-family:'DM Mono',monospace;color:var(--muted);margin-bottom:.85rem;text-transform:uppercase;letter-spacing:.06em}
.chart-wrap{position:relative;height:165px}

.tbl-card{background:var(--s1);border:1px solid var(--bd);border-radius:8px;overflow:hidden;margin-bottom:1.25rem}
.tbl-head-bar{padding:.75rem 1rem .6rem;border-bottom:1px solid var(--bd);display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px}
.tbl-title{font-size:10px;font-family:'DM Mono',monospace;color:var(--muted);text-transform:uppercase;letter-spacing:.06em}
.tbl-tabs{display:flex;gap:4px;flex-wrap:wrap}
.tbl-tab{font-size:10px;padding:3px 8px;border-radius:4px;border:1px solid var(--bd);color:var(--muted);cursor:pointer;font-family:'DM Mono',monospace;background:transparent;transition:all .15s}
.tbl-tab.active{background:rgba(200,241,53,.1);border-color:rgba(200,241,53,.3);color:var(--accent)}
.tbl-wrap{overflow-x:auto}
table{width:100%;border-collapse:collapse;font-size:11px;min-width:600px}
thead th{padding:6px 10px;text-align:left;font-size:9px;font-family:'DM Mono',monospace;color:var(--muted);border-bottom:1px solid var(--bd);white-space:nowrap;font-weight:400;text-transform:uppercase;letter-spacing:.05em}
tbody td{padding:7px 10px;border-bottom:1px solid rgba(255,255,255,.03);white-space:nowrap}
tbody tr:last-child td{border-bottom:none}
tbody tr:hover td{background:var(--s2)}
.tag{font-size:9px;font-family:'DM Mono',monospace;padding:2px 6px;border-radius:3px;display:inline-block;white-space:nowrap}
.tag-ok{background:rgba(111,207,138,.1);color:var(--ok)}
.tag-alert{background:rgba(255,95,95,.1);color:var(--danger)}
.tag-warn{background:rgba(245,166,35,.1);color:var(--warn)}
.tag-pend{background:rgba(107,105,102,.1);color:var(--muted)}

.divider{height:1px;background:var(--bd);margin:1.25rem 0}
.empty{text-align:center;padding:2rem 1rem;color:var(--muted);font-size:11px}
.ga4-note{font-size:10px;color:var(--muted);font-family:'DM Mono',monospace;padding:6px 10px;background:rgba(107,105,102,.08);border-radius:5px;border:1px solid var(--bd);display:inline-block;margin-bottom:.85rem}

@media(max-width:900px){:root{--sidebar:0px}.sidebar{display:none}.chart-row{grid-template-columns:1fr}.resultado-grid{grid-template-columns:1fr 1fr}}
</style>
</head>
<body>

<aside class="sidebar">
  <div class="sb-logo">
    <div class="lm"><svg width="15" height="15" viewBox="0 0 24 24" fill="none"><path d="M12 2a7 7 0 00-4 12.64V16a1 1 0 001 1h6a1 1 0 001-1v-1.36A7 7 0 0012 2z" fill="#0c0d0f"/><rect x="9" y="19" width="6" height="2" rx="1" fill="#0c0d0f"/><rect x="10" y="21.5" width="4" height="1.5" rx=".75" fill="#0c0d0f"/></svg></div>
    <div><div class="sb-brand">Insight UP</div><div class="sb-sub">Performance</div></div>
  </div>
  <nav>
    <div class="sb-sec">Blocos</div>
    <a class="sb-link" href="#compra"><span class="sb-ico"><svg width="9" height="9" viewBox="0 0 9 9" fill="none"><circle cx="4.5" cy="4.5" r="3.5" stroke="#4c8ef7" stroke-width="1.2"/></svg></span>📥 Compra</a>
    <a class="sb-link" href="#venda"><span class="sb-ico"><svg width="9" height="9" viewBox="0 0 9 9" fill="none"><rect x="1.5" y="1.5" width="6" height="6" rx="1.5" stroke="#7b9fff" stroke-width="1.2"/></svg></span>💰 Venda</a>
    <a class="sb-link" href="#comportamento"><span class="sb-ico"><svg width="9" height="9" viewBox="0 0 9 9" fill="none"><path d="M1.5 6.5l2-3 2 2 2-4" stroke="#6fcf8a" stroke-width="1.2" stroke-linecap="round" stroke-linejoin="round"/></svg></span>🧠 Comportamento</a>
    <a class="sb-link" href="#resultado"><span class="sb-ico"><svg width="9" height="9" viewBox="0 0 9 9" fill="none"><path d="M1.5 7.5l2-2 2 1 2-4" stroke="#f0c040" stroke-width="1.2" stroke-linecap="round" stroke-linejoin="round"/></svg></span>🎯 Resultado</a>
    <a class="sb-link" href="#tabela"><span class="sb-ico"><svg width="9" height="9" viewBox="0 0 9 9" fill="none"><path d="M1 3h7M1 6h7M1 1v7" stroke="#6b6966" stroke-width="1.2" stroke-linecap="round"/></svg></span>📋 Tabela</a>
    <a class="sb-link" href="ranking.php">🏆 Ranking</a>
    <a class="sb-link" href="relatorio_posts.php">📑 Por URL/Post</a>
    <a class="sb-link" href="relatorio_roas.php">🎯 ROAS por criativo</a>
    <a class="sb-link" href="relatorio_broadcast.php">📣 Ranking Broadcast</a>
    <a class="sb-link" href="admin.php">⚙️ Configurações</a>
  </nav>
  <div class="sb-sources">
    <div class="sb-sec" style="padding:.5rem 0 .25rem">Fontes</div>
    <div class="src-row"><span class="src-dot" style="background:var(--fb)"></span><span class="src-name">Facebook Ads</span><span style="font-size:9px;color:var(--ok)">● live</span></div>
    <div class="src-row"><span class="src-dot" style="background:var(--gam)"></span><span class="src-name">Ad Manager</span><span style="font-size:9px;color:var(--ok)">● live</span></div>
    <div class="src-row"><span class="src-dot" style="background:var(--ga4)"></span><span class="src-name">GA4 + Clarity</span><span style="font-size:9px" id="ga4-status">● pendente</span></div>
  </div>
  <div style="padding:.5rem .75rem;border-top:1px solid var(--bd)">
    <button class="btn-refresh" id="btn-refresh" onclick="location.reload()">
      <svg width="12" height="12" viewBox="0 0 12 12" fill="none"><path d="M10 6A4 4 0 112 6" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/><path d="M10 3v3H7" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"/></svg>
      <span id="refresh-txt">Atualizar dados</span>
    </button>
    <div style="font-size:10px;color:var(--muted);margin-top:4px;text-align:center;font-family:'DM Mono',monospace" id="refresh-upd"><?= $upd ?></div>
  </div>
  <div class="sb-footer"><a href="logout.php"><svg width="11" height="11" viewBox="0 0 12 12" fill="none"><path d="M5 2H2a1 1 0 00-1 1v6a1 1 0 001 1h3M8 9l3-3-3-3M11 6H5" stroke="currentColor" stroke-width="1.2" stroke-linecap="round" stroke-linejoin="round"/></svg>Sair</a></div>
</aside>

<main class="main">
  <div class="topbar">
    <div>
      <div class="page-title">Dashboard</div>
      <div class="page-sub" id="period-label"><?= date('d/m/Y') ?></div>
    </div>
    <div class="tb-right">
      <select id="site-select" onchange="setSite(this.value)" style="padding:5px 10px;background:var(--s2);border:1px solid var(--bd);border-radius:5px;color:var(--text);font-size:11px;cursor:pointer;outline:none">
        <?php foreach($sites_list as $sl): ?>
        <option value="<?= $sl['id'] ?>" <?= $sl['id']===$site_id_sel?'selected':'' ?>><?= htmlspecialchars($sl['nome']) ?></option>
        <?php endforeach; ?>
        </select>
      <div style="width:1px;height:16px;background:var(--bd);margin:0 2px"></div>
      <button class="pbtn" id="btn1" onclick="setPeriod(1)">Hoje</button>
      <button class="pbtn" id="btn2" onclick="setPeriod(2)">Ontem</button>
      <button class="pbtn" id="btn7" onclick="setPeriod(7)">7 dias</button>
      <button class="pbtn active" id="btn31" onclick="setPeriod(31)">Mês atual</button>
      <div class="date-range">
        <input type="date" class="date-input" id="date-from" value="<?= date('Y-m-d', strtotime('-30 days')) ?>">
        <span style="color:var(--muted);font-size:10px">→</span>
        <input type="date" class="date-input" id="date-to" value="<?= date('Y-m-d') ?>">
        <button class="btn-apply" onclick="applyRange()">ok</button>
      </div>
    </div>
  </div>

  <div class="content">
<?php $___aa = json_decode($metas_raw['auth_alertas'] ?? '[]', true) ?: []; if ($___aa): ?>
  <div class="auth-alertas-token" style="background:#3a1820;border:1px solid #c0392b;border-radius:10px;padding:14px 18px;margin-bottom:18px">
    <div style="color:#ff6b6b;font-weight:700;margin-bottom:6px">&#9888;&#65039; <?= count($___aa) ?> conex&atilde;o(&otilde;es) com token expirado/inv&aacute;lido &mdash; dados N&Atilde;O est&atilde;o sendo coletados</div>
    <?php foreach ($___aa as $a): ?>
      <div style="color:#ddd;font-size:14px;padding:2px 0">&bull; <strong><?= htmlspecialchars($a['s']) ?></strong> &mdash; <?= htmlspecialchars($a['svc']) ?> <a href="admin.php?tab=sites" style="color:#7fd1ff;margin-left:6px;text-decoration:none">reconectar &rarr;</a></div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

    <!-- COMPRA -->
    <div id="compra" class="sec-head">
      <span class="sec-label" style="color:var(--fb)">📥 Compra</span>
      <span class="sec-tag" style="color:var(--fb);border-color:rgba(76,142,247,.25);background:rgba(76,142,247,.07)">FB Ads + Google Ads</span>
      <span class="sec-line"></span>
    </div>
    <div class="kpi-grid" id="kpi-compra"></div>
    <div class="chart-row">
      <div class="chart-card"><div class="chart-ttl">Investimento (R$) × Conversões</div><div class="chart-wrap"><canvas id="c-inv"></canvas></div></div>
      <div class="chart-card"><div class="chart-ttl">CAC — Custo/Novo Contato (R$) — meta R$ <?= $P['cacMeta'] ?></div><div class="chart-wrap"><canvas id="c-cac"></canvas></div></div>
    </div>

    <div class="divider"></div>

    <!-- VENDA -->
    <div id="venda" class="sec-head">
      <span class="sec-label" style="color:var(--gam)">💰 Venda</span>
      <span class="sec-tag" style="color:var(--gam);border-color:rgba(123,159,255,.25);background:rgba(123,159,255,.07)">Google Ad Manager</span>
      <span class="sec-line"></span>
    </div>
    <div class="kpi-grid" id="kpi-venda"></div>
    <div class="chart-row">
      <div class="chart-card"><div class="chart-ttl">Receita BRL (R$)</div><div class="chart-wrap"><canvas id="c-rec"></canvas></div></div>
      <div class="chart-card"><div class="chart-ttl">RPM (R$) — mín R$ <?= $P['rpmMin'] ?></div><div class="chart-wrap"><canvas id="c-rpm"></canvas></div></div>
    </div>

    <div class="divider"></div>

    <!-- COMPORTAMENTO -->
    <div id="comportamento" class="sec-head">
      <span class="sec-label" style="color:var(--ga4)">🧠 Comportamento</span>
      <span class="sec-tag" style="color:var(--ga4);border-color:rgba(111,207,138,.25);background:rgba(111,207,138,.07)">GA4 + Clarity</span>
      <span class="sec-line"></span>
    </div>
    
    <div class="kpi-grid" id="kpi-comp"></div>

    <div class="divider"></div>

    <!-- RESULTADO -->
    <div id="resultado" class="sec-head">
      <span class="sec-label" style="color:var(--res)">🎯 Resultado</span>
      <span class="sec-tag" style="color:var(--res);border-color:rgba(240,192,64,.25);background:rgba(240,192,64,.07)">Receita − Investimento</span>
      <span class="sec-line"></span>
    </div>
    <div class="resultado-grid" id="resultado-grid"></div>

    <div class="divider"></div>

    <!-- TABELA -->
    <div id="tabela" class="tbl-card">
      <div class="tbl-head-bar">
        <span class="tbl-title">Detalhe por dia</span>
        <div class="tbl-tabs">
          <button class="tbl-tab active" onclick="setTab('compra')">Compra</button>
          <button class="tbl-tab" onclick="setTab('venda')">Venda</button>
          <button class="tbl-tab" onclick="setTab('comp')">Comportamento</button>
          <button class="tbl-tab" onclick="setTab('resultado')">Resultado</button>
        </div>
      </div>
      <div class="tbl-wrap"><table><thead id="tbl-head"></thead><tbody id="tbl-body"></tbody></table></div>
    </div>

  </div>
</main>

<script>
const ALL       = <?= $jsonAll ?>;
const LAST7     = <?= $jsonLast7 ?>;
const TODAY     = <?= $jsonToday ?>;
const YESTERDAY = <?= $jsonYesterday ?>;
const THISMONTH = <?= $jsonThisMonth ?>;
const P         = <?= $jsonP ?>;

let currentData   = THISMONTH.length ? THISMONTH : ALL;
let currentPeriod = 31;
let currentTab    = 'compra';
let charts        = {};

const PERIODS = {
  1:  { data: TODAY,     label: 'Hoje — <?= date("d/m/Y") ?>' },
  2:  { data: YESTERDAY, label: 'Ontem — <?= date("d/m/Y", strtotime("-1 day")) ?>' },
  7:  { data: LAST7,     label: 'Últimos 7 dias' },
  31: { data: THISMONTH.length ? THISMONTH : ALL, label: '<?= date("m/Y") ?> — mês atual' },
};

function setPeriod(n) {
  currentPeriod = n;
  currentData   = PERIODS[n].data;
  document.getElementById('period-label').textContent = PERIODS[n].label;
  [1,2,7,31].forEach(p => { const b = document.getElementById('btn'+p); if(b) b.classList.toggle('active', p===n); });
  renderAll();
}

function applyRange() {
  const from = document.getElementById('date-from').value;
  const to   = document.getElementById('date-to').value;
  if (!from || !to) return;
  currentData = ALL.filter(r => r.data >= from && r.data <= to);
  [1,2,7,31].forEach(p => { const b = document.getElementById('btn'+p); if(b) b.classList.remove('active'); });
  document.getElementById('period-label').textContent = from.slice(8)+'/'+from.slice(5,7)+' → '+to.slice(8)+'/'+to.slice(5,7);
  renderAll();
}

function setTab(t) {
  currentTab = t;
  document.querySelectorAll('.tbl-tab').forEach((el,i) => el.classList.toggle('active', ['compra','venda','comp','resultado'][i]===t));
  renderTable();
}

function f2(v)  { return (+v||0).toFixed(2); }
function f1(v)  { return (+v||0).toFixed(1); }
function f0(v)  { return Math.round(+v||0).toLocaleString('pt-BR'); }
function fR(v)  { return 'R$ '+(+v||0).toLocaleString('pt-BR',{minimumFractionDigits:2,maximumFractionDigits:2}); }
function fRs(v) { return 'R$ '+Math.round(+v||0); }
function pct(v,d=1) { return ((+v||0)*100).toFixed(d)+'%'; }
function avg(k) { if(!currentData.length) return 0; return currentData.reduce((a,r)=>a+(+r[k]||0),0)/currentData.length; }
function avgNonZero(k) { const d=currentData.filter(r=>(+r[k]||0)>0); if(!d.length) return 0; return d.reduce((a,r)=>a+(+r[k]||0),0)/d.length; }
function sum(k) { return currentData.reduce((a,r)=>a+(+r[k]||0),0); }
function n()    { return currentData.length; }
function sub(n1,n2) { return n()>1 ? n1 : n2; }
function fmtTempo(min) { const s=(+min||0)*60; return s<60 ? Math.round(s)+'s' : (s/60).toFixed(1).replace(/[.,]0$/,'').replace('.',',')+' min'; }

function kpi(lbl, val, sub, status, pending=false, desc='') {
  if (pending) return `<div class="kpi pending"><div class="kpi-lbl">${lbl}</div><div class="kpi-val" style="font-size:16px;color:var(--muted)">—</div><div class="kpi-sub">${sub}</div><span class="kpi-flag f-pend">⏳ GA4 pendente</span></div>`;
  const cls = status==='alert'?'alert':status==='warn'?'warn':'ok';
  const fcls = status==='alert'?'f-alert':status==='warn'?'f-warn':'f-ok';
  const ftxt = status==='alert'?'⚠ alerta':status==='warn'?'~ atenção':'✓ ok';
  const descHtml = desc ? `<div class="kpi-desc">${desc}</div>` : '';
  return `<div class="kpi ${cls}"><div class="kpi-lbl">${lbl}</div><div class="kpi-val">${val}</div><div class="kpi-sub">${sub}</div>${descHtml}<span class="kpi-flag ${fcls}">${ftxt}</span></div>`;
}

function renderKPIs() {
  if (!currentData.length) {
    ['kpi-compra','kpi-venda','kpi-comp'].forEach(id => { const el=document.getElementById(id); if(el) el.innerHTML='<div class="empty">Sem dados para o período</div>'; });
    return;
  }

  const aCAC=avg('cac'), aCTR=avg('ctr'), aRPM=avg('rpm'), aBounce=avg('bounce');
  const aVis=avg('vis'), totalInv=sum('inv'), totalRec=sum('recBRL'), totalConv=sum('conv');
  const aConnect=avg('connect'), aTaxaConv=avg('taxa_conv'), aCPM=avg('cpm');

  document.getElementById('kpi-compra').innerHTML = [
    kpi('Investimento (R$)',   fR(totalInv),           sub(`Média: ${fR(totalInv/n())}/dia`,'hoje'),   'ok'),
    kpi('CPA Desejado (R$)',   fR(P.cacMeta),           'parâmetro fixo',                               'ok'),
    kpi('CAC (R$)',            fR(aCAC),               `meta ≤ R$ ${P.cacMeta} · custo ÷ novo contato`, aCAC>P.cacMeta?'alert':'ok',   false, 'custo por cadastro (novo contato)'),
    kpi('CTR (%)',             pct(aCTR),               `meta ≥ ${pct(P.ctrMin)}`,                     aCTR<P.ctrMin?'warn':'ok',     false, 'anúncio atraindo atenção'),
    kpi('CPC (R$)',            'R$ '+f2(avg('cpc')),   f0(sum('clq'))+' cliques no link',                'ok'),
    kpi('CPM (R$)',            'R$ '+f2(aCPM),         'custo por mil impr.',                          'ok'),
    kpi('Cliques no link',         f0(sum('clq')),          sub(f1(sum('clq')/n())+'/dia','hoje'),          'ok'),
    kpi('Connect (%)',         pct(avg('connect')),     'conversas ÷ cliques no link',                 aConnect<0.7&&aConnect>0?'warn':'ok', false, 'clique no link → abriu conversa no Messenger'),
    kpi('Msg→Site (%)',        pct(aTaxaConv),          'cadastros ÷ conversas no Messenger',        aTaxaConv>=0.70?'ok':(aTaxaConv>0?'warn':'ok'), false, 'de quem iniciou conversa no Messenger, quantos viraram cadastro'),
    kpi('Conversões (#)',      f0(totalConv),           sub(f1(totalConv/n())+'/dia','hoje'),           'ok'),
  ].join('');

  const aImpPreen=avg('impPreen'), aImpNPreen=avg('impNPreen');
  const aDrop=avg('dropoff'), aCob=avg('cobertura'), aVenda=avg('venda_pct');
  const aRPMus=avg('rpm_us'), aMatch=avg('match_rate'), aCtrGam=avg('ctrGam');
  const aCpcGam=avg('cpcGam')||0, aClqGam=avg('clqGam')||0;
  const aEcpm=avg('ecpm')||0, aEcpmUs=avg('ecpm_us')||0;
  const aArpu=avg('arpu')||0;

  document.getElementById('kpi-venda').innerHTML = [
    kpi('Receita USD ($)',     '$ '+f2(sum('recUSD')),  'em dólar',                                    'ok'),
    kpi('Receita BRL (R$)',    fR(totalRec),             sub(`Média: ${fR(totalRec/n())}/dia`,'hoje'),  totalRec===0?'warn':'ok'),
    kpi('Page Match Rate (%)', pct(aMatch),              'correspondência de página',                   'ok'),
    kpi('Cod. Veiculação (#)', f0(avg('codVeiculacao')),  sub(f0(avg('codVeiculacao'))+'/dia','hoje') + ' · código servido GAM', 'ok'),
    kpi('Imp. N.Preen. (#)',   f0(avg('impNPreen')),     'não preenchidas/dia',                        aImpNPreen>aImpPreen?'warn':'ok'),
    kpi('Imp. Preen. (#)',     f0(avg('impPreen')),      'preenchidas/dia',                             'ok'),
    kpi('Impressões Tot. (#)', f0(avg('impTot')),        'total/dia',                                   'ok'),
    kpi('Drop-off (%)',        pct(aDrop),               'respostas sem exibição',                     aDrop>0.3?'warn':'ok'),
    kpi('Cobertura (%)',       pct(aCob),                'impr. preen. ÷ totais',                      aCob<0.8&&aCob>0?'warn':'ok'),
    kpi('Refresh', '<span style="color:var(--ok)">● Ligado</span>', '', 'ok'),
    kpi('Rebid', '<span style="color:var(--ok)">● Ligado</span>', '', 'ok'),
    kpi('CTR GAM (%)',         pct(aCtrGam,2),           'benchmark AdX 20–30%',                        'ok'),
    kpi('CPC GAM (R$)',        'R$ '+f2(aCpcGam),        'custo/clique GAM',                            'ok'),
    kpi('eCPM (R$)',           fR(aEcpm),                 'AdX eCPM · receita/1000 impr. AdX',           'ok'),
    kpi('eCPM (US$)',          '$ '+f2(aEcpmUs),          'em dólar',                                    'ok'),
    kpi('Cliques GAM (#)',     f0(avg('cliqGam')||0),    'cliques no GAM/dia',                          'ok'),
    kpi('Visib. (%)',          pct(aVis),                'benchmark ≥ 70%',                            aVis<0.7&&aVis>0?'warn':'ok'),
    kpi('Venda% (%)',          pct(aVenda),              'impr. monetizadas',                           'ok'),
    kpi('ARPU (R$)',           avgNonZero('usuarios_tot')>0?'R$ '+f2(sum('recBRL')/currentData.filter(r=>(r.usuarios_tot||0)>0).reduce((a,r)=>a+(r.usuarios_tot||0),0)):'—', 'receita/usuário',                  'ok'),
    kpi('RPM (R$)',            fR(aRPM),                  `receita/1000 slots · mín R$ ${P.rpmMin}`,     aRPM<P.rpmMin&&aRPM>0?'alert':'ok'),
    kpi('RPM US ($)',          '$ '+f2(aRPMus),          'em dólar',                                    'ok'),
  ].join('');

  document.getElementById('kpi-comp').innerHTML = [
    kpi('Bounce (%)',          pct(avgNonZero('bounce')),          `máx ${pct(P.bounceMax)}`,              avgNonZero('bounce')>P.bounceMax&&avgNonZero('bounce')>0?'alert':'ok'),
    kpi('Sess/Usr (x)',        f2(avgNonZero('sess'))+'x',         'sessões ÷ usuários',                   avgNonZero('sess')<1.4&&avgNonZero('sess')>0?'warn':'ok'),
    kpi('Páginas/Sessão (x)', f2(avgNonZero('pag'))+'x',          'profundidade de navegação',             'ok'),
    kpi('Scroll 90% (%)',      avgNonZero('scroll').toFixed(1)+'%','usuários que rolaram 90%+ da página',  'ok'),
    kpi('Imp/Usr (x)',         f2(avg('imp_usr'))+'x',             'impressões GAM ÷ usuários',            'ok'),
    kpi('Novos Usuários (chatbot)', f0(avg('usuarios_utm')),       'média/dia · NOVOS · utm_source=chatbot', 'ok', false, 'apenas usuários novos cuja fonte é chatbot'),
    kpi('Usuários Totais',          f0(avg('usuarios_tot')),       'média/dia · novos+recorrentes · TODAS as fontes', 'ok', false, 'todos os usuários, qualquer fonte'),
    kpi('Tempo na página',     fmtTempo(avgNonZero('tempo_pag')),  'engajamento médio por usuário',        'ok'),
    kpi('Clique Botão (#)',    f0(sum('clique_btn')),              'total período · ltv_cta_click',        'ok'),
    kpi('Clique Int. (#)',     f0(sum('clique_int')),              'navegação interna · botões + posts + âncoras', 'ok'),
    kpi('Clique Ext. (#)',     f0(sum('clique_ext')),              'links externos · total período',       'ok'),
    kpi('Push Opt (#)',        f0(sum('push_opt')),                `meta ≥ ${P.pushOptMin}/dia`,           sum('push_opt')/n()<P.pushOptMin&&sum('push_opt')>0?'warn':'ok'),
    kpi('WA Clique (#)',       f0(sum('wa_clique')),               'cliques WhatsApp · total período',     'ok'),
    kpi('Inativos/dia',        f0(avg('inativos')),                'média diária · ltv_idle',              'ok'),
  ].join('');
}

function renderResultado() {
  const grid = document.getElementById('resultado-grid');
  if (!grid || !currentData.length) return;
  const _sd = currentData.filter(r => (+r.custo_efetivo||0) > 0);
  const totalCusto = _sd.reduce((a,r)=>a+(+r.custo_efetivo||0),0), totalRecUSD = _sd.reduce((a,r)=>a+(+r.recUSD||0),0), totalRecLiq = _sd.reduce((a,r)=>a+(+r.rec_liquida||0),0);
  const totalRes = _sd.reduce((a,r)=>a+(+r.resultado||0),0), roi = totalCusto>0 ? totalRes/totalCusto : 0, roiPos = roi >= 0, resPos = totalRes >= 0;

  grid.innerHTML = `
    <div class="res-card neu">
      <div class="res-card-lbl">Investimento (c/ imposto)</div>
      <div class="res-card-val">${fR(totalCusto)}</div>
      <div class="res-card-sub">gasto FB + 13% imposto</div>
    </div>
    <div class="res-card neu">
      <div class="res-card-lbl">Retorno Total (USD)</div>
      <div class="res-card-val">US$ ${f2(totalRecUSD)}</div>
      <div class="res-card-sub">receita bruta do GAM</div>
    </div>
    <div class="res-card ${resPos?'pos':'neg'}">
      <div class="res-card-lbl">Receita Líquida</div>
      <div class="res-card-val" style="color:${resPos?'var(--ok)':'var(--danger)'}">${fR(totalRes)}</div>
      <div class="res-card-sub">ja com ADX, imposto e investimento descontados</div>
    </div>
    <div class="res-card ${roiPos?'pos':'neg'}">
      <div class="res-card-lbl">ROI (%)</div>
      <div class="res-card-val" style="color:${roiPos?'var(--ok)':'var(--danger)'}">${(roi*100).toFixed(1)}%</div>
      <div class="res-card-sub">resultado / investimento</div>
    </div>
  `;
}

function destroyAll() { Object.values(charts).forEach(c=>{try{c.destroy()}catch(e){}}); charts={}; }
const GRID='rgba(255,255,255,0.05)';
const TICK={color:'#4a4845',font:{size:9,family:'DM Mono'}};
const bS={x:{ticks:{...TICK,maxRotation:45,autoSkip:true,maxTicksLimit:12},grid:{display:false},border:{color:'#4a4845'}},y:{ticks:TICK,grid:{color:GRID},border:{color:'#4a4845'}}};

function renderCharts() {
  destroyAll();
  const d=currentData;
  if (!d.length) return;
  const labels=d.map(r=>r.d||(r.data?.slice(8)+'/'+r.data?.slice(5,7)));

  charts.inv=new Chart(document.getElementById('c-inv'),{type:'bar',
    data:{labels,datasets:[
      {data:d.map(r=>+(r.inv||0).toFixed(2)),backgroundColor:'rgba(76,142,247,0.5)',borderRadius:3,yAxisID:'y'},
      {data:d.map(r=>r.conv||0),type:'line',borderColor:'#c8f135',backgroundColor:'rgba(200,241,53,0.08)',tension:0.3,pointRadius:2,yAxisID:'y2'}
    ]},
    options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{display:false}},
      scales:{...bS,y:{...bS.y,ticks:{...TICK,callback:v=>'R$'+Math.round(v)}},y2:{position:'right',ticks:TICK,grid:{drawOnChartArea:false},border:{color:'#4a4845'}}}}
  });

  charts.cac=new Chart(document.getElementById('c-cac'),{type:'line',
    data:{labels,datasets:[
      {data:d.map(r=>+(r.cac||0).toFixed(2)),borderColor:'#ff5f5f',backgroundColor:'rgba(255,95,95,0.07)',tension:0.3,pointRadius:2,fill:true},
      {data:d.map(()=>P.cacMeta),borderColor:'#c8f135',borderDash:[4,3],pointRadius:0,borderWidth:1.5}
    ]},
    options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{display:false}},
      scales:{...bS,y:{...bS.y,ticks:{...TICK,callback:v=>'R$'+v}}}}
  });

  charts.rec=new Chart(document.getElementById('c-rec'),{type:'bar',
    data:{labels,datasets:[
      {data:d.map(r=>+(r.recBRL||0).toFixed(0)),backgroundColor:d.map(r=>(r.recBRL||0)<500?'rgba(255,95,95,0.5)':'rgba(123,159,255,0.5)'),borderRadius:3}
    ]},
    options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{display:false}},
      scales:{...bS,y:{...bS.y,ticks:{...TICK,callback:v=>'R$'+Math.round(v)}}}}
  });

  charts.rpm=new Chart(document.getElementById('c-rpm'),{type:'line',
    data:{labels,datasets:[
      {data:d.map(r=>r.rpm||0),borderColor:'#7b9fff',backgroundColor:'rgba(123,159,255,0.07)',tension:0.3,pointRadius:2,fill:true},
      {data:d.map(()=>P.rpmMin),borderColor:'#ff5f5f',borderDash:[4,3],pointRadius:0,borderWidth:1.5}
    ]},
    options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{display:false}},
      scales:{...bS,y:{...bS.y,min:0,ticks:{...TICK,callback:v=>'R$'+v}}}}
  });
}

const da = r => r.d||(r.data?.slice(8)+'/'+r.data?.slice(5,7))||'—';

const TABS = {
  compra: {
    heads:['Data','Invest.','CPA Meta','CAC','CTR','CPC','CPM','Cliques link','Connect%','Msg→Site%','Conv.'],
    row: r => {
      return [
        `<td style="font-family:'DM Mono',monospace;font-size:10px;color:var(--muted)">${da(r)}</td>`,
        `<td>${fR(r.inv||0)}</td>`,
        `<td>${fR(P.cacMeta)}</td>`,
        `<td style="color:${(r.cac||0)>P.cacMeta?'var(--danger)':'var(--ok)'}">${fR(r.cac||0)}</td>`,
        `<td>${pct(r.ctr||0)}</td>`,
        `<td>${fR(r.cpc||0)}</td>`,
        `<td>${fR(r.cpm||0)}</td>`,
        `<td>${f0(r.clq||0)}</td>`,
        `<td>${pct(r.connect||0)}</td>`,
        `<td>${pct(r.taxa_conv||0)}</td>`,
        `<td>${r.conv||0}</td>`,
      ].join('');
    }
  },
  venda: {
    heads:['Data','Rec.USD','Rec.BRL','Match%','Imp.NPreen','Imp.Preen','Impr.Tot','Cod.Veic.','Drop-off','Cobert.','Refresh','Rebid','CTR GAM','CPC GAM','eCPM (R$)','eCPM (US$)','Clq.GAM','Visib.','Venda%','ARPU','RPM (R$)','RPM (US$)'],
    row: r => [
      `<td style="font-family:'DM Mono',monospace;font-size:10px;color:var(--muted)">${da(r)}</td>`,
      `<td>$ ${f2(r.recUSD||0)}</td>`,
      `<td style="color:${(r.recBRL||0)<500&&(r.recBRL||0)>0?'var(--danger)':'var(--text)'}">${fR(r.recBRL||0)}</td>`,
      `<td>${pct(r.match_rate||0)}</td>`,
      `<td>${f0(r.impNPreen||0)}</td>`,
      `<td>${f0(r.impPreen||0)}</td>`,
      `<td>${f0(r.impTot||0)}</td>`,
      `<td>${f0(r.codVeiculacao||0)}</td>`,
      `<td>${pct(r.dropoff||0)}</td>`,
      `<td>${pct(r.cobertura||0)}</td>`,
      `<td><span class="tag tag-ok">${r.refresh||'ok'}</span></td>`,
      `<td><span class="tag tag-ok">${r.rebid||'ok'}</span></td>`,
      `<td>${pct(r.ctrGam||0,2)}</td>`,
      `<td>${fR(r.cpcGam||0)}</td>`,
      `<td>${fR(r.ecpm||0)}</td>`,
      `<td>$ ${f2(r.ecpm_us||0)}</td>`,
      `<td>${f0(r.cliqGam||0)}</td>`,
      `<td>${pct(r.vis||0)}</td>`,
      `<td>${pct(r.venda_pct||0)}</td>`,
      `<td>${(r.arpu||0)>0?fR(r.arpu):'—'}</td>`,
      `<td style="color:${(r.rpm||0)<P.rpmMin&&(r.rpm||0)>0?'var(--danger)':'var(--text)'}">${fR(r.rpm||0)}</td>`,
      `<td>$ ${f2(r.rpm_us||0)}</td>`,
    ].join('')
  },
  comp: {
    heads:['Data','Usr.UTM','Usr.Tot','Tempo(min)','Sess/Usr','Pág/Sess','Imp/Usr','Scroll 90%','Bounce','Cl.Botão','Cl.Int','Cl.Ext','Cl.Total','Inativos','Inat.(%)','Push Opt','WA Clique'],
    row: r => [
      `<td style="font-family:'DM Mono',monospace;font-size:10px;color:var(--muted)">${da(r)}</td>`,
      `<td>${f0(r.usuarios_utm||0)}</td>`,
      `<td>${f0(r.usuarios_tot||0)}</td>`,
      `<td>${fmtTempo(r.tempo_pag||0)}</td>`,
      `<td>${f2(r.sess||0)}x</td>`,
      `<td>${f2(r.pag||0)}x</td>`,
      `<td>${f2(r.imp_usr||0)}x</td>`,
      `<td>${(r.scroll||0).toFixed(1)}%</td>`,
      `<td style="color:${(r.bounce||0)>P.bounceMax?'var(--danger)':'var(--text)'}">${pct(r.bounce||0)}</td>`,
      `<td>${f0(r.clique_btn||0)}</td>`,
      `<td>${f0(r.clique_int||0)}</td>`,
      `<td>${f0(r.clique_ext||0)}</td>`,
      `<td>${f0(r.clique_tot||0)}</td>`,
      `<td>${f0(r.inativos||0)}</td>`,
      `<td>${pct(r.inativos_pct||0)}</td>`,
      `<td style="color:${(r.push_opt||0)<P.pushOptMin&&(r.push_opt||0)>0?'var(--warn)':'var(--text)'}">${f0(r.push_opt||0)}</td>`,
      `<td>${f0(r.wa_clique||0)}</td>`,
    ].join('')
  },
  resultado: {
    heads:['Data','Investimento','Receita BRL','Resultado/Soma','ROI (%)','Ação Recomendada'],
    row: r => {
      const res=r.resultado||0, roi=r.roi||0;
      const a=r.acao||'—';
      const aCls=a.includes('🔴')?'tag-alert':a.includes('🟡')?'tag-warn':'tag-ok';
      return [
        `<td style="font-family:'DM Mono',monospace;font-size:10px;color:var(--muted)">${da(r)}</td>`,
        `<td>${fR(r.inv||0)}</td>`,
        `<td>${fR(r.recBRL||0)}</td>`,
        `<td style="color:${res>=0?'var(--ok)':'var(--danger)'};font-weight:500">${fR(res)}</td>`,
        `<td style="color:${roi>=0?'var(--ok)':'var(--danger)'}">${(roi*100).toFixed(1)}%</td>`,
        `<td><span class="tag ${aCls}">${a}</span></td>`,
      ].join('');
    }
  }
};

function renderTable() {
  const tab=TABS[currentTab];
  const thead=document.getElementById('tbl-head');
  const tbody=document.getElementById('tbl-body');
  if (!thead||!tbody) return;
  thead.innerHTML='<tr>'+tab.heads.map(h=>`<th>${h}</th>`).join('')+'</tr>';
  if (!currentData.length) { tbody.innerHTML='<tr><td colspan="20" class="empty">Sem dados</td></tr>'; return; }
  tbody.innerHTML='';
  [...currentData].reverse().forEach(r => { tbody.innerHTML+='<tr>'+tab.row(r)+'</tr>'; });
}

function renderAll() { renderKPIs(); renderCharts(); renderResultado(); renderTable(); }

async function atualizarDash() {
  const btn=document.getElementById('btn-refresh');
  const txt=document.getElementById('refresh-txt');
  const upd=document.getElementById('refresh-upd');
  txt.textContent='Atualizando...';
  btn.style.opacity='.6';
  btn.style.pointerEvents='none';
  try {
    const res=await fetch('run_fetch.php');
    const data=await res.json();
    if (data.ok) {
      const siteId=document.getElementById('site-select')?.value||'<?= $site_id_sel ?>';
      const res2=await fetch('cache_'+siteId+'.json?t='+Date.now());
      const cache=await res2.json();
      const newDays=cache.days||[];
      window.ALL.splice(0,ALL.length,...newDays);
      PERIODS[7].data=ALL.slice(-7);
      const mes=new Date().toISOString().slice(0,7);
      PERIODS[31].data=ALL.filter(d=>d.data&&d.data.startsWith(mes));
      PERIODS[1].data=ALL.filter(d=>d.data===new Date().toISOString().slice(0,10));
      PERIODS[2].data=ALL.filter(d=>{ const y=new Date(); y.setDate(y.getDate()-1); return d.data===y.toISOString().slice(0,10); });
      currentData=PERIODS[currentPeriod].data;
      upd.textContent=cache.updated_at||'agora';
      renderAll();
    } else { upd.textContent='erro ao atualizar'; }
  } catch(e) { upd.textContent='erro: '+e.message; }
  txt.textContent='Atualizar dados';
  btn.style.opacity='1';
  btn.style.pointerEvents='auto';
}

function setSite(siteId) {
  const url = new URL(window.location.href);
  url.searchParams.set('site', siteId);
  window.location.href = url.toString();
}

// GA4 status
setTimeout(function() {
  const ga4Days = ALL.filter(d => (d.bounce||0) > 0 || (d.usuarios_tot||0) > 0);
  const el = document.getElementById("ga4-status");
  if (el) { el.textContent = ga4Days.length > 0 ? "● live" : "● pendente"; el.style.color = ga4Days.length > 0 ? "var(--ok)" : "var(--warn)"; }
}, 500);
renderAll();
</script>
</body>
</html>