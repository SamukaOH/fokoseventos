<?php
require __DIR__ . '/../config.php';
require __DIR__ . '/../inc/helpers.php';
require __DIR__ . '/../inc/auth.php';

$me = require_staff();
$pdo = db();
$B = base_url();
$op = $_POST['op'] ?? '';
$id = (int)($_POST['id'] ?? 0);

if ($op === 'status') {
  $new = $_POST['status'] ?? '';
  if (!in_array($new, $STATUS_ORDER, true)) back($B . '/demandas.php');
  $cur = $pdo->prepare('SELECT status FROM demandas WHERE id=?'); $cur->execute([$id]);
  $old = $cur->fetchColumn();
  if ($old === false || $old === $new) back($B . '/demandas.php');

  /* reativar (concluido -> ativo) exige estoque livre */
  if ($old === 'concluido' && $new !== 'concluido') {
    $types = load_types($pdo);
    $demands = load_demands($pdo);
    $d = null; foreach ($demands as $row) if ((int)$row['id'] === $id) { $d = $row; break; }
    $miss = $d ? missing_items($types, $demands, $d['items'], $id) : [];
    if ($miss) {
      $chars = [];
      foreach ($miss as $m) foreach ($m['list'] as $l) $chars[] = $l['ch'];
      flash('Estoque insuficiente para reativar: ' . implode(' ', $chars));
      back($B . '/demandas.php');
    }
  }
  $pdo->prepare('UPDATE demandas SET status=? WHERE id=?')->execute([$new, $id]);
  flash($new === 'concluido' ? 'Demanda concluída · letras devolvidas ao estoque' : 'Status: ' . $STATUS[$new]['label']);
  back($B . '/demandas.php');
}

if ($op === 'delete') {
  $pdo->prepare('DELETE FROM demandas WHERE id=?')->execute([$id]); // itens caem por CASCADE
  flash('Demanda excluída');
  redirect($B . '/demandas.php');
}

back($B . '/demandas.php');
