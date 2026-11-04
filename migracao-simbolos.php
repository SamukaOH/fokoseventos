<?php
/* ==========================================================================
   migracao-simbolos.php — corrige a collation da coluna `caractere` para
   utf8mb4_bin, para que símbolos/emojis diferentes (ex.: 🆇 e 🆅) deixem de
   ser tratados como iguais. NÃO apaga dados.
   Abra uma vez: http://localhost/fokos-letreiros/migracao-simbolos.php
   Pode apagar este arquivo depois de rodar.
   ========================================================================== */
declare(strict_types=1);
require __DIR__ . '/config.php';

header('Content-Type: text/html; charset=utf-8');
echo '<meta charset="utf-8"><body style="font-family:system-ui;max-width:720px;margin:40px auto;line-height:1.6;color:#141414">';
echo '<h1 style="font-weight:800">FOKOS · Migração de símbolos</h1>';

try {
  $pdo = db();
  $pdo->exec("ALTER TABLE `estoque_itens`
              MODIFY `caractere` VARCHAR(16) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL");
  echo '<p>✅ Coluna <code>estoque_itens.caractere</code> agora usa <b>utf8mb4_bin</b>.</p>';
  echo '<p>Pronto! Agora símbolos diferentes (como 🆇 e 🆅) são cadastrados separadamente, sem somar um no outro.</p>';
  echo '<p style="color:#77756F;font-size:13px">Você já pode apagar este arquivo (migracao-simbolos.php).</p>';
  echo '<p><a href="' . base_url() . '/estoque.php" style="display:inline-block;background:#141414;color:#fff;padding:12px 20px;border-radius:10px;font-weight:700;text-decoration:none">Ir para o estoque →</a></p>';
} catch (Throwable $e) {
  echo '<p style="color:#A3321F">❌ Erro ao migrar: ' . htmlspecialchars($e->getMessage()) . '</p>';
  echo '<p>Se a tabela tiver símbolos duplicados que já colidiram, remova-os antes e rode de novo.</p>';
}
echo '</body>';
