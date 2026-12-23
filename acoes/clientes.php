<?php
require __DIR__ . '/../config.php';
require __DIR__ . '/../inc/helpers.php';
require __DIR__ . '/../inc/auth.php';

$me  = require_staff();
$pdo = db();
$B   = base_url();
$op  = $_POST['op'] ?? '';

if ($op === 'save') {
  $id   = (int)($_POST['id'] ?? 0);
  $nome = trim((string)($_POST['nome'] ?? ''));
  if ($nome === '') { flash('Informe o nome do cliente.'); back($B . '/clientes.php'); }

  $tipo = ($_POST['tipo'] ?? 'pj') === 'pf' ? 'pf' : 'pj';

  $doc  = preg_replace('/\D/', '', (string)($_POST['documento'] ?? ''));   // guarda só dígitos
  /* rede de segurança: o formulário já impede, mas um POST direto não */
  $precisa = $tipo === 'pf' ? 11 : 14;
  if ($doc !== '' && strlen($doc) !== $precisa) {
    flash(($tipo === 'pf' ? 'CPF' : 'CNPJ') . ' inválido: precisa ter ' . $precisa . ' dígitos.');
    back($B . '/clientes.php');
  }
  $cep  = preg_replace('/\D/', '', (string)($_POST['cep'] ?? ''));

  $dados = [
    $nome,
    $tipo,
    $doc !== '' ? $doc : null,
    trim((string)($_POST['razao_social'] ?? '')) ?: null,
    trim((string)($_POST['ie'] ?? '')) ?: null,
    trim((string)($_POST['email'] ?? '')) ?: null,
    mask_phone($_POST['telefone'] ?? '') ?: null,
    trim((string)($_POST['contato'] ?? '')) ?: null,
    trim((string)($_POST['endereco'] ?? '')) ?: null,
    trim((string)($_POST['cidade'] ?? '')) ?: null,
    strtoupper(trim((string)($_POST['uf'] ?? ''))) ?: null,
    $cep !== '' ? $cep : null,
    trim((string)($_POST['observacoes'] ?? '')) ?: null,
  ];

  if ($id) {
    $dados[] = $id;
    $pdo->prepare('UPDATE clientes SET nome=?,tipo=?,documento=?,razao_social=?,ie=?,email=?,telefone=?,contato=?,endereco=?,cidade=?,uf=?,cep=?,observacoes=? WHERE id=?')
        ->execute($dados);
    /* mantém o nome exibido nas demandas em dia */
    $pdo->prepare('UPDATE demandas SET cliente=? WHERE cliente_id=?')->execute([$nome, $id]);
    flash('Cliente atualizado');
  } else {
    $pdo->prepare('INSERT INTO clientes (nome,tipo,documento,razao_social,ie,email,telefone,contato,endereco,cidade,uf,cep,observacoes) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)')
        ->execute($dados);
    flash('Cliente cadastrado');
  }
  redirect($B . '/clientes.php');
}

if ($op === 'delete') {
  /* as demandas continuam existindo; apenas perdem o vínculo (FK ON DELETE SET NULL) */
  $pdo->prepare('DELETE FROM clientes WHERE id=?')->execute([(int)($_POST['id'] ?? 0)]);
  flash('Cliente excluído');
  redirect($B . '/clientes.php');
}

redirect($B . '/clientes.php');
