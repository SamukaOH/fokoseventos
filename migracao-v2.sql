-- ============================================================
-- FOKOS — Migração v2
-- Clientes · Anexos de nota fiscal · Pagamento · Desconto/Custo extra
--
-- Rode os comandos NA ORDEM, UM DE CADA VEZ.
-- Se algum der "Duplicate column" / "already exists", é porque aquele
-- passo já foi feito: ignore o erro e vá para o próximo.
-- ============================================================


-- 1) Tabela de clientes
CREATE TABLE `clientes` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `nome` VARCHAR(160) NOT NULL,
  `tipo` ENUM('pj','pf') NOT NULL DEFAULT 'pj',
  `documento` VARCHAR(24) DEFAULT NULL,
  `razao_social` VARCHAR(190) DEFAULT NULL,
  `ie` VARCHAR(30) DEFAULT NULL,
  `email` VARCHAR(160) DEFAULT NULL,
  `telefone` VARCHAR(30) DEFAULT NULL,
  `contato` VARCHAR(140) DEFAULT NULL,
  `endereco` VARCHAR(255) DEFAULT NULL,
  `cidade` VARCHAR(120) DEFAULT NULL,
  `uf` VARCHAR(2) DEFAULT NULL,
  `cep` VARCHAR(12) DEFAULT NULL,
  `observacoes` TEXT DEFAULT NULL,
  `criado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY `idx_cliente_nome` (`nome`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- 2) Anexos (nota fiscal) — o arquivo fica no banco, não no disco,
--    porque o disco do Railway é apagado a cada deploy.
CREATE TABLE `demanda_anexos` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `demanda_id` INT NOT NULL,
  `nome` VARCHAR(255) NOT NULL,
  `mime` VARCHAR(120) NOT NULL,
  `tamanho` INT NOT NULL DEFAULT 0,
  `conteudo` MEDIUMBLOB NOT NULL,
  `enviado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY `idx_anexo_dem` (`demanda_id`),
  CONSTRAINT `fk_anexo_dem` FOREIGN KEY (`demanda_id`)
    REFERENCES `demandas`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- 3 a 8) Colunas novas em demandas
ALTER TABLE `demandas` ADD COLUMN `cliente_id` INT DEFAULT NULL;

ALTER TABLE `demandas` ADD COLUMN `pago` TINYINT(1) NOT NULL DEFAULT 0;

ALTER TABLE `demandas` ADD COLUMN `pago_em` DATE DEFAULT NULL;

ALTER TABLE `demandas` ADD COLUMN `desconto` DECIMAL(10,2) NOT NULL DEFAULT 0;

ALTER TABLE `demandas` ADD COLUMN `custo_extra` DECIMAL(10,2) NOT NULL DEFAULT 0;

ALTER TABLE `demandas` ADD COLUMN `custo_extra_desc` VARCHAR(160) DEFAULT NULL;


-- 9) Liga demanda -> cliente
ALTER TABLE `demandas`
  ADD CONSTRAINT `fk_dem_cliente` FOREIGN KEY (`cliente_id`)
  REFERENCES `clientes`(`id`) ON DELETE SET NULL;


-- 10) Cria clientes a partir dos nomes que já existem nas demandas
INSERT INTO `clientes` (`nome`, `tipo`)
SELECT DISTINCT `cliente`, 'pj' FROM `demandas`
WHERE `cliente` <> '' AND `cliente` NOT IN (SELECT `nome` FROM `clientes`);


-- 11) Vincula as demandas antigas aos clientes recém-criados
UPDATE `demandas` d
  JOIN `clientes` c ON c.`nome` = d.`cliente`
SET d.`cliente_id` = c.`id`
WHERE d.`cliente_id` IS NULL;


-- ============================================================
-- Conferência (opcional)
-- ============================================================
-- SELECT COUNT(*) AS clientes_criados FROM clientes;
-- SELECT COUNT(*) AS demandas_sem_cliente FROM demandas WHERE cliente_id IS NULL;
