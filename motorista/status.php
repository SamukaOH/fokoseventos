<?php
require __DIR__ . '/../config.php';
require __DIR__ . '/../inc/helpers.php';
require __DIR__ . '/../inc/auth.php';

$me = require_driver();
$pdo = db();
$B = base_url();
$mid = (int)$me['id'];

$id  = (int)($_POST['id'] ?? 0);
$new = $_POST['status'] ?? '';
$tab = $_POST['tab'] ?? 'afazer';
$backTo = $B . '/motorista/index.php?tab=' . urlencode($tab);

if (!in_array($new, $STATUS_ORDER, true)) redirect($backTo);

/* só pode mexer em demanda atribuída a ele */
$chk = $pdo->prepare('SELECT status FROM demandas WHERE id=? AND (motorista_entrega_id=? OR motorista_retirada_id=?)');
$chk->execute([$id, $mid, $mid]);
$old = $chk->fetchColumn();
if ($old === false) { flash('Demanda não encontrada.'); redirect($backTo); }
if ($old === $new) redirect($backTo);

/* reativar exige estoque livre */
if ($old === 'concluido' && $new !== 'concluido') {
  $types = load_types($pdo); $demands = load_demands($pdo);
  $d = null; foreach ($demands as $row) if ((int)$row['id'] === $id) { $d = $row; break; }
  $miss = $d ? missing_items($types, $demands, $d['items'], $id) : [];
  if ($miss) { flash('Estoque insuficiente para reativar esta demanda.'); redirect($backTo); }
}

$pdo->prepare('UPDATE demandas SET status=? WHERE id=?')->execute([$new, $id]);
flash($new === 'concluido' ? 'Demanda concluída!' : 'Status atualizado: ' . $STATUS[$new]['label']);
redirect($backTo);
