# Trípode — Dashboard de Performance

## Arquivos
```
index.php       → tela de login
dashboard.php   → dashboard principal
logout.php      → encerra sessão
fetch_data.php  → cron job de coleta (APIs)
cache.json      → dados em cache (lidos pela dashboard)
```

## Instalação no servidor Ubuntu

1. Copie a pasta para o seu servidor:
   ```
   /var/www/html/tripe-dash/
   ```

2. Dê permissão de escrita no cache.json:
   ```bash
   chmod 664 cache.json
   chown www-data:www-data cache.json
   ```

3. Configure o cron (atualiza a cada hora):
   ```bash
   crontab -e
   # adicione:
   0 * * * * php /var/www/html/tripe-dash/fetch_data.php >> /var/log/tripe-dash.log 2>&1
   ```

4. Acesse: https://seudominio.com/tripe-dash/

## Login padrão
- Usuário: `admin`
- Senha: `tripe2025`
- **Troque no arquivo index.php (linhas 5-6)**

## Quando as APIs estiverem prontas
Edite o `fetch_data.php` e preencha:
- `FB_ACCESS_TOKEN` — token do Meta Business
- `FB_ACCOUNT_ID`   — ID da conta de anúncios
- `GAM_JSON_KEY_PATH` — chave de serviço do Google Ad Manager
- `GAM_NETWORK_CODE`  — código da rede GAM
- `GA4_PROPERTY_ID`   — ID da propriedade GA4

Depois descomente os blocos de cada API.
