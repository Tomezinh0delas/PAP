-- MariaDB dump 10.19  Distrib 10.4.32-MariaDB, for Win64 (AMD64)
--
-- Host: localhost    Database: loona_bd
-- ------------------------------------------------------
-- Server version	10.4.32-MariaDB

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

--
-- Table structure for table `amizades`
--

DROP TABLE IF EXISTS `amizades`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `amizades` (
  `id_amizade` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `id_remetente` bigint(20) unsigned NOT NULL,
  `id_destinatario` bigint(20) unsigned NOT NULL,
  `estado` enum('pendente','aceite','recusada','bloqueada') NOT NULL DEFAULT 'pendente',
  `criado_em` datetime NOT NULL DEFAULT current_timestamp(),
  `atualizado_em` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id_amizade`),
  UNIQUE KEY `uq_amizade` (`id_remetente`,`id_destinatario`),
  KEY `idx_dest` (`id_destinatario`),
  CONSTRAINT `amizades_ibfk_1` FOREIGN KEY (`id_remetente`) REFERENCES `utilizadores` (`id_utilizador`) ON DELETE CASCADE,
  CONSTRAINT `amizades_ibfk_2` FOREIGN KEY (`id_destinatario`) REFERENCES `utilizadores` (`id_utilizador`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `amizades`
--

LOCK TABLES `amizades` WRITE;
/*!40000 ALTER TABLE `amizades` DISABLE KEYS */;
INSERT INTO `amizades` VALUES (1,3,2,'aceite','2026-05-26 10:26:36','2026-05-26 10:27:21'),(2,5,2,'aceite','2026-05-26 15:21:12','2026-05-26 15:27:40');
/*!40000 ALTER TABLE `amizades` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `audit_log`
--

DROP TABLE IF EXISTS `audit_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `audit_log` (
  `id_log` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `id_utilizador` bigint(20) unsigned DEFAULT NULL,
  `evento` varchar(80) NOT NULL,
  `detalhes` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`detalhes`)),
  `ip` varchar(64) DEFAULT NULL,
  `criado_em` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_log`),
  KEY `fk_audit_user` (`id_utilizador`),
  KEY `idx_audit_evento` (`evento`),
  KEY `idx_audit_criado` (`criado_em`),
  CONSTRAINT `fk_audit_user` FOREIGN KEY (`id_utilizador`) REFERENCES `utilizadores` (`id_utilizador`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `audit_log`
--

LOCK TABLES `audit_log` WRITE;
/*!40000 ALTER TABLE `audit_log` DISABLE KEYS */;
/*!40000 ALTER TABLE `audit_log` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `avaliacoes`
--

DROP TABLE IF EXISTS `avaliacoes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `avaliacoes` (
  `id_avaliacao` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `id_encomenda` bigint(20) unsigned DEFAULT NULL,
  `id_avaliador` bigint(20) unsigned NOT NULL,
  `id_avaliado` bigint(20) unsigned NOT NULL,
  `estrelas` tinyint(3) unsigned NOT NULL,
  `comentario` varchar(500) DEFAULT NULL,
  `criado_em` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_avaliacao`),
  KEY `fk_av_enc` (`id_encomenda`),
  KEY `fk_av_avaliador` (`id_avaliador`),
  KEY `idx_av_avaliado` (`id_avaliado`),
  KEY `idx_av_estrelas` (`estrelas`),
  CONSTRAINT `fk_av_avaliado` FOREIGN KEY (`id_avaliado`) REFERENCES `utilizadores` (`id_utilizador`) ON DELETE CASCADE,
  CONSTRAINT `fk_av_avaliador` FOREIGN KEY (`id_avaliador`) REFERENCES `utilizadores` (`id_utilizador`) ON DELETE CASCADE,
  CONSTRAINT `fk_av_enc` FOREIGN KEY (`id_encomenda`) REFERENCES `encomendas` (`id_encomenda`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `avaliacoes`
--

LOCK TABLES `avaliacoes` WRITE;
/*!40000 ALTER TABLE `avaliacoes` DISABLE KEYS */;
/*!40000 ALTER TABLE `avaliacoes` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `badges`
--

DROP TABLE IF EXISTS `badges`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `badges` (
  `id_badge` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `nome` varchar(80) NOT NULL,
  `descricao` varchar(255) DEFAULT NULL,
  `icon_url` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id_badge`),
  UNIQUE KEY `nome` (`nome`)
) ENGINE=InnoDB AUTO_INCREMENT=62 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `badges`
--

LOCK TABLES `badges` WRITE;
/*!40000 ALTER TABLE `badges` DISABLE KEYS */;
INSERT INTO `badges` VALUES (1,'Primeira venda','Concluiu a primeira venda paga.','sale'),(2,'Primeiro pagamento','Fez o primeiro pagamento na Loona.','payment'),(3,'5 vendas','Concluiu cinco vendas pagas.','5'),(4,'Perfil completo','Completou os dados principais do perfil.','profile'),(5,'Vendedor bem avaliado','Mantem media de 4.5 estrelas ou mais.','star');
/*!40000 ALTER TABLE `badges` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `carrinho_itens`
--

DROP TABLE IF EXISTS `carrinho_itens`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `carrinho_itens` (
  `id_item` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `id_carrinho` bigint(20) unsigned NOT NULL,
  `id_produto` bigint(20) unsigned NOT NULL,
  `id_variacao` bigint(20) unsigned DEFAULT NULL,
  `quantidade` int(10) unsigned NOT NULL DEFAULT 1,
  `preco_snapshot` decimal(10,2) NOT NULL,
  `criado_em` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_item`),
  KEY `fk_ci_variacao` (`id_variacao`),
  KEY `idx_ci_carrinho` (`id_carrinho`),
  KEY `idx_ci_produto` (`id_produto`),
  CONSTRAINT `fk_ci_carrinho` FOREIGN KEY (`id_carrinho`) REFERENCES `carrinhos` (`id_carrinho`) ON DELETE CASCADE,
  CONSTRAINT `fk_ci_produto` FOREIGN KEY (`id_produto`) REFERENCES `produtos` (`id_produto`),
  CONSTRAINT `fk_ci_variacao` FOREIGN KEY (`id_variacao`) REFERENCES `produto_variacoes` (`id_variacao`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `carrinho_itens`
--

LOCK TABLES `carrinho_itens` WRITE;
/*!40000 ALTER TABLE `carrinho_itens` DISABLE KEYS */;
/*!40000 ALTER TABLE `carrinho_itens` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `carrinhos`
--

DROP TABLE IF EXISTS `carrinhos`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `carrinhos` (
  `id_carrinho` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `id_utilizador` bigint(20) unsigned NOT NULL,
  `atualizado_em` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id_carrinho`),
  UNIQUE KEY `uk_carrinho_user` (`id_utilizador`),
  CONSTRAINT `fk_carrinho_user` FOREIGN KEY (`id_utilizador`) REFERENCES `utilizadores` (`id_utilizador`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `carrinhos`
--

LOCK TABLES `carrinhos` WRITE;
/*!40000 ALTER TABLE `carrinhos` DISABLE KEYS */;
/*!40000 ALTER TABLE `carrinhos` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `categorias`
--

DROP TABLE IF EXISTS `categorias`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `categorias` (
  `id_categoria` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `id_parent` bigint(20) unsigned DEFAULT NULL,
  `nome` varchar(120) NOT NULL,
  `slug` varchar(140) NOT NULL,
  `ativa` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id_categoria`),
  UNIQUE KEY `uk_categorias_slug` (`slug`),
  KEY `idx_categorias_parent` (`id_parent`),
  CONSTRAINT `fk_categorias_parent` FOREIGN KEY (`id_parent`) REFERENCES `categorias` (`id_categoria`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=13 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `categorias`
--

LOCK TABLES `categorias` WRITE;
/*!40000 ALTER TABLE `categorias` DISABLE KEYS */;
INSERT INTO `categorias` VALUES (1,NULL,'Eletrônica','eletronica',1),(2,NULL,'Telemóveis & Tablets','telemoveis-tablets',1),(3,NULL,'Computadores','computadores',1),(4,NULL,'Roupa & Calçado','roupa-calcado',1),(5,NULL,'Casa & Jardim','casa-jardim',1),(6,NULL,'Desporto & Lazer','desporto-lazer',1),(7,NULL,'Automóvel & Moto','automovel-moto',1),(8,NULL,'Livros & Música','livros-musica',1),(9,NULL,'Brinquedos & Jogos','brinquedos-jogos',1),(10,NULL,'Beleza & Saúde','beleza-saude',1),(11,NULL,'Serviços','servicos',1),(12,NULL,'Outros','outros',1);
/*!40000 ALTER TABLE `categorias` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `conversas`
--

DROP TABLE IF EXISTS `conversas`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `conversas` (
  `id_conversa` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `id_utilizador1` bigint(20) unsigned NOT NULL,
  `id_utilizador2` bigint(20) unsigned NOT NULL,
  `id_produto` bigint(20) unsigned DEFAULT NULL,
  `tipo` enum('geral','produto') NOT NULL DEFAULT 'geral',
  `ultima_mensagem_em` datetime DEFAULT NULL,
  `criado_em` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_conversa`),
  KEY `fk_conv_u2` (`id_utilizador2`),
  KEY `idx_conv_users` (`id_utilizador1`,`id_utilizador2`),
  KEY `idx_conv_prod` (`id_produto`),
  CONSTRAINT `fk_conv_prod` FOREIGN KEY (`id_produto`) REFERENCES `produtos` (`id_produto`) ON DELETE SET NULL,
  CONSTRAINT `fk_conv_u1` FOREIGN KEY (`id_utilizador1`) REFERENCES `utilizadores` (`id_utilizador`) ON DELETE CASCADE,
  CONSTRAINT `fk_conv_u2` FOREIGN KEY (`id_utilizador2`) REFERENCES `utilizadores` (`id_utilizador`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `conversas`
--

LOCK TABLES `conversas` WRITE;
/*!40000 ALTER TABLE `conversas` DISABLE KEYS */;
INSERT INTO `conversas` VALUES (1,2,3,2,'geral',NULL,'2026-05-07 11:16:24'),(2,3,4,1,'geral','2026-05-21 15:26:16','2026-05-07 12:33:33'),(3,2,3,1,'geral','2026-05-07 12:50:23','2026-05-07 12:49:06'),(4,2,3,3,'geral','2026-05-21 12:23:24','2026-05-07 13:05:31'),(5,2,3,NULL,'produto','2026-05-28 17:28:14','2026-05-21 12:26:09'),(6,2,5,NULL,'produto','2026-05-27 23:12:43','2026-05-26 12:10:25'),(7,3,5,13,'geral','2026-05-28 17:29:13','2026-05-28 17:25:40');
/*!40000 ALTER TABLE `conversas` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `denuncias`
--

DROP TABLE IF EXISTS `denuncias`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `denuncias` (
  `id_denuncia` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `id_denunciante` bigint(20) unsigned NOT NULL,
  `alvo_tipo` enum('utilizador','produto','mensagem') NOT NULL,
  `alvo_id` bigint(20) unsigned NOT NULL,
  `motivo` enum('spam','burla','conteudo','assédio','ilegal','outro') NOT NULL,
  `descricao` varchar(800) DEFAULT NULL,
  `estado` enum('aberta','em_analise','resolvida','rejeitada') NOT NULL DEFAULT 'aberta',
  `criado_em` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_denuncia`),
  KEY `fk_den_denunciante` (`id_denunciante`),
  KEY `idx_den_estado` (`estado`),
  KEY `idx_den_alvo` (`alvo_tipo`,`alvo_id`),
  CONSTRAINT `fk_den_denunciante` FOREIGN KEY (`id_denunciante`) REFERENCES `utilizadores` (`id_utilizador`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `denuncias`
--

LOCK TABLES `denuncias` WRITE;
/*!40000 ALTER TABLE `denuncias` DISABLE KEYS */;
/*!40000 ALTER TABLE `denuncias` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `encomenda_itens`
--

DROP TABLE IF EXISTS `encomenda_itens`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `encomenda_itens` (
  `id_item` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `id_encomenda` bigint(20) unsigned NOT NULL,
  `id_produto` bigint(20) unsigned NOT NULL,
  `id_vendedor` bigint(20) unsigned NOT NULL,
  `id_variacao` bigint(20) unsigned DEFAULT NULL,
  `titulo_snapshot` varchar(160) NOT NULL,
  `preco_unitario` decimal(10,2) NOT NULL,
  `quantidade` int(10) unsigned NOT NULL DEFAULT 1,
  `subtotal` decimal(10,2) NOT NULL,
  PRIMARY KEY (`id_item`),
  KEY `fk_ei_produto` (`id_produto`),
  KEY `fk_ei_variacao` (`id_variacao`),
  KEY `idx_ei_encomenda` (`id_encomenda`),
  KEY `idx_ei_vendedor` (`id_vendedor`),
  CONSTRAINT `fk_ei_encomenda` FOREIGN KEY (`id_encomenda`) REFERENCES `encomendas` (`id_encomenda`) ON DELETE CASCADE,
  CONSTRAINT `fk_ei_produto` FOREIGN KEY (`id_produto`) REFERENCES `produtos` (`id_produto`),
  CONSTRAINT `fk_ei_variacao` FOREIGN KEY (`id_variacao`) REFERENCES `produto_variacoes` (`id_variacao`) ON DELETE SET NULL,
  CONSTRAINT `fk_ei_vendedor` FOREIGN KEY (`id_vendedor`) REFERENCES `utilizadores` (`id_utilizador`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `encomenda_itens`
--

LOCK TABLES `encomenda_itens` WRITE;
/*!40000 ALTER TABLE `encomenda_itens` DISABLE KEYS */;
/*!40000 ALTER TABLE `encomenda_itens` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `encomendas`
--

DROP TABLE IF EXISTS `encomendas`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `encomendas` (
  `id_encomenda` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `id_comprador` bigint(20) unsigned NOT NULL,
  `id_endereco_envio` bigint(20) unsigned DEFAULT NULL,
  `total` decimal(10,2) NOT NULL DEFAULT 0.00,
  `moeda` char(3) NOT NULL DEFAULT 'EUR',
  `estado` enum('criada','a_pagar','paga','em_preparacao','enviada','concluida','cancelada','reembolsada','em_disputa') NOT NULL DEFAULT 'criada',
  `criado_em` datetime NOT NULL DEFAULT current_timestamp(),
  `atualizado_em` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id_encomenda`),
  KEY `fk_encomendas_endereco` (`id_endereco_envio`),
  KEY `idx_encomendas_comprador` (`id_comprador`),
  KEY `idx_encomendas_estado` (`estado`),
  CONSTRAINT `fk_encomendas_comprador` FOREIGN KEY (`id_comprador`) REFERENCES `utilizadores` (`id_utilizador`),
  CONSTRAINT `fk_encomendas_endereco` FOREIGN KEY (`id_endereco_envio`) REFERENCES `enderecos` (`id_endereco`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `encomendas`
--

LOCK TABLES `encomendas` WRITE;
/*!40000 ALTER TABLE `encomendas` DISABLE KEYS */;
/*!40000 ALTER TABLE `encomendas` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `enderecos`
--

DROP TABLE IF EXISTS `enderecos`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `enderecos` (
  `id_endereco` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `id_utilizador` bigint(20) unsigned NOT NULL,
  `nome_destinatario` varchar(120) NOT NULL,
  `telemovel` varchar(30) DEFAULT NULL,
  `linha1` varchar(190) NOT NULL,
  `linha2` varchar(190) DEFAULT NULL,
  `cidade` varchar(120) NOT NULL,
  `distrito` varchar(120) DEFAULT NULL,
  `codigo_postal` varchar(20) NOT NULL,
  `pais` varchar(2) NOT NULL DEFAULT 'PT',
  `tipo` enum('envio','faturacao','ambos') NOT NULL DEFAULT 'ambos',
  `principal` tinyint(1) NOT NULL DEFAULT 0,
  `criado_em` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_endereco`),
  KEY `idx_enderecos_user` (`id_utilizador`),
  KEY `idx_enderecos_principal` (`principal`),
  CONSTRAINT `fk_enderecos_utilizador` FOREIGN KEY (`id_utilizador`) REFERENCES `utilizadores` (`id_utilizador`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `enderecos`
--

LOCK TABLES `enderecos` WRITE;
/*!40000 ALTER TABLE `enderecos` DISABLE KEYS */;
/*!40000 ALTER TABLE `enderecos` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `envios`
--

DROP TABLE IF EXISTS `envios`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `envios` (
  `id_envio` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `id_encomenda` bigint(20) unsigned NOT NULL,
  `transportadora` varchar(80) DEFAULT NULL,
  `tracking_code` varchar(120) DEFAULT NULL,
  `estado` enum('pendente','etiqueta_criada','em_transito','entregue','devolvido') NOT NULL DEFAULT 'pendente',
  `enviado_em` datetime DEFAULT NULL,
  `entregue_em` datetime DEFAULT NULL,
  PRIMARY KEY (`id_envio`),
  KEY `idx_envios_estado` (`estado`),
  KEY `idx_envios_encomenda` (`id_encomenda`),
  CONSTRAINT `fk_envios_encomenda` FOREIGN KEY (`id_encomenda`) REFERENCES `encomendas` (`id_encomenda`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `envios`
--

LOCK TABLES `envios` WRITE;
/*!40000 ALTER TABLE `envios` DISABLE KEYS */;
/*!40000 ALTER TABLE `envios` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `favoritos`
--

DROP TABLE IF EXISTS `favoritos`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `favoritos` (
  `id_utilizador` bigint(20) unsigned NOT NULL,
  `id_produto` bigint(20) unsigned NOT NULL,
  `criado_em` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_utilizador`,`id_produto`),
  KEY `fk_fav_prod` (`id_produto`),
  CONSTRAINT `fk_fav_prod` FOREIGN KEY (`id_produto`) REFERENCES `produtos` (`id_produto`) ON DELETE CASCADE,
  CONSTRAINT `fk_fav_user` FOREIGN KEY (`id_utilizador`) REFERENCES `utilizadores` (`id_utilizador`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `favoritos`
--

LOCK TABLES `favoritos` WRITE;
/*!40000 ALTER TABLE `favoritos` DISABLE KEYS */;
INSERT INTO `favoritos` VALUES (2,13,'2026-05-27 16:50:23'),(3,9,'2026-05-28 16:15:41'),(5,9,'2026-05-26 15:21:27'),(5,11,'2026-05-27 23:15:27');
/*!40000 ALTER TABLE `favoritos` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `gamificacao_perfil`
--

DROP TABLE IF EXISTS `gamificacao_perfil`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `gamificacao_perfil` (
  `id_utilizador` bigint(20) unsigned NOT NULL,
  `xp` int(10) unsigned NOT NULL DEFAULT 0,
  `nivel` int(10) unsigned NOT NULL DEFAULT 1,
  `trust_score` decimal(5,2) NOT NULL DEFAULT 0.00,
  `total_vendas` int(10) unsigned NOT NULL DEFAULT 0,
  `total_reviews` int(10) unsigned NOT NULL DEFAULT 0,
  `streak_dias` int(10) unsigned NOT NULL DEFAULT 0,
  `atualizado_em` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id_utilizador`),
  CONSTRAINT `fk_gam_user` FOREIGN KEY (`id_utilizador`) REFERENCES `utilizadores` (`id_utilizador`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `gamificacao_perfil`
--

LOCK TABLES `gamificacao_perfil` WRITE;
/*!40000 ALTER TABLE `gamificacao_perfil` DISABLE KEYS */;
INSERT INTO `gamificacao_perfil` VALUES (1,0,1,0.00,0,0,0,'2026-05-28 16:45:07'),(2,920,4,0.00,5,0,0,'2026-05-28 17:28:14'),(3,260,2,0.00,1,0,0,'2026-05-28 17:28:14'),(5,340,2,0.00,2,0,0,'2026-05-28 17:16:31'),(6,0,1,0.00,0,0,0,'2026-06-01 18:45:33'),(7,0,1,0.00,0,0,0,'2026-06-19 20:47:42');
/*!40000 ALTER TABLE `gamificacao_perfil` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `ia_chat_messages`
--

DROP TABLE IF EXISTS `ia_chat_messages`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `ia_chat_messages` (
  `id_chat_mensagem` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `id_chat` bigint(20) unsigned NOT NULL,
  `role` varchar(16) NOT NULL,
  `conteudo` mediumtext NOT NULL,
  `provider` varchar(32) NOT NULL DEFAULT 'local',
  `modelo` varchar(80) NOT NULL DEFAULT '',
  `intent` varchar(64) NOT NULL DEFAULT '',
  `confianca` int(11) NOT NULL DEFAULT 0,
  `matched_by` varchar(32) NOT NULL DEFAULT '',
  `metadata_json` longtext DEFAULT NULL,
  `criado_em` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_chat_mensagem`),
  KEY `idx_ia_chat_messages_chat` (`id_chat`,`id_chat_mensagem`),
  CONSTRAINT `fk_ia_chat_messages_chat` FOREIGN KEY (`id_chat`) REFERENCES `ia_chats` (`id_chat`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=13 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `ia_chat_messages`
--

LOCK TABLES `ia_chat_messages` WRITE;
/*!40000 ALTER TABLE `ia_chat_messages` DISABLE KEYS */;
INSERT INTO `ia_chat_messages` VALUES (3,2,'user','ola loona','user','','',0,'','{\"source\":\"manual\"}','2026-06-19 23:10:25'),(4,2,'assistant','Sou a assistente da Loona. O meu foco e ajudar-te a usar a plataforma: vender, comprar, negociar, pagar, acompanhar encomendas, gerir perfil e resolver duvidas comuns.','local','local-intents','small_talk',100,'rule','{\"selected\":[\"small_talk\"]}','2026-06-19 23:10:25'),(5,2,'user','tas bem?','user','','',0,'','{\"source\":\"manual\"}','2026-06-19 23:10:31'),(6,2,'assistant','Ainda nao consegui perceber exatamente o que queres fazer.\n\nO tema mais provavel neste momento e encomendas.\n\nPara eu acertar ja na proxima, tenta uma destas formas:\n1. Diz o objetivo: \"quero vender uma peca\".\n2. Diz o erro: \"nao consigo pagar com MB Way\".\n3. Diz a pagina ou estado: \"a encomenda esta paga\".','local','local-intents','encomenda',8,'fallback','{\"selected\":[]}','2026-06-19 23:10:31'),(7,2,'user','fodassse es mesmo burra','user','','',0,'','{\"source\":\"manual\"}','2026-06-19 23:10:38'),(8,2,'assistant','Sou a assistente da Loona. O meu foco e ajudar-te a usar a plataforma: vender, comprar, negociar, pagar, acompanhar encomendas, gerir perfil e resolver duvidas comuns.','local','local-intents','small_talk',100,'rule','{\"selected\":[\"small_talk\"]}','2026-06-19 23:10:38'),(9,2,'user','ok','user','','',0,'','{\"source\":\"manual\"}','2026-06-19 23:16:39'),(10,2,'assistant','Ainda nao consegui perceber exatamente o que queres fazer.\n\nNeste momento estou em modo local da Loona. Respondo melhor a duvidas sobre compras, vendas, propostas, pagamentos, mensagens, perfil, favoritos, notificacoes, conta e feed.\n\nPara eu acertar ja na proxima, tenta uma destas formas:\n1. Diz o objetivo: \"quero vender uma peca\".\n2. Diz o erro: \"nao consigo pagar com MB Way\".\n3. Diz a pagina ou estado: \"a encomenda esta paga\".\n4. Se queres respostas mais livres, ativa a IA real com a chave da OpenAI.','local','local-intents','',0,'fallback','{\"selected\":[]}','2026-06-19 23:16:39'),(11,3,'user','tudo bem?','user','','',0,'','{\"source\":\"manual\"}','2026-06-19 23:16:47'),(12,3,'assistant','Neste momento a Loona esta em modo local e ainda nao tem IA livre ativa. Consigo ajudar bem com perguntas sobre o proprio site, mas para temas gerais ou externos preciso da chave OpenAI ligada em config/ai.local.php ou na variavel OPENAI_API_KEY.','local','local-intents','local_limit',10,'mode','{\"selected\":[\"local_limit\"]}','2026-06-19 23:16:47');
/*!40000 ALTER TABLE `ia_chat_messages` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `ia_chats`
--

DROP TABLE IF EXISTS `ia_chats`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `ia_chats` (
  `id_chat` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `id_utilizador` bigint(20) unsigned NOT NULL,
  `titulo` varchar(160) NOT NULL DEFAULT 'Novo chat',
  `titulo_auto` tinyint(1) NOT NULL DEFAULT 1,
  `provider_ultimo` varchar(32) NOT NULL DEFAULT 'local',
  `modelo_ultimo` varchar(80) NOT NULL DEFAULT '',
  `criado_em` datetime NOT NULL DEFAULT current_timestamp(),
  `atualizado_em` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `ultima_msg_em` datetime DEFAULT NULL,
  PRIMARY KEY (`id_chat`),
  KEY `idx_ia_chats_user` (`id_utilizador`,`ultima_msg_em`),
  CONSTRAINT `fk_ia_chats_user` FOREIGN KEY (`id_utilizador`) REFERENCES `utilizadores` (`id_utilizador`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `ia_chats`
--

LOCK TABLES `ia_chats` WRITE;
/*!40000 ALTER TABLE `ia_chats` DISABLE KEYS */;
INSERT INTO `ia_chats` VALUES (2,7,'Ola Tas Bem',1,'local','local-intents','2026-06-19 23:10:16','2026-06-19 23:16:39','2026-06-19 23:16:39'),(3,7,'Tudo Bem',1,'local','local-intents','2026-06-19 23:16:43','2026-06-19 23:16:47','2026-06-19 23:16:47'),(4,1,'Novo chat',1,'local','','2026-06-22 19:16:14','2026-06-22 19:16:14',NULL);
/*!40000 ALTER TABLE `ia_chats` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `ia_feedback`
--

DROP TABLE IF EXISTS `ia_feedback`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `ia_feedback` (
  `id_feedback` int(11) NOT NULL AUTO_INCREMENT,
  `id_utilizador` int(11) DEFAULT NULL,
  `mensagem_utilizador` varchar(500) NOT NULL,
  `resposta_assistente` text NOT NULL,
  `intent_prevista` varchar(64) NOT NULL,
  `confianca` int(11) NOT NULL DEFAULT 0,
  `util` tinyint(1) NOT NULL,
  `criado_em` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_feedback`),
  KEY `idx_ia_feedback_intent` (`intent_prevista`),
  KEY `idx_ia_feedback_user` (`id_utilizador`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `ia_feedback`
--

LOCK TABLES `ia_feedback` WRITE;
/*!40000 ALTER TABLE `ia_feedback` DISABLE KEYS */;
INSERT INTO `ia_feedback` VALUES (2,7,'tudobem?','Ainda nao consegui perceber exatamente o que queres fazer.\n\nO tema mais provavel neste momento e cancelamentos e reembolsos.\n\nPara eu acertar ja na proxima, tenta uma destas formas:\n1. Diz o objetivo: \"quero vender uma peca\".\n2. Diz o erro: \"nao consigo pagar com MB Way\".\n3. Diz a pagina ou estado: \"a encomenda esta paga\".','reembolso_cancelamento',8,0,'2026-06-19 21:44:25');
/*!40000 ALTER TABLE `ia_feedback` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `ia_knowledge`
--

DROP TABLE IF EXISTS `ia_knowledge`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `ia_knowledge` (
  `id_facto` int(11) NOT NULL AUTO_INCREMENT,
  `titulo` varchar(160) NOT NULL,
  `conteudo` text NOT NULL,
  `conteudo_norm` text NOT NULL,
  `tags` varchar(500) NOT NULL DEFAULT '',
  `ativo` tinyint(1) NOT NULL DEFAULT 1,
  `criado_por` int(11) DEFAULT NULL,
  `vezes_usado` int(11) NOT NULL DEFAULT 0,
  `criado_em` timestamp NOT NULL DEFAULT current_timestamp(),
  `atualizado_em` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id_facto`),
  KEY `idx_ia_knowledge_active` (`ativo`),
  KEY `idx_ia_knowledge_creator` (`criado_por`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `ia_knowledge`
--

LOCK TABLES `ia_knowledge` WRITE;
/*!40000 ALTER TABLE `ia_knowledge` DISABLE KEYS */;
/*!40000 ALTER TABLE `ia_knowledge` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `ia_learning_examples`
--

DROP TABLE IF EXISTS `ia_learning_examples`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `ia_learning_examples` (
  `id_exemplo` int(11) NOT NULL AUTO_INCREMENT,
  `intent_id` varchar(64) NOT NULL,
  `frase` varchar(500) NOT NULL,
  `frase_norm` varchar(500) NOT NULL,
  `tokens` text NOT NULL,
  `peso` decimal(8,3) NOT NULL DEFAULT 1.000,
  `positivos` int(11) NOT NULL DEFAULT 0,
  `negativos` int(11) NOT NULL DEFAULT 0,
  `origem` varchar(24) NOT NULL DEFAULT 'feedback',
  `id_utilizador` int(11) DEFAULT NULL,
  `criado_em` timestamp NOT NULL DEFAULT current_timestamp(),
  `atualizado_em` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id_exemplo`),
  UNIQUE KEY `uniq_ia_phrase` (`intent_id`,`frase_norm`(190)),
  KEY `idx_ia_intent` (`intent_id`),
  KEY `idx_ia_weight` (`peso`)
) ENGINE=InnoDB AUTO_INCREMENT=141 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `ia_learning_examples`
--

LOCK TABLES `ia_learning_examples` WRITE;
/*!40000 ALTER TABLE `ia_learning_examples` DISABLE KEYS */;
INSERT INTO `ia_learning_examples` VALUES (1,'comprar','curti desta peça como compro','curti desta peca como compro','[\"curti\",\"desta\",\"peca\",\"compro\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(2,'comprar','quero ficar com isto','quero ficar com isto','[\"quero\",\"ficar\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(3,'comprar','como compro esta cena','como compro esta cena','[\"compro\",\"cena\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(4,'comprar','onde fecho a compra','onde fecho a compra','[\"fecho\",\"compra\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(5,'comprar','posso comprar direto ao vendedor','posso comprar direto ao vendedor','[\"posso\",\"comprar\",\"direto\",\"vendedor\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(6,'comprar','como mando mensagem para comprar','como mando mensagem para comprar','[\"mando\",\"mensagem\",\"comprar\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(7,'comprar','quero bazar com esta roupa comprada','quero bazar com esta roupa comprada','[\"quero\",\"bazar\",\"roupa\",\"comprada\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(8,'vender','quero meter umas cenas à venda','quero meter umas cenas a venda','[\"quero\",\"meter\",\"cenas\",\"venda\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(9,'vender','como publico roupa','como publico roupa','[\"publico\",\"roupa\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(10,'vender','onde anuncio uma peça','onde anuncio uma peca','[\"anuncio\",\"peca\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(11,'vender','bro quero vender isto','bro quero vender isto','[\"bro\",\"quero\",\"vender\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(12,'vender','como ponho drip à venda','como ponho drip a venda','[\"ponho\",\"drip\",\"venda\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(13,'vender','tenho roupa para vender onde coloco','tenho roupa para vender onde coloco','[\"roupa\",\"vender\",\"coloco\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(14,'vender','como crio anúncio rápido','como crio anuncio rapido','[\"crio\",\"anuncio\",\"rapido\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(15,'editar_anuncio','enganei me no preço do anúncio','enganei me no preco do anuncio','[\"enganei\",\"preco\",\"anuncio\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(16,'editar_anuncio','como mudo as fotos do produto','como mudo as fotos do produto','[\"mudo\",\"fotos\",\"produto\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(17,'editar_anuncio','quero apagar uma venda','quero apagar uma venda','[\"quero\",\"apagar\",\"venda\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(18,'editar_anuncio','posso alterar a descrição da peça','posso alterar a descricao da peca','[\"posso\",\"alterar\",\"descricao\",\"peca\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(19,'editar_anuncio','como marco isto como vendido','como marco isto como vendido','[\"marco\",\"vendido\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(20,'proposta','dá para mandar oferta','da para mandar oferta','[\"mandar\",\"oferta\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(21,'proposta','como faço preço mais baixo','como faco preco mais baixo','[\"faco\",\"preco\",\"mais\",\"baixo\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(22,'proposta','quero negociar com o vendedor','quero negociar com o vendedor','[\"quero\",\"negociar\",\"vendedor\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(23,'proposta','mando proposta onde','mando proposta onde','[\"mando\",\"proposta\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(24,'proposta','como peço desconto nesta peça','como peco desconto nesta peca','[\"peco\",\"desconto\",\"nesta\",\"peca\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(25,'proposta','bro posso fazer proposta','bro posso fazer proposta','[\"bro\",\"posso\",\"fazer\",\"proposta\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(26,'proposta','o vendedor aceita ofertas','o vendedor aceita ofertas','[\"vendedor\",\"aceita\",\"ofertas\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(27,'prazo_48h','quanto tempo tenho para pagar','quanto tempo tenho para pagar','[\"quanto\",\"tempo\",\"pagar\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(28,'prazo_48h','o timer acabou e agora','o timer acabou e agora','[\"timer\",\"acabou\",\"agora\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(29,'prazo_48h','a proposta expira quando','a proposta expira quando','[\"proposta\",\"expira\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(30,'prazo_48h','tenho só dois dias para pagar','tenho so dois dias para pagar','[\"so\",\"dois\",\"dias\",\"pagar\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(31,'prazo_48h','48 horas começa quando','48 horas comeca quando','[\"48\",\"horas\",\"comeca\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(32,'pagamento','mb way dá para pagar','mb way da para pagar','[\"mb\",\"way\",\"pagar\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(33,'pagamento','quais pagamentos aceitam','quais pagamentos aceitam','[\"pagamentos\",\"aceitam\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(34,'pagamento','posso pagar por paypal','posso pagar por paypal','[\"posso\",\"pagar\",\"paypal\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(35,'pagamento','tem multibanco','tem multibanco','[\"multibanco\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(36,'pagamento','como pago depois da proposta','como pago depois da proposta','[\"pago\",\"depois\",\"proposta\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(37,'pagamento','cartão funciona aqui','cartao funciona aqui','[\"cartao\",\"funciona\",\"aqui\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(38,'pagamento','dá cripto ou paysafe','da cripto ou paysafe','[\"cripto\",\"paysafe\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(39,'erro_pagamento','mano o mbway não dá','mano o mbway nao da','[\"mano\",\"mbway\",\"nao\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(40,'erro_pagamento','não consigo pagar isto','nao consigo pagar isto','[\"nao\",\"consigo\",\"pagar\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(41,'erro_pagamento','pagamento deu erro','pagamento deu erro','[\"pagamento\",\"deu\",\"erro\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(42,'erro_pagamento','cartão recusado','cartao recusado','[\"cartao\",\"recusado\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(43,'erro_pagamento','paypal falhou','paypal falhou','[\"paypal\",\"falhou\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(44,'erro_pagamento','a referência não funciona','a referencia nao funciona','[\"referencia\",\"nao\",\"funciona\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(45,'erro_pagamento','tou preso no pagamento','tou preso no pagamento','[\"tou\",\"preso\",\"pagamento\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(46,'erro_pagamento','o botão de pagar não vai','o botao de pagar nao vai','[\"botao\",\"pagar\",\"nao\",\"vai\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(47,'envio','quem envia a roupa','quem envia a roupa','[\"envia\",\"roupa\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(48,'envio','como combino portes','como combino portes','[\"combino\",\"portes\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(49,'envio','a transportadora é qual','a transportadora e qual','[\"transportadora\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(50,'envio','onde meto a morada','onde meto a morada','[\"meto\",\"morada\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(51,'envio','o vendedor manda por correio','o vendedor manda por correio','[\"vendedor\",\"manda\",\"correio\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(52,'envio','como faço entrega','como faco entrega','[\"faco\",\"entrega\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(53,'encomenda','onde vejo o pedido','onde vejo o pedido','[\"vejo\",\"pedido\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(54,'encomenda','a minha encomenda está onde','a minha encomenda esta onde','[\"encomenda\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(55,'encomenda','estado da compra','estado da compra','[\"estado\",\"compra\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(56,'encomenda','o que significa em preparação','o que significa em preparacao','[\"significa\",\"preparacao\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(57,'encomenda','já paguei e agora','ja paguei e agora','[\"ja\",\"paguei\",\"agora\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(58,'encomenda','como sei se foi enviada','como sei se foi enviada','[\"sei\",\"foi\",\"enviada\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(59,'mensagens','como falo com o vendedor','como falo com o vendedor','[\"falo\",\"vendedor\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(60,'mensagens','onde está o chat','onde esta o chat','[\"chat\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(61,'mensagens','não acho a conversa','nao acho a conversa','[\"nao\",\"acho\",\"conversa\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(62,'mensagens','quero mandar dm','quero mandar dm','[\"quero\",\"mandar\",\"dm\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(63,'mensagens','as mensagens não aparecem','as mensagens nao aparecem','[\"mensagens\",\"nao\",\"aparecem\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(64,'mensagens','como contacto quem vende','como contacto quem vende','[\"contacto\",\"vende\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(65,'favoritos','como guardo esta cena','como guardo esta cena','[\"guardo\",\"cena\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(66,'favoritos','onde vejo os likes','onde vejo os likes','[\"vejo\",\"likes\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(67,'favoritos','meti coração onde fica','meti coracao onde fica','[\"meti\",\"coracao\",\"fica\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(68,'favoritos','quero favoritar produto','quero favoritar produto','[\"quero\",\"favoritar\",\"produto\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(69,'favoritos','como tiro dos favoritos','como tiro dos favoritos','[\"tiro\",\"favoritos\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(70,'feed','porque aparece isto no para ti','porque aparece isto no para ti','[\"aparece\",\"ti\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(71,'feed','o feed está estranho','o feed esta estranho','[\"feed\",\"estranho\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(72,'feed','quero recomendações melhores','quero recomendacoes melhores','[\"quero\",\"recomendacoes\",\"melhores\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(73,'feed','como personaliza o feed','como personaliza o feed','[\"personaliza\",\"feed\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(74,'feed','isto não é o meu estilo','isto nao e o meu estilo','[\"nao\",\"estilo\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(75,'preferencias','como mudo os meus gostos','como mudo os meus gostos','[\"mudo\",\"gostos\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(76,'preferencias','onde meto tamanhos','onde meto tamanhos','[\"meto\",\"tamanhos\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(77,'preferencias','quero alterar interesses','quero alterar interesses','[\"quero\",\"alterar\",\"interesses\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(78,'preferencias','mudar moeda preferida','mudar moeda preferida','[\"mudar\",\"moeda\",\"preferida\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(79,'preferencias','definir estilo de roupa','definir estilo de roupa','[\"definir\",\"estilo\",\"roupa\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(80,'perfil','como mudo a foto','como mudo a foto','[\"mudo\",\"foto\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(81,'perfil','quero alterar bio','quero alterar bio','[\"quero\",\"alterar\",\"bio\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(82,'perfil','onde edito username','onde edito username','[\"edito\",\"username\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(83,'perfil','meu perfil está incompleto','meu perfil esta incompleto','[\"perfil\",\"incompleto\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(84,'perfil','como vejo o meu perfil','como vejo o meu perfil','[\"vejo\",\"perfil\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(85,'avaliacoes','como dou estrelas','como dou estrelas','[\"dou\",\"estrelas\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(86,'avaliacoes','quero avaliar vendedor','quero avaliar vendedor','[\"quero\",\"avaliar\",\"vendedor\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(87,'avaliacoes','onde deixo review','onde deixo review','[\"deixo\",\"review\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(88,'avaliacoes','feedback depois da compra','feedback depois da compra','[\"feedback\",\"depois\",\"compra\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(89,'avaliacoes','trust score é o quê','trust score e o que','[\"trust\",\"score\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(90,'seguidores','como sigo alguém','como sigo alguem','[\"sigo\",\"alguem\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(91,'seguidores','seguir é igual a amigo','seguir e igual a amigo','[\"seguir\",\"igual\",\"amigo\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(92,'seguidores','quero deixar de seguir','quero deixar de seguir','[\"quero\",\"deixar\",\"seguir\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(93,'seguidores','onde vejo seguidores','onde vejo seguidores','[\"vejo\",\"seguidores\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(94,'amigos','como adiciono amigo','como adiciono amigo','[\"adiciono\",\"amigo\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(95,'amigos','pedido de amizade onde está','pedido de amizade onde esta','[\"pedido\",\"amizade\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(96,'amigos','quero aceitar amizade','quero aceitar amizade','[\"quero\",\"aceitar\",\"amizade\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(97,'amigos','remover amigo','remover amigo','[\"remover\",\"amigo\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(98,'amigos','convite pendente','convite pendente','[\"convite\",\"pendente\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(99,'notificacoes','não recebi aviso','nao recebi aviso','[\"nao\",\"recebi\",\"aviso\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(100,'notificacoes','as notificações sumiram','as notificacoes sumiram','[\"notificacoes\",\"sumiram\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(101,'notificacoes','contador preso','contador preso','[\"contador\",\"preso\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(102,'notificacoes','alerta de mensagem não aparece','alerta de mensagem nao aparece','[\"alerta\",\"mensagem\",\"nao\",\"aparece\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(103,'seguranca','isto parece scam','isto parece scam','[\"parece\",\"scam\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(104,'seguranca','acho que é burla','acho que e burla','[\"acho\",\"burla\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(105,'seguranca','vendedor suspeito','vendedor suspeito','[\"vendedor\",\"suspeito\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(106,'seguranca','como denuncio','como denuncio','[\"denuncio\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(107,'seguranca','conta falsa','conta falsa','[\"conta\",\"falsa\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(108,'seguranca','produto fake','produto fake','[\"produto\",\"fake\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(109,'seguranca','estão a tentar enganar me','estao a tentar enganar me','[\"estao\",\"tentar\",\"enganar\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(110,'login_conta','não consigo entrar','nao consigo entrar','[\"nao\",\"consigo\",\"entrar\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(111,'login_conta','onde faço login','onde faco login','[\"faco\",\"login\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(112,'login_conta','como crio conta','como crio conta','[\"crio\",\"conta\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(113,'login_conta','quero sair da conta','quero sair da conta','[\"quero\",\"sair\",\"conta\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(114,'login_conta','esqueci a senha','esqueci a senha','[\"esqueci\",\"senha\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(115,'login_conta','email não entra','email nao entra','[\"email\",\"nao\",\"entra\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(116,'niveis','como subo de nível','como subo de nivel','[\"subo\",\"nivel\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(117,'niveis','badge serve para quê','badge serve para que','[\"badge\",\"serve\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(118,'niveis','reputação do vendedor','reputacao do vendedor','[\"reputacao\",\"vendedor\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(119,'niveis','como ganho confiança','como ganho confianca','[\"ganho\",\"confianca\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(120,'admin','onde fica o backoffice','onde fica o backoffice','[\"fica\",\"backoffice\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(121,'admin','admin não abre','admin nao abre','[\"admin\",\"nao\",\"abre\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:16','2026-05-28 09:40:16'),(122,'admin','como vejo tabelas','como vejo tabelas','[\"vejo\",\"tabelas\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:17','2026-05-28 09:40:17'),(123,'admin','gerir utilizadores','gerir utilizadores','[\"gerir\",\"utilizadores\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:17','2026-05-28 09:40:17'),(124,'reembolso_cancelamento','quero cancelar compra','quero cancelar compra','[\"quero\",\"cancelar\",\"compra\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:17','2026-05-28 09:40:17'),(125,'reembolso_cancelamento','como peço reembolso','como peco reembolso','[\"peco\",\"reembolso\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:17','2026-05-28 09:40:17'),(126,'reembolso_cancelamento','devolver dinheiro','devolver dinheiro','[\"devolver\",\"dinheiro\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:17','2026-05-28 09:40:17'),(127,'reembolso_cancelamento','produto veio mal','produto veio mal','[\"produto\",\"veio\",\"mal\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:17','2026-05-28 09:40:17'),(128,'reembolso_cancelamento','cancelar encomenda paga','cancelar encomenda paga','[\"cancelar\",\"encomenda\",\"paga\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:17','2026-05-28 09:40:17'),(129,'ajuda','o que podes fazer','o que podes fazer','[\"podes\",\"fazer\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:17','2026-05-28 09:40:17'),(130,'ajuda','ajuda aí','ajuda ai','[\"ajuda\",\"ai\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:17','2026-05-28 09:40:17'),(131,'ajuda','não sei usar isto','nao sei usar isto','[\"nao\",\"sei\",\"usar\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:17','2026-05-28 09:40:17'),(132,'ajuda','explica a loona','explica a loona','[\"explica\",\"loona\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:17','2026-05-28 09:40:17'),(133,'ajuda','que perguntas respondes','que perguntas respondes','[\"perguntas\",\"respondes\"]',0.850,1,0,'seed',NULL,'2026-05-28 09:40:17','2026-05-28 09:40:17'),(134,'vender','bro quero meter drip a venda','bro quero meter drip a venda','[\"bro\",\"quero\",\"meter\",\"drip\",\"venda\"]',0.120,0,0,'auto',NULL,'2026-05-28 09:42:10','2026-05-28 09:42:10'),(135,'proposta','tropa onde mando oferta','tropa onde mando oferta','[\"tropa\",\"mando\",\"oferta\"]',1.870,1,0,'auto',NULL,'2026-05-28 09:43:02','2026-05-28 09:43:02'),(137,'erro_pagamento','nao consigo pagar com mb way','nao consigo pagar com mb way','[\"nao\",\"consigo\",\"pagar\",\"mb\",\"way\"]',0.240,0,0,'auto',1,'2026-06-19 22:08:11','2026-06-19 22:13:32'),(138,'perfil','como mudar a foto do perfil','como mudar a foto do perfil','[\"mudar\",\"foto\",\"perfil\"]',0.240,0,0,'auto',NULL,'2026-06-19 22:13:32','2026-06-19 22:14:39');
/*!40000 ALTER TABLE `ia_learning_examples` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `marcas`
--

DROP TABLE IF EXISTS `marcas`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `marcas` (
  `id_marca` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `nome` varchar(120) NOT NULL,
  PRIMARY KEY (`id_marca`),
  UNIQUE KEY `nome` (`nome`)
) ENGINE=InnoDB AUTO_INCREMENT=10 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `marcas`
--

LOCK TABLES `marcas` WRITE;
/*!40000 ALTER TABLE `marcas` DISABLE KEYS */;
INSERT INTO `marcas` VALUES (4,'Adidesesmes'),(9,'Africa'),(6,'Apple'),(3,'i'),(7,'Mikes'),(2,'NICE'),(8,'roblox'),(1,'ToysRus'),(5,'youtube');
/*!40000 ALTER TABLE `marcas` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `mensagem_anexos`
--

DROP TABLE IF EXISTS `mensagem_anexos`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `mensagem_anexos` (
  `id_anexo` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `id_mensagem` bigint(20) unsigned NOT NULL,
  `url` varchar(255) NOT NULL,
  `nome_original` varchar(255) DEFAULT NULL,
  `mime` varchar(80) DEFAULT NULL,
  `tamanho_bytes` bigint(20) unsigned DEFAULT NULL,
  `criado_em` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_anexo`),
  KEY `idx_anexo_msg` (`id_mensagem`),
  CONSTRAINT `fk_anexo_msg` FOREIGN KEY (`id_mensagem`) REFERENCES `mensagens` (`id_mensagem`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `mensagem_anexos`
--

LOCK TABLES `mensagem_anexos` WRITE;
/*!40000 ALTER TABLE `mensagem_anexos` DISABLE KEYS */;
/*!40000 ALTER TABLE `mensagem_anexos` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `mensagem_lidas`
--

DROP TABLE IF EXISTS `mensagem_lidas`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `mensagem_lidas` (
  `id_mensagem` bigint(20) unsigned NOT NULL,
  `id_utilizador` bigint(20) unsigned NOT NULL,
  `lida_em` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_mensagem`,`id_utilizador`),
  KEY `fk_ml_user` (`id_utilizador`),
  CONSTRAINT `fk_ml_msg` FOREIGN KEY (`id_mensagem`) REFERENCES `mensagens` (`id_mensagem`) ON DELETE CASCADE,
  CONSTRAINT `fk_ml_user` FOREIGN KEY (`id_utilizador`) REFERENCES `utilizadores` (`id_utilizador`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `mensagem_lidas`
--

LOCK TABLES `mensagem_lidas` WRITE;
/*!40000 ALTER TABLE `mensagem_lidas` DISABLE KEYS */;
INSERT INTO `mensagem_lidas` VALUES (1,2,'2026-05-07 11:19:39'),(2,3,'2026-05-07 11:20:11'),(3,2,'2026-05-07 11:20:40'),(4,3,'2026-05-07 11:22:03'),(5,3,'2026-05-07 12:33:54'),(6,3,'2026-05-07 12:34:07'),(7,4,'2026-05-07 12:34:18'),(8,3,'2026-05-07 12:49:40'),(9,2,'2026-05-07 12:49:56'),(10,3,'2026-05-07 12:50:08'),(11,2,'2026-05-07 12:50:24'),(12,2,'2026-05-07 13:05:44'),(13,2,'2026-05-07 13:05:54'),(14,3,'2026-05-07 13:06:01'),(15,2,'2026-05-21 10:31:54'),(16,2,'2026-05-21 10:46:16'),(17,2,'2026-05-21 10:46:16'),(18,2,'2026-05-21 10:46:16'),(19,2,'2026-05-21 11:30:14'),(20,3,'2026-05-21 11:52:43'),(21,2,'2026-05-21 11:54:15'),(22,3,'2026-05-21 12:07:58'),(23,3,'2026-05-21 12:21:13'),(24,2,'2026-05-21 12:21:25'),(25,2,'2026-05-21 12:21:37'),(26,2,'2026-05-21 12:22:55'),(27,3,'2026-05-21 12:23:07'),(28,2,'2026-05-21 12:23:26'),(29,2,'2026-05-21 12:26:29'),(30,3,'2026-05-21 12:26:42'),(31,2,'2026-05-21 12:26:57'),(32,3,'2026-05-21 12:27:14'),(33,3,'2026-05-21 12:27:14'),(34,2,'2026-05-21 12:27:27'),(36,3,'2026-05-21 16:13:32'),(37,2,'2026-05-26 10:26:12'),(38,3,'2026-05-26 10:26:24'),(39,2,'2026-05-26 12:10:53'),(40,5,'2026-05-26 12:11:02'),(41,2,'2026-05-26 12:11:16'),(42,5,'2026-05-26 14:48:01'),(43,2,'2026-05-26 14:48:13'),(44,5,'2026-05-26 14:48:23'),(45,3,'2026-05-27 16:30:17'),(46,2,'2026-05-26 15:22:41'),(47,2,'2026-05-26 15:30:46'),(48,2,'2026-05-26 15:53:39'),(49,2,'2026-05-26 16:07:32'),(50,2,'2026-05-26 16:07:32'),(51,5,'2026-05-26 16:18:57'),(52,5,'2026-05-26 16:18:57'),(53,5,'2026-05-26 17:07:34'),(54,2,'2026-05-26 17:07:53'),(55,5,'2026-05-27 16:44:50'),(56,5,'2026-05-27 16:44:50'),(57,5,'2026-05-27 16:44:50'),(58,5,'2026-05-27 16:44:50'),(59,5,'2026-05-27 16:44:50'),(60,5,'2026-05-27 16:44:50'),(61,3,'2026-05-27 16:31:15'),(62,3,'2026-05-27 16:31:15'),(63,3,'2026-05-27 16:31:15'),(64,3,'2026-05-27 16:31:15'),(65,3,'2026-05-27 16:31:15'),(66,3,'2026-05-27 16:31:15'),(67,3,'2026-05-27 16:31:15'),(68,3,'2026-05-27 16:31:15'),(69,2,'2026-05-27 16:32:15'),(70,2,'2026-05-27 16:32:18'),(71,2,'2026-05-27 16:42:28'),(72,5,'2026-05-27 16:45:28'),(73,2,'2026-05-27 16:45:45'),(74,5,'2026-05-27 16:46:03'),(75,5,'2026-05-27 23:10:42'),(76,5,'2026-05-27 23:10:42'),(77,5,'2026-05-27 23:10:42'),(78,5,'2026-05-27 23:10:42'),(79,5,'2026-05-27 23:10:42'),(80,5,'2026-05-27 23:10:42'),(81,5,'2026-05-27 23:11:30'),(82,5,'2026-05-27 23:12:00'),(83,2,'2026-05-27 23:12:17'),(84,5,'2026-05-27 23:12:46'),(85,2,'2026-05-28 16:17:25'),(86,2,'2026-05-28 16:17:25'),(87,5,'2026-05-28 17:29:10'),(88,5,'2026-05-28 17:29:10'),(89,2,'2026-05-28 17:27:56'),(90,2,'2026-05-28 17:27:56'),(91,3,'2026-05-28 17:28:02'),(92,2,'2026-05-28 17:28:18'),(93,3,'2026-06-22 19:19:05');
/*!40000 ALTER TABLE `mensagem_lidas` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `mensagens`
--

DROP TABLE IF EXISTS `mensagens`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `mensagens` (
  `id_mensagem` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `id_conversa` bigint(20) unsigned NOT NULL,
  `id_remetente` bigint(20) unsigned NOT NULL,
  `tipo` enum('texto','imagem','ficheiro','sistema') NOT NULL DEFAULT 'texto',
  `mensagem` text DEFAULT NULL,
  `criado_em` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_mensagem`),
  KEY `fk_msg_remetente` (`id_remetente`),
  KEY `idx_msg_conversa` (`id_conversa`),
  KEY `idx_msg_criado` (`criado_em`),
  CONSTRAINT `fk_msg_conversa` FOREIGN KEY (`id_conversa`) REFERENCES `conversas` (`id_conversa`) ON DELETE CASCADE,
  CONSTRAINT `fk_msg_remetente` FOREIGN KEY (`id_remetente`) REFERENCES `utilizadores` (`id_utilizador`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=94 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `mensagens`
--

LOCK TABLES `mensagens` WRITE;
/*!40000 ALTER TABLE `mensagens` DISABLE KEYS */;
INSERT INTO `mensagens` VALUES (1,1,3,'texto','boas mano, queria bue comprar isso','2026-05-07 11:16:41'),(2,1,2,'texto','ya, mas vais cuidar bem desse peluche?, é que ele vale me muito','2026-05-07 11:20:03'),(3,1,3,'texto','sim mano, curti bue dele','2026-05-07 11:20:25'),(4,1,2,'texto','dá me então o dinheiro','2026-05-07 11:21:58'),(5,2,4,'texto','tropa, quero comprar isto','2026-05-07 12:33:47'),(6,2,4,'sistema','{\"kind\":\"proposta\",\"id_proposta\":1,\"preco\":10,\"estado\":\"pendente\"}','2026-05-07 12:34:05'),(7,2,3,'sistema','{\"kind\":\"proposta_resposta\",\"id_proposta\":1,\"estado\":\"aceite\",\"preco\":10}','2026-05-07 12:34:18'),(8,3,2,'texto','oh morcão, fazes 2 euros e vais com sorte','2026-05-07 12:49:30'),(9,3,3,'texto','tass bem rei','2026-05-07 12:49:54'),(10,3,2,'sistema','{\"kind\":\"proposta\",\"id_proposta\":2,\"preco\":2,\"estado\":\"pendente\"}','2026-05-07 12:50:06'),(11,3,3,'sistema','{\"kind\":\"proposta_resposta\",\"id_proposta\":2,\"estado\":\"aceite\",\"preco\":2}','2026-05-07 12:50:23'),(12,4,3,'texto','BOAS','2026-05-07 13:05:38'),(13,4,3,'sistema','{\"kind\":\"proposta\",\"id_proposta\":3,\"preco\":1,\"estado\":\"pendente\"}','2026-05-07 13:05:53'),(14,4,2,'sistema','{\"kind\":\"proposta_resposta\",\"id_proposta\":3,\"estado\":\"aceite\",\"preco\":1}','2026-05-07 13:06:00'),(15,4,3,'texto','cão','2026-05-21 10:31:46'),(16,4,3,'texto','dá me dinehiro','2026-05-21 10:46:07'),(17,4,3,'texto','dinehir','2026-05-21 10:46:10'),(18,4,3,'texto','dinheiro','2026-05-21 10:46:13'),(19,4,3,'texto','mano','2026-05-21 11:29:55'),(20,4,2,'texto','continua','2026-05-21 11:47:02'),(21,4,3,'texto','olha, as coisas continuam iguais','2026-05-21 11:53:42'),(22,4,2,'texto','jaaa','2026-05-21 12:01:45'),(23,4,2,'texto','está a funcionar pedro','2026-05-21 12:17:30'),(24,4,3,'texto','pedro','2026-05-21 12:21:22'),(25,4,3,'texto','eu nasci nu','2026-05-21 12:21:36'),(26,4,3,'sistema','{\"kind\":\"proposta\",\"id_proposta\":4,\"preco\":2.0e+22,\"estado\":\"pendente\"}','2026-05-21 12:22:51'),(27,4,2,'sistema','{\"kind\":\"proposta_resposta\",\"id_proposta\":4,\"estado\":\"aceite\",\"preco\":99999999.99}','2026-05-21 12:23:03'),(28,4,3,'texto','perfeito','2026-05-21 12:23:24'),(29,5,3,'texto','Tropa quero o peluche','2026-05-21 12:26:24'),(30,5,2,'texto','epa, faz ai um proposta','2026-05-21 12:26:40'),(31,5,3,'sistema','{\"kind\":\"proposta\",\"id_proposta\":5,\"preco\":2000000,\"estado\":\"pendente\"}','2026-05-21 12:26:53'),(32,5,2,'sistema','{\"kind\":\"proposta_resposta\",\"id_proposta\":5,\"estado\":\"aceite\",\"preco\":2000000}','2026-05-21 12:27:04'),(33,5,2,'texto','Gostei bastante da proposta','2026-05-21 12:27:13'),(34,5,3,'texto','também eu','2026-05-21 12:27:19'),(35,2,3,'texto','bom galo enorme','2026-05-21 15:26:16'),(36,5,2,'texto','cigano, dá me dinheiro','2026-05-21 16:13:25'),(37,5,3,'texto','dá me uma linha nó','2026-05-26 10:25:08'),(38,5,2,'texto','não, queres compras','2026-05-26 10:26:20'),(39,6,5,'texto','Xé tropa, quero isso','2026-05-26 12:10:45'),(40,6,2,'texto','o quê rei','2026-05-26 12:11:00'),(41,6,5,'sistema','{\"kind\":\"proposta\",\"id_proposta\":6,\"preco\":300,\"estado\":\"pendente\"}','2026-05-26 12:11:09'),(42,6,2,'sistema','{\"kind\":\"proposta_resposta\",\"id_proposta\":6,\"estado\":\"recusada\",\"preco\":300}','2026-05-26 14:47:58'),(43,6,5,'sistema','{\"kind\":\"proposta\",\"id_proposta\":7,\"preco\":300,\"estado\":\"pendente\"}','2026-05-26 14:48:07'),(44,6,2,'sistema','{\"kind\":\"proposta_resposta\",\"id_proposta\":7,\"estado\":\"aceite\",\"preco\":300}','2026-05-26 14:48:19'),(45,5,2,'texto','PALHAÇOOOO','2026-05-26 15:19:37'),(46,6,5,'sistema','{\"kind\":\"pagamento_efetuado\",\"id_proposta\":7,\"metodo\":\"PayPal\",\"preco\":300}','2026-05-26 15:22:23'),(47,6,5,'texto','boas','2026-05-26 15:30:38'),(48,6,5,'texto','boas mano','2026-05-26 15:51:13'),(49,6,5,'texto','trops','2026-05-26 16:04:31'),(50,6,5,'texto','mano','2026-05-26 16:04:52'),(51,6,2,'texto','diz rei','2026-05-26 16:07:41'),(52,6,2,'texto','sim','2026-05-26 16:08:01'),(53,6,2,'sistema','{\"kind\":\"novo_contexto\",\"id_produto\":14,\"titulo\":\"Avião feio\",\"preco\":10,\"moeda\":\"EUR\"}','2026-05-26 17:07:25'),(54,6,5,'texto','bora meu mano','2026-05-26 17:07:50'),(55,6,2,'texto','h','2026-05-27 16:30:37'),(56,6,2,'texto','h','2026-05-27 16:30:37'),(57,6,2,'texto','h','2026-05-27 16:30:37'),(58,6,2,'texto','h','2026-05-27 16:30:37'),(59,6,2,'texto','h','2026-05-27 16:30:38'),(60,6,2,'texto','h','2026-05-27 16:30:38'),(61,5,2,'texto','h','2026-05-27 16:31:01'),(62,5,2,'texto','h','2026-05-27 16:31:01'),(63,5,2,'texto','h','2026-05-27 16:31:02'),(64,5,2,'texto','h','2026-05-27 16:31:02'),(65,5,2,'texto','hh','2026-05-27 16:31:02'),(66,5,2,'texto','h','2026-05-27 16:31:02'),(67,5,2,'texto','h','2026-05-27 16:31:02'),(68,5,2,'texto','g','2026-05-27 16:31:11'),(69,5,3,'texto','ooo','2026-05-27 16:32:11'),(70,5,3,'texto','çç','2026-05-27 16:32:17'),(71,5,3,'texto','meu tropa, dá me dinheiro','2026-05-27 16:42:28'),(72,6,2,'sistema','{\"kind\":\"proposta\",\"id_proposta\":8,\"id_produto\":14,\"id_vendedor\":5,\"preco\":1,\"estado\":\"pendente\",\"produto_titulo\":\"Avião feio\",\"produto_preco\":10,\"produto_moeda\":\"EUR\",\"produto_imagem\":\"\\/PAP\\/uploads\\/produtos\\/p_6a15b728f29d51.85122103.jpg\"}','2026-05-27 16:45:26'),(73,6,5,'sistema','{\"kind\":\"proposta_resposta\",\"id_proposta\":8,\"estado\":\"aceite\",\"preco\":1,\"prazo_pagamento\":\"2026-05-29 17:45:40\"}','2026-05-27 16:45:40'),(74,6,2,'sistema','{\"kind\":\"pagamento_efetuado\",\"id_proposta\":8,\"metodo\":\"PayPal\",\"preco\":1}','2026-05-27 16:45:58'),(75,6,2,'texto','k','2026-05-27 23:10:29'),(76,6,2,'texto','ll','2026-05-27 23:10:36'),(77,6,2,'texto','j','2026-05-27 23:10:37'),(78,6,2,'texto','j','2026-05-27 23:10:37'),(79,6,2,'texto','j','2026-05-27 23:10:37'),(80,6,2,'texto','j','2026-05-27 23:10:37'),(81,6,2,'sistema','{\"kind\":\"novo_contexto\",\"id_produto\":12,\"titulo\":\"Frigo camelo\",\"preco\":110,\"moeda\":\"EUR\"}','2026-05-27 23:11:23'),(82,6,2,'sistema','{\"kind\":\"proposta\",\"id_proposta\":9,\"id_produto\":12,\"id_vendedor\":5,\"preco\":100,\"estado\":\"pendente\",\"produto_titulo\":\"Frigo camelo\",\"produto_preco\":110,\"produto_moeda\":\"EUR\",\"produto_imagem\":\"\\/PAP\\/uploads\\/produtos\\/p_6a15ad5f8dba45.80992431.jpg\"}','2026-05-27 23:11:54'),(83,6,5,'sistema','{\"kind\":\"proposta_resposta\",\"id_proposta\":9,\"estado\":\"aceite\",\"preco\":100,\"prazo_pagamento\":\"2026-05-30 00:12:10\"}','2026-05-27 23:12:11'),(84,6,2,'sistema','{\"kind\":\"pagamento_efetuado\",\"id_proposta\":9,\"metodo\":\"PayPal\",\"preco\":100}','2026-05-27 23:12:43'),(85,5,3,'sistema','{\"kind\":\"proposta\",\"id_proposta\":10,\"id_produto\":8,\"id_vendedor\":2,\"preco\":10000,\"estado\":\"aceite\",\"prazo_pagamento\":\"2026-05-30 17:17:13\",\"produto_titulo\":\"Pintura bonita\",\"produto_preco\":10000,\"produto_moeda\":\"EUR\",\"produto_imagem\":\"\\/PAP\\/uploads\\/produtos\\/p_6a1576b5759a81.76183942.png\"}','2026-05-28 16:17:13'),(86,5,3,'sistema','{\"kind\":\"pagamento_efetuado\",\"id_proposta\":10,\"metodo\":\"PayPal\",\"preco\":10000}','2026-05-28 16:17:18'),(87,7,3,'sistema','{\"kind\":\"novo_contexto\",\"id_produto\":13,\"titulo\":\"tomatitomacaquito\",\"preco\":0.01,\"moeda\":\"EUR\"}','2026-05-28 17:25:40'),(88,7,3,'sistema','{\"kind\":\"proposta\",\"id_proposta\":11,\"id_produto\":13,\"id_vendedor\":5,\"preco\":0.01,\"estado\":\"pendente\",\"produto_titulo\":\"tomatitomacaquito\",\"produto_preco\":0.01,\"produto_moeda\":\"EUR\",\"produto_imagem\":\"\\/PAP\\/uploads\\/produtos\\/p_6a15b6ed5e0d89.73882398.webp\"}','2026-05-28 17:25:44'),(89,5,3,'sistema','{\"kind\":\"novo_contexto\",\"id_produto\":9,\"titulo\":\"Vendo o canal 5 minutos craft\",\"preco\":7.5,\"moeda\":\"EUR\"}','2026-05-28 17:27:24'),(90,5,3,'sistema','{\"kind\":\"proposta\",\"id_proposta\":12,\"id_produto\":9,\"id_vendedor\":2,\"preco\":7.5,\"estado\":\"pendente\",\"produto_titulo\":\"Vendo o canal 5 minutos craft\",\"produto_preco\":7.5,\"produto_moeda\":\"EUR\",\"produto_imagem\":\"\\/PAP\\/uploads\\/produtos\\/p_6a15770f505f12.90502951.png\"}','2026-05-28 17:27:50'),(91,5,2,'sistema','{\"kind\":\"proposta_resposta\",\"id_proposta\":12,\"estado\":\"aceite\",\"preco\":7.5,\"prazo_pagamento\":\"2026-05-30 18:28:00\"}','2026-05-28 17:28:00'),(92,5,3,'sistema','{\"kind\":\"pagamento_efetuado\",\"id_proposta\":12,\"metodo\":\"PayPal\",\"preco\":7.5}','2026-05-28 17:28:14'),(93,7,5,'sistema','{\"kind\":\"proposta_resposta\",\"id_proposta\":11,\"estado\":\"recusada\",\"preco\":0.01,\"prazo_pagamento\":null}','2026-05-28 17:29:13');
/*!40000 ALTER TABLE `mensagens` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `moderacao_acoes`
--

DROP TABLE IF EXISTS `moderacao_acoes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `moderacao_acoes` (
  `id_acao` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `id_moderador` bigint(20) unsigned NOT NULL,
  `acao` enum('suspender_conta','banir_conta','remover_produto','apagar_mensagem','warning') NOT NULL,
  `alvo_tipo` enum('utilizador','produto','mensagem') NOT NULL,
  `alvo_id` bigint(20) unsigned NOT NULL,
  `motivo` varchar(255) DEFAULT NULL,
  `criado_em` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_acao`),
  KEY `fk_mod_moderador` (`id_moderador`),
  KEY `idx_mod_alvo` (`alvo_tipo`,`alvo_id`),
  CONSTRAINT `fk_mod_moderador` FOREIGN KEY (`id_moderador`) REFERENCES `utilizadores` (`id_utilizador`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `moderacao_acoes`
--

LOCK TABLES `moderacao_acoes` WRITE;
/*!40000 ALTER TABLE `moderacao_acoes` DISABLE KEYS */;
/*!40000 ALTER TABLE `moderacao_acoes` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `notificacoes`
--

DROP TABLE IF EXISTS `notificacoes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `notificacoes` (
  `id_notificacao` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `id_utilizador` bigint(20) unsigned NOT NULL,
  `tipo` enum('mensagem','produto','encomenda','pagamento','sistema','avaliacao','denuncia') NOT NULL,
  `texto` varchar(255) NOT NULL,
  `lida` tinyint(1) NOT NULL DEFAULT 0,
  `id_conversa` bigint(20) unsigned DEFAULT NULL,
  `id_produto` bigint(20) unsigned DEFAULT NULL,
  `id_encomenda` bigint(20) unsigned DEFAULT NULL,
  `criado_em` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_notificacao`),
  KEY `fk_not_conv` (`id_conversa`),
  KEY `fk_not_prod` (`id_produto`),
  KEY `fk_not_enc` (`id_encomenda`),
  KEY `idx_not_user` (`id_utilizador`),
  KEY `idx_not_lida` (`lida`),
  KEY `idx_not_tipo` (`tipo`),
  CONSTRAINT `fk_not_conv` FOREIGN KEY (`id_conversa`) REFERENCES `conversas` (`id_conversa`) ON DELETE SET NULL,
  CONSTRAINT `fk_not_enc` FOREIGN KEY (`id_encomenda`) REFERENCES `encomendas` (`id_encomenda`) ON DELETE SET NULL,
  CONSTRAINT `fk_not_prod` FOREIGN KEY (`id_produto`) REFERENCES `produtos` (`id_produto`) ON DELETE SET NULL,
  CONSTRAINT `fk_not_user` FOREIGN KEY (`id_utilizador`) REFERENCES `utilizadores` (`id_utilizador`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=39 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `notificacoes`
--

LOCK TABLES `notificacoes` WRITE;
/*!40000 ALTER TABLE `notificacoes` DISABLE KEYS */;
INSERT INTO `notificacoes` VALUES (1,5,'mensagem','Nova mensagem de Jorge: h',1,6,NULL,NULL,'2026-05-27 16:30:37'),(2,5,'mensagem','Nova mensagem de Jorge: h',1,6,NULL,NULL,'2026-05-27 16:30:37'),(3,5,'mensagem','Nova mensagem de Jorge: h',1,6,NULL,NULL,'2026-05-27 16:30:37'),(4,5,'mensagem','Nova mensagem de Jorge: h',1,6,NULL,NULL,'2026-05-27 16:30:37'),(5,5,'mensagem','Nova mensagem de Jorge: h',1,6,NULL,NULL,'2026-05-27 16:30:38'),(6,5,'mensagem','Nova mensagem de Jorge: h',1,6,NULL,NULL,'2026-05-27 16:30:38'),(7,3,'mensagem','Nova mensagem de Jorge: h',1,5,NULL,NULL,'2026-05-27 16:31:01'),(8,3,'mensagem','Nova mensagem de Jorge: h',1,5,NULL,NULL,'2026-05-27 16:31:01'),(9,3,'mensagem','Nova mensagem de Jorge: h',1,5,NULL,NULL,'2026-05-27 16:31:02'),(10,3,'mensagem','Nova mensagem de Jorge: h',1,5,NULL,NULL,'2026-05-27 16:31:02'),(11,3,'mensagem','Nova mensagem de Jorge: hh',1,5,NULL,NULL,'2026-05-27 16:31:02'),(12,3,'mensagem','Nova mensagem de Jorge: h',1,5,NULL,NULL,'2026-05-27 16:31:02'),(13,3,'mensagem','Nova mensagem de Jorge: h',1,5,NULL,NULL,'2026-05-27 16:31:02'),(14,3,'mensagem','Nova mensagem de Jorge: g',1,5,NULL,NULL,'2026-05-27 16:31:11'),(15,2,'mensagem','Nova mensagem de pedro: ooo',1,5,NULL,NULL,'2026-05-27 16:32:11'),(16,2,'mensagem','Nova mensagem de pedro: çç',1,5,NULL,NULL,'2026-05-27 16:32:17'),(17,2,'mensagem','Nova mensagem de pedro: meu tropa, dá me dinheiro',1,5,NULL,NULL,'2026-05-27 16:42:28'),(18,5,'mensagem','Nova proposta de compra para Avião feio',1,6,14,NULL,'2026-05-27 16:45:26'),(19,2,'mensagem','A tua proposta foi aceite.',1,6,14,NULL,'2026-05-27 16:45:40'),(20,5,'pagamento','Pagamento recebido para Avião feio',1,6,14,NULL,'2026-05-27 16:45:58'),(21,5,'mensagem','Nova mensagem de Jorge: k',1,6,NULL,NULL,'2026-05-27 23:10:29'),(22,5,'mensagem','Nova mensagem de Jorge: ll',1,6,NULL,NULL,'2026-05-27 23:10:37'),(23,5,'mensagem','Nova mensagem de Jorge: j',1,6,NULL,NULL,'2026-05-27 23:10:37'),(24,5,'mensagem','Nova mensagem de Jorge: j',1,6,NULL,NULL,'2026-05-27 23:10:37'),(25,5,'mensagem','Nova mensagem de Jorge: j',1,6,NULL,NULL,'2026-05-27 23:10:37'),(26,5,'mensagem','Nova mensagem de Jorge: j',1,6,NULL,NULL,'2026-05-27 23:10:37'),(27,5,'mensagem','Nova proposta de compra para Frigo camelo',1,6,12,NULL,'2026-05-27 23:11:54'),(28,2,'mensagem','A tua proposta foi aceite.',1,6,12,NULL,'2026-05-27 23:12:11'),(29,5,'pagamento','Pagamento recebido para Frigo camelo',1,6,12,NULL,'2026-05-27 23:12:43'),(30,2,'mensagem','Compra direta iniciada para Pintura bonita',1,5,8,NULL,'2026-05-28 16:17:13'),(31,2,'pagamento','Pagamento recebido para Pintura bonita',1,5,8,NULL,'2026-05-28 16:17:18'),(32,2,'produto','Nova publicação de pedro: Preto',1,NULL,NULL,NULL,'2026-05-28 17:19:32'),(33,5,'mensagem','Nova proposta de compra para tomatitomacaquito',1,7,13,NULL,'2026-05-28 17:25:44'),(34,2,'mensagem','Nova proposta de compra para Vendo o canal 5 minutos craft',1,5,9,NULL,'2026-05-28 17:27:50'),(35,3,'mensagem','A tua proposta foi aceite.',1,5,9,NULL,'2026-05-28 17:28:00'),(36,2,'pagamento','Pagamento recebido para Vendo o canal 5 minutos craft',1,5,9,NULL,'2026-05-28 17:28:14'),(37,5,'produto','Um produto dos teus favoritos foi vendido: Vendo o canal 5 minutos craft',1,NULL,9,NULL,'2026-05-28 17:28:14'),(38,3,'mensagem','A tua proposta foi recusada.',1,7,13,NULL,'2026-05-28 17:29:13');
/*!40000 ALTER TABLE `notificacoes` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `pagamentos`
--

DROP TABLE IF EXISTS `pagamentos`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `pagamentos` (
  `id_pagamento` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `id_encomenda` bigint(20) unsigned NOT NULL,
  `provider` enum('mbway','multibanco','card','paypal','stripe','cash') NOT NULL,
  `referencia_externa` varchar(120) DEFAULT NULL,
  `valor` decimal(10,2) NOT NULL,
  `moeda` char(3) NOT NULL DEFAULT 'EUR',
  `estado` enum('pendente','autorizado','confirmado','falhado','cancelado','reembolsado') NOT NULL DEFAULT 'pendente',
  `criado_em` datetime NOT NULL DEFAULT current_timestamp(),
  `confirmado_em` datetime DEFAULT NULL,
  PRIMARY KEY (`id_pagamento`),
  KEY `idx_pagamentos_encomenda` (`id_encomenda`),
  KEY `idx_pagamentos_estado` (`estado`),
  CONSTRAINT `fk_pagamentos_encomenda` FOREIGN KEY (`id_encomenda`) REFERENCES `encomendas` (`id_encomenda`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `pagamentos`
--

LOCK TABLES `pagamentos` WRITE;
/*!40000 ALTER TABLE `pagamentos` DISABLE KEYS */;
/*!40000 ALTER TABLE `pagamentos` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `produto_imagens`
--

DROP TABLE IF EXISTS `produto_imagens`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `produto_imagens` (
  `id_imagem` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `id_produto` bigint(20) unsigned NOT NULL,
  `url_imagem` varchar(255) NOT NULL,
  `ordem` int(10) unsigned NOT NULL DEFAULT 0,
  `criado_em` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_imagem`),
  KEY `idx_imagens_produto` (`id_produto`),
  KEY `idx_imagens_ordem` (`ordem`),
  CONSTRAINT `fk_produto_imagens_produto` FOREIGN KEY (`id_produto`) REFERENCES `produtos` (`id_produto`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=18 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `produto_imagens`
--

LOCK TABLES `produto_imagens` WRITE;
/*!40000 ALTER TABLE `produto_imagens` DISABLE KEYS */;
INSERT INTO `produto_imagens` VALUES (1,1,'/PAP/uploads/produtos/p_69fc605c2c8d04.27500902.png',0,'2026-05-07 10:50:20'),(2,2,'/PAP/uploads/produtos/p_69fc65640a61f9.75884112.png',0,'2026-05-07 11:11:48'),(3,3,'/PAP/uploads/produtos/p_69fc7ffa3466c4.71720696.png',0,'2026-05-07 13:05:14'),(4,4,'/PAP/uploads/produtos/p_6a0eebb95841b1.06709812.png',0,'2026-05-21 12:25:45'),(5,5,'/PAP/uploads/produtos/p_6a0f1979471ac6.35656020.png',0,'2026-05-21 15:40:57'),(6,6,'/PAP/uploads/produtos/p_6a0f1a389c14c4.92493481.jpg',0,'2026-05-21 15:44:08'),(7,7,'/PAP/uploads/produtos/p_6a157636825655.63773782.png',0,'2026-05-26 11:30:14'),(8,8,'/PAP/uploads/produtos/p_6a1576b5759a81.76183942.png',0,'2026-05-26 11:32:21'),(9,9,'/PAP/uploads/produtos/p_6a15770f505f12.90502951.png',0,'2026-05-26 11:33:51'),(10,10,'/PAP/uploads/produtos/p_6a157ad2bb07b6.47389953.gif',0,'2026-05-26 11:49:54'),(11,11,'/PAP/uploads/produtos/p_6a157b60a01443.22711180.jpg',0,'2026-05-26 11:52:16'),(12,12,'/PAP/uploads/produtos/p_6a15ad5f8dba45.80992431.jpg',0,'2026-05-26 15:25:35'),(13,13,'/PAP/uploads/produtos/p_6a15b6ed5e0d89.73882398.webp',0,'2026-05-26 16:06:21'),(14,14,'/PAP/uploads/produtos/p_6a15b728f29d51.85122103.jpg',0,'2026-05-26 16:07:20');
/*!40000 ALTER TABLE `produto_imagens` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `produto_tags`
--

DROP TABLE IF EXISTS `produto_tags`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `produto_tags` (
  `id_produto` bigint(20) unsigned NOT NULL,
  `id_tag` bigint(20) unsigned NOT NULL,
  PRIMARY KEY (`id_produto`,`id_tag`),
  KEY `fk_pt_tag` (`id_tag`),
  CONSTRAINT `fk_pt_produto` FOREIGN KEY (`id_produto`) REFERENCES `produtos` (`id_produto`) ON DELETE CASCADE,
  CONSTRAINT `fk_pt_tag` FOREIGN KEY (`id_tag`) REFERENCES `tags` (`id_tag`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `produto_tags`
--

LOCK TABLES `produto_tags` WRITE;
/*!40000 ALTER TABLE `produto_tags` DISABLE KEYS */;
/*!40000 ALTER TABLE `produto_tags` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `produto_variacoes`
--

DROP TABLE IF EXISTS `produto_variacoes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `produto_variacoes` (
  `id_variacao` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `id_produto` bigint(20) unsigned NOT NULL,
  `sku` varchar(80) DEFAULT NULL,
  `nome` varchar(120) NOT NULL,
  `stock` int(10) unsigned NOT NULL DEFAULT 0,
  `preco_override` decimal(10,2) DEFAULT NULL,
  `ativo` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id_variacao`),
  KEY `idx_variacoes_produto` (`id_produto`),
  KEY `idx_variacoes_stock` (`stock`),
  CONSTRAINT `fk_variacoes_produto` FOREIGN KEY (`id_produto`) REFERENCES `produtos` (`id_produto`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `produto_variacoes`
--

LOCK TABLES `produto_variacoes` WRITE;
/*!40000 ALTER TABLE `produto_variacoes` DISABLE KEYS */;
/*!40000 ALTER TABLE `produto_variacoes` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `produtos`
--

DROP TABLE IF EXISTS `produtos`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `produtos` (
  `id_produto` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `id_vendedor` bigint(20) unsigned NOT NULL,
  `id_categoria` bigint(20) unsigned NOT NULL,
  `id_marca` bigint(20) unsigned DEFAULT NULL,
  `titulo` varchar(160) NOT NULL,
  `descricao` text DEFAULT NULL,
  `condicao` enum('novo','como_novo','bom','razoavel','para_pecas') NOT NULL DEFAULT 'bom',
  `tipo` enum('novo','usado') NOT NULL DEFAULT 'usado',
  `preco` decimal(10,2) NOT NULL,
  `moeda` char(3) NOT NULL DEFAULT 'EUR',
  `negociavel` tinyint(1) NOT NULL DEFAULT 0,
  `entrega` enum('envio','mao','ambos') NOT NULL DEFAULT 'ambos',
  `localizacao` varchar(120) DEFAULT NULL,
  `estado_anuncio` enum('rascunho','ativo','pausado','vendido','removido') NOT NULL DEFAULT 'ativo',
  `visualizacoes` int(10) unsigned NOT NULL DEFAULT 0,
  `criado_em` datetime NOT NULL DEFAULT current_timestamp(),
  `atualizado_em` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id_produto`),
  KEY `fk_produtos_marca` (`id_marca`),
  KEY `idx_produtos_categoria` (`id_categoria`),
  KEY `idx_produtos_vendedor` (`id_vendedor`),
  KEY `idx_produtos_estado` (`estado_anuncio`),
  KEY `idx_produtos_preco` (`preco`),
  CONSTRAINT `fk_produtos_categoria` FOREIGN KEY (`id_categoria`) REFERENCES `categorias` (`id_categoria`),
  CONSTRAINT `fk_produtos_marca` FOREIGN KEY (`id_marca`) REFERENCES `marcas` (`id_marca`) ON DELETE SET NULL,
  CONSTRAINT `fk_produtos_vendedor` FOREIGN KEY (`id_vendedor`) REFERENCES `utilizadores` (`id_utilizador`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=16 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `produtos`
--

LOCK TABLES `produtos` WRITE;
/*!40000 ALTER TABLE `produtos` DISABLE KEYS */;
INSERT INTO `produtos` VALUES (1,3,12,NULL,'Galo de rua','Galo de rua que vai dar uma boa carne','novo','usado',12.00,'EUR',0,'ambos',NULL,'vendido',5,'2026-05-07 10:50:20','2026-05-07 12:50:23'),(2,2,9,1,'Peluche do lobo mau','Peluche bacano, curti dele mas já não me vale nada','bom','usado',35.00,'EUR',0,'ambos',NULL,'ativo',11,'2026-05-07 11:11:48','2026-06-19 22:45:19'),(3,2,12,NULL,'farinha','hhhhh','novo','usado',2.00,'EUR',0,'ambos',NULL,'vendido',2,'2026-05-07 13:05:14','2026-05-07 13:06:00'),(4,2,9,2,'Peluche de goon','Muito bom e bem usado','bom','usado',38.00,'EUR',0,'ambos',NULL,'vendido',2,'2026-05-21 12:25:45','2026-05-21 12:27:04'),(5,2,12,NULL,'Pão doce','Sim','novo','usado',300.00,'EUR',0,'ambos',NULL,'vendido',6,'2026-05-21 15:40:57','2026-05-26 14:48:19'),(6,3,12,3,'limão','podre mas serve','novo','usado',1220.00,'EUR',0,'ambos',NULL,'ativo',1,'2026-05-21 15:43:12','2026-06-19 22:45:07'),(7,2,5,NULL,'Galo de barcelos','Estátua do galo de barcelos','como_novo','usado',20.00,'EUR',0,'ambos',NULL,'ativo',0,'2026-05-26 11:30:14','2026-05-26 11:30:14'),(8,2,12,4,'Pintura bonita','Epa é mais ou menos feia','como_novo','usado',10000.00,'EUR',0,'ambos',NULL,'vendido',13,'2026-05-26 11:32:21','2026-05-28 16:17:18'),(9,2,11,5,'Vendo o canal 5 minutos craft','farto disto','novo','usado',7.50,'EUR',0,'ambos',NULL,'vendido',10,'2026-05-26 11:33:51','2026-05-28 17:28:14'),(10,3,10,6,'Eu ouvi bem?','Hungry bird','novo','usado',99999999.99,'EUR',0,'ambos',NULL,'ativo',2,'2026-05-26 11:47:23','2026-06-22 19:16:56'),(11,3,6,7,'Futebol canino','sim','bom','usado',45.00,'EUR',0,'ambos',NULL,'ativo',4,'2026-05-26 11:52:16','2026-06-19 22:44:59'),(12,5,9,8,'Frigo camelo','brainrot','novo','usado',110.00,'EUR',0,'ambos',NULL,'vendido',2,'2026-05-26 15:24:50','2026-05-27 23:12:43'),(13,5,9,NULL,'tomatitomacaquito','','novo','usado',0.01,'EUR',0,'ambos',NULL,'ativo',5,'2026-05-26 16:06:21','2026-05-28 17:25:40'),(14,5,9,NULL,'Avião feio','','novo','usado',10.00,'EUR',0,'ambos',NULL,'vendido',4,'2026-05-26 16:07:20','2026-05-27 16:45:58');
/*!40000 ALTER TABLE `produtos` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `propostas`
--

DROP TABLE IF EXISTS `propostas`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `propostas` (
  `id_proposta` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `id_conversa` bigint(20) unsigned NOT NULL,
  `id_comprador` bigint(20) unsigned NOT NULL,
  `id_vendedor` bigint(20) unsigned NOT NULL,
  `id_produto` bigint(20) unsigned DEFAULT NULL,
  `preco_proposto` decimal(10,2) NOT NULL,
  `estado` enum('pendente','aceite','recusada','cancelada','pago','expirada') NOT NULL DEFAULT 'pendente',
  `prazo_pagamento` datetime DEFAULT NULL,
  `metodo_pagamento` varchar(40) DEFAULT NULL,
  `pago_em` datetime DEFAULT NULL,
  `criado_em` datetime NOT NULL DEFAULT current_timestamp(),
  `atualizado_em` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id_proposta`)
) ENGINE=InnoDB AUTO_INCREMENT=13 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `propostas`
--

LOCK TABLES `propostas` WRITE;
/*!40000 ALTER TABLE `propostas` DISABLE KEYS */;
INSERT INTO `propostas` VALUES (1,2,4,3,1,10.00,'aceite',NULL,NULL,NULL,'2026-05-07 12:34:05','2026-05-07 12:34:18'),(2,3,2,3,1,2.00,'aceite',NULL,NULL,NULL,'2026-05-07 12:50:06','2026-05-07 12:50:23'),(3,4,3,2,3,1.00,'aceite',NULL,NULL,NULL,'2026-05-07 13:05:53','2026-05-07 13:06:00'),(4,4,3,2,3,99999999.99,'aceite',NULL,NULL,NULL,'2026-05-21 12:22:51','2026-05-21 12:23:03'),(5,5,3,2,4,2000000.00,'aceite',NULL,NULL,NULL,'2026-05-21 12:26:53','2026-05-21 12:27:04'),(6,6,5,2,5,300.00,'recusada',NULL,NULL,NULL,'2026-05-26 12:11:09','2026-05-26 14:47:58'),(7,6,5,2,5,300.00,'pago',NULL,'paypal','2026-05-26 15:22:23','2026-05-26 14:48:07','2026-05-26 15:22:23'),(8,6,2,5,14,1.00,'pago','2026-05-29 17:45:40','paypal','2026-05-27 16:45:58','2026-05-27 16:45:26','2026-05-27 16:45:58'),(9,6,2,5,12,100.00,'pago','2026-05-30 00:12:10','paypal','2026-05-27 23:12:43','2026-05-27 23:11:54','2026-05-27 23:12:43'),(10,5,3,2,8,10000.00,'pago','2026-05-30 17:17:13','paypal','2026-05-28 16:17:18','2026-05-28 16:17:13','2026-05-28 16:17:18'),(11,7,3,5,13,0.01,'recusada',NULL,NULL,NULL,'2026-05-28 17:25:44','2026-05-28 17:29:13'),(12,5,3,2,9,7.50,'pago','2026-05-30 18:28:00','paypal','2026-05-28 17:28:14','2026-05-28 17:27:50','2026-05-28 17:28:14');
/*!40000 ALTER TABLE `propostas` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `reembolsos`
--

DROP TABLE IF EXISTS `reembolsos`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `reembolsos` (
  `id_reembolso` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `id_pagamento` bigint(20) unsigned NOT NULL,
  `valor` decimal(10,2) NOT NULL,
  `motivo` varchar(255) DEFAULT NULL,
  `estado` enum('pedido','aprovado','recusado','processado') NOT NULL DEFAULT 'pedido',
  `criado_em` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_reembolso`),
  KEY `fk_reembolso_pagamento` (`id_pagamento`),
  KEY `idx_reembolsos_estado` (`estado`),
  CONSTRAINT `fk_reembolso_pagamento` FOREIGN KEY (`id_pagamento`) REFERENCES `pagamentos` (`id_pagamento`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `reembolsos`
--

LOCK TABLES `reembolsos` WRITE;
/*!40000 ALTER TABLE `reembolsos` DISABLE KEYS */;
/*!40000 ALTER TABLE `reembolsos` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `roles`
--

DROP TABLE IF EXISTS `roles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `roles` (
  `id_role` tinyint(3) unsigned NOT NULL,
  `nome` varchar(30) NOT NULL,
  PRIMARY KEY (`id_role`),
  UNIQUE KEY `nome` (`nome`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `roles`
--

LOCK TABLES `roles` WRITE;
/*!40000 ALTER TABLE `roles` DISABLE KEYS */;
INSERT INTO `roles` VALUES (3,'admin'),(2,'moderator'),(1,'user'),(0,'utilizador');
/*!40000 ALTER TABLE `roles` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `seguidores`
--

DROP TABLE IF EXISTS `seguidores`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `seguidores` (
  `id_seguidor` bigint(20) unsigned NOT NULL,
  `id_seguido` bigint(20) unsigned NOT NULL,
  `criado_em` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_seguidor`,`id_seguido`),
  KEY `idx_seguido` (`id_seguido`),
  KEY `idx_seguidor` (`id_seguidor`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `seguidores`
--

LOCK TABLES `seguidores` WRITE;
/*!40000 ALTER TABLE `seguidores` DISABLE KEYS */;
INSERT INTO `seguidores` VALUES (2,3,'2026-05-28 17:16:42'),(2,5,'2026-05-28 17:16:33'),(5,2,'2026-05-26 15:21:10');
/*!40000 ALTER TABLE `seguidores` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `sessoes`
--

DROP TABLE IF EXISTS `sessoes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sessoes` (
  `id_sessao` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `id_utilizador` bigint(20) unsigned NOT NULL,
  `refresh_token_hash` varchar(255) NOT NULL,
  `user_agent` varchar(255) DEFAULT NULL,
  `ip` varchar(64) DEFAULT NULL,
  `criado_em` datetime NOT NULL DEFAULT current_timestamp(),
  `expira_em` datetime NOT NULL,
  `revogado_em` datetime DEFAULT NULL,
  PRIMARY KEY (`id_sessao`),
  KEY `idx_sessoes_user` (`id_utilizador`),
  KEY `idx_sessoes_expira` (`expira_em`),
  CONSTRAINT `fk_sessoes_utilizador` FOREIGN KEY (`id_utilizador`) REFERENCES `utilizadores` (`id_utilizador`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `sessoes`
--

LOCK TABLES `sessoes` WRITE;
/*!40000 ALTER TABLE `sessoes` DISABLE KEYS */;
/*!40000 ALTER TABLE `sessoes` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `tags`
--

DROP TABLE IF EXISTS `tags`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `tags` (
  `id_tag` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `nome` varchar(60) NOT NULL,
  PRIMARY KEY (`id_tag`),
  UNIQUE KEY `nome` (`nome`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `tags`
--

LOCK TABLES `tags` WRITE;
/*!40000 ALTER TABLE `tags` DISABLE KEYS */;
/*!40000 ALTER TABLE `tags` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `transacoes_vendedor`
--

DROP TABLE IF EXISTS `transacoes_vendedor`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `transacoes_vendedor` (
  `id_transacao` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `id_encomenda` bigint(20) unsigned NOT NULL,
  `id_vendedor` bigint(20) unsigned NOT NULL,
  `valor_bruto` decimal(10,2) NOT NULL,
  `taxa_plataforma` decimal(10,2) NOT NULL DEFAULT 0.00,
  `valor_liquido` decimal(10,2) NOT NULL,
  `estado` enum('pendente','disponivel','paga','retida','reembolsada') NOT NULL DEFAULT 'pendente',
  `criado_em` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_transacao`),
  KEY `fk_tv_encomenda` (`id_encomenda`),
  KEY `idx_tv_vendedor` (`id_vendedor`),
  KEY `idx_tv_estado` (`estado`),
  CONSTRAINT `fk_tv_encomenda` FOREIGN KEY (`id_encomenda`) REFERENCES `encomendas` (`id_encomenda`) ON DELETE CASCADE,
  CONSTRAINT `fk_tv_vendedor` FOREIGN KEY (`id_vendedor`) REFERENCES `utilizadores` (`id_utilizador`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `transacoes_vendedor`
--

LOCK TABLES `transacoes_vendedor` WRITE;
/*!40000 ALTER TABLE `transacoes_vendedor` DISABLE KEYS */;
/*!40000 ALTER TABLE `transacoes_vendedor` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `utilizador_badges`
--

DROP TABLE IF EXISTS `utilizador_badges`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `utilizador_badges` (
  `id_utilizador` bigint(20) unsigned NOT NULL,
  `id_badge` bigint(20) unsigned NOT NULL,
  `ganho_em` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_utilizador`,`id_badge`),
  KEY `fk_ub_badge` (`id_badge`),
  CONSTRAINT `fk_ub_badge` FOREIGN KEY (`id_badge`) REFERENCES `badges` (`id_badge`) ON DELETE CASCADE,
  CONSTRAINT `fk_ub_user` FOREIGN KEY (`id_utilizador`) REFERENCES `utilizadores` (`id_utilizador`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `utilizador_badges`
--

LOCK TABLES `utilizador_badges` WRITE;
/*!40000 ALTER TABLE `utilizador_badges` DISABLE KEYS */;
INSERT INTO `utilizador_badges` VALUES (2,1,'2026-05-28 17:23:23'),(2,2,'2026-05-28 17:23:23'),(2,3,'2026-05-28 17:28:14'),(2,4,'2026-05-28 17:24:50'),(3,1,'2026-05-28 17:16:41'),(3,2,'2026-05-28 17:16:41'),(5,1,'2026-05-28 17:16:31'),(5,2,'2026-05-28 17:16:31');
/*!40000 ALTER TABLE `utilizador_badges` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `utilizador_seguranca`
--

DROP TABLE IF EXISTS `utilizador_seguranca`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `utilizador_seguranca` (
  `id_utilizador` bigint(20) unsigned NOT NULL,
  `codigo_reset_hash` varchar(255) DEFAULT NULL,
  `reset_expira_em` datetime DEFAULT NULL,
  `codigo_2fa_hash` varchar(255) DEFAULT NULL,
  `codigo_2fa_expira_em` datetime DEFAULT NULL,
  `tentativas_login` int(10) unsigned NOT NULL DEFAULT 0,
  `bloqueado_ate` datetime DEFAULT NULL,
  PRIMARY KEY (`id_utilizador`),
  CONSTRAINT `fk_seguranca_utilizador` FOREIGN KEY (`id_utilizador`) REFERENCES `utilizadores` (`id_utilizador`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `utilizador_seguranca`
--

LOCK TABLES `utilizador_seguranca` WRITE;
/*!40000 ALTER TABLE `utilizador_seguranca` DISABLE KEYS */;
/*!40000 ALTER TABLE `utilizador_seguranca` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `utilizadores`
--

DROP TABLE IF EXISTS `utilizadores`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `utilizadores` (
  `id_utilizador` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `id_role` tinyint(3) unsigned NOT NULL DEFAULT 1,
  `nome` varchar(120) NOT NULL,
  `username` varchar(50) DEFAULT NULL,
  `email` varchar(190) NOT NULL,
  `data_nascimento` date DEFAULT NULL,
  `menor` tinyint(1) NOT NULL DEFAULT 0,
  `responsavel_nome` varchar(120) DEFAULT NULL,
  `responsavel_email` varchar(190) DEFAULT NULL,
  `responsavel_contacto` varchar(30) DEFAULT NULL,
  `responsavel_aprovado` tinyint(1) NOT NULL DEFAULT 0,
  `responsavel_aprovado_em` datetime DEFAULT NULL,
  `email_verificado` tinyint(1) NOT NULL DEFAULT 0,
  `telemovel` varchar(30) DEFAULT NULL,
  `telemovel_verificado` tinyint(1) NOT NULL DEFAULT 0,
  `palavra_passe_hash` varchar(255) DEFAULT NULL,
  `foto_perfil` varchar(255) DEFAULT NULL,
  `foto_capa` varchar(500) DEFAULT NULL,
  `bio` varchar(500) DEFAULT NULL,
  `dois_fatores_ativo` tinyint(1) NOT NULL DEFAULT 0,
  `dois_fatores_metodo` enum('app','sms','email') DEFAULT NULL,
  `estado_conta` enum('ativa','suspensa','banida','apagada') NOT NULL DEFAULT 'ativa',
  `criado_em` datetime NOT NULL DEFAULT current_timestamp(),
  `atualizado_em` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `lingua` varchar(10) NOT NULL DEFAULT 'pt',
  `moeda_preferida` char(3) NOT NULL DEFAULT 'EUR',
  `pais` varchar(80) DEFAULT NULL,
  `cidade` varchar(80) DEFAULT NULL,
  `genero` varchar(20) NOT NULL DEFAULT '',
  `tamanho_calcas` varchar(10) NOT NULL DEFAULT '',
  `tamanho_camisola` varchar(10) NOT NULL DEFAULT '',
  `tamanho_sapatos` varchar(10) NOT NULL DEFAULT '',
  `estilo_roupa` varchar(40) NOT NULL DEFAULT '',
  `interesses` varchar(255) NOT NULL DEFAULT '',
  PRIMARY KEY (`id_utilizador`),
  UNIQUE KEY `uk_utilizadores_email` (`email`),
  UNIQUE KEY `uk_utilizadores_username` (`username`),
  KEY `fk_utilizadores_role` (`id_role`),
  KEY `idx_utilizadores_estado` (`estado_conta`),
  CONSTRAINT `fk_utilizadores_role` FOREIGN KEY (`id_role`) REFERENCES `roles` (`id_role`)
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `utilizadores`
--

LOCK TABLES `utilizadores` WRITE;
/*!40000 ALTER TABLE `utilizadores` DISABLE KEYS */;
INSERT INTO `utilizadores` VALUES (1,1,'Admin','admin','Admin@Admin.Admin',NULL,0,NULL,NULL,NULL,0,NULL,0,NULL,0,'admin',NULL,NULL,NULL,0,NULL,'ativa','2026-02-20 12:37:11','2026-06-01 18:43:36','pt','EUR',NULL,NULL,'','','','','',''),(2,1,'Jorge','ggggggg','bigmacxxl@gmail.com','2000-01-01',0,NULL,NULL,NULL,0,NULL,0,NULL,0,'admin','/PAP/uploads/avatars/u2_6a0eec3256846.png','/PAP/uploads/capas/capa_2_6a0f1cf4896e5.jpg','Nasci nu, e sem dentes',0,NULL,'ativa','2026-02-23 14:46:20','2026-06-01 18:43:09','pt','EUR','Brasil','Rio de janeiro','','','','','','jogos'),(3,1,'pedro','pedro_serreiro','gessowant@gmail.com','1990-01-01',0,NULL,NULL,NULL,0,NULL,0,NULL,0,'$2y$10$V72ej1EFBDsDjeGFQ37G9OSITRZvoRnQBKjq0w4i8OLIkTLELYLbS','/PAP/uploads/avatars/u3_6a0f1a9381641.jpg','/PAP/uploads/capas/capa_3_6a1566d6b36e0.jpg','',0,NULL,'ativa','2026-05-06 00:52:50','2026-05-28 17:25:32','pt','EUR','Portugal','Porto','','','','','',''),(4,1,'tiago freitas','tigas','sapo@gmail.com',NULL,0,NULL,NULL,NULL,0,NULL,0,NULL,0,'$2y$10$tyw083LupHMv.g/0FIP5k.Kuk6CCxVkUawyO9.fQRZ3tdyRx.6/Ha',NULL,NULL,NULL,0,NULL,'ativa','2026-05-07 12:33:26','2026-05-07 12:33:26','pt','EUR',NULL,NULL,'','','','','',''),(5,1,'henras','horta','sim@sim.sim',NULL,0,NULL,NULL,NULL,0,NULL,0,NULL,0,'$2y$10$/PTuT1dPO9kgbfofxMf8sOgB.a3.piYbUJnKwA7TlTjPwN55Og9oi',NULL,'/PAP/uploads/capas/capa_5_6a15ada71eef8.webp',NULL,0,NULL,'ativa','2026-05-26 11:55:14','2026-05-27 16:49:06','pt','EUR',NULL,NULL,'','','','','','jogos'),(6,0,'tomeburro','tomeburro','tomeburro@gmail.com','2007-11-20',0,NULL,NULL,NULL,0,NULL,0,NULL,0,'$2y$10$ENZp.msSs3q41BoO8Bp83eydG2fTInRQzTzBGRx3XKkjaz4L6A5sq',NULL,NULL,NULL,0,NULL,'ativa','2026-06-01 18:45:33','2026-06-01 18:45:33','pt','EUR','portugal','lisboa','','','','','',''),(7,0,'ola','ola','ola@gmail.com','2000-12-10',0,NULL,NULL,NULL,0,NULL,0,NULL,0,'$2y$10$9elKfaIhrrwmCoULD.lC8eTTQi4c7RbPF33WPgb0k31uHcefg6XRW',NULL,NULL,NULL,0,NULL,'ativa','2026-06-19 20:47:41','2026-06-19 20:47:41','pt','EUR','portugal','Lisboa','','','','','','');
/*!40000 ALTER TABLE `utilizadores` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Dumping events for database 'loona_bd'
--

--
-- Dumping routines for database 'loona_bd'
--
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on 2026-06-22 19:31:28
