<?php
require __DIR__ . '/../config.php';
require __DIR__ . '/../inc/helpers.php';
require __DIR__ . '/../inc/auth.php';

$me = require_staff();
$pdo = db();
$B = base_url();
$op = $_POST['op'] ?? '';

if ($op === 'save') {
  $id   = (int)($_POST['id'] ?? 0);
  $tipo = ($_POST['tipo'] ?? 'recorrente') === 'pontual' ? 'pontual' : 'recorrente';
  $desc = trim((string)($_POST['desc'] ?? ''));
  $cat  = trim((string)($_POST['categoria'] ?? 'Outros'));
  $amt  = (float)str_replace(',', '.', (string)($_POST['amount'] ?? 0));
  if ($desc === '' || $amt <= 0) { flash('Informe descrição e valor.'); back($B.'/financeiro.php?tab=desp'); }

  if ($tipo === 'recorrente') {
    $day = min(31, max(1, (int)($_POST['day'] ?? 1)));
    $inicio = date('Y-m-01');
    if ($id) {
      $pdo->prepare('UPDATE despesas SET tipo=?,descricao=?,categoria=?,valor=?,dia_vencimento=?,data=NULL,inicio=COALESCE(inicio,?) WHERE id=?')
          ->execute(['recorrente',$desc,$cat,$amt,$day,$inicio,$id]);
    } else {
      $pdo->prepare('INSERT INTO despesas (tipo,descricao,categoria,valor,dia_vencimento,inicio) VALUES (?,?,?,?,?,?)')
          ->execute(['recorrente',$desc,$cat,$amt,$day,$inicio]);
    }
  } else {
    $date = $_POST['date'] ?: date('Y-m-d');
    if ($id) {
      $pdo->prepare('UPDATE despesas SET tipo=?,descricao=?,categoria=?,valor=?,data=?,dia_vencimento=NULL,inicio=NULL WHERE id=?')
          ->execute(['pontual',$desc,$cat,$amt,$date,$id]);
    } else {
      $pdo->prepare('INSERT INTO despesas (tipo,descricao,categoria,valor,data) VALUES (?,?,?,?,?)')
          ->execute(['pontual',$desc,$cat,$amt,$date]);
    }
  }
  flash($id ? 'Despesa atualizada' : 'Despesa adicionada');
  redirect($B . '/financeiro.php?tab=desp');
}

if ($op === 'delete') {
  $pdo->prepare('DELETE FROM despesas WHERE id=?')->execute([(int)($_POST['id'] ?? 0)]);
  if (is_ajax()) json_out(['ok'=>true,'msg'=>'Despesa excluída']);
  flash('Despesa excluída');
  back($B . '/financeiro.php?tab=desp');
}

back($B . '/financeiro.php');
