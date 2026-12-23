<?php
require __DIR__ . '/../config.php';
require __DIR__ . '/../inc/helpers.php';
require __DIR__ . '/../inc/auth.php';

$B = base_url();
$err = '';

if ($u = current_user()) {
  redirect($u['papel'] === 'motorista' ? $B . '/motorista/index.php' : $B . '/index.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $email = trim((string)($_POST['email'] ?? ''));
  $pass  = (string)($_POST['pass'] ?? '');
  $st = db()->prepare('SELECT * FROM usuarios WHERE LOWER(email) = LOWER(?)');
  $st->execute([$email]);
  $u = $st->fetch();
  if (!$u || !password_verify($pass, $u['senha_hash'])) {
    $err = 'E-mail ou senha incorretos.';
  } elseif ($u['papel'] !== 'motorista') {
    $err = 'Este acesso é exclusivo para motoristas.';
  } else {
    $_SESSION['uid'] = (int)$u['id'];
    redirect($B . '/motorista/index.php');
  }
}
?><!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>FOKOS · App do motorista</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=IBM+Plex+Mono:wght@400;500;600&display=swap" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="<?= $B ?>/assets/app.css?v=32">
</head>
<body>
<div class="fk-auth">
  <div class="fk-auth-side fk-auth-yellow">
    <div class="fk-auth-logo"><img src="<?= $B ?>/assets/logo.png" alt="FOKOS" class="fk-logo-black"></div>
    <div>
      <div class="fk-kicker" style="color:#7A5600">App do motorista</div>
      <div class="fk-auth-h1">Suas entregas e retiradas.</div>
      <div class="fk-auth-p" style="color:#5C4300">Veja as demandas atribuídas a você, endereços, contatos e mude o status direto do celular.</div>
    </div>
    <div class="fk-auth-foot" style="color:#8A6400">© 2026 FOKOS</div>
  </div>
  <div class="fk-auth-main">
    <form method="post" class="fk-auth-form">
      <div>
        <div class="fk-kicker">Acesso do motorista</div>
        <div class="fk-auth-title">Entrar</div>
      </div>
      <label class="fk-field">E-mail
        <input type="email" name="email" value="<?= h($_POST['email'] ?? '') ?>" placeholder="motorista@fokos.com" required>
      </label>
      <label class="fk-field">Senha
        <input type="password" name="pass" placeholder="••••••" required>
      </label>
      <?php if ($err): ?><div class="fk-alert"><?= h($err) ?></div><?php endif; ?>
      <button type="submit" class="fk-btn fk-btn-yellow">Entrar</button>
      <a href="<?= $B ?>/login.php" class="fk-btn fk-btn-ghost">← Voltar ao acesso da equipe</a>
    </form>
  </div>
</div>
</body>
</html>
