<?php
session_start();
if (empty($_SESSION['logado'])) { header('Location: index.php'); exit; }
require_once __DIR__ . '/db.php';
$db = getDB();

// período
$to   = $_GET['to']   ?? date('Y-m-d', strtotime('-1 day'));
$from = $_GET['from'] ?? date('Y-m-d', strtotime('-7 day'));
if ($from > $to) { [$from, $to] = [$to, $from]; }
$site = $_GET['site'] ?? 'todos';
$sites_validos = ['todos', 'news', 'blog', 'jitviral'];
if (!in_array($site, $sites_validos, true)) $site = 'todos';

$dominios = ['news' => 'news.jitviral.xyz', 'blog' => 'blog.jitviral.xyz', 'jitviral' => 'jitviral.xyz'];

$where = "m.data BETWEEN ? AND ?";
$params = [$from, $to];
if ($site !== 'todos') { $where .= " AND m.site = ?"; $params[] = $site; }

$sql = "SELECT m.site, m.post_id,
          SUM(m.impressoes) imp, SUM(m.unfilled) unf, SUM(m.clicks) clk,
          SUM(m.revenue_micros) rev, SUM(m.adx_impr) aimp,
          SUM(m.viewable_impr) vimp, SUM(m.measurable_impr) mimp, SUM(m.code_served) cod,
          s.slug, s.url, s.titulo
        FROM gam_post_metricas m
        LEFT JOIN gam_post_slugs s ON s.site=m.site AND s.post_id=m.post_id
        WHERE $where
        GROUP BY m.site, m.post_id
        HAVING imp > 0 OR clk > 0
        ORDER BY imp DESC
        LIMIT 2000";
$st = $db->prepare($sql); $st->execute($params); $rows = $st->fetchAll(PDO::FETCH_ASSOC);

// totais
$T = ['imp'=>0,'unf'=>0,'clk'=>0,'rev'=>0,'aimp'=>0,'vimp'=>0,'mimp'=>0];
foreach ($rows as $r) foreach (['imp','unf','clk','rev','aimp','vimp','mimp'] as $k) $T[$k] += $r[$k];

function ecpm($rev,$imp){ return $imp>0 ? ($rev/1e6)/$imp*1000 : 0; }
function ctr($clk,$imp){ return $imp>0 ? $clk/$imp : 0; }
function cpc($rev,$clk){ return $clk>0 ? ($rev/1e6)/$clk : 0; }
function viewp($v,$m){ return $m>0 ? $v/$m : 0; }
function dropoff($imp,$unf){ $t=$imp+$unf; return $t>0 ? $unf/$t : 0; }
function n($v){ return number_format($v,0,',','.'); }
function pct($v){ return number_format($v*100,2,',','.').'%'; }
function usd($v){ return '$'.number_format($v,2,',','.'); }
function usd4($v){ return '$'.number_format($v,4,',','.'); }
$atualizado = $db->query("SELECT MAX(atualizado_em) FROM gam_post_slugs")->fetchColumn();
?>
<!doctype html><html lang="pt-BR"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Insight UP — Métricas por URL</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=DM+Mono:wght@400;500&family=DM+Sans:wght@300;400;500&display=swap" rel="stylesheet">
<style>
:root{--bg:#0c0d0f;--s1:#141518;--s2:#1a1b1f;--text:#e8e6e1;--muted:#6b6966;--dim:#3a3835;
--bd:#242528;--bd2:#34353a;--accent:#c8f135;--danger:#ff5f5f;--warn:#f5a623;--ok:#6fcf8a;--gam:#7b9fff;}
*{box-sizing:border-box;margin:0;padding:0}
body{background:var(--bg);font-family:'DM Sans',sans-serif;color:var(--text);padding:24px;font-size:13px}
a{color:inherit}
.head{display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px;margin-bottom:18px}
.title{font-size:18px;font-weight:500}
.title small{display:block;font-size:11px;color:var(--muted);margin-top:2px;font-family:'DM Mono',monospace}
.back{font-size:12px;color:var(--muted);text-decoration:none;border:1px solid var(--bd);padding:6px 12px;border-radius:6px}
.back:hover{border-color:var(--bd2);color:var(--text)}
.filters{display:flex;gap:10px;flex-wrap:wrap;align-items:center;margin-bottom:18px;background:var(--s1);padding:12px;border-radius:10px;border:1px solid var(--bd)}
.filters form{display:flex;gap:10px;flex-wrap:wrap;align-items:center}
.date-input,select{font-size:12px;padding:6px 10px;border-radius:6px;background:var(--s2);border:1px solid var(--bd);color:var(--text);font-family:'DM Sans',sans-serif}
.btn{padding:6px 14px;background:var(--accent);border:none;border-radius:6px;color:#0c0d0f;font-weight:500;cursor:pointer;font-size:12px}
.chip{font-size:11px;color:var(--muted);text-decoration:none;border:1px solid var(--bd);padding:5px 10px;border-radius:20px}
.chip:hover{border-color:var(--bd2);color:var(--text)}
.kpis{display:grid;grid-template-columns:repeat(auto-fit,minmax(120px,1fr));gap:10px;margin-bottom:18px}
.kpi{background:var(--s1);border:1px solid var(--bd);border-radius:10px;padding:12px 14px}
.kpi-l{font-size:10px;color:var(--muted);font-family:'DM Mono',monospace;text-transform:uppercase;letter-spacing:.05em}
.kpi-v{font-size:18px;font-weight:500;margin-top:4px}
.tablewrap{background:var(--s1);border:1px solid var(--bd);border-radius:10px;overflow:auto}
table{width:100%;border-collapse:collapse;font-size:12px}
th,td{padding:9px 12px;text-align:right;white-space:nowrap;border-bottom:1px solid var(--bd)}
th{position:sticky;top:0;background:var(--s2);color:var(--muted);font-weight:500;font-size:10px;text-transform:uppercase;letter-spacing:.05em;cursor:pointer;user-select:none}
th:first-child,td:first-child{text-align:left;white-space:normal;min-width:280px;position:sticky;left:0;background:var(--s1)}
th:first-child{background:var(--s2)}
tr:hover td{background:var(--s2)}
.url a{color:var(--text);text-decoration:none}
.url a:hover{color:var(--accent);text-decoration:underline}
.badge{font-size:9px;padding:1px 6px;border-radius:10px;margin-right:6px;font-family:'DM Mono',monospace;vertical-align:middle}
.b-news{background:#2a1d3a;color:#c39bff}.b-blog{background:#0f2e2a;color:#6fcf8a}.b-jitviral{background:#1d2a3a;color:#7b9fff}
.muted{color:var(--muted);font-size:10px}
.good{color:var(--ok)}.bad{color:var(--danger)}.warnc{color:var(--warn)}
.empty{padding:40px;text-align:center;color:var(--muted)}
</style></head><body>

<div class="head">
  <div class="title">📑 Métricas por URL <small>GAM × WordPress (chave id_post_wp) — atualizado <?= $atualizado ? date('d/m H:i', strtotime($atualizado)) : '—' ?></small></div>
  <a class="back" href="dashboard.php">← Dashboard</a>
</div>

<div class="filters">
  <form method="get">
    <input type="date" class="date-input" name="from" value="<?= htmlspecialchars($from) ?>">
    <span class="muted">até</span>
    <input type="date" class="date-input" name="to" value="<?= htmlspecialchars($to) ?>">
    <select name="site">
      <option value="todos" <?= $site==='todos'?'selected':'' ?>>Todos os sites</option>
      <option value="news" <?= $site==='news'?'selected':'' ?>>news.jitviral.xyz</option>
      <option value="blog" <?= $site==='blog'?'selected':'' ?>>blog.jitviral.xyz</option>
      <option value="jitviral" <?= $site==='jitviral'?'selected':'' ?>>jitviral.xyz</option>
    </select>
    <button class="btn" type="submit">Aplicar</button>
  </form>
  <a class="chip" href="?from=<?= date('Y-m-d',strtotime('-1 day')) ?>&to=<?= date('Y-m-d',strtotime('-1 day')) ?>&site=<?= $site ?>">Ontem</a>
  <a class="chip" href="?from=<?= date('Y-m-d',strtotime('-7 day')) ?>&to=<?= date('Y-m-d',strtotime('-1 day')) ?>&site=<?= $site ?>">7 dias</a>
  <a class="chip" href="?from=<?= date('Y-m-d',strtotime('-30 day')) ?>&to=<?= date('Y-m-d',strtotime('-1 day')) ?>&site=<?= $site ?>">30 dias</a>
</div>

<div class="kpis">
  <div class="kpi"><div class="kpi-l">URLs</div><div class="kpi-v"><?= n(count($rows)) ?></div></div>
  <div class="kpi"><div class="kpi-l">Impressões</div><div class="kpi-v"><?= n($T['imp']) ?></div></div>
  <div class="kpi"><div class="kpi-l">Não preench.</div><div class="kpi-v"><?= n($T['unf']) ?></div></div>
  <div class="kpi"><div class="kpi-l">Drop off</div><div class="kpi-v"><?= pct(dropoff($T['imp'],$T['unf'])) ?></div></div>
  <div class="kpi"><div class="kpi-l">eCPM méd</div><div class="kpi-v"><?= usd(ecpm($T['rev'],$T['imp'])) ?></div></div>
  <div class="kpi"><div class="kpi-l">CTR méd</div><div class="kpi-v"><?= pct(ctr($T['clk'],$T['aimp'] ?: $T['imp'])) ?></div></div>
  <div class="kpi"><div class="kpi-l">Cliques</div><div class="kpi-v"><?= n($T['clk']) ?></div></div>
  <div class="kpi"><div class="kpi-l">% Visível</div><div class="kpi-v"><?= pct(viewp($T['vimp'],$T['mimp'])) ?></div></div>
  <div class="kpi"><div class="kpi-l">Receita</div><div class="kpi-v"><?= usd($T['rev']/1e6) ?></div></div>
</div>

<div class="tablewrap">
<?php if (!$rows): ?>
  <div class="empty">Sem dados no período. Rode <code>fetch_posts.php</code> ou ajuste as datas.</div>
<?php else: ?>
<table id="tbl">
<thead><tr>
  <th data-t="s">URL</th>
  <th data-t="n">Impr.</th>
  <th data-t="n">Não pre.</th>
  <th data-t="n">Drop off</th>
  <th data-t="n">eCPM</th>
  <th data-t="n">CTR</th>
  <th data-t="n">CPC</th>
  <th data-t="n">Cliques</th>
  <th data-t="n">% Visív.</th>
  <th data-t="n">Receita</th>
</tr></thead><tbody>
<?php foreach ($rows as $r):
  $do = dropoff($r['imp'],$r['unf']); $vp = viewp($r['vimp'],$r['mimp']);
  $url = $r['url'] ?: ('https://'.($dominios[$r['site']] ?? 'jitviral.xyz').'/?p='.$r['post_id']);
  $titulo = $r['titulo'] ?: ('post '.$r['post_id']);
  $slug = $r['slug'] ?: ('#'.$r['post_id']);
?>
<tr>
  <td class="url"><span class="badge b-<?= $r['site'] ?>"><?= $r['site'] ?></span><a href="<?= htmlspecialchars($url) ?>" target="_blank" title="<?= htmlspecialchars($titulo) ?>"><?= htmlspecialchars($slug) ?></a><div class="muted">id <?= (int)$r['post_id'] ?> · <?= htmlspecialchars(mb_substr($titulo,0,60)) ?></div></td>
  <td data-v="<?= $r['imp'] ?>"><?= n($r['imp']) ?></td>
  <td data-v="<?= $r['unf'] ?>"><?= n($r['unf']) ?></td>
  <td data-v="<?= $do ?>" class="<?= $do>0.5?'bad':($do>0.25?'warnc':'') ?>"><?= pct($do) ?></td>
  <td data-v="<?= ecpm($r['rev'],$r['imp']) ?>"><?= usd(ecpm($r['rev'],$r['imp'])) ?></td>
  <td data-v="<?= ctr($r['clk'],$r['aimp']?:$r['imp']) ?>"><?= pct(ctr($r['clk'],$r['aimp']?:$r['imp'])) ?></td>
  <td data-v="<?= cpc($r['rev'],$r['clk']) ?>"><?= usd4(cpc($r['rev'],$r['clk'])) ?></td>
  <td data-v="<?= $r['clk'] ?>"><?= n($r['clk']) ?></td>
  <td data-v="<?= $vp ?>" class="<?= $vp>=0.7?'good':($vp<0.4?'bad':'') ?>"><?= pct($vp) ?></td>
  <td data-v="<?= $r['rev'] ?>"><?= usd($r['rev']/1e6) ?></td>
</tr>
<?php endforeach; ?>
</tbody></table>
<?php endif; ?>
</div>

<p class="muted" style="margin-top:12px">Drop off = % do inventário não preenchido (unfilled ÷ requisições). eCPM/CPC/Receita em USD (AdX). % Visível = Active View. Clique nos cabeçalhos pra ordenar.</p>

<script>
document.querySelectorAll('#tbl th').forEach((th,i)=>{th.addEventListener('click',()=>{
  const tb=document.querySelector('#tbl tbody'), rows=[...tb.rows], num=th.dataset.t==='n';
  const asc=th.dataset.asc==='1'; th.dataset.asc=asc?'0':'1';
  rows.sort((a,b)=>{let x=a.cells[i],y=b.cells[i];
    if(num){x=parseFloat(x.dataset.v||0);y=parseFloat(y.dataset.v||0);return asc?x-y:y-x;}
    x=x.innerText.toLowerCase();y=y.innerText.toLowerCase();return asc?x.localeCompare(y):y.localeCompare(x);});
  rows.forEach(r=>tb.appendChild(r));
});});
</script>
</body></html>
