<?php
session_start();
if (empty($_SESSION['logado'])) { http_response_code(403); echo '{"ok":false}'; exit; }
header('Content-Type: application/json');
$saida = shell_exec('/usr/bin/php /www/wwwroot/insightupmidia.com/fetch_data.php 2>&1');
$ok = (strpos($saida ?? '', 'cache.json salvo') !== false);
echo '{"ok":' . ($ok ? 'true' : 'false') . '}';
