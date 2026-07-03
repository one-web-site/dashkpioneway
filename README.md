# InsightDash - Painel de Metricas (FB Ads + GAM + GA4 + JoinAds)

Copia limpa, SEM dados, SEM chaves e SEM sites cadastrados.

## Requisitos
- PHP 8.3 (com pdo_mysql, curl, mbstring, openssl)
- MySQL 5.7+/MariaDB
- Servidor web (Nginx/OpenLiteSpeed/Apache) apontando pra esta pasta

## Instalacao
1. Crie o banco e importe o schema (tabelas vazias):
       mysql -u root -p -e "CREATE DATABASE insightdash CHARACTER SET utf8mb4;"
       mysql -u root -p insightdash < schema.sql
2. Crie um usuario MySQL e edite **db.php** (DB_USER/DB_PASS/dbname).
3. Login inicial:  admin@demo.com  /  InsightDemo@2026  (troque apos entrar).
4. Configure as credenciais (nenhuma acompanha o pacote):
   - **keys/**: chaves OAuth do Google Ad Manager (veja keys/LEIA-ME.txt).
   - **google_oauth_app** (tabela): client_id/secret/redirect do seu app Google.
   - **bms** (tabela): token do FB System User (Business Manager).
   - **joinads.config.php**: seu token da API JoinAds (opcional).
5. Cadastre seus sites no painel Admin (dominio, conta FB, GAM network, GA4 property).
6. Rode a coleta:  php fetch_data.php   (ou agende no cron).

## O que foi removido nesta copia
- Todas as metricas, sites, usuarios e metas reais
- Tokens do FB, Google OAuth e refresh tokens GA4
- Chaves GAM (keys/*.json) e token JoinAds
- Backups (*.bak), versoes _stable_ e o database.sqlite legado
