<?php
date_default_timezone_set("America/Sao_Paulo");
if (PHP_SAPI !== "cli" && !headers_sent()) { header("X-LiteSpeed-Cache-Control: no-cache, no-store"); }

define('DB_DSN',  'mysql:host=127.0.0.1;dbname=insightdash;charset=utf8mb4');
define('DB_USER', 'insightdash');
define('DB_PASS', 'TROQUE_A_SENHA_DO_MYSQL');

function getDB(): PDO {
    $db = new PDO(DB_DSN, DB_USER, DB_PASS);
    $db->setAttribute(PDO::ATTR_ERRMODE,        PDO::ERRMODE_EXCEPTION);
    $db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    return $db;
}
