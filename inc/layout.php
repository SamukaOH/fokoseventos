<?php
/* ==========================================================================
   layout.php — casca do painel em BOOTSTRAP 5
   (sidebar offcanvas + navbar azul + cabeçalho com breadcrumb)
     layout_start($me, 'demandas', 'Demandas');  ... conteúdo ...  layout_end();
   ========================================================================== */

declare(strict_types=1);

const FK_ASSET_V = '32';

function layout_start(array $me, string $active, string $title, bool $fill = false, string $bodyClass = ""): void {
  global $ROLES, $DIAS, $MES;
  $B = base_url();
  $GLOBALS['__toast'] = take_flash();
  $nav = [
    ['dashboard',  'Dashboard',  'index.php',      '<rect x="3" y="3" width="7" height="9" rx="1.5"></rect><rect x="14" y="3" width="7" height="5" rx="1.5"></rect><rect x="14" y="12" width="7" height="9" rx="1.5"></rect><rect x="3" y="16" width="7" height="5" rx="1.5"></rect>'],
    ['demandas',   'Demandas',   'demandas.php',   '<rect x="5" y="4" width="14" height="17" rx="2"></rect><path d="M9 3h6v3H9z"></path><path d="M9 12h6M9 16h4"></path>'],
    ['clientes',   'Clientes',   'clientes.php',   '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M22 21v-2a4 4 0 0 0-3-3.87"></path><path d="M16 3.13a4 4 0 0 1 0 7.75"></path>'],
    ['motoristas', 'Motoristas', 'motoristas.php', '<path d="M5 17h14M3 12l2-5a2 2 0 0 1 2-1h10a2 2 0 0 1 2 1l2 5v4a1 1 0 0 1-1 1h-1a2 2 0 1 1-4 0H9a2 2 0 1 1-4 0H4a1 1 0 0 1-1-1z"></path>'],
    ['estoque',    'Estoque',    'estoque.php',    '<path d="M3 7l9-4 9 4-9 4-9-4z"></path><path d="M3 7v10l9 4 9-4V7"></path><path d="M12 11v10"></path>'],
    ['financeiro', 'Financeiro', 'financeiro.php', '<path d="M3 21h18M6 17v-5M11 17V6M16 17v-4M20 17V9"></path>'],
  ];
  $now = time();
  $today = $DIAS[(int)date('w', $now)] . ', ' . (int)date('j', $now) . ' ' . $MES[(int)date('n', $now) - 1];
  $v = FK_ASSET_V;
  ?><!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>FOKOS · <?= h($title) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=IBM+Plex+Mono:wght@400;500;600&display=swap" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="<?= $B ?>/assets/app.css?v=<?= $v ?>">
<!-- FOKOS build <?= $v ?> -->
</head>
<body class="<?= h($bodyClass) ?>">
<div class="fk-shell">

  <!-- ===== Sidebar (offcanvas no mobile, fixa no desktop) ===== -->
  <aside class="fk-sidebar offcanvas-lg offcanvas-start" tabindex="-1" id="fkSidebar" aria-label="Menu">
    <div class="fk-logo-row">
      <a href="<?= $B ?>/index.php" class="fk-logo-box"><img src="<?= $B ?>/assets/logo.png" alt="FOKOS"></a>
      <button type="button" class="btn-close d-lg-none" data-bs-dismiss="offcanvas" data-bs-target="#fkSidebar" aria-label="Fechar"></button>
    </div>
    <div class="offcanvas-body">
      <nav class="fk-nav">
        <?php foreach ($nav as [$k,$label,$href,$icon]): $on = $active === $k; ?>
          <a href="<?= $B ?>/<?= $href ?>" class="fk-nav-item<?= $on ? ' on' : '' ?>"<?= $on ? ' aria-current="page"' : '' ?>>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><?= $icon ?></svg><?= $label ?>
          </a>
        <?php endforeach; ?>
        <?php if (is_admin($me)): ?>
          <a href="<?= $B ?>/configuracoes.php" class="fk-nav-item<?= $active === 'config' ? ' on' : '' ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 6h9M17 6h3M4 12h3M11 12h9M4 18h11M19 18h1"></path><circle cx="15" cy="6" r="2"></circle><circle cx="9" cy="12" r="2"></circle><circle cx="17" cy="18" r="2"></circle></svg>Configurações
          </a>
        <?php endif; ?>
      </nav>
      <div class="fk-side-spacer"></div>
      <div class="fk-side-user">
        <span class="fk-avatar fk-avatar-y"><?= h(initials($me['nome'])) ?></span>
        <span class="fk-side-user-txt">
          <span class="fk-side-user-name"><?= h($me['nome']) ?></span>
          <span class="fk-side-user-role fk-mono"><?= h($ROLES[$me['papel']]['label']) ?></span>
        </span>
      </div>
      <a href="<?= $B ?>/logout.php" class="fk-side-logout">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M15 4h4a1 1 0 0 1 1 1v14a1 1 0 0 1-1 1h-4"></path><path d="M10 8l-4 4 4 4M6 12h10"></path></svg>Sair da conta
      </a>
    </div>
  </aside>

  <!-- ===== Área principal ===== -->
  <div class="fk-main">
    <header class="fk-topbar">
      <button class="fk-burger" type="button" data-bs-toggle="offcanvas" data-bs-target="#fkSidebar" aria-controls="fkSidebar" aria-label="Abrir menu">
        <svg viewBox="0 0 24 24" fill="none" stroke-width="2" stroke-linecap="round"><path d="M4 7h16M4 12h16M4 17h16"></path></svg>
      </button>
      <span class="fk-top-title d-none d-sm-inline">FOKOS</span>
      <div class="fk-top-spacer"></div>
      <div class="fk-top-clock fk-mono">
        <span class="fk-top-today"><?= h($today) ?></span>
        <span id="fk-clock"><?= date('H:i:s', $now) ?></span>
      </div>
      <div class="dropdown fk-usermenu" id="fk-usermenu">
        <button type="button" class="fk-usermenu-btn" data-bs-toggle="dropdown" data-bs-display="static" aria-expanded="false">
          <span class="fk-avatar-chip"><?= h(initials($me['nome'])) ?></span>
          <span class="fk-usermenu-first"><?= h(explode(' ', $me['nome'])[0]) ?></span>
          <svg viewBox="0 0 24 24" fill="none" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 9l6 6 6-6"></path></svg>
        </button>
        <div class="dropdown-menu dropdown-menu-end shadow border-0 p-0 overflow-hidden" style="min-width:240px">
          <div class="fk-usermenu-head">
            <span class="fk-usermenu-name"><?= h($me['nome']) ?></span>
            <span class="fk-usermenu-email"><?= h($me['email']) ?></span>
          </div>
          <a href="<?= $B ?>/perfil.php" class="fk-usermenu-item">Meu perfil</a>
          <a href="<?= $B ?>/logout.php" class="fk-usermenu-item danger">Sair</a>
        </div>
      </div>
    </header>

    <div class="fk-pagehead">
      <h1><?= h($title) ?></h1>
      <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
          <li class="breadcrumb-item"><a href="<?= $B ?>/index.php">Início</a></li>
          <li class="breadcrumb-item active" aria-current="page"><?= h($title) ?></li>
        </ol>
      </nav>
    </div>

    <main class="fk-content<?= $fill ? ' fk-fill' : '' ?>">
<?php
}

function layout_end(): void {
  $toast = $GLOBALS['__toast'] ?? '';
  $v = FK_ASSET_V;
  ?>
    </main>
  </div>
</div>
<?php if ($toast !== ''): ?>
  <div class="fk-toast" id="fk-toast"><?= h($toast) ?></div>
<?php endif; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= base_url() ?>/assets/app.js?v=<?= $v ?>"></script>
</body>
</html>
<?php
}
