/*M!999999\- enable the sandbox mode */ 

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;
DROP TABLE IF EXISTS `bms`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `bms` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nome` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `bm_id` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `access_token` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `ativo` tinyint(1) DEFAULT '1',
  `criado_em` datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `bm_id` (`bm_id`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `broadcast_metricas`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `broadcast_metricas` (
  `data` date NOT NULL,
  `src` varchar(30) NOT NULL,
  `impressoes` bigint(20) DEFAULT '0',
  `clicks` bigint(20) DEFAULT '0',
  `revenue_micros` bigint(20) DEFAULT '0',
  `adx_impr` bigint(20) DEFAULT '0',
  PRIMARY KEY (`data`,`src`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `gam_post_metricas`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `gam_post_metricas` (
  `data` date NOT NULL,
  `site` varchar(40) NOT NULL,
  `post_id` int(11) NOT NULL,
  `impressoes` bigint(20) DEFAULT '0',
  `unfilled` bigint(20) DEFAULT '0',
  `clicks` bigint(20) DEFAULT '0',
  `revenue_micros` bigint(20) DEFAULT '0',
  `adx_impr` bigint(20) DEFAULT '0',
  `viewable_impr` bigint(20) DEFAULT '0',
  `measurable_impr` bigint(20) DEFAULT '0',
  `code_served` bigint(20) DEFAULT '0',
  PRIMARY KEY (`data`,`site`,`post_id`),
  KEY `idx_sp` (`site`,`post_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `gam_post_slugs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `gam_post_slugs` (
  `site` varchar(40) NOT NULL,
  `post_id` int(11) NOT NULL,
  `slug` varchar(255) DEFAULT NULL,
  `url` varchar(500) DEFAULT NULL,
  `titulo` varchar(500) DEFAULT NULL,
  `post_type` varchar(40) DEFAULT NULL,
  `atualizado_em` datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`site`,`post_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `gam_post_valuemap`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `gam_post_valuemap` (
  `value_id` bigint(20) NOT NULL,
  `post_id` int(11) NOT NULL,
  `atualizado_em` datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`value_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `google_oauth_app`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `google_oauth_app` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `client_id` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `client_secret` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `redirect_uri` varchar(500) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'https://dash.insightupmidia.com/oauth_callback.php',
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `joinads_earnings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `joinads_earnings` (
  `data` date NOT NULL,
  `domain` varchar(60) NOT NULL,
  `impressions` int(11) DEFAULT '0',
  `requests_served` int(11) DEFAULT '0',
  `unfilled` int(11) DEFAULT '0',
  `revenue` decimal(10,2) DEFAULT '0.00',
  `revenue_client` decimal(10,2) DEFAULT '0.00',
  `ecpm` decimal(8,2) DEFAULT '0.00',
  `pmr` decimal(6,2) DEFAULT '0.00',
  `active_view` decimal(6,2) DEFAULT '0.00',
  `clicks` int(11) DEFAULT '0',
  `ctr` decimal(6,2) DEFAULT '0.00',
  `fill_rate` decimal(6,2) DEFAULT '0.00',
  `atualizado_em` datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`data`,`domain`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `metas`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `metas` (
  `chave` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `valor` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `descricao` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`chave`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `metricas`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `metricas` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `site_id` int(11) NOT NULL,
  `data` date NOT NULL,
  `inv` decimal(12,2) DEFAULT '0.00',
  `conv` int(11) DEFAULT '0',
  `clq` int(11) DEFAULT '0',
  `cac` decimal(10,4) DEFAULT '0.0000',
  `ctr` decimal(10,6) DEFAULT '0.000000',
  `cpc` decimal(10,4) DEFAULT '0.0000',
  `cpm` decimal(10,4) DEFAULT '0.0000',
  `connect_pct` decimal(10,6) DEFAULT '0.000000',
  `taxa_conv` decimal(10,6) DEFAULT '0.000000',
  `recBRL` decimal(12,4) DEFAULT '0.0000',
  `recUSD` decimal(12,4) DEFAULT '0.0000',
  `rpm` decimal(10,4) DEFAULT '0.0000',
  `rpm_us` decimal(10,4) DEFAULT '0.0000',
  `ctrGam` decimal(10,6) DEFAULT '0.000000',
  `cpcGam` decimal(10,4) DEFAULT '0.0000',
  `cpmGam` decimal(10,4) DEFAULT '0.0000',
  `impTot` bigint(20) DEFAULT '0',
  `impPreen` bigint(20) DEFAULT '0',
  `impNPreen` bigint(20) DEFAULT '0',
  `vis` decimal(10,4) DEFAULT '0.0000',
  `venda_pct` decimal(10,6) DEFAULT '0.000000',
  `match_rate` decimal(10,6) DEFAULT '0.000000',
  `dropoff` decimal(10,6) DEFAULT '0.000000',
  `cobertura` decimal(10,6) DEFAULT '0.000000',
  `arpu` decimal(10,4) DEFAULT '0.0000',
  `resultado` decimal(12,4) DEFAULT '0.0000',
  `roi` decimal(10,6) DEFAULT '0.000000',
  `bounce` decimal(10,6) DEFAULT '0.000000',
  `sess` decimal(12,2) DEFAULT '0.00',
  `pag` decimal(12,2) DEFAULT '0.00',
  `tempo_pag` decimal(10,2) DEFAULT '0.00',
  `scroll` decimal(10,6) DEFAULT '0.000000',
  `usuarios_tot` int(11) DEFAULT '0',
  `usuarios_utm` int(11) DEFAULT '0',
  `push_opt` int(11) DEFAULT '0',
  `wa_clique` int(11) DEFAULT '0',
  `clique_btn` int(11) DEFAULT '0',
  `clique_int` int(11) DEFAULT '0',
  `clique_ext` int(11) DEFAULT '0',
  `acao` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT '',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_site_data` (`site_id`,`data`),
  KEY `idx_site_data` (`site_id`,`data`),
  CONSTRAINT `metricas_ibfk_1` FOREIGN KEY (`site_id`) REFERENCES `sites` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `roas_metricas`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `roas_metricas` (
  `data` date NOT NULL,
  `ad_id` varchar(64) NOT NULL,
  `ad_name` varchar(255) DEFAULT NULL,
  `spend` decimal(14,4) DEFAULT '0.0000',
  `fb_results` int(11) DEFAULT '0',
  `fb_clicks` int(11) DEFAULT '0',
  `fb_impr` bigint(20) DEFAULT '0',
  `gam_rev_micros` bigint(20) DEFAULT '0',
  `gam_impr` bigint(20) DEFAULT '0',
  `gam_clicks` int(11) DEFAULT '0',
  `leads` int(11) DEFAULT '0',
  PRIMARY KEY (`data`,`ad_id`),
  KEY `idx_ad` (`ad_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `site_google_auth`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `site_google_auth` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `site_id` int(11) NOT NULL,
  `service` enum('gam','ga4') COLLATE utf8mb4_unicode_ci NOT NULL,
  `refresh_token` text COLLATE utf8mb4_unicode_ci,
  `access_token` text COLLATE utf8mb4_unicode_ci,
  `token_expiry` datetime DEFAULT NULL,
  `connected_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_site_service` (`site_id`,`service`),
  CONSTRAINT `site_google_auth_ibfk_1` FOREIGN KEY (`site_id`) REFERENCES `sites` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=19 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `sites`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `sites` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nome` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `dominio` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `bm_id` int(11) DEFAULT NULL,
  `fb_account_id` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `gam_network_code` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `gam_oauth_path` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ga4_property_id` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ativo` tinyint(1) DEFAULT '1',
  `criado_em` datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `bm_id` (`bm_id`),
  CONSTRAINT `sites_ibfk_1` FOREIGN KEY (`bm_id`) REFERENCES `bms` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `usuario_sites`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `usuario_sites` (
  `usuario_id` int(11) NOT NULL,
  `site_id` int(11) NOT NULL,
  PRIMARY KEY (`usuario_id`,`site_id`),
  KEY `site_id` (`site_id`),
  CONSTRAINT `usuario_sites_ibfk_1` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`) ON DELETE CASCADE,
  CONSTRAINT `usuario_sites_ibfk_2` FOREIGN KEY (`site_id`) REFERENCES `sites` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `usuarios`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `usuarios` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nome` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `senha_hash` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `role` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT 'viewer',
  `ativo` tinyint(1) DEFAULT '1',
  `criado_em` datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `email` (`email`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;


-- Usuario admin demo (troque a senha apos o primeiro login)
INSERT INTO usuarios (nome,email,senha_hash,role,ativo) VALUES (\"Admin Demo\",\"admin@demo.com\",\"$2y$10$R5W7VW83D79fFyIZPWWpMe1rcL5nnN5Yct9jR914DPKNQ/2RZOzk2\",\"admin\",1);
