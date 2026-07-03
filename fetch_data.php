<?php
/**
 * fetch_data.php — Cron job de coleta de dados (multi-site)
 * Rode via cron: 0 * * * * php /www/wwwroot/insightupmidia.com/fetch_data.php
 */

require_once __DIR__ . '/vendor/autoload.php';

use Google\AdsApi\AdManager\AdManagerSessionBuilder;
use Google\AdsApi\AdManager\AdManagerServices;
use Google\AdsApi\AdManager\v202505\ReportQuery;
use Google\AdsApi\AdManager\v202505\DateRangeType;
use Google\AdsApi\AdManager\v202505\Dimension;
use Google\AdsApi\AdManager\v202505\Column;
use Google\AdsApi\AdManager\v202505\ReportJobStatus;
use Google\AdsApi\AdManager\v202505\ExportFormat;
use Google\Auth\Credentials\UserRefreshCredentials;

require_once __DIR__ . '/db.php';
define('DIAS_HISTORICO', 730);
// Objetivos de campanha excluídos das métricas FB (aquecimento/engajamento não busca clique no link e dilui CTR/CPC)
define('FB_OBJETIVOS_EXCLUIDOS', ['OUTCOME_ENGAGEMENT', 'POST_ENGAGEMENT', 'PAGE_LIKES']);

$db = getDB();

// Metas globais
$metas_raw = $db->query("SELECT chave, valor FROM metas")->fetchAll(PDO::FETCH_KEY_PAIR);
$METAS = [
    'cpa_meta'       => (float)($metas_raw['cac_meta']       ?? 0.30),
    'rpm_min'        => (float)($metas_raw['rpm_min']        ?? 120),
    'bounce_max'     => (float)($metas_raw['bounce_max']     ?? 0.60),
    'ctr_min'        => (float)($metas_raw['ctr_min']        ?? 0.025),
    'push_opt_min'   => (int)  ($metas_raw['push_opt_min']   ?? 12),
    'roi_min'        => (float)($metas_raw['roi_min']        ?? 0.30),
    'imposto_pct'    => (float)($metas_raw['imposto_pct']    ?? 0),
    'taxa_adx_pct'   => (float)($metas_raw['taxa_adx_pct']  ?? 0),
    'imposto_fb_pct' => (float)($metas_raw['imposto_fb_pct'] ?? 0),
];

// Sites ativos — BM opcional (LEFT JOIN)
$sites = $db->query("
    SELECT s.*, b.bm_id AS fb_bm_id, b.access_token AS fb_token, b.nome AS bm_nome
    FROM sites s
    LEFT JOIN bms b ON s.bm_id = b.id AND b.ativo = 1
    WHERE s.ativo = 1
    ORDER BY s.nome
")->fetchAll(PDO::FETCH_ASSOC);

if (empty($sites)) {
    log_msg("Nenhum site ativo encontrado. Verifique o banco de dados.");
    exit(0);
}

$hoje   = date('Y-m-d');
$inicio = date('Y-m-d', strtotime('-' . DIAS_HISTORICO . ' days'));

// Câmbio — controlado pelo admin (Admin → Metas → usd_brl)
$usd_brl = (float)($metas_raw['usd_brl'] ?? 5.20);
log_msg("Câmbio USD/BRL: R$ $usd_brl (configurado no admin)");

// Processa cada site
foreach ($sites as $site) {
    log_msg("==============================");
    $bm_label = $site['bm_nome'] ?? 'sem BM';
    log_msg("Site: {$site['nome']} (ID: {$site['id']}) | BM: {$bm_label}");
    log_msg("==============================");
    processar_site($site, $inicio, $hoje, $usd_brl, $METAS);
}

log_msg("Coleta finalizada.");

// ── PROCESSAMENTO POR SITE ────────────────────────────────

function processar_site(array $site, string $inicio, string $hoje, float $usd_brl, array $METAS): void {
    $site_id      = $site['id'];
    $cache_file   = __DIR__ . "/cache_{$site_id}.json";
    $gam_network  = $site['gam_network_code'];
    $ga4_property = $site['ga4_property_id'];
    $fb_bm_id     = $site['fb_bm_id'];
    $fb_token     = $site['fb_token'];

    // Carrega credenciais OAuth do banco
    $db_fetch = getDB();
    $app      = $db_fetch->query("SELECT * FROM google_oauth_app ORDER BY id DESC LIMIT 1")->fetch();
    $gam_cred = $db_fetch->prepare("SELECT * FROM site_google_auth WHERE site_id=? AND service='gam'");
    $gam_cred->execute([$site_id]);
    $gam_cred = $gam_cred->fetch();
    $ga4_cred = $db_fetch->prepare("SELECT * FROM site_google_auth WHERE site_id=? AND service='ga4'");
    $ga4_cred->execute([$site_id]);
    $ga4_cred = $ga4_cred->fetch();

    $dados = [];

    // ── 1. FACEBOOK ADS ──────────────────────────────────
    if (!$fb_bm_id || !$fb_token) {
        log_msg("FB Ads: sem BM vinculada, pulando.");
        $contas_fb = [];
    } else {
        log_msg("Buscando contas FB do BM {$fb_bm_id}...");
        $contas_fb = buscar_contas_fb($fb_bm_id, $fb_token);
        log_msg("Contas encontradas: " . count($contas_fb));
    }

    $fb_acc_filtro = trim((string)($site['fb_account_id'] ?? ''));
    if ($fb_acc_filtro !== '') {
        $contas_fb = array_values(array_filter($contas_fb, function($c) use ($fb_acc_filtro) {
            return ($c['account_id'] ?? '') === $fb_acc_filtro || ($c['id'] ?? '') === $fb_acc_filtro || ($c['id'] ?? '') === 'act_' . $fb_acc_filtro;
        }));
        log_msg("Filtro fb_account_id=$fb_acc_filtro -> " . count($contas_fb) . " conta(s)");
    }

    foreach ($contas_fb as $conta) {
        log_msg("Coletando FB Ads: {$conta['name']} ({$conta['id']})");
        $insights = buscar_insights_fb($conta['id'], $inicio, $hoje, $fb_token);
        foreach ($insights as $row) {
            $data    = $row['date_start'];
            $conv        = 0;
            $first_reply = 0;
            foreach (($row['actions'] ?? []) as $a) {
                if ($a['action_type'] === 'complete_registration')                   $conv        += (int)$a['value'];
                if ($a['action_type'] === 'onsite_conversion.messaging_first_reply') $first_reply += (int)$a['value'];
            }
            $spend       = (float)($row['spend'] ?? 0);
            $cliques     = (int)($row['inline_link_clicks'] ?? 0);
            $link_clicks = (int)($row['inline_link_clicks'] ?? 0);
            $uniq_link   = (int)($row['unique_inline_link_clicks'] ?? 0);
            $impress     = (float)($row['impressions'] ?? 0);
            $reach       = (int)($row['reach'] ?? 0);
            // CTR único (taxa de cliques no link) = cliques únicos no link ÷ alcance — igual ao Gerenciador
            $ctr         = $reach   > 0 ? round($uniq_link   / $reach,   6) * 100 : 0;
            $cpc         = $link_clicks > 0 ? round($spend / $link_clicks, 4) : 0;
            $cpm         = $impress > 0 ? round($spend / $impress * 1000, 2) : 0;
            $connect     = $link_clicks > 0 ? round($first_reply  / $link_clicks, 4) : 0;

            $dados[$data]['fb'][$conta['id']] = [
                'account_id'   => $conta['id'],
                'account_name' => $conta['name'],
                'inv'          => $spend,
                'ctr'          => $ctr / 100,
                'cpc'          => $cpc,
                'cpm'          => $cpm,
                'clq'          => $cliques,
                'link_clq'     => $link_clicks,
                'uniq_link_clq'=> $uniq_link,
                'impress'      => $impress,
                'reach'        => $reach,
                'conv'         => $conv,
                'connect'      => $connect,
                'first_reply'  => $first_reply,
                'cac'          => $conv > 0 ? round($spend / $conv, 2) : 0,
                'taxa_conv'    => $first_reply > 0 ? round($conv / $first_reply, 4) : 0,
            ];
        }
    }

    // ── 2. GOOGLE AD MANAGER ─────────────────────────────
    log_msg("Coletando GAM: rede {$gam_network}");
    $gam_dados = [];
    if ($gam_network && $app && $gam_cred) {
        try {
            $gam_dados = buscar_dados_gam($inicio, $hoje, $usd_brl, $app, $gam_cred, $gam_network, $db_fetch, $site_id);
            foreach ($gam_dados as $data => $row) {
                $dados[$data]['gam'][$gam_network] = $row;
            }
            log_msg("GAM coletado: " . count($gam_dados) . " dias");
        } catch (Exception $e) {
            log_msg("ERRO GAM: " . $e->getMessage());
        }
    } else {
        log_msg("GAM ignorado (rede não configurada ou OAuth pendente)");
    }

    // ── 3. GA4 ───────────────────────────────────────────
    log_msg("Coletando GA4 property {$ga4_property}...");
    $ga4_dados = [];
    if ($ga4_property && $app && $ga4_cred) {
        try {
            $ga4_dados = buscar_dados_ga4($inicio, $hoje, $ga4_property, $app, $ga4_cred, $db_fetch, $site_id);
            log_msg("GA4 coletado: " . count($ga4_dados) . " dias");
        } catch (Exception $e) {
            log_msg("ERRO GA4: " . $e->getMessage());
        }
    } else {
        log_msg("GA4 ignorado (property não configurada ou OAuth pendente)");
    }

    // ── 4. CONSOLIDA ─────────────────────────────────────
    $dias_consolidados = [];
    foreach ($dados as $data => $fontes) {
        $fb_inv         = 0;
        $fb_conv        = 0;
        $fb_clq         = 0;
        $fb_link_clq    = 0;
        $fb_uniq_link   = 0;
        $fb_reach       = 0;
        $fb_impr        = 0;
        $fb_first_reply = 0;
        $fb_contas      = [];

        foreach (($fontes['fb'] ?? []) as $conta_id => $fb) {
            $fb_inv         += $fb['inv'];
            $fb_conv        += $fb['conv'];
            $fb_clq         += $fb['clq'];
            $fb_link_clq    += ($fb['link_clq'] ?? 0);
            $fb_uniq_link   += ($fb['uniq_link_clq'] ?? 0);
            $fb_reach       += ($fb['reach'] ?? 0);
            $fb_impr        += $fb['impress'];
            $fb_first_reply += ($fb['first_reply'] ?? 0);
            $fb_contas[]     = $fb;
        }
        // CTR único (cliques únicos no link ÷ alcance) — bate com a coluna "CTR único" do Gerenciador
        $fb_ctr       = $fb_reach    > 0 ? round($fb_uniq_link   / $fb_reach,    6) : 0;
        $fb_cpm       = $fb_impr     > 0 ? round(($fb_inv        / $fb_impr) * 1000, 2) : 0;
        $fb_connect   = $fb_link_clq > 0 ? round($fb_first_reply / $fb_link_clq, 4) : 0;
        $fb_taxa_conv = $fb_first_reply > 0 ? round($fb_conv / $fb_first_reply, 4) : 0;
        $sess_chatbot   = (int)($ga4_dados[$data]['sess_chatbot'] ?? 0);


        $gam         = $fontes['gam'][$gam_network] ?? [];
        $rec_brl     = (float)($gam['recBRL'] ?? 0);
        $rec_usd     = (float)($gam['recUSD'] ?? 0);
        // ROI: receita USD −ADX → ×dólar → −imposto governo (sequencial); custo FB +imposto
        $adx_pct    = $METAS['taxa_adx_pct']   / 100;
        $impgov_pct = $METAS['imposto_pct']    / 100;
        $impfb_pct  = $METAS['imposto_fb_pct'] / 100;
        $rec_liquida   = round($rec_usd * (1 - $adx_pct) * $usd_brl * (1 - $impgov_pct), 2);
        $custo_efetivo = round($fb_inv * (1 + $impfb_pct), 2);
        $resultado   = round($rec_liquida - $custo_efetivo, 2);
        $roi         = $custo_efetivo > 0 ? round($resultado / $custo_efetivo, 4) : 0;

        // deduções (em BRL) para transparência
        $ded_taxa_adx   = round($rec_usd * $adx_pct * $usd_brl, 2);
        $ded_imposto    = round($rec_usd * (1 - $adx_pct) * $usd_brl * $impgov_pct, 2);
        $ded_imposto_fb = round($fb_inv * $impfb_pct, 2);
        $total_deducoes = round($ded_taxa_adx + $ded_imposto + $ded_imposto_fb, 2);
        $resultado_liq  = $resultado;
        $roi_liq        = $roi;
        $imp_tot     = (int)($gam['impTot'] ?? 0);
        $imp_adx_gam = (int)($gam['imp_adx'] ?? 0);
        $usuarios    = (int)($ga4_dados[$data]['usuarios_tot'] ?? 0);
        $arpu        = $usuarios > 0 ? round($rec_brl / $usuarios, 2) : 0;
        $imp_usr     = $usuarios > 0 ? round((int)($gam["impPreen"] ?? 0) / $usuarios, 2) : 0; // preenchidas (served) por usuario

        $bounce_ga4 = (float)($ga4_dados[$data]['bounce'] ?? 0);
        $push_ga4   = (int)($ga4_dados[$data]['push_opt'] ?? 0);
        $acao = calcular_acao($fb_conv, $fb_inv, $rec_brl, $fb_cpm, $fb_clq, $gam, $roi, $METAS, $bounce_ga4, $push_ga4);

        $dias_consolidados[] = [
            'd'           => date('d/m', strtotime($data)),
            'data'        => $data,
            'inv'         => round($fb_inv, 2),
            'cpa_meta'    => $METAS['cpa_meta'],
            'cac'         => $fb_conv > 0 ? round($fb_inv / $fb_conv, 2) : 0,
            'ctr'         => $fb_ctr,
            'cpc'         => $fb_clq > 0 ? round($fb_inv / $fb_clq, 2) : 0,
            'cpm'         => $fb_cpm,
            'clq'         => $fb_clq,
            'link_clq'    => $fb_link_clq,
            'conv'        => $fb_conv,
            'connect'     => $fb_connect,
            'taxa_conv'   => $fb_taxa_conv,
            'first_reply' => $fb_first_reply,
            'recBRL'      => $rec_brl,
            'recUSD'      => $rec_usd,
            'rpm'         => (float)($gam['rpm']     ?? 0),
            'rpm_us'      => (float)($gam['rpm_us']  ?? 0),
            'ecpm'        => (float)($gam['ecpm']    ?? 0),
            'ecpm_us'     => (float)($gam['ecpm_us'] ?? 0),
            'imp_adx'     => $imp_adx_gam,
            'ctrGam'      => (float)($gam['ctrGam'] ?? 0),
            'cliqGam'     => (int)($gam['cliqGam'] ?? 0),
            'cpcGam'      => (float)($gam['cpcGam'] ?? 0),
            'impTot'       => $imp_tot,
            'impPreen'     => (int)($gam['impPreen'] ?? 0),
            'impNPreen'    => (int)($gam['impNPreen'] ?? 0),
            'codVeiculacao'=> (int)($gam['codVeiculacao'] ?? 0),
            'vis'         => (float)($gam['vis'] ?? 0),
            'venda_pct'   => $imp_tot > 0 ? round((int)($gam['impPreen'] ?? 0) / $imp_tot, 4) : 0,
            'match_rate'  => (float)($gam['match_rate'] ?? 0),
            'arpu'        => $arpu,
            'refresh'     => $gam['refresh'] ?? '—',
            'rebid'       => $gam['rebid'] ?? '—',
            'dropoff'     => (float)($gam['dropoff'] ?? 0),
            'cobertura'   => (float)($gam['cobertura'] ?? 0),
            'bounce'      => (float)($ga4_dados[$data]['bounce'] ?? 0),
            'imp_usr'     => $imp_usr,
            'sess'        => (float)($ga4_dados[$data]['sess'] ?? 0),
            'pag'         => (float)($ga4_dados[$data]['pag'] ?? 0),
            'scroll'      => (float)($ga4_dados[$data]['scroll'] ?? 0),
            'usuarios_utm'=> (int)($ga4_dados[$data]['sess_chatbot'] ?? 0),
            'usuarios_tot'=> $usuarios,
            'tempo_pag'   => (float)($ga4_dados[$data]['tempo_pag'] ?? 0),
            'clique_btn'  => (int)($ga4_dados[$data]['clique_btn'] ?? 0),
            'clique_int'  => (int)($ga4_dados[$data]['clique_int'] ?? 0),
            'clique_ext'  => (int)($ga4_dados[$data]['clique_ext'] ?? 0),
            'clique_tot'  => (int)($ga4_dados[$data]['clique_btn'] ?? 0) + (int)($ga4_dados[$data]['clique_int'] ?? 0) + (int)($ga4_dados[$data]['clique_ext'] ?? 0),
            'inativos'    => (int)($ga4_dados[$data]['inativos'] ?? 0),
            'inativos_pct'=> $usuarios > 0 ? round((int)($ga4_dados[$data]['inativos'] ?? 0) / $usuarios, 4) : 0,
            'push_opt'    => (int)($ga4_dados[$data]['push_opt'] ?? 0),
            'wa_clique'   => (int)($ga4_dados[$data]['wa_clique'] ?? 0),
            'resultado'      => $resultado,
            'custo_efetivo'  => $custo_efetivo,
            'rec_liquida'    => $rec_liquida,
            'roi'            => $roi,
            'ded_imposto'    => $ded_imposto,
            'ded_taxa_adx'   => $ded_taxa_adx,
            'ded_imposto_fb' => $ded_imposto_fb,
            'total_deducoes' => $total_deducoes,
            'resultado_liq'  => $resultado_liq,
            'roi_liq'        => $roi_liq,
            'acao'           => $acao,
            'contas_fb'   => $fb_contas,
        ];
    }
    usort($dias_consolidados, fn($a, $b) => strcmp($a['data'], $b['data']));

    // ── 5. RANKING ───────────────────────────────────────
    log_msg("Coletando ranking de campanhas...");
    $ranking = [];
    foreach ($contas_fb as $conta) {
        $r = buscar_ranking_campanhas($conta['id'], $inicio, $hoje, $fb_token);
        foreach ($r as $camp) {
            $camp['account'] = $conta['name'];
            $ranking[] = $camp;
        }
    }
    usort($ranking, fn($a, $b) => $b['first_reply'] - $a['first_reply']);
    log_msg("Ranking coletado: " . count($ranking) . " campanhas");

    // ── 6. SALVA CACHE ───────────────────────────────────
    $cache_atual = file_exists($cache_file) ? (json_decode(file_get_contents($cache_file), true) ?? []) : [];
    $cache_atual['site_id']            = $site_id;
    $cache_atual['site_nome']          = $site['nome'];
    $cache_atual['updated_at']         = date('Y-m-d H:i:s');
    $cache_atual['days']               = $dias_consolidados;
    $cache_atual['contas_fb']          = $contas_fb;
    $cache_atual['usd_brl']            = $usd_brl;
    $cache_atual['redes_gam']          = [['id' => $gam_network, 'name' => 'GAM ' . $gam_network]];
    $cache_atual['ranking_campanhas']  = array_slice($ranking, 0, 50);
    file_put_contents($cache_file, json_encode($cache_atual, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    log_msg("cache_{$site_id}.json salvo com " . count($dias_consolidados) . " dias.");
}

// ── FUNÇÕES ───────────────────────────────────────────────

function calcular_acao(int $novos_contatos, float $inv, float $rec, float $cpm, int $clq, array $gam, float $roi, array $METAS, float $bounce = 0, int $push = 0): string {
    $cac = $novos_contatos > 0 ? $inv / $novos_contatos : 0;
    $rpm = $gam['rpm'] ?? 0;

    if ($roi < 0)                                                          return '🔴 ROI negativo — investigar campanha';
    if ($cac > $METAS['cpa_meta'] * 1.5 && $roi < $METAS['roi_min'])     return '🔴 CAC estourou + ROI negativo — pausar e revisar funil';
    if ($cac > $METAS['cpa_meta'] * 1.5)                                   return '🔴 CAC estourou meta — revisar funil de conversão';
    if ($rpm < $METAS['rpm_min'] && $rpm > 0)                             return '🟡 RPM baixo — avaliar AdX e Header Bidding';
    if ($bounce > $METAS['bounce_max'])                                    return '🟡 Bounce alto — revisar landing page';
    if ($clq > 0 && $novos_contatos > 0 && ($novos_contatos / $clq) < $METAS['ctr_min']) return '🟡 Connect rate baixo — testar novo criativo';
    if ($push > 0 && $push < $METAS['push_opt_min'])                      return '🟡 Push Opt abaixo da meta — otimizar timing';
    return '🟢 OK — manter campanha';
}

function buscar_contas_fb(string $bm_id, string $token): array {
    $url = "https://graph.facebook.com/v19.0/{$bm_id}/owned_ad_accounts"
         . "?fields=name,account_id,account_status&limit=100"
         . "&access_token={$token}";
    $res = @file_get_contents($url);
    if (!$res) return [];
    $json = json_decode($res, true);
    return $json['data'] ?? [];
}

function buscar_insights_fb(string $account_id, string $inicio, string $fim, string $token): array {
    // Coleta a nível de CAMPANHA p/ poder excluir aquecimento por objective, depois reagrega por data
    $fields = 'campaign_id,objective,spend,cpc,cpm,clicks,inline_link_clicks,unique_inline_link_clicks,impressions,reach,actions,action_values';
    $url = "https://graph.facebook.com/v19.0/{$account_id}/insights"
         . "?fields={$fields}"
         . "&level=campaign"
         . "&time_range=" . urlencode(json_encode(['since' => $inicio, 'until' => $fim]))
         . "&time_increment=1"
         . "&limit=500"
         . "&access_token={$token}";
    $raw = [];
    $guard = 0;
    while ($url && $guard < 80) {
        $res = @file_get_contents($url);
        if (!$res) break;
        $json = json_decode($res, true);
        foreach (($json['data'] ?? []) as $r) $raw[] = $r;
        $url = $json['paging']['next'] ?? null;
        $guard++;
    }

    // Reagrega campanhas em linhas por data (somando aditivos), pulando objetivos excluídos
    $porData = [];
    foreach ($raw as $r) {
        if (in_array($r['objective'] ?? '', FB_OBJETIVOS_EXCLUIDOS, true)) continue; // pula aquecimento
        $d = $r['date_start'];
        if (!isset($porData[$d])) {
            $porData[$d] = [
                'date_start' => $d, 'date_stop' => $r['date_stop'] ?? $d,
                'spend' => 0, 'clicks' => 0, 'inline_link_clicks' => 0,
                'unique_inline_link_clicks' => 0, 'impressions' => 0, 'reach' => 0,
                'actions' => [], 'action_values' => [],
            ];
        }
        $porData[$d]['spend']                     += (float)($r['spend'] ?? 0);
        $porData[$d]['clicks']                    += (int)($r['clicks'] ?? 0);
        $porData[$d]['inline_link_clicks']        += (int)($r['inline_link_clicks'] ?? 0);
        $porData[$d]['unique_inline_link_clicks'] += (int)($r['unique_inline_link_clicks'] ?? 0);
        $porData[$d]['impressions']               += (float)($r['impressions'] ?? 0);
        $porData[$d]['reach']                     += (int)($r['reach'] ?? 0);
        // soma actions/action_values por tipo
        foreach (['actions', 'action_values'] as $bloco) {
            foreach (($r[$bloco] ?? []) as $a) {
                $t = $a['action_type'];
                $porData[$d][$bloco][$t] = ($porData[$d][$bloco][$t] ?? 0) + (float)$a['value'];
            }
        }
    }
    // normaliza actions/action_values de volta ao formato [{action_type,value}]
    $out = [];
    foreach ($porData as $d => $row) {
        foreach (['actions', 'action_values'] as $bloco) {
            $lista = [];
            foreach ($row[$bloco] as $t => $v) $lista[] = ['action_type' => $t, 'value' => $v];
            $row[$bloco] = $lista;
        }
        $out[] = $row;
    }
    return $out;
}

function google_get_access_token(array $app, array $cred, \PDO $db, int $site_id, string $service): string {
    // Reutiliza access_token se ainda válido (com 5 min de margem)
    if (!empty($cred['access_token']) && !empty($cred['token_expiry'])) {
        if (strtotime($cred['token_expiry']) > time() + 300) {
            return $cred['access_token'];
        }
    }
    $ch = curl_init('https://oauth2.googleapis.com/token');
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POSTFIELDS     => http_build_query([
            'client_id'     => $app['client_id'],
            'client_secret' => $app['client_secret'],
            'refresh_token' => $cred['refresh_token'],
            'grant_type'    => 'refresh_token',
        ]),
    ]);
    $resp = json_decode(curl_exec($ch), true);
    curl_close($ch);
    $token  = $resp['access_token'] ?? '';
    $expiry = date('Y-m-d H:i:s', time() + (int)($resp['expires_in'] ?? 3600));
    if ($token) {
        $db->prepare("UPDATE site_google_auth SET access_token=?,token_expiry=? WHERE site_id=? AND service=?")
           ->execute([$token, $expiry, $site_id, $service]);
    }
    return $token;
}

function buscar_dados_gam(string $inicio, string $fim, float $usd_brl, array $app, array $gam_cred, string $network_code, \PDO $db, int $site_id): array {
    $credentials = new UserRefreshCredentials(
        'https://www.googleapis.com/auth/admanager',
        [
            'client_id'     => $app['client_id'],
            'client_secret' => $app['client_secret'],
            'refresh_token' => $gam_cred['refresh_token'],
        ]
    );

    $session = (new AdManagerSessionBuilder())
        ->withNetworkCode($network_code)
        ->withApplicationName('Insight UP Dashboard')
        ->withOAuth2Credential($credentials)
        ->build();

    $services      = new AdManagerServices();
    $reportService = $services->get($session, \Google\AdsApi\AdManager\v202505\ReportService::class);

    $reportQuery = new ReportQuery();
    $reportQuery->setDimensions([Dimension::DATE]);
    $reportQuery->setColumns([
        Column::AD_EXCHANGE_LINE_ITEM_LEVEL_REVENUE,
        Column::AD_EXCHANGE_LINE_ITEM_LEVEL_IMPRESSIONS,
        Column::AD_EXCHANGE_LINE_ITEM_LEVEL_CLICKS,
        Column::AD_EXCHANGE_LINE_ITEM_LEVEL_CTR,
        Column::AD_EXCHANGE_LINE_ITEM_LEVEL_AVERAGE_ECPM,
        Column::AD_EXCHANGE_ACTIVE_VIEW_VIEWABLE_IMPRESSIONS_RATE,
        Column::TOTAL_LINE_ITEM_LEVEL_IMPRESSIONS,
        Column::TOTAL_INVENTORY_LEVEL_UNFILLED_IMPRESSIONS,
        Column::AD_EXCHANGE_MATCH_RATE,
        Column::AD_EXCHANGE_RESPONSES_SERVED,
        Column::AD_EXCHANGE_COST_PER_CLICK,
        Column::DROPOFF_RATE,
        Column::TOTAL_CODE_SERVED_COUNT,
    ]);
    $reportQuery->setDateRangeType(DateRangeType::CUSTOM_DATE);
    $reportQuery->setStartDate(date_to_gam($inicio));
    $reportQuery->setEndDate(date_to_gam($fim));

    $reportJob = new \Google\AdsApi\AdManager\v202505\ReportJob();
    $reportJob->setReportQuery($reportQuery);
    $reportJob = $reportService->runReportJob($reportJob);

    $tentativas = 0;
    do {
        sleep(5);
        $status     = $reportService->getReportJobStatus($reportJob->getId());
        $tentativas++;
    } while ($status !== ReportJobStatus::COMPLETED && $status !== ReportJobStatus::FAILED && $tentativas < 20);

    if ($status !== ReportJobStatus::COMPLETED) {
        throw new Exception("Relatório GAM falhou ou expirou (rede $network_code).");
    }

    $url     = $reportService->getReportDownloadURL($reportJob->getId(), ExportFormat::CSV_DUMP);
    $csv_raw = @file_get_contents($url);
    $csv     = @gzdecode($csv_raw) ?: $csv_raw;
    if (!$csv) return [];

    $linhas    = explode("\n", trim($csv));
    $header    = str_getcsv(array_shift($linhas));
    $resultado = [];

    foreach ($linhas as $linha) {
        if (empty(trim($linha))) continue;
        $cols = str_getcsv($linha);
        if (count($header) !== count($cols)) continue;
        $row  = array_combine($header, $cols);

        $data      = substr($row['Dimension.DATE'] ?? '', 0, 10);
        $recUSD    = (float)($row['Column.AD_EXCHANGE_LINE_ITEM_LEVEL_REVENUE'] ?? 0) / 1000000;
        $imp_adx   = (int)($row['Column.AD_EXCHANGE_LINE_ITEM_LEVEL_IMPRESSIONS'] ?? 0);
        $imp_tot   = (int)($row['Column.TOTAL_LINE_ITEM_LEVEL_IMPRESSIONS'] ?? 0);
        $imp_unf   = (int)($row['Column.TOTAL_INVENTORY_LEVEL_UNFILLED_IMPRESSIONS'] ?? 0);
        $cod_veic  = (int)($row['Column.TOTAL_CODE_SERVED_COUNT'] ?? 0);
        $imp_preen = $imp_tot; // TOTAL_LINE_ITEM_LEVEL_IMPRESSIONS JA e o preenchido (served); total = preen + nao-preen
        $match     = (float)($row['Column.AD_EXCHANGE_MATCH_RATE'] ?? 0);
        $responses = (int)($row['Column.AD_EXCHANGE_RESPONSES_SERVED'] ?? 0);
        $cliques_gam = (int)($row['Column.AD_EXCHANGE_LINE_ITEM_LEVEL_CLICKS'] ?? 0);
        $cpc_gam_usd = (float)($row['Column.AD_EXCHANGE_COST_PER_CLICK'] ?? 0) / 1000000;
        $dropoff      = round((float)($row["Column.DROPOFF_RATE"] ?? 0), 4); // metrica NATIVA do GAM (DROPOFF_RATE)
        $cobertura    = ($imp_tot + $imp_unf) > 0 ? round($imp_preen / ($imp_tot + $imp_unf), 4) : 0;
        $inv_total    = $imp_tot + $imp_unf; // total inventory = filled + unfilled = proxy de pageviews
        $ecpm_usd     = (float)($row['Column.AD_EXCHANGE_LINE_ITEM_LEVEL_AVERAGE_ECPM'] ?? 0) / 1000000;

        $resultado[$data] = [
            'recBRL'       => round($recUSD * $usd_brl, 2),
            'recUSD'       => round($recUSD, 4),
            'imp_adx'      => $imp_adx,
            'impTot'       => ($imp_tot + $imp_unf) > 0 ? ($imp_tot + $imp_unf) : $imp_adx,
            'impPreen'     => $imp_preen,
            'impNPreen'    => $imp_unf,
            'codVeiculacao'=> $cod_veic,
            'rpm'          => $inv_total > 0 ? round(($recUSD * $usd_brl / $inv_total) * 1000, 2) : 0,
            'rpm_us'       => $inv_total > 0 ? round(($recUSD / $inv_total) * 1000, 2) : 0,
            'ecpm'         => round($ecpm_usd * $usd_brl, 2),
            'ecpm_us'      => round($ecpm_usd, 2),
            'ctrGam'       => round((float)($row['Column.AD_EXCHANGE_LINE_ITEM_LEVEL_CTR'] ?? 0), 4),
            'cliqGam'      => $cliques_gam,
            'cpcGam'       => round($cpc_gam_usd * $usd_brl, 2),
            'vis'          => round((float)($row['Column.AD_EXCHANGE_ACTIVE_VIEW_VIEWABLE_IMPRESSIONS_RATE'] ?? 0), 4),
            'match_rate'   => round($match, 4),
            'dropoff'      => $dropoff,
            'cobertura'    => $cobertura,
            'refresh'      => 'ok',
            'rebid'        => 'ok',
        ];
    }
    return $resultado;
}

function date_to_gam(string $date): \Google\AdsApi\AdManager\v202505\Date {
    [$y, $m, $d] = explode('-', $date);
    $gam_date = new \Google\AdsApi\AdManager\v202505\Date();
    $gam_date->setYear((int)$y);
    $gam_date->setMonth((int)$m);
    $gam_date->setDay((int)$d);
    return $gam_date;
}

function buscar_ranking_campanhas(string $account_id, string $inicio, string $fim, string $token): array {
    $fields = "campaign_name,objective,spend,cpc,cpm,clicks,inline_link_clicks,unique_inline_link_clicks,impressions,reach,actions";
    $url = "https://graph.facebook.com/v19.0/{$account_id}/insights"
         . "?fields={$fields}"
         . "&time_range=" . urlencode(json_encode(['since' => $inicio, 'until' => $fim]))
         . "&level=campaign"
         . "&limit=50"
         . "&access_token={$token}";
    $res = @file_get_contents($url);
    if (!$res) return [];
    $json = json_decode($res, true);
    $campanhas = [];
    foreach (($json['data'] ?? []) as $row) {
        if (in_array($row['objective'] ?? '', FB_OBJETIVOS_EXCLUIDOS, true)) continue; // pula aquecimento
        $conv        = 0;
        $first_reply = 0;
        $spend       = (float)($row['spend'] ?? 0);
        $cliques     = (int)($row['inline_link_clicks'] ?? 0);
        $uniq_link   = (int)($row['unique_inline_link_clicks'] ?? 0);
        $reach       = (int)($row['reach'] ?? 0);
        $impr        = (int)($row['impressions'] ?? 0);
        foreach (($row['actions'] ?? []) as $a) {
            if ($a['action_type'] === 'complete_registration')                   $conv        += (int)$a['value'];
            if ($a['action_type'] === 'onsite_conversion.messaging_first_reply') $first_reply += (int)$a['value'];
        }
        $campanhas[] = [
            'nome'        => $row['campaign_name'] ?? '—',
            'inv'         => round($spend, 2),
            'conv'        => $conv,
            'first_reply' => $first_reply,
            'cac'         => $first_reply > 0 ? round($spend / $first_reply, 2) : 0,
            'ctr'   => $reach   > 0 ? round($uniq_link / $reach, 4)   : 0,
            'cpc'   => $cliques > 0 ? round($spend / $cliques, 2)     : 0,
            'cpm'   => $impr    > 0 ? round($spend / $impr * 1000, 2) : 0,
            'clq'   => $cliques,
            'impr'  => $impr,
        ];
    }
    usort($campanhas, fn($a, $b) => $b['first_reply'] - $a['first_reply']);
    return $campanhas;
}

function ga4_report(string $property, string $access_token, array $body): array {
    $ch = curl_init("https://analyticsdata.googleapis.com/v1beta/properties/{$property}:runReport");
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Authorization: Bearer ' . $access_token, 'Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
    return json_decode(curl_exec($ch), true) ?? [];
}

function buscar_dados_ga4(string $inicio, string $fim, string $property, array $app, array $ga4_cred, \PDO $db, int $site_id): array {
    $access_token = google_get_access_token($app, $ga4_cred, $db, $site_id, 'ga4');
    if (!$access_token) return [];

    $res1 = ga4_report($property, $access_token, [
        'dateRanges' => [['startDate' => $inicio, 'endDate' => $fim]],
        'dimensions' => [['name' => 'date']],
        'metrics'    => [
            ['name' => 'sessions'],              // [0]
            ['name' => 'totalUsers'],             // [1]
            ['name' => 'bounceRate'],             // [2]
            ['name' => 'screenPageViewsPerSession'], // [3]
            ['name' => 'userEngagementDuration'], // [4]
            ['name' => 'newUsers'],               // [5]
            ['name' => 'scrolledUsers'],          // [6]
        ]
    ]);

    $res3 = ga4_report($property, $access_token, [
        'dateRanges' => [['startDate' => $inicio, 'endDate' => $fim]],
        'dimensions' => [['name' => 'date']],
        'metrics'    => [['name' => 'newUsers']],
        'dimensionFilter' => ['filter' => ['fieldName' => 'sessionSource', 'stringFilter' => ['matchType' => 'EXACT', 'value' => 'chatbot']]]
    ]);

    $res2 = ga4_report($property, $access_token, [
        'dateRanges' => [['startDate' => $inicio, 'endDate' => $fim]],
        'dimensions' => [['name' => 'date'], ['name' => 'eventName']],
        'metrics'    => [['name' => 'eventCount']],
        'dimensionFilter' => ['filter' => ['fieldName' => 'eventName', 'inListFilter' => ['values' => [
            'ltv_scroll_depth', 'ltv_whatsapp_intent', 'ltv_push_response',
            'ltv_cta_click', 'ltv_outbound_click', 'ltv_idle', 'ltv_campaign_track',
            'ltv_time_engaged', 'ltv_content_consumed', 'ltv_super_engaged',
            'ltv_related_post_click', 'ltv_anchor_click', 'ltv_goal_complete',
            'ltv_internal_click',
        ]]]]
    ]);

    $resultado = [];
    foreach (($res1['rows'] ?? []) as $row) {
        $date_raw = $row['dimensionValues'][0]['value'] ?? '';
        if (!$date_raw) continue;
        $data         = substr($date_raw, 0, 4) . '-' . substr($date_raw, 4, 2) . '-' . substr($date_raw, 6, 2);
        $sessions     = (int)($row['metricValues'][0]['value'] ?? 0);
        $users        = (int)($row['metricValues'][1]['value'] ?? 0);
        $new_users    = (int)($row['metricValues'][5]['value'] ?? 0);
        $scrolled_usr = (int)($row['metricValues'][6]['value'] ?? 0);
        $bounce       = (float)($row['metricValues'][2]['value'] ?? 0);
        $pag_sess     = (float)($row['metricValues'][3]['value'] ?? 0);
        $eng_dur      = (float)($row['metricValues'][4]['value'] ?? 0);
        $resultado[$data] = [
            'sessions'     => $sessions,
            'usuarios_tot' => $users,
            'usuarios_utm' => $users - $new_users,
            'bounce'       => round($bounce, 4),
            'pag'          => round($pag_sess, 2),
            'tempo_pag'    => $users > 0 ? round($eng_dur / $users / 60, 2) : 0,
            'sess'         => $users > 0 ? round($sessions / $users, 2) : 0,
            'scroll'       => $users > 0 ? round(($scrolled_usr / $users) * 100, 1) : 0,
            'wa_clique'    => 0,
            'push_opt'     => 0,
            'clique_btn'   => 0,
            'clique_ext'   => 0,
            'clique_int'   => 0,
            'inativos'     => 0,
            'sess_chatbot' => 0,
        ];
    }

    foreach (($res3['rows'] ?? []) as $row) {
        $date_raw = $row['dimensionValues'][0]['value'] ?? '';
        if (!$date_raw) continue;
        $data = substr($date_raw, 0, 4) . '-' . substr($date_raw, 4, 2) . '-' . substr($date_raw, 6, 2);
        if (!isset($resultado[$data])) continue;
        $resultado[$data]['sess_chatbot'] = (int)($row['metricValues'][0]['value'] ?? 0);
    }

    foreach (($res2['rows'] ?? []) as $row) {
        $date_raw = $row['dimensionValues'][0]['value'] ?? '';
        $event    = $row['dimensionValues'][1]['value'] ?? '';
        $count    = (int)($row['metricValues'][0]['value'] ?? 0);
        if (!$date_raw) continue;
        $data = substr($date_raw, 0, 4) . '-' . substr($date_raw, 4, 2) . '-' . substr($date_raw, 6, 2);
        if (!isset($resultado[$data])) continue;
        match($event) {
            'ltv_whatsapp_intent'    => $resultado[$data]['wa_clique']  = $count,
            'ltv_push_response'      => $resultado[$data]['push_opt']   = $count,
            'ltv_cta_click'          => $resultado[$data]['clique_btn'] = $count,
            'ltv_outbound_click'     => $resultado[$data]['clique_ext'] = $count,
            'ltv_idle'               => $resultado[$data]['inativos']   = $count,
            'ltv_related_post_click' => $resultado[$data]['clique_int'] = $count,
            'ltv_anchor_click'       => $resultado[$data]['clique_int'] = ($resultado[$data]['clique_int'] ?? 0) + $count,
            'ltv_internal_click'     => $resultado[$data]['clique_int'] = ($resultado[$data]['clique_int'] ?? 0) + $count,
            default                  => null,
        };
    }

    return $resultado;
}

function log_msg(string $msg): void {
    echo '[' . date('Y-m-d H:i:s') . '] ' . $msg . "\n";
}
