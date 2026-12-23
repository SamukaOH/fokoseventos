<?php
/* ==========================================================================
   migracao-v2.php — adiciona ao banco os recursos novos:
     • clientes (com CNPJ/CPF) e vínculo cliente ↔ demanda
     • status de pagamento (pago / pago em)
     • desconto e custo extra na demanda
     • anexos da demanda (nota fiscal) guardados NO BANCO
   É SEGURO rodar mais de uma vez: só cria o que ainda não existe.
   Abra uma vez:  https://SEU-APP/migracao-v2.php     (depois pode apagar)
   ========================================================================== */
declare(strict_types=1);
require __DIR__ . '/config.php';
require __DIR__ . '/inc/helpers.php';

header('Content-Type: text/html; charset=utf-8');
echo '<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
   . '<body style="font-family:system-ui;max-width:760px;margin:40px auto;padding:0 16px;line-height:1.6;color:#2a3547">';
echo '<h1 style="font-weight:800">FOKOS · Atualização do banco (v2)</h1>';

$pdo = db();
$ok = fn(string $m) => print('<p style="margin:.3rem 0">✅ ' . h($m) . '</p>');
$sk = fn(string $m) => print('<p style="margin:.3rem 0;color:#5a6a85">• ' . h($m) . ' <i>(já existia)</i></p>');

/* utilidades de introspecção */
function tabela_existe(PDO $pdo, string $t): bool {
  try { $pdo->query("SELECT 1 FROM `$t` LIMIT 1"); return true; } catch (Throwable $e) { return false; }
}
function coluna_existe(PDO $pdo, string $t, string $c): bool {
  try {
    $st = $pdo->query("SHOW COLUMNS FROM `$t` LIKE " . $pdo->quote($c));
    return (bool)$st->fetch();
  } catch (Throwable $e) { return false; }
}

try {
  /* ---------- 1. tabela de clientes ---------- */
  if (!tabela_existe($pdo, 'clientes')) {
    $pdo->exec("CREATE TABLE `clientes` (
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
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $ok('Tabela `clientes` criada.');
  } else $sk('Tabela `clientes`');

  /* ---------- 2. anexos da demanda (nota fiscal) ---------- */
  if (!tabela_existe($pdo, 'demanda_anexos')) {
    $pdo->exec("CREATE TABLE `demanda_anexos` (
      `id`         INT AUTO_INCREMENT PRIMARY KEY,
      `demanda_id` INT NOT NULL,
      `nome`       VARCHAR(255) NOT NULL,
      `mime`       VARCHAR(120) NOT NULL,
      `tamanho`    INT NOT NULL DEFAULT 0,
      `conteudo`   MEDIUMBLOB NOT NULL,
      `enviado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      KEY `idx_anexo_dem` (`demanda_id`),
      CONSTRAINT `fk_anexo_dem` FOREIGN KEY (`demanda_id`) REFERENCES `demandas`(`id`) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $ok('Tabela `demanda_anexos` criada (as notas ficam no banco, então sobrevivem a novos deploys).');
  } else $sk('Tabela `demanda_anexos`');

  /* ---------- 3. novas colunas em demandas ---------- */
  $cols = [
    'cliente_id'       => "ADD COLUMN `cliente_id` INT DEFAULT NULL",
    'pago'             => "ADD COLUMN `pago` TINYINT(1) NOT NULL DEFAULT 0",
    'pago_em'          => "ADD COLUMN `pago_em` DATE DEFAULT NULL",
    'desconto'         => "ADD COLUMN `desconto` DECIMAL(10,2) NOT NULL DEFAULT 0",
    'custo_extra'      => "ADD COLUMN `custo_extra` DECIMAL(10,2) NOT NULL DEFAULT 0",
    'custo_extra_desc' => "ADD COLUMN `custo_extra_desc` VARCHAR(160) DEFAULT NULL",
  ];
  foreach ($cols as $c => $sql) {
    if (coluna_existe($pdo, 'demandas', $c)) { $sk("Coluna `demandas.$c`"); continue; }
    $pdo->exec("ALTER TABLE `demandas` $sql");
    $ok("Coluna `demandas.$c` adicionada.");
  }

  /* chave estrangeira do cliente (opcional: ignora se já houver) */
  try {
    $pdo->exec("ALTER TABLE `demandas` ADD CONSTRAINT `fk_dem_cliente`
                FOREIGN KEY (`cliente_id`) REFERENCES `clientes`(`id`) ON DELETE SET NULL");
    $ok('Vínculo demanda → cliente criado.');
  } catch (Throwable $e) { $sk('Vínculo demanda → cliente'); }

  /* ---------- 4. aproveita os nomes de cliente já digitados ---------- */
  $jaTem = (int)$pdo->query('SELECT COUNT(*) FROM clientes')->fetchColumn();
  if ($jaTem === 0) {
    $nomes = $pdo->query("SELECT DISTINCT cliente FROM demandas WHERE cliente <> '' ORDER BY cliente")->fetchAll(PDO::FETCH_COLUMN);
    if ($nomes) {
      $ins = $pdo->prepare('INSERT INTO clientes (nome, tipo) VALUES (?, ?)');
      foreach ($nomes as $n) $ins->execute([$n, 'pj']);
      /* liga as demandas existentes aos clientes recém-criados */
      $pdo->exec("UPDATE demandas d JOIN clientes c ON c.nome = d.cliente SET d.cliente_id = c.id WHERE d.cliente_id IS NULL");
      $ok(count($nomes) . ' cliente(s) criado(s) a partir das demandas que você já tinha.');
    }
  } else $sk('Importação inicial de clientes');

  echo '<hr><p style="font-size:18px">🎉 Banco atualizado.</p>';
  echo '<p style="color:#5a6a85;font-size:13px">Pode apagar este arquivo (migracao-v2.php) quando quiser.</p>';
  echo '<p><a href="' . base_url() . '/demandas.php" style="display:inline-block;background:#2962ff;color:#fff;padding:12px 20px;border-radius:10px;font-weight:700;text-decoration:none">Ir para Demandas →</a></p>';

} catch (Throwable $e) {
  echo '<p style="color:#e4453a"><b>❌ Erro:</b> ' . h($e->getMessage()) . '</p>';
  echo '<p>Nada foi perdido: a migração não apaga dados. Corrija o erro e rode de novo.</p>';
}
echo '</body>';
