<?php
/* ==========================================================================
   setsenha.php — cria/atualiza o usuário admin com o hash gerado NO SERVIDOR
   (evita o problema de hash corrompido ao colar no SQL).
   Abra uma vez:  https://SEU-APP.up.railway.app/setsenha.php
   APAGUE este arquivo depois de usar.
   ========================================================================== */
declare(strict_types=1);
require __DIR__ . '/config.php';

header('Content-Type: text/html; charset=utf-8');
echo '<meta charset="utf-8"><body style="font-family:system-ui;max-width:640px;margin:40px auto;line-height:1.6">';

$EMAIL = 'smena.mena@icloud.com';
$SENHA = '28390844Brr@.';
$NOME  = 'Samuel Mena';

try {
  $pdo  = db();
  $hash = password_hash($SENHA, PASSWORD_DEFAULT);

  $st = $pdo->prepare('SELECT id FROM usuarios WHERE LOWER(email) = LOWER(?)');
  $st->execute([$EMAIL]);
  $id = $st->fetchColumn();

  if ($id) {
    $pdo->prepare('UPDATE usuarios SET nome=?, senha_hash=?, papel=? WHERE id=?')
        ->execute([$NOME, $hash, 'admin', $id]);
    echo '<h2>✅ Senha atualizada</h2>';
  } else {
    $pdo->prepare('INSERT INTO usuarios (nome,email,senha_hash,papel) VALUES (?,?,?,?)')
        ->execute([$NOME, $EMAIL, $hash, 'admin']);
    echo '<h2>✅ Usuário criado</h2>';
  }

  // Confere na hora se a senha bate com o hash gravado
  $st = $pdo->prepare('SELECT senha_hash FROM usuarios WHERE LOWER(email)=LOWER(?)');
  $st->execute([$EMAIL]);
  $ok = password_verify($SENHA, (string)$st->fetchColumn());

  echo '<p><b>E-mail:</b> ' . htmlspecialchars($EMAIL) . '<br><b>Senha:</b> ' . htmlspecialchars($SENHA) . '</p>';
  echo '<p>Teste do login: ' . ($ok ? '✅ senha confere com o banco' : '❌ não conferiu') . '</p>';
  echo '<p style="color:#A3321F"><b>Agora APAGUE este arquivo (setsenha.php) do projeto.</b></p>';
  echo '<p><a href="login.php" style="display:inline-block;background:#141414;color:#fff;padding:12px 20px;border-radius:10px;font-weight:700;text-decoration:none">Ir para o login →</a></p>';
} catch (Throwable $e) {
  echo '<h2 style="color:#A3321F">❌ Erro</h2><p>' . htmlspecialchars($e->getMessage()) . '</p>';
  echo '<p>Se disser "Connection refused", o app ainda não está ligado ao banco (variáveis MYSQL* no serviço do app).</p>';
}
echo '</body>';
