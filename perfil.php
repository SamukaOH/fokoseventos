<?php
require __DIR__ . '/config.php';
require __DIR__ . '/inc/helpers.php';
require __DIR__ . '/inc/auth.php';
require __DIR__ . '/inc/layout.php';

$me = require_staff();
$pdo = db();
$B = base_url();
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $name  = trim((string)($_POST['name'] ?? ''));
  $phone = mask_phone($_POST['phone'] ?? '');
  $email = trim((string)($_POST['email'] ?? ''));
  $pass  = (string)($_POST['pass'] ?? '');
  $pass2 = (string)($_POST['pass2'] ?? '');

  $dup = $pdo->prepare('SELECT 1 FROM usuarios WHERE LOWER(email)=LOWER(?) AND id<>?');
  $dup->execute([$email, (int)$me['id']]);

  if ($name === '') $err = 'Informe o nome.';
  elseif (!preg_match('/^\S+@\S+\.\S+$/', $email)) $err = 'E-mail inválido.';
  elseif ($dup->fetchColumn()) $err = 'E-mail já cadastrado.';
  elseif ($pass !== '' && strlen($pass) < 6) $err = 'A senha precisa de ao menos 6 caracteres.';
  elseif ($pass !== $pass2) $err = 'As senhas não conferem.';
  else {
    if ($pass !== '') {
      $pdo->prepare('UPDATE usuarios SET nome=?,telefone=?,email=?,senha_hash=? WHERE id=?')
          ->execute([$name,$phone,$email,password_hash($pass, PASSWORD_DEFAULT),(int)$me['id']]);
    } else {
      $pdo->prepare('UPDATE usuarios SET nome=?,telefone=?,email=? WHERE id=?')
          ->execute([$name,$phone,$email,(int)$me['id']]);
    }
    flash('Perfil atualizado');
    redirect($B . '/perfil.php');
  }
  $me['nome'] = $name; $me['telefone'] = $phone; $me['email'] = $email;
}

layout_start($me, 'perfil', 'Meu perfil');
?>
<div class="fk-detail fk-narrow">
  <?php if ($err): ?><div class="fk-alert"><?= h($err) ?></div><?php endif; ?>
  <div class="fk-card">
    <div class="fk-profile-head">
      <div class="fk-avatar fk-avatar-lg"><?= h(initials($me['nome'])) ?></div>
      <div>
        <div class="fk-h2"><?= h($me['nome']) ?></div>
        <div class="fk-td-sub"><?= h($ROLES[$me['papel']]['label']) ?> · <?= h($me['email']) ?></div>
      </div>
      <a href="<?= $B ?>/logout.php" class="fk-btn fk-btn-ghost fk-btn-sm">Sair</a>
    </div>
    <form method="post" class="fk-form-grid" style="margin-top:18px">
      <label class="fk-field">Nome <input name="name" value="<?= h($me['nome']) ?>" required></label>
      <label class="fk-field">Telefone <input name="phone" data-mask="tel" value="<?= h($me['telefone']) ?>" placeholder="(11) 90000-0000"></label>
      <label class="fk-field fk-col-2">E-mail <input name="email" type="email" value="<?= h($me['email']) ?>" required></label>
      <label class="fk-field">Nova senha <input name="pass" type="password" placeholder="deixe em branco p/ manter"></label>
      <label class="fk-field">Confirmar senha <input name="pass2" type="password"></label>
      <div class="fk-col-2 fk-form-foot" style="justify-content:flex-start"><button class="fk-btn fk-btn-dark">Salvar alterações</button></div>
    </form>
  </div>
</div>
<?php layout_end(); ?>
