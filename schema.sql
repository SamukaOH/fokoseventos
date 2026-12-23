-- ==========================================================================
-- FOKOS · Sistema de Gestão de Letreiros — schema.sql
-- Migração do modelo descrito no protótipo. utf8mb4 para aceitar símbolos.
-- Pode rodar direto no phpMyAdmin, ou use install.php (faz schema + seed).
-- ==========================================================================

CREATE DATABASE IF NOT EXISTS `fokos_letreiros`
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `fokos_letreiros`;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS `demanda_anexos`;
DROP TABLE IF EXISTS `demanda_itens`;
DROP TABLE IF EXISTS `demandas`;
DROP TABLE IF EXISTS `estoque_itens`;
DROP TABLE IF EXISTS `tipos_letra`;
DROP TABLE IF EXISTS `despesas`;
DROP TABLE IF EXISTS `usuarios`;
DROP TABLE IF EXISTS `clientes`;
SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE `usuarios` (
  `id`              INT AUTO_INCREMENT PRIMARY KEY,
  `nome`            VARCHAR(120) NOT NULL,
  `email`           VARCHAR(160) NOT NULL UNIQUE,
  `telefone`        VARCHAR(30)  DEFAULT NULL,
  `senha_hash`      VARCHAR(255) NOT NULL,
  `papel`           ENUM('admin','user','motorista') NOT NULL DEFAULT 'user',
  `veiculo_tipo`    VARCHAR(40)  DEFAULT NULL,
  `veiculo_modelo`  VARCHAR(80)  DEFAULT NULL,
  `veiculo_placa`   VARCHAR(16)  DEFAULT NULL,
  `veiculo_cor`     VARCHAR(40)  DEFAULT NULL,
  `cnh_numero`      VARCHAR(20)  DEFAULT NULL,
  `cnh_categoria`   VARCHAR(4)   DEFAULT NULL,
  `criado_em`       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `tipos_letra` (
  `id`            INT AUTO_INCREMENT PRIMARY KEY,
  `modelo`        VARCHAR(80)  NOT NULL,
  `tamanho`       VARCHAR(40)  NOT NULL,
  `custo_unit`    DECIMAL(10,2) NOT NULL DEFAULT 0,
  `venda_unit`    DECIMAL(10,2) NOT NULL DEFAULT 0,
  `locacao_unit`  DECIMAL(10,2) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `estoque_itens` (
  `id`         INT AUTO_INCREMENT PRIMARY KEY,
  `tipo_id`    INT NOT NULL,
  `caractere`  VARCHAR(16) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  `is_simbolo` TINYINT(1) NOT NULL DEFAULT 0,
  `quantidade` INT NOT NULL DEFAULT 0,
  UNIQUE KEY `uq_tipo_car` (`tipo_id`,`caractere`),
  CONSTRAINT `fk_estoque_tipo` FOREIGN KEY (`tipo_id`) REFERENCES `tipos_letra`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `demandas` (
  `id`                    INT AUTO_INCREMENT PRIMARY KEY,
  `codigo`                VARCHAR(16) NOT NULL,
  `cliente_id`            INT DEFAULT NULL,
  `cliente`               VARCHAR(140) NOT NULL,
  `evento`                VARCHAR(160) NOT NULL,
  `responsavel`           VARCHAR(140) DEFAULT NULL,
  `telefone`              VARCHAR(30)  DEFAULT NULL,
  `endereco`              VARCHAR(255) DEFAULT NULL,
  `observacoes`           TEXT         DEFAULT NULL,
  `frete`                 DECIMAL(10,2) NOT NULL DEFAULT 0,
  `data_entrega`          DATE DEFAULT NULL,
  `hora_entrega`          VARCHAR(5) DEFAULT NULL,
  `data_retirada`         DATE DEFAULT NULL,
  `hora_retirada`         VARCHAR(5) DEFAULT NULL,
  `motorista_entrega_id`  INT DEFAULT NULL,
  `motorista_retirada_id` INT DEFAULT NULL,
  `status`                ENUM('pendente','andamento','retirado','concluido') NOT NULL DEFAULT 'pendente',
  `valor_total`           DECIMAL(12,2) NOT NULL DEFAULT 0,
  `pago`                  TINYINT(1) NOT NULL DEFAULT 0,
  `pago_em`               DATE DEFAULT NULL,
  `desconto`              DECIMAL(10,2) NOT NULL DEFAULT 0,
  `custo_extra`           DECIMAL(10,2) NOT NULL DEFAULT 0,
  `custo_extra_desc`      VARCHAR(160) DEFAULT NULL,
  `criado_em`             DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_dem_mot_ent` FOREIGN KEY (`motorista_entrega_id`)  REFERENCES `usuarios`(`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_dem_mot_ret` FOREIGN KEY (`motorista_retirada_id`) REFERENCES `usuarios`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `demanda_itens` (
  `id`          INT AUTO_INCREMENT PRIMARY KEY,
  `demanda_id`  INT NOT NULL,
  `tipo_id`     INT DEFAULT NULL,
  `palavra`     VARCHAR(120) NOT NULL,
  `valor_letra` DECIMAL(10,2) NOT NULL DEFAULT 0,
  `qtd_pecas`   INT NOT NULL DEFAULT 0,
  `subtotal`    DECIMAL(12,2) NOT NULL DEFAULT 0,
  CONSTRAINT `fk_item_dem`  FOREIGN KEY (`demanda_id`) REFERENCES `demandas`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_item_tipo` FOREIGN KEY (`tipo_id`)    REFERENCES `tipos_letra`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `despesas` (
  `id`             INT AUTO_INCREMENT PRIMARY KEY,
  `tipo`           ENUM('recorrente','pontual') NOT NULL,
  `descricao`      VARCHAR(160) NOT NULL,
  `categoria`      VARCHAR(40)  NOT NULL DEFAULT 'Outros',
  `valor`          DECIMAL(12,2) NOT NULL DEFAULT 0,
  `dia_vencimento` INT  DEFAULT NULL,
  `data`           DATE DEFAULT NULL,
  `inicio`         DATE DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `clientes` (
  `id`           INT AUTO_INCREMENT PRIMARY KEY,
  `nome`         VARCHAR(160) NOT NULL,
  `tipo`         ENUM('pj','pf') NOT NULL DEFAULT 'pj',
  `documento`    VARCHAR(24)  DEFAULT NULL,
  `razao_social` VARCHAR(190) DEFAULT NULL,
  `ie`           VARCHAR(30)  DEFAULT NULL,
  `email`        VARCHAR(160) DEFAULT NULL,
  `telefone`     VARCHAR(30)  DEFAULT NULL,
  `contato`      VARCHAR(140) DEFAULT NULL,
  `endereco`     VARCHAR(255) DEFAULT NULL,
  `cidade`       VARCHAR(120) DEFAULT NULL,
  `uf`           VARCHAR(2)   DEFAULT NULL,
  `cep`          VARCHAR(12)  DEFAULT NULL,
  `observacoes`  TEXT         DEFAULT NULL,
  `criado_em`    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY `idx_cliente_nome` (`nome`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `demanda_anexos` (
  `id`         INT AUTO_INCREMENT PRIMARY KEY,
  `demanda_id` INT NOT NULL,
  `nome`       VARCHAR(255) NOT NULL,
  `mime`       VARCHAR(120) NOT NULL,
  `tamanho`    INT NOT NULL DEFAULT 0,
  `conteudo`   MEDIUMBLOB NOT NULL,
  `enviado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY `idx_anexo_dem` (`demanda_id`),
  CONSTRAINT `fk_anexo_dem` FOREIGN KEY (`demanda_id`) REFERENCES `demandas`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
