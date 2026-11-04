<?php
/* ==========================================================================
   auth.php — autenticação e permissões
   admin: tudo · user: tudo menos Configurações · motorista: só app motorista
   ========================================================================== */

declare(strict_types=1);

function current_user(): ?array {
  if (empty($_SESSION['uid'])) return null;
  static $cache = null;
  if ($cache !== null && (int)$cache['id'] === (int)$_SESSION['uid']) return $cache;
  $st = db()->prepare('SELECT * FROM usuarios WHERE id = ?');
  $st->execute([(int)$_SESSION['uid']]);
  $u = $st->fetch();
  if (!$u) { session_destroy(); return null; }
  return $cache = $u;
}

/* Exige equipe (admin/user). Motoristas são mandados ao app do motorista. */
function require_staff(): array {
  $u = current_user();
  if (!$u) redirect(base_url() . '/login.php');
  if ($u['papel'] === 'motorista') redirect(base_url() . '/motorista/index.php');
  return $u;
}

/* Exige motorista. */
function require_driver(): array {
  $u = current_user();
  if (!$u) redirect(base_url() . '/motorista/login.php');
  if ($u['papel'] !== 'motorista') redirect(base_url() . '/index.php');
  return $u;
}

/* Exige admin. */
function require_admin(): array {
  $u = require_staff();
  if ($u['papel'] !== 'admin') { http_response_code(403); exit('Acesso restrito a administradores.'); }
  return $u;
}

function is_admin(?array $u): bool { return $u && $u['papel'] === 'admin'; }
