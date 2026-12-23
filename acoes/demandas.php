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

if ($op === 'pagamento') {
  $pago = (int)($_POST['pago'] ?? 0) === 1;
  $pdo->prepare('UPDATE demandas SET pago=?, pago_em=? WHERE id=?')
      ->execute([$pago ? 1 : 0, $pago ? date('Y-m-d') : null, $id]);
  flash($pago ? 'Marcada como paga' : 'Marcada como não paga');
  back($B . '/demandas.php');
}

if ($op === 'nf_upload') {
  $f = $_FILES['nf'] ?? null;
  if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
    flash('Não consegui receber o arquivo. Tente novamente.');
    back($B . '/demandas.php');
  }
  $max = 8 * 1024 * 1024;                       // 8 MB
  if ((int)$f['size'] > $max) { flash('Arquivo muito grande (máximo 8 MB).'); back($B . '/demandas.php'); }

  $nome = mb_substr((string)$f['name'], 0, 255);
  $ext  = strtolower(pathinfo($nome, PATHINFO_EXTENSION));
  $permitidas = ['pdf','xml','jpg','jpeg','png','zip'];
  if (!in_array($ext, $permitidas, true)) {
    flash('Formato não aceito. Envie PDF, XML, JPG, PNG ou ZIP.');
    back($B . '/demandas.php');
  }
  $mime = function_exists('mime_content_type') ? (mime_content_type($f['tmp_name']) ?: 'application/octet-stream') : 'application/octet-stream';
  $bin  = file_get_contents($f['tmp_name']);
  if ($bin === false) { flash('Falha ao ler o arquivo.'); back($B . '/demandas.php'); }

  $ins = $pdo->prepare('INSERT INTO demanda_anexos (demanda_id,nome,mime,tamanho,conteudo) VALUES (?,?,?,?,?)');
  $ins->bindValue(1, $id, PDO::PARAM_INT);
  $ins->bindValue(2, $nome);
  $ins->bindValue(3, $mime);
  $ins->bindValue(4, (int)$f['size'], PDO::PARAM_INT);
  $ins->bindValue(5, $bin, PDO::PARAM_LOB);
  $ins->execute();
  flash('Nota fiscal anexada');
  back($B . '/demandas.php');
}

if ($op === 'nf_delete') {
  $pdo->prepare('DELETE FROM demanda_anexos WHERE id=?')->execute([(int)($_POST['anexo'] ?? 0)]);
  flash('Anexo removido');
  back($B . '/demandas.php');
}

if ($op === 'delete') {
  $pdo->prepare('DELETE FROM demandas WHERE id=?')->execute([$id]); // itens caem por CASCADE
  flash('Demanda excluída');
  redirect($B . '/demandas.php');
}

back($B . '/demandas.php');
