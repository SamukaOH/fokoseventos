<?php
require __DIR__ . '/../config.php';
require __DIR__ . '/../inc/helpers.php';
require __DIR__ . '/../inc/auth.php';

$me = require_staff();
$pdo = db();
$B = base_url();
$op = $_POST['op'] ?? '';
$tid = (int)($_POST['tipo_id'] ?? ($_POST['id'] ?? 0));
$num = fn($v) => (float)str_replace(',', '.', (string)$v);

if ($op === 'qty_bulk') {
  $qty = $_POST['qty'] ?? [];
  $up = $pdo->prepare('INSERT INTO estoque_itens (tipo_id,caractere,is_simbolo,quantidade) VALUES (?,?,?,?)
                       ON DUPLICATE KEY UPDATE quantidade = VALUES(quantidade)');
  $pdo->beginTransaction();
  foreach ($qty as $c => $v) {
    $c = (string)$c;
    $isSym = (!in_array($c, LETTERS, true) && !in_array($c, DIGITS, true)) ? 1 : 0;
    $up->execute([$tid, $c, $isSym, max(0, (int)$v)]);
  }
  $pdo->commit();
  if (is_ajax()) json_out(['ok' => true, 'msg' => 'Quantidades salvas']);
  flash('Quantidades salvas');
  redirect($B . '/estoque.php?t=' . $tid . '&edit=1');
}

if ($op === 'tipo_save') {
  $name = trim((string)($_POST['name'] ?? ''));
  $size = trim((string)($_POST['size'] ?? ''));
  $cost = $num($_POST['cost'] ?? 0); $sale = $num($_POST['sale'] ?? 0); $rent = $num($_POST['rent'] ?? 0);
  if ($name === '' || $size === '') { flash('Informe modelo e tamanho.'); back($B.'/estoque.php'); }
  if ($tid > 0) {
    $pdo->prepare('UPDATE tipos_letra SET modelo=?,tamanho=?,custo_unit=?,venda_unit=?,locacao_unit=? WHERE id=?')
        ->execute([$name,$size,$cost,$sale,$rent,$tid]);
    flash('Tipo atualizado');
  } else {
    $pdo->prepare('INSERT INTO tipos_letra (modelo,tamanho,custo_unit,venda_unit,locacao_unit) VALUES (?,?,?,?,?)')
        ->execute([$name,$size,$cost,$sale,$rent]);
    $tid = (int)$pdo->lastInsertId();
    $ins = $pdo->prepare('INSERT INTO estoque_itens (tipo_id,caractere,is_simbolo,quantidade) VALUES (?,?,0,0)');
    foreach (array_merge(LETTERS, DIGITS) as $c) $ins->execute([$tid, $c]);
    flash('Tipo criado · informe as quantidades de cada letra');
  }
  redirect($B . '/estoque.php?t=' . $tid . '&edit=1');
}

if ($op === 'tipo_delete') {
  $demands = load_demands($pdo);
  $active = array_filter($demands, fn($d) => $d['status'] !== 'concluido' && array_filter($d['items'], fn($it)=>(int)$it['typeId']===$tid));
  if ($active) { flash('Tipo em uso em demandas ativas, não pode ser excluído'); redirect($B.'/estoque.php?t='.$tid); }
  $pdo->prepare('DELETE FROM tipos_letra WHERE id=?')->execute([$tid]);
  flash('Tipo excluído');
  redirect($B . '/estoque.php');
}

if ($op === 'add_sym') {
  $raw = trim((string)($_POST['sym_char'] ?? ''));
  $c = $raw === '' ? '' : mb_substr($raw, 0, 8, 'UTF-8'); // mantém o símbolo inteiro (emojis têm vários code points)
  $q = max(0, (int)($_POST['sym_qty'] ?? 0));
  if ($c === '') { if (is_ajax()) json_out(['ok'=>false,'msg'=>'Escolha ou digite um símbolo.']); flash('Escolha ou digite um símbolo.'); redirect($B.'/estoque.php?t='.$tid.'&edit=1'); }
  $isSym = (!in_array($c, LETTERS, true) && !in_array($c, DIGITS, true)) ? 1 : 0;
  // sem limitação: se já existir, soma à quantidade (não bloqueia)
  $exists = $pdo->prepare('SELECT quantidade FROM estoque_itens WHERE tipo_id=? AND caractere=?'); $exists->execute([$tid,$c]);
  $prev = $exists->fetchColumn();
  $pdo->prepare('INSERT INTO estoque_itens (tipo_id,caractere,is_simbolo,quantidade) VALUES (?,?,?,?)
                 ON DUPLICATE KEY UPDATE quantidade = quantidade + VALUES(quantidade)')->execute([$tid,$c,$isSym,$q]);
  $st = $pdo->prepare('SELECT quantidade FROM estoque_itens WHERE tipo_id=? AND caractere=?'); $st->execute([$tid,$c]);
  $total = (int)$st->fetchColumn();
  $msg = $prev !== false ? ('Quantidade de ' . $c . ' atualizada para ' . $total) : ('Símbolo ' . $c . ' adicionado');
  if (is_ajax()) json_out(['ok'=>true,'msg'=>$msg,'char'=>$c,'qty'=>$total,'existed'=>$prev!==false]);
  flash($msg);
  redirect($B . '/estoque.php?t=' . $tid . '&edit=1');
}

if ($op === 'del_sym') {
  $c = (string)($_POST['del_char'] ?? '');
  $demands = load_demands($pdo);
  $used = in_use_map($demands)[$tid][$c] ?? 0;
  if ($used) { if (is_ajax()) json_out(['ok'=>false,'msg'=>'Símbolo em uso em demandas ativas']); flash('Símbolo em uso em demandas ativas'); redirect($B.'/estoque.php?t='.$tid.'&edit=1'); }
  $pdo->prepare('DELETE FROM estoque_itens WHERE tipo_id=? AND caractere=? AND is_simbolo=1')->execute([$tid,$c]);
  if (is_ajax()) json_out(['ok'=>true,'msg'=>'Símbolo removido','char'=>$c]);
  flash('Símbolo removido');
  redirect($B . '/estoque.php?t=' . $tid . '&edit=1');
}

back($B . '/estoque.php');
