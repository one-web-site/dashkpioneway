<?php
session_start();
if (empty($_SESSION['logado'])) { header('Location: index.php'); exit; }
require_once __DIR__ . '/db.php';
$db = getDB();

$to   = $_GET['to']   ?? date('Y-m-d');
$from = $_GET['from'] ?? date('Y-m-d', strtotime('-7 day'));
if ($from > $to) { [$from,$to] = [$to,$from]; }

$metas = $db->query("SELECT chave,valor FROM metas")->fetchAll(PDO::FETCH_KEY_PAIR);
$USD = (float)($metas['usd_brl'] ?? 4.90);

$st = $db->prepare("SELECT ad_id, MAX(ad_name) ad_name,
   SUM(spend) spend, SUM(leads) leads, SUM(fb_results) fb_results,
   SUM(gam_rev_micros) rev, SUM(gam_impr) impr, SUM(gam_clicks) clk
 FROM roas_metricas WHERE data BETWEEN ? AND ?
 GROUP BY ad_id HAVING spend>0 OR rev>0 OR leads>0
 ORDER BY rev DESC LIMIT 2000");
$st->execute([$from,$to]);
$rows = $st->fetchAll(PDO::FETCH_ASSOC);

$T = ['spend'=>0,'leads'=>0,'rev'=>0,'impr'=>0,'clk'=>0,'fb_results'=>0];
foreach ($rows as $r) foreach ($T as $k=>$_) $T[$k]+= $r[$k];

function n($v){ return number_format($v,0,',','.'); }
function brl($v){ return 'R$ '.number_format($v,2,',','.'); }
function usd($v){ return '$'.number_format($v,2,',','.'); }
function roas($rev_brl,$spend){ return $spend>0 ? $rev_brl/$spend : null; }
$rev_brl_tot = ($T['rev']/1e6)*$USD;
$roas_geral = roas($rev_brl_tot,$T['spend']);
$cpl_geral  = $T['leads']>0 ? $T['spend']/$T['leads'] : null;
?>
<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Insight UP — ROAS por criativo</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=DM+Mono:wght@400;500&family=DM+Sans:wght@300;400;500&display=swap" rel="stylesheet">
<style>
:root{--bg:#0c0d0f;--s1:#141518;--s2:#1a1b1f;--text:#e8e6e1;--muted:#6b6966;--bd:#242528;--bd2:#34353a;--accent:#c8f135;--danger:#ff5f5f;--warn:#f5a623;--ok:#6fcf8a;--gam:#7b9fff;}
*{box-sizing:border-box;margin:0;padding:0}body{background:var(--bg);font-family:'DM Sans',sans-serif;color:var(--text);padding:24px;font-size:13px}
a{color:inherit}.head{display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px;margin-bottom:18px}
.title{font-size:18px;font-weight:500}.title small{display:block;font-size:11px;color:var(--muted);margin-top:2px;font-family:'DM Mono',monospace}
.back{font-size:12px;color:var(--muted);text-decoration:none;border:1px solid var(--bd);padding:6px 12px;border-radius:6px}.back:hover{border-color:var(--bd2);color:var(--text)}
.filters{display:flex;gap:10px;flex-wrap:wrap;align-items:center;margin-bottom:18px;background:var(--s1);padding:12px;border-radius:10px;border:1px solid var(--bd)}
.filters form{display:flex;gap:10px;flex-wrap:wrap;align-items:center}
.date-input{font-size:12px;padding:6px 10px;border-radius:6px;background:var(--s2);border:1px solid var(--bd);color:var(--text);font-family:'DM Sans',sans-serif}
.btn{padding:6px 14px;background:var(--accent);border:none;border-radius:6px;color:#0c0d0f;font-weight:500;cursor:pointer;font-size:12px}
.chip{font-size:11px;color:var(--muted);text-decoration:none;border:1px solid var(--bd);padding:5px 10px;border-radius:20px}.chip:hover{border-color:var(--bd2);color:var(--text)}
.kpis{display:grid;grid-template-columns:repeat(auto-fit,minmax(120px,1fr));gap:10px;margin-bottom:18px}
.kpi{background:var(--s1);border:1px solid var(--bd);border-radius:10px;padding:12px 14px}.kpi-l{font-size:10px;color:var(--muted);font-family:'DM Mono',monospace;text-transform:uppercase}.kpi-v{font-size:18px;font-weight:500;margin-top:4px}
.tablewrap{background:var(--s1);border:1px solid var(--bd);border-radius:10px;overflow:auto}
table{width:100%;border-collapse:collapse;font-size:12px}th,td{padding:9px 12px;text-align:right;white-space:nowrap;border-bottom:1px solid var(--bd)}
th{position:sticky;top:0;background:var(--s2);color:var(--muted);font-weight:500;font-size:10px;text-transform:uppercase;cursor:pointer;user-select:none}
th:first-child,td:first-child{text-align:left;min-width:230px;position:sticky;left:0;background:var(--s1)}th:first-child{background:var(--s2)}
tr:hover td{background:var(--s2)}.muted{color:var(--muted);font-size:10px}.good{color:var(--ok)}.bad{color:var(--danger)}.warnc{color:var(--warn)}
.badge{font-size:9px;padding:1px 6px;border-radius:10px;font-family:'DM Mono',monospace}.b-full{background:#0f2e2a;color:#6fcf8a}.b-spend{background:#3a2a1d;color:#f5a623}.b-rev{background:#1d2a3a;color:#7b9fff}
.empty{padding:40px;text-align:center;color:var(--muted)}
</style></head><body>
<div class="head"><div class="title">🎯 ROAS por criativo (ad_id) <small>gasto FB (CA02) × receita GAM (utm_content) × leads do chatbot · USD→BRL @ <?= number_format($USD,2,',','.') ?></small></div><a class="back" href="dashboard.php">← Dashboard</a></div>
<div class="filters"><form method="get">
  <input type="date" class="date-input" name="from" value="<?= htmlspecialchars($from) ?>"><span class="muted">até</span><input type="date" class="date-input" name="to" value="<?= htmlspecialchars($to) ?>">
  <button class="btn" type="submit">Aplicar</button></form>
  <a class="chip" href="?from=<?= date('Y-m-d') ?>&to=<?= date('Y-m-d') ?>">Hoje</a>
  <a class="chip" href="?from=<?= date('Y-m-d',strtotime('-7 day')) ?>&to=<?= date('Y-m-d') ?>">7 dias</a>
  <a class="chip" href="?from=<?= date('Y-m-d',strtotime('-30 day')) ?>&to=<?= date('Y-m-d') ?>">30 dias</a>
</div>
<div class="kpis">
  <div class="kpi"><div class="kpi-l">Anúncios</div><div class="kpi-v"><?= n(count($rows)) ?></div></div>
  <div class="kpi"><div class="kpi-l">Gasto FB</div><div class="kpi-v"><?= brl($T['spend']) ?></div></div>
  <div class="kpi"><div class="kpi-l">Leads</div><div class="kpi-v"><?= n($T['leads']) ?></div></div>
  <div class="kpi"><div class="kpi-l">CPL</div><div class="kpi-v"><?= $cpl_geral!==null?brl($cpl_geral):'—' ?></div></div>
  <div class="kpi"><div class="kpi-l">Receita GAM</div><div class="kpi-v"><?= brl($rev_brl_tot) ?></div><div class="muted"><?= usd($T['rev']/1e6) ?></div></div>
  <div class="kpi"><div class="kpi-l">ROAS geral</div><div class="kpi-v <?= $roas_geral===null?'':($roas_geral>=1?'good':'bad') ?>"><?= $roas_geral!==null?number_format($roas_geral,2,',','.').'x':'—' ?></div></div>
</div>
<div class="tablewrap">
<?php if(!$rows): ?><div class="empty">Sem dados no período.</div><?php else: ?>
<table id="tbl"><thead><tr>
  <th data-t="s">Anúncio (ad_id)</th><th data-t="n">Status</th><th data-t="n">Gasto</th><th data-t="n">Leads</th><th data-t="n">CPL</th>
  <th data-t="n">Impr GAM</th><th data-t="n">Receita</th><th data-t="n">ROAS</th>
</tr></thead><tbody>
<?php foreach($rows as $r):
  $rev_brl=($r['rev']/1e6)*$USD; $ro=roas($rev_brl,$r['spend']); $cpl=$r['leads']>0?$r['spend']/$r['leads']:null;
  $full=$r['spend']>0 && $r['rev']>0; $cls=$full?'b-full':($r['spend']>0?'b-spend':'b-rev'); $lbl=$full?'completo':($r['spend']>0?'só gasto':'só receita');
  $nm=$r['ad_name'] ?: ('ad '.$r['ad_id']);
?>
<tr>
  <td><strong><?= htmlspecialchars(mb_substr($nm,0,34)) ?></strong><div class="muted"><?= htmlspecialchars($r['ad_id']) ?></div></td>
  <td data-v="<?= $full?2:($r['spend']>0?1:0) ?>"><span class="badge <?= $cls ?>"><?= $lbl ?></span></td>
  <td data-v="<?= $r['spend'] ?>"><?= brl($r['spend']) ?></td>
  <td data-v="<?= $r['leads'] ?>"><?= n($r['leads']) ?></td>
  <td data-v="<?= $cpl??-1 ?>"><?= $cpl!==null?brl($cpl):'—' ?></td>
  <td data-v="<?= $r['impr'] ?>"><?= n($r['impr']) ?></td>
  <td data-v="<?= $rev_brl ?>"><?= brl($rev_brl) ?><div class="muted"><?= usd($r['rev']/1e6) ?></div></td>
  <td data-v="<?= $ro??-1 ?>" class="<?= $ro===null?'':($ro>=1?'good':'bad') ?>"><?= $ro!==null?number_format($ro,2,',','.').'x':'—' ?></td>
</tr>
<?php endforeach; ?>
</tbody></table><?php endif; ?>
</div>
<p class="muted" style="margin-top:12px">ROAS = receita GAM (USD→BRL) ÷ gasto FB. <b>completo</b> = tem gasto e receita · <b>só gasto</b> = anúncio rodando sem receita ainda · <b>só receita</b> = tráfego legado (BM antiga, sem gasto disponível). Clique nos cabeçalhos pra ordenar.</p>
<script>document.querySelectorAll('#tbl th').forEach((th,i)=>{th.addEventListener('click',()=>{const tb=document.querySelector('#tbl tbody'),rows=[...tb.rows],num=th.dataset.t==='n',asc=th.dataset.asc==='1';th.dataset.asc=asc?'0':'1';rows.sort((a,b)=>{let x=a.cells[i],y=b.cells[i];if(num){x=parseFloat(x.dataset.v||0);y=parseFloat(y.dataset.v||0);return asc?x-y:y-x;}x=x.innerText.toLowerCase();y=y.innerText.toLowerCase();return asc?x.localeCompare(y):y.localeCompare(x);});rows.forEach(r=>tb.appendChild(r));});});</script>
</body></html>
