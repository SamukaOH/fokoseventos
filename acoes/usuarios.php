<?php
require __DIR__ . '/../config.php';
require __DIR__ . '/../inc/helpers.php';
require __DIR__ . '/../inc/auth.php';

$me = require_admin();
$pdo = db();
$B = base_url();
$op = $_POST['op'] ?? '';

if ($op === 'save') {
  $id    = (int)($_POST['id'] ?? 0);
  $papel = in_array($_POST['papel'] ?? 'user', ['admin','user','motorista'], true) ? $_POST['papel'] : 'user';
  $name  = trim((string)($_POST['name'] ?? ''));
  $phone = mask_phone($_POST['phone'] ?? '');
  $email = trim((string)($_POST['email'] ?? ''));
  $pass  = (string)($_POST['pass'] ?? '');
  $pass2 = (string)($_POST['pass2'] ?? '');
  $back  = $id ? $B.'/configuracoes.php?edit='.$id : $B.'/configuracoes.php?novo=1';

  if ($name === '') { flash('Informe o nome.'); redirect($back); }
  if (strlen(preg_replace('/\D/','',$phone)) < 10) { flash('Telefone inválido.'); redirect($back); }
  if (!preg_match('/^\S+@\S+\.\S+$/', $email)) { flash('E-mail inválido.'); redirect($back); }
  $dup = $pdo->prepare('SELECT 1 FROM usuarios WHERE LOWER(email)=LOWER(?) AND id<>?'); $dup->execute([$email,$id]);
  if ($dup->fetchColumn()) { flash('Este e-mail já está cadastrado.'); redirect($back); }
  if (!$id || $pass !== '') {
    if (strlen($pass) < 6) { flash('A senha precisa de ao menos 6 caracteres.'); redirect($back); }
    if ($pass !== $pass2) { flash('As senhas não conferem.'); redirect($back); }
  }

  $isDrv = $papel === 'motorista';
  $v = $isDrv ? [
    trim((string)($_POST['vKind'] ?? 'Utilitário')),
    trim((string)($_POST['vModel'] ?? '')),
    strtoupper(trim((string)($_POST['vPlate'] ?? ''))),
    trim((string)($_POST['vColor'] ?? '')),
    trim((string)($_POST['vCnh'] ?? '')),
    trim((string)($_POST['vCat'] ?? 'B')),
  ] : [null,null,null,null,null,null];

  if ($id) {
    if ($pass !== '') {
      $pdo->prepare('UPDATE usuarios SET nome=?,telefone=?,email=?,papel=?,senha_hash=?,veiculo_tipo=?,veiculo_modelo=?,veiculo_placa=?,veiculo_cor=?,cnh_numero=?,cnh_categoria=? WHERE id=?')
          ->execute([$name,$phone,$email,$papel,password_hash($pass,PASSWORD_DEFAULT),...$v,$id]);
    } else {
      $pdo->prepare('UPDATE usuarios SET nome=?,telefone=?,email=?,papel=?,veiculo_tipo=?,veiculo_modelo=?,veiculo_placa=?,veiculo_cor=?,cnh_numero=?,cnh_categoria=? WHERE id=?')
          ->execute([$name,$phone,$email,$papel,...$v,$id]);
    }
    flash('Usuário atualizado');
  } else {
    $pdo->prepare('INSERT INTO usuarios (nome,telefone,email,papel,senha_hash,veiculo_tipo,veiculo_modelo,veiculo_placa,veiculo_cor,cnh_numero,cnh_categoria) VALUES (?,?,?,?,?,?,?,?,?,?,?)')
        ->execute([$name,$phone,$email,$papel,password_hash($pass,PASSWORD_DEFAULT),...$v]);
    flash('Usuário cadastrado');
  }
  redirect($B . '/configuracoes.php');
}

if ($op === 'delete') {
  $id = (int)($_POST['id'] ?? 0);
  if ($id === (int)$me['id']) { if (is_ajax()) json_out(['ok'=>false,'msg'=>'Você não pode excluir a si mesmo.']); flash('Você não pode excluir a si mesmo.'); redirect($B.'/configuracoes.php'); }
  $pdo->prepare('DELETE FROM usuarios WHERE id=?')->execute([$id]); // demandas ficam sem motorista (SET NULL)
  if (is_ajax()) json_out(['ok'=>true,'msg'=>'Usuário excluído']);
  flash('Usuário excluído');
  redirect($B . '/configuracoes.php');
}

redirect($B . '/configuracoes.php');
