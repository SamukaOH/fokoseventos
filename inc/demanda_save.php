<?php
/* ==========================================================================
   demanda_save.php — valida e grava uma demanda (nova ou edição).
   Retorna ['ok'=>bool,'err'=>string,'missing'=>array,'id'=>int,'data'=>array].
   Checa estoque DENTRO de transação (regra do protótipo).
   ========================================================================== */

function fk_read_demand_post($firstType = null): array {
  /* aceita id (string/int), array de tipo ou null — nunca mais dá TypeError */
  if (is_array($firstType)) $firstType = $firstType['id'] ?? ($firstType[0] ?? '');
  $firstType = (string)($firstType ?? '');

  $d = [
    'id'      => (int)($_POST['id'] ?? 0),
    'client'  => trim((string)($_POST['client'] ?? '')),
    'event'   => trim((string)($_POST['event'] ?? '')),
    'contact' => trim((string)($_POST['contact'] ?? '')),
    'phone'   => mask_phone($_POST['phone'] ?? ''),
    'address' => trim((string)($_POST['address'] ?? '')),
    'notes'   => trim((string)($_POST['notes'] ?? '')),
    'freight' => (float)str_replace(',', '.', (string)($_POST['freight'] ?? 0)),
    'dDate'   => ($_POST['dDate'] ?? '') ?: null,
    'dTime'   => ($_POST['dTime'] ?? '') ?: null,
    'pDate'   => ($_POST['pDate'] ?? '') ?: null,
    'pTime'   => ($_POST['pTime'] ?? '') ?: null,
    'dDriver' => ($_POST['dDriver'] ?? '') !== '' ? (int)$_POST['dDriver'] : null,
    'pDriver' => ($_POST['pDriver'] ?? '') !== '' ? (int)$_POST['pDriver'] : null,
    'status'  => in_array($_POST['status'] ?? '', $GLOBALS['STATUS_ORDER'], true) ? $_POST['status'] : 'pendente',
    'clienteId' => ($_POST['cliente_id'] ?? '') !== '' ? (int)$_POST['cliente_id'] : null,
    'discount'  => max(0, (float)str_replace(',', '.', (string)($_POST['discount'] ?? 0))),
    'extra'     => max(0, (float)str_replace(',', '.', (string)($_POST['extra'] ?? 0))),
    'extraDesc' => trim((string)($_POST['extra_desc'] ?? '')),
    'paid'      => !empty($_POST['paid']),
  ];
  $items = [];
  $tids = $_POST['tipo_id'] ?? []; $wds = $_POST['palavra'] ?? []; $uns = $_POST['valor_letra'] ?? [];
  for ($i = 0; $i < count($tids); $i++) {
    $w = mb_strtoupper(trim((string)($wds[$i] ?? '')), 'UTF-8');
    if (($tids[$i] ?? '') === '' && $w === '') continue;
    $items[] = ['typeId' => ($tids[$i] ?? '') !== '' ? (int)$tids[$i] : null, 'word' => $w,
                'unit' => (float)str_replace(',', '.', (string)($uns[$i] ?? 0))];
  }
  if (!$items) $items[] = ['typeId' => $firstType !== '' ? (int)$firstType : null, 'word' => '', 'unit' => 0];
  $d['items'] = $items;
  return $d;
}

function fk_save_demand(PDO $pdo, array $types, array $allDemands, array $d, bool $force = false): array {
  $editing = $d['id'] > 0;
  $items = $d['items'];
  $err = ''; $missing = [];

  if ($d['client'] === '') $err = 'Informe o nome do cliente.';
  elseif ($d['event'] === '') $err = 'Informe o nome do evento.';
  elseif (array_filter($items, fn($it) => !$it['typeId'])) $err = 'Selecione o tipo de letra em todos os letreiros.';
  elseif (array_filter($items, fn($it) => !count(word_chars($it['word'])))) $err = 'Preencha a palavra de todos os letreiros.';
  elseif (!$d['dDate']) $err = 'Informe a data de entrega.';
  elseif ($d['pDate'] && $d['pDate'] < $d['dDate']) $err = 'A retirada não pode ser antes da entrega.';

  if (!$err && $d['status'] !== 'concluido') {
    $missing = missing_items($types, $allDemands, $items, $editing ? $d['id'] : null);
    /* Faltar letra NÃO bloqueia mais: pede confirmação. Se o usuário
       confirmar ($force), a demanda é salva e ele é avisado do estoque. */
    if ($missing && !$force) {
      return ['ok' => false, 'err' => 'Faltam letras no estoque para esta demanda.',
              'missing' => $missing, 'needsConfirm' => true, 'id' => $d['id'], 'data' => $d];
    }
  }
  if ($err) return ['ok' => false, 'err' => $err, 'missing' => $missing, 'id' => $d['id'], 'data' => $d];

  try {
    $pdo->beginTransaction();
    if ($d['status'] !== 'concluido' && !$force) {
      $m2 = missing_items(load_types($pdo), load_demands($pdo), $items, $editing ? $d['id'] : null);
      if ($m2) { $pdo->rollBack(); return ['ok'=>false,'err'=>'Faltam letras no estoque para esta demanda.','missing'=>$m2,'needsConfirm'=>true,'id'=>$d['id'],'data'=>$d]; }
    }
    $itemsTotal = 0.0; foreach ($items as $it) $itemsTotal += item_total($it);
    /* total = letras + frete + custo extra − desconto */
    $total = max(0, $itemsTotal + $d['freight'] + (float)($d['extra'] ?? 0) - (float)($d['discount'] ?? 0));

    if ($editing) {
      $pdo->prepare('UPDATE demandas SET cliente=?,cliente_id=?,evento=?,responsavel=?,telefone=?,endereco=?,observacoes=?,frete=?,desconto=?,custo_extra=?,custo_extra_desc=?,data_entrega=?,hora_entrega=?,data_retirada=?,hora_retirada=?,motorista_entrega_id=?,motorista_retirada_id=?,status=?,pago=?,pago_em=?,valor_total=? WHERE id=?')
          ->execute([$d['client'],$d['clienteId'],$d['event'],$d['contact'],$d['phone'],$d['address'],$d['notes'],$d['freight'],$d['discount'],$d['extra'],$d['extraDesc'],$d['dDate'],$d['dTime'],$d['pDate'],$d['pTime'],$d['dDriver'],$d['pDriver'],$d['status'],$d['paid']?1:0,$d['paid']?date('Y-m-d'):null,$total,$d['id']]);
      $pdo->prepare('DELETE FROM demanda_itens WHERE demanda_id=?')->execute([$d['id']]);
      $did = $d['id'];
    } else {
      $max = 1000;
      foreach ($pdo->query('SELECT codigo FROM demandas')->fetchAll(PDO::FETCH_COLUMN) as $cod) {
        $nnum = (int)preg_replace('/\D/', '', (string)$cod); if ($nnum > $max) $max = $nnum;
      }
      $code = '#' . ($max + 1);
      $pdo->prepare('INSERT INTO demandas (codigo,cliente,cliente_id,evento,responsavel,telefone,endereco,observacoes,frete,desconto,custo_extra,custo_extra_desc,data_entrega,hora_entrega,data_retirada,hora_retirada,motorista_entrega_id,motorista_retirada_id,status,pago,pago_em,valor_total) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
          ->execute([$code,$d['client'],$d['clienteId'],$d['event'],$d['contact'],$d['phone'],$d['address'],$d['notes'],$d['freight'],$d['discount'],$d['extra'],$d['extraDesc'],$d['dDate'],$d['dTime'],$d['pDate'],$d['pTime'],$d['dDriver'],$d['pDriver'],$d['status'],$d['paid']?1:0,$d['paid']?date('Y-m-d'):null,$total]);
      $did = (int)$pdo->lastInsertId();
    }
    $insItem = $pdo->prepare('INSERT INTO demanda_itens (demanda_id,tipo_id,palavra,valor_letra,qtd_pecas,subtotal) VALUES (?,?,?,?,?,?)');
    foreach ($items as $it) {
      $cnt = count(word_chars($it['word']));
      $insItem->execute([$did, $it['typeId'], $it['word'], $it['unit'], $cnt, $cnt * $it['unit']]);
    }
    $pdo->commit();
    return ['ok' => true, 'err' => '', 'missing' => $missing, 'id' => $did, 'data' => $d,
            'new' => !$editing, 'shortStock' => (bool)$missing];
  } catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    return ['ok' => false, 'err' => 'Não foi possível salvar. Tente novamente.', 'missing' => [], 'id' => $d['id'], 'data' => $d];
  }
}

/* mapa de letras LIVRES por tipo (para destaque ao vivo no modal), excluindo
   a demanda em edição. Formato JSON: { tipoId: { "A": 3, ... } } */
function fk_free_map(array $types, array $demands, ?int $excl): array {
  $used = in_use_map($demands, $excl);
  $free = [];
  foreach ($types as $t) {
    foreach ($t['qty'] as $c => $q) {
      $free[$t['id']][$c] = $q - (($used[$t['id']][$c] ?? 0));
    }
  }
  return $free;
}
