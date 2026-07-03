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

$st = $db->prepare("SELECT src, SUM(impressoes) imp, SUM(clicks) clk, SUM(revenue_micros) rev, SUM(adx_impr) aimp
  FROM broadcast_metricas WHERE data BETWEEN ? AND ? GROUP BY src");
$st->execute([$from,$to]);
$rows = $st->fetchAll(PDO::FETCH_ASSOC);

// mapa broad_bcNN -> nome do template (banco do chatbot, 3307)
$nomes = [];
try {
    $cb = new PDO('mysql:host=127.0.0.1;port=3307;dbname=insightchat;charset=utf8mb4','insightchat','3c433e585087f7d1d62448e08e1c8b964f812cf0');
    foreach ($cb->query("SELECT nome FROM templates WHERE usuario_id=5 AND nome LIKE 'BC %'") as $r) {
        if (preg_match('/^BC (\d+)\s*—?\s*(.*)$/u', $r['nome'], $m)) $nomes['broad_bc'.str_pad($m[1],2,'0',STR_PAD_LEFT)] = trim($m[2]) ?: $r['nome'];
    }
} catch (\Throwable $e) {}

foreach ($rows as &$r) {
    $r['rev_brl'] = ($r['rev']/1e6)*$USD;
    $r['ecpm'] = $r['imp']>0 ? ($r['rev']/1e6)/$r['imp']*1000 : 0;
    $r['ctr'] = ($r['aimp']?:$r['imp'])>0 ? $r['clk']/($r['aimp']?:$r['imp']) : 0;
    $r['nome'] = $nomes[$r['src']] ?? $r['src'];
}
unset($r);
usort($rows, fn($a,$b)=>$b['rev']<=>$a['rev']);

$T=['imp'=>0,'clk'=>0,'rev'=>0,'aimp'=>0];
foreach($rows as $r) foreach($T as $k=>$_) $T[$k]+=$r[$k];

function n($v){return number_format($v,0,',','.');}
function brl($v){return 'R$ '.number_format($v,2,',','.');}
function usd($v){return '$'.number_format($v,2,',','.');}
function pct($v){return number_format($v*100,2,',','.').'%';}
?>
<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Insight UP — Ranking de Broadcast</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=DM+Mono:wght@400;500&family=DM+Sans:wght@300;400;500&display=swap" rel="stylesheet">
<style>
:root{--bg:#0c0d0f;--s1:#141518;--s2:#1a1b1f;--text:#e8e6e1;--muted:#6b6966;--bd:#242528;--bd2:#34353a;--accent:#c8f135;--danger:#ff5f5f;--warn:#f5a623;--ok:#6fcf8a;--gam:#7b9fff;}
*{box-sizing:border-box;margin:0;padding:0}body{background:var(--bg);font-family:'DM Sans',sans-serif;color:var(--text);padding:24px;font-size:13px}a{color:inherit}
.head{display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px;margin-bottom:18px}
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
th{background:var(--s2);color:var(--muted);font-weight:500;font-size:10px;text-transform:uppercase}
th:nth-child(2),td:nth-child(2){text-align:left}
tr:hover td{background:var(--s2)}.muted{color:var(--muted);font-size:10px}
.rank{font-family:'DM Mono',monospace;color:var(--muted)}.empty{padding:40px;text-align:center;color:var(--muted)}
.bar{height:5px;background:var(--bg);border-radius:99px;overflow:hidden;margin-top:3px}.bar div{height:100%;background:var(--accent)}
</style></head><body>
<div class="head"><div class="title">📣 Ranking de Broadcast (por template) <small>GAM por utm_source=broad_bcNN · USD→BRL @ <?= number_format($USD,2,',','.') ?></small></div><a class="back" href="dashboard.php">← Dashboard</a></div>
<div class="filters"><form method="get">
  <input type="date" class="date-input" name="from" value="<?= htmlspecialchars($from) ?>"><span class="muted">até</span><input type="date" class="date-input" name="to" value="<?= htmlspecialchars($to) ?>">
  <button class="btn" type="submit">Aplicar</button></form>
  <a class="chip" href="?from=<?= date('Y-m-d') ?>&to=<?= date('Y-m-d') ?>">Hoje</a>
  <a class="chip" href="?from=<?= date('Y-m-d',strtotime('-7 day')) ?>&to=<?= date('Y-m-d') ?>">7 dias</a>
  <a class="chip" href="?from=<?= date('Y-m-d',strtotime('-30 day')) ?>&to=<?= date('Y-m-d') ?>">30 dias</a>
</div>
<div class="kpis">
  <div class="kpi"><div class="kpi-l">Templates</div><div class="kpi-v"><?= n(count($rows)) ?></div></div>
  <div class="kpi"><div class="kpi-l">Impressões</div><div class="kpi-v"><?= n($T['imp']) ?></div></div>
  <div class="kpi"><div class="kpi-l">Cliques</div><div class="kpi-v"><?= n($T['clk']) ?></div></div>
  <div class="kpi"><div class="kpi-l">eCPM méd</div><div class="kpi-v"><?= usd($T['imp']>0?($T['rev']/1e6)/$T['imp']*1000:0) ?></div></div>
  <div class="kpi"><div class="kpi-l">Receita</div><div class="kpi-v"><?= brl(($T['rev']/1e6)*$USD) ?></div><div class="muted"><?= usd($T['rev']/1e6) ?></div></div>
</div>
<div class="tablewrap">
<?php if(!$rows): ?><div class="empty">Sem dados ainda. Os broadcasts começam a popular conforme disparam (a partir de 25/06).</div>
<?php else: $max=max(array_map(fn($r)=>$r['rev'],$rows))?:1; ?>
<table><thead><tr><th>#</th><th>Template</th><th>utm_source</th><th>Impr.</th><th>Cliques</th><th>CTR</th><th>eCPM</th><th>Receita</th></tr></thead><tbody>
<?php foreach($rows as $idx=>$r): ?>
<tr>
  <td class="rank"><?= $idx+1 ?></td>
  <td><strong><?= htmlspecialchars($r['nome']) ?></strong><div class="bar"><div style="width:<?= round(100*$r['rev']/$max) ?>%"></div></div></td>
  <td class="muted"><?= htmlspecialchars($r['src']) ?></td>
  <td><?= n($r['imp']) ?></td>
  <td><?= n($r['clk']) ?></td>
  <td><?= pct($r['ctr']) ?></td>
  <td><?= usd($r['ecpm']) ?></td>
  <td><?= brl($r['rev_brl']) ?><div class="muted"><?= usd($r['rev']/1e6) ?></div></td>
</tr>
<?php endforeach; ?>
</tbody></table><?php endif; ?>
</div>
<p class="muted" style="margin-top:12px">Cada linha = 1 template de broadcast (BC 01–30), medido pelo <code>utm_source=broad_bcNN</code> no GAM. Ordenado por receita. Atualiza de hora em hora.</p>
</body></html>
