<?php
session_start();
if (empty($_SESSION['logado'])) { header('Location: index.php'); exit; }

require_once __DIR__ . '/db.php';
$db_r = getDB();
if ($_SESSION['user_role'] === 'admin') {
    $sites_list = $db_r->query("SELECT * FROM sites WHERE ativo=1 ORDER BY nome")->fetchAll(PDO::FETCH_ASSOC);
} else {
    $uid_safe   = (int)$_SESSION['user_id'];
    $sites_list = $db_r->query("SELECT s.* FROM sites s JOIN usuario_sites us ON us.site_id=s.id WHERE s.ativo=1 AND us.usuario_id=$uid_safe ORDER BY s.nome")->fetchAll(PDO::FETCH_ASSOC);
}
$site_id_sel = (int)($_GET['site'] ?? ($sites_list[0]['id'] ?? 1));
$site_sel    = array_values(array_filter($sites_list, fn($s) => $s['id'] === $site_id_sel))[0] ?? ($sites_list[0] ?? ['id' => 1, 'nome' => 'Site']);
$site_id_sel = (int)$site_sel['id'];

$metas_raw   = $db_r->query("SELECT chave, valor FROM metas")->fetchAll(PDO::FETCH_KEY_PAIR);
$cac_meta    = (float)($metas_raw['cac_meta'] ?? 17);
$cache_file  = __DIR__ . "/cache_{$site_id_sel}.json";
$cache       = file_exists($cache_file) ? json_decode(file_get_contents($cache_file), true) : [];
$ranking_all = $cache['ranking_campanhas'] ?? [];
$updated     = $cache['updated_at'] ?? '—';

// Filtro de período
$periodo = $_GET['periodo'] ?? '30';
$order   = $_GET['order']   ?? 'conv';

// Busca insights filtrados por período via cache de dias
$days = $cache['days'] ?? [];
$hoje = date('Y-m-d');

if ($periodo === 'hoje') {
    $desde = $hoje;
} elseif ($periodo === 'ontem') {
    $desde = date('Y-m-d', strtotime('-1 day'));
    $hoje  = $desde;
} elseif ($periodo === 'mes') {
    $desde = date('Y-m-01');
} elseif (is_numeric($periodo)) {
    $desde = date('Y-m-d', strtotime('-' . $periodo . ' days'));
} else {
    $desde = date('Y-m-d', strtotime('-30 days'));
}

// Para o ranking, usa os dados já coletados (periodo completo do cache)
// Filtragem real por período requer nova chamada à API - por ora usa ranking completo
$ranking = $ranking_all;
usort($ranking, function($a, $b) use ($order) {
    if ($order === 'cac') return ($a['cac']??0) <=> ($b['cac']??0); // menor CAC = melhor
    if ($order === 'inv') return ($b['inv']??0) <=> ($a['inv']??0);
    if ($order === 'ctr') return ($b['ctr']??0) <=> ($a['ctr']??0);
    return ($b['conv']??0) <=> ($a['conv']??0); // padrão: mais conversões
});
?><!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Insight UP — Ranking de Campanhas</title>
<link href="https://fonts.googleapis.com/css2?family=DM+Mono:wght@400;500&family=DM+Sans:wght@300;400;500&display=swap" rel="stylesheet">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{--bg:#0c0d0f;--s1:#141518;--s2:#1a1b1f;--bd:rgba(255,255,255,.07);--bd2:rgba(255,255,255,.13);--text:#e8e6e1;--muted:#6b6966;--accent:#E8E6E1;--danger:#ff5f5f;--warn:#FBBF24;--ok:#6fcf8a;--fb:#4c8ef7;--sidebar:220px}
body{min-height:100vh;background:var(--bg);font-family:'DM Sans',sans-serif;color:var(--text);display:flex}
.sidebar{width:var(--sidebar);min-height:100vh;background:var(--s1);border-right:1px solid var(--bd);display:flex;flex-direction:column;position:fixed;top:0;left:0;z-index:100}
.sb-logo{display:flex;align-items:center;gap:10px;padding:1.25rem 1rem;border-bottom:1px solid var(--bd)}
.lm{width:30px;height:30px;background:var(--accent);border-radius:6px;display:flex;align-items:center;justify-content:center;flex-shrink:0}
.sb-brand{font-family:'DM Mono',monospace;font-size:13px;font-weight:500}
.sb-sub{font-size:10px;color:var(--muted)}
.sb-nav{flex:1;padding:.5rem 0}
.sb-link{display:flex;align-items:center;gap:8px;padding:9px 1rem;font-size:13px;color:var(--muted);text-decoration:none;border-radius:5px;margin:1px 6px;transition:all .15s}
.sb-link:hover{background:var(--s2);color:var(--text)}
.sb-link.active{background:rgba(232,230,225,.1);color:var(--accent)}
.sb-footer{padding:.75rem;border-top:1px solid var(--bd)}
.sb-footer a{display:flex;align-items:center;gap:6px;color:var(--muted);text-decoration:none;padding:5px 7px;border-radius:5px;font-size:12px}
.sb-footer a:hover{color:var(--danger)}
.main{margin-left:var(--sidebar);flex:1;min-width:0}
.topbar{display:flex;align-items:center;justify-content:space-between;padding:1rem 1.5rem;border-bottom:1px solid var(--bd);background:rgba(12,13,15,.95);backdrop-filter:blur(12px);flex-wrap:wrap;gap:8px}
.page-title{font-size:14px;font-weight:500}
.page-sub{font-size:11px;color:var(--muted);margin-top:1px}
.content{padding:1.5rem}
.sort-bar{display:flex;align-items:center;gap:8px;margin-bottom:1.25rem;flex-wrap:wrap}
.sort-lbl{font-size:11px;color:var(--muted);font-family:'DM Mono',monospace}
.sbtn{padding:5px 12px;border-radius:5px;font-size:11px;cursor:pointer;font-family:'DM Sans',sans-serif;border:1px solid var(--bd);background:transparent;color:var(--muted);text-decoration:none;transition:all .15s}
.sbtn:hover{border-color:var(--bd2);color:var(--text)}
.sbtn.active{background:rgba(232,230,225,.1);border-color:rgba(232,230,225,.3);color:var(--accent)}
.tbl-card{background:var(--s1);border:1px solid var(--bd);border-radius:10px;overflow:hidden}
.tbl-head-bar{padding:.85rem 1rem;border-bottom:1px solid var(--bd);display:flex;align-items:center;justify-content:space-between}
.tbl-title{font-size:11px;font-family:'DM Mono',monospace;color:var(--muted);text-transform:uppercase;letter-spacing:.06em}
.tbl-wrap{overflow-x:auto}
table{width:100%;border-collapse:collapse;font-size:12px;min-width:800px}
thead th{padding:8px 12px;text-align:left;font-size:10px;font-family:'DM Mono',monospace;color:var(--muted);border-bottom:1px solid var(--bd);font-weight:400;text-transform:uppercase;white-space:nowrap}
tbody td{padding:10px 12px;border-bottom:1px solid rgba(255,255,255,.03);white-space:nowrap}
tbody tr:last-child td{border-bottom:none}
tbody tr:hover td{background:var(--s2)}
.rank-num{font-family:'DM Mono',monospace;font-size:11px;color:var(--muted);width:30px}
.rank-1{color:var(--accent)}
.rank-2{color:#a0a0a0}
.rank-3{color:#cd7f32}
.camp-name{max-width:280px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;font-size:12px}
.tag{font-size:10px;font-family:'DM Mono',monospace;padding:2px 7px;border-radius:4px}
.tag-ok{background:rgba(111,207,138,.1);color:var(--ok)}
.tag-warn{background:rgba(232,230,225,.1);color:var(--warn)}
.tag-alert{background:rgba(255,95,95,.1);color:var(--danger)}
.bar-wrap{display:flex;align-items:center;gap:6px}
.bar{height:4px;border-radius:2px;background:var(--bd);flex:1;min-width:40px}
.bar-fill{height:4px;border-radius:2px}
.empty{text-align:center;padding:3rem;color:var(--muted);font-size:12px}
</style>
</head>
<body>
<aside class="sidebar">
  <div class="sb-logo">
    <div class="lm"><svg width="16" height="16" viewBox="0 0 20 20" fill="none"><path d="M10 2a5 5 0 0 0-2.5 9.33V13h5v-1.67A5 5 0 0 0 10 2z" fill="#0c0d0f"/><rect x="7.5" y="14" width="5" height="1.1" rx=".55" fill="#0c0d0f"/><rect x="8.1" y="15.7" width="3.8" height="1.1" rx=".55" fill="#0c0d0f"/><rect x="9" y="17.4" width="2" height=".9" rx=".45" fill="#0c0d0f"/></svg></div>
    <div><div class="sb-brand">Insight UP</div><div class="sb-sub">Performance</div></div>
  </div>
  <nav class="sb-nav">
    <a class="sb-link" href="dashboard.php">📊 Dashboard</a>
    <a class="sb-link active" href="ranking.php">🏆 Ranking</a>
    <?php if (($_SESSION['user_role']??'') === 'admin'): ?>
    <a class="sb-link" href="admin.php">⚙️ Configurações</a>
    <?php endif; ?>
  </nav>
  <div class="sb-footer"><a href="logout.php">↩ Sair</a></div>
</aside>

<main class="main">
  <div class="topbar">
    <div>
      <div class="page-title">🏆 Ranking de Campanhas</div>
      <div class="page-sub">Facebook Ads · atualizado <?= $updated ?></div>
    </div>
    <div style="display:flex;align-items:center;gap:8px">
      <?php if (count($sites_list) > 1): ?>
      <select onchange="window.location.href='?site='+this.value" style="padding:5px 10px;background:var(--s1);border:1px solid var(--bd);border-radius:5px;color:var(--text);font-size:11px;cursor:pointer;outline:none">
        <?php foreach($sites_list as $sl): ?>
        <option value="<?= $sl['id'] ?>" <?= $sl['id'] === $site_id_sel ? 'selected' : '' ?>><?= htmlspecialchars($sl['nome']) ?></option>
        <?php endforeach; ?>
      </select>
      <?php endif; ?>
      <span style="font-size:11px;color:var(--muted)" id="camp-count"><?= count($ranking_all) ?> campanhas</span>
    </div>
  </div>

  <div class="content">
    <div class="sort-bar">
      <span class="sort-lbl">Período:</span>
      <a class="sbtn <?= $periodo==='hoje'?'active':'' ?>" href="?periodo=hoje&order=<?= $order ?>">Hoje</a>
      <a class="sbtn <?= $periodo==='ontem'?'active':'' ?>" href="?periodo=ontem&order=<?= $order ?>">Ontem</a>
      <a class="sbtn <?= $periodo==='7'?'active':'' ?>" href="?periodo=7&order=<?= $order ?>">7 dias</a>
      <a class="sbtn <?= $periodo==='mes'?'active':'' ?>" href="?periodo=mes&order=<?= $order ?>">Mês atual</a>
      <a class="sbtn <?= $periodo==='30'?'active':'' ?>" href="?periodo=30&order=<?= $order ?>">30 dias</a>
      <a class="sbtn <?= $periodo==='90'?'active':'' ?>" href="?periodo=90&order=<?= $order ?>">90 dias</a>
      <a class="sbtn <?= $periodo==='365'?'active':'' ?>" href="?periodo=365&order=<?= $order ?>">1 ano</a>
      <a class="sbtn <?= $periodo==='730'?'active':'' ?>" href="?periodo=730&order=<?= $order ?>">2 anos</a>
    </div>
    <div class="sort-bar">
      <span class="sort-lbl">Ordenar por:</span>
      <a class="sbtn <?= $order==='conv'?'active':'' ?>" href="?order=conv">Conversões</a>
      <a class="sbtn <?= $order==='cac'?'active':'' ?>" href="?order=cac">Menor CAC</a>
      <a class="sbtn <?= $order==='inv'?'active':'' ?>" href="?order=inv">Investimento</a>
      <a class="sbtn <?= $order==='ctr'?'active':'' ?>" href="?order=ctr">CTR</a>
    </div>

    <div class="tbl-card">
      <div class="tbl-head-bar">
        <span class="tbl-title" id="tbl-titulo">Campanhas · período completo</span>
        <span style="font-size:11px;color:var(--muted)" id="periodo-label">Últimos 30 dias</span>
      </div>
      <div class="tbl-wrap">
        <table>
          <thead>
            <tr>
              <th>#</th>
              <th>Campanha</th>
              <th>Conta</th>
              <th>Invest. (R$)</th>
              <th>Conv.</th>
              <th>CAC (R$)</th>
              <th>CTR (%)</th>
              <th>CPC (R$)</th>
              <th>CPM (R$)</th>
              <th>Cliques</th>
              <th>Status</th>
            </tr>
          </thead>
          <tbody id="tbl-body"><tr><td colspan="11" style="text-align:center;padding:2rem;color:var(--muted)">Carregando...</td></tr></tbody>
        </table>
      </div>
    </div>
  </div>
</main>

<script>
const CAC_META = <?= $cac_meta ?>;
const SITE_ID  = <?= $site_id_sel ?>;

async function carregarRanking(periodo, order) {
  document.getElementById("tbl-body").innerHTML = "<tr><td colspan='11' style='text-align:center;padding:2rem;color:var(--muted)'>Carregando...</td></tr>";

  try {
    const res  = await fetch(`ranking_ajax.php?periodo=${periodo}&order=${order}&site=${SITE_ID}`);
    const data = await res.json();
    renderTabela(data.data || [], order);
    const lbl = periodo==="mes"?"Mês atual":periodo==="hoje"?"Hoje":periodo==="ontem"?"Ontem":"Últimos "+periodo+" dias";
    document.getElementById("tbl-titulo").textContent = "Campanhas · " + lbl;
    document.getElementById("periodo-label").textContent = lbl;
  } catch(e) {
    document.getElementById("tbl-body").innerHTML = "<tr><td colspan='11' style='text-align:center;padding:2rem;color:var(--danger)'>Erro ao carregar dados</td></tr>";
  }
}

function renderTabela(ranking, order) {
  if (!ranking.length) {
    document.getElementById("tbl-body").innerHTML = "<tr><td colspan='11' style='text-align:center;padding:2rem;color:var(--muted)'>Nenhuma campanha encontrada</td></tr>";
    return;
  }

  // Ordena
  if (order === "cac") ranking.sort((a,b) => (a.cac||0) - (b.cac||0));
  else if (order === "inv") ranking.sort((a,b) => (b.inv||0) - (a.inv||0));
  else if (order === "ctr") ranking.sort((a,b) => (b.ctr||0) - (a.ctr||0));
  else ranking.sort((a,b) => (b.conv||0) - (a.conv||0));

  const maxConv = Math.max(...ranking.map(r => r.conv||0), 1);
  const maxInv  = Math.max(...ranking.map(r => r.inv||0), 1);

  document.getElementById("tbl-body").innerHTML = ranking.map((c, i) => {
    const rankCls = i===0?"rank-1":i===1?"rank-2":i===2?"rank-3":"";
    const cacCls  = c.cac===0?"tag-ok":c.cac<=CAC_META?"tag-ok":c.cac<=CAC_META*1.5?"tag-warn":"tag-alert";
    const convPct = Math.round((c.conv/maxConv)*100);
    const invPct  = Math.round((c.inv/maxInv)*100);
    const ctrPct  = ((c.ctr||0)*100).toFixed(2);
    const cacStr  = c.cac > 0 ? "R$ " + c.cac.toFixed(2).replace(".",",") : "—";
    const invStr  = "R$ " + (c.inv||0).toLocaleString("pt-BR",{minimumFractionDigits:2});
    const cpcStr  = c.cpc > 0 ? "R$ " + c.cpc.toFixed(2).replace(".",",") : "—";
    const cpmStr  = c.cpm > 0 ? "R$ " + c.cpm.toFixed(2).replace(".",",") : "—";
    const statusCls = c.inv > 0 ? "tag-ok" : "tag-warn";
    const statusTxt = c.inv > 0 ? "ativa" : "pausada";
    const nome = c.nome || "—";
    const conta = (c.account || "—").slice(0,20);

    return `<tr>
      <td class="rank-num ${rankCls}">${i+1}</td>
      <td><div class="camp-name" title="${nome}">${nome}</div></td>
      <td style="font-size:10px;color:var(--muted)">${conta}</td>
      <td><div class="bar-wrap"><span>${invStr}</span><div class="bar"><div class="bar-fill" style="width:${invPct}%;background:var(--fb)"></div></div></div></td>
      <td><div class="bar-wrap"><span style="font-weight:500">${c.conv||0}</span><div class="bar"><div class="bar-fill" style="width:${convPct}%;background:var(--ok)"></div></div></div></td>
      <td><span class="tag ${cacCls}">${cacStr}</span></td>
      <td>${ctrPct}%</td>
      <td>${cpcStr}</td>
      <td>${cpmStr}</td>
      <td>${(c.clq||0).toLocaleString("pt-BR")}</td>
      <td><span class="tag ${statusCls}">${statusTxt}</span></td>
    </tr>`;
  }).join("");
}

let currentPeriodo = "30";
let currentOrder   = "conv";

function setPeriodo(p) {
  currentPeriodo = p;
  document.querySelectorAll(".pbtn-periodo").forEach(b => b.classList.toggle("active", b.dataset.p === p));
  const lbl = p==="mes"?"Mês atual":p==="hoje"?"Hoje":p==="ontem"?"Ontem":"Últimos "+p+" dias";
  document.getElementById("tbl-titulo").textContent = "Campanhas · " + lbl;
  document.getElementById("periodo-label").textContent = lbl;
  carregarRanking(p, currentOrder);
}

function setOrder(o) {
  currentOrder = o;
  document.querySelectorAll(".pbtn-order").forEach(b => b.classList.toggle("active", b.dataset.o === o));
  carregarRanking(currentPeriodo, o);
}

// Carrega inicial
window.addEventListener("load", function() { setPeriodo("30"); });
</script>
</body>
</html>
<?php
// Este bloco não será executado - apenas referência
// A filtragem real por período é feita via chamada dinâmica
