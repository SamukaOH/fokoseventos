<?php
/* ==========================================================================
   layout.php — casca do painel (sidebar + topbar), fiel ao protótipo.
     layout_start($me, 'demandas', 'Demandas');  ... conteúdo ...  layout_end();
   ========================================================================== */

declare(strict_types=1);

function layout_start(array $me, string $active, string $title, bool $fill = false, string $bodyClass = ""): void {
  global $ROLES, $DIAS, $MES;
  $B = base_url();
  $GLOBALS['__toast'] = take_flash();
  $nav = [
    ['dashboard',  'Dashboard',  'index.php',      '<rect x="3" y="3" width="7" height="9" rx="1.5"></rect><rect x="14" y="3" width="7" height="5" rx="1.5"></rect><rect x="14" y="12" width="7" height="9" rx="1.5"></rect><rect x="3" y="16" width="7" height="5" rx="1.5"></rect>'],
    ['demandas',   'Demandas',   'demandas.php',   '<rect x="5" y="4" width="14" height="17" rx="2"></rect><path d="M9 3h6v3H9z"></path><path d="M9 12h6M9 16h4"></path>'],
    ['estoque',    'Estoque',    'estoque.php',    '<path d="M3 7l9-4 9 4-9 4-9-4z"></path><path d="M3 7v10l9 4 9-4V7"></path><path d="M12 11v10"></path>'],
    ['financeiro', 'Financeiro', 'financeiro.php', '<path d="M3 21h18M6 17v-5M11 17V6M16 17v-4M20 17V9"></path>'],
  ];
  $now = time();
  $today = $DIAS[(int)date('w', $now)] . ', ' . (int)date('j', $now) . ' ' . $MES[(int)date('n', $now) - 1];
  ?><!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>FOKOS · <?= h($title) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Archivo:wght@400;500;600;700;800&family=IBM+Plex+Mono:wght@400;500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= $B ?>/assets/app.css?v=26">
</head>
<body class="<?= h($bodyClass) ?>">
<input type="checkbox" id="fk-drawer" class="fk-drawer-cb">
<div class="fk-shell">
  <label for="fk-drawer" class="fk-overlay"></label>
  <aside class="fk-sidebar">
    <div class="fk-logo-row">
      <span class="fk-logo-box"><img src="<?= $B ?>/assets/logo.png" alt="FOKOS"></span>
      <label for="fk-drawer" class="fk-drawer-x" aria-label="Fechar menu">×</label>
    </div>
    <nav class="fk-nav">
      <?php foreach ($nav as [$k,$label,$href,$icon]): $on = $active === $k; ?>
        <a href="<?= $B ?>/<?= $href ?>" class="fk-nav-item<?= $on ? ' on' : '' ?>">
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
  </aside>

  <div class="fk-main">
    <header class="fk-topbar">
      <label for="fk-drawer" class="fk-burger" aria-label="Abrir menu">
        <svg viewBox="0 0 24 24" fill="none" stroke="#141414" stroke-width="2" stroke-linecap="round"><path d="M4 7h16M4 12h16M4 17h16"></path></svg>
      </label>
      <div class="fk-top-title"><?= h($title) ?></div>
      <div class="fk-top-spacer"></div>
      <div class="fk-top-clock fk-mono">
        <span class="fk-top-today"><?= h($today) ?></span>
        <span id="fk-clock"><?= date('H:i:s', $now) ?></span>
      </div>
      <div class="fk-usermenu" id="fk-usermenu">
        <button type="button" class="fk-usermenu-btn" onclick="fkToggleMenu(event)">
          <span class="fk-avatar-chip"><?= h(initials($me['nome'])) ?></span>
          <span class="fk-usermenu-first"><?= h(explode(' ', $me['nome'])[0]) ?></span>
          <svg viewBox="0 0 24 24" fill="none" stroke="#141414" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 9l6 6 6-6"></path></svg>
        </button>
        <div class="fk-usermenu-pop">
          <div class="fk-usermenu-head">
            <span class="fk-usermenu-name"><?= h($me['nome']) ?></span>
            <span class="fk-usermenu-email"><?= h($me['email']) ?></span>
          </div>
          <a href="<?= $B ?>/perfil.php" class="fk-usermenu-item">Meu perfil</a>
          <a href="<?= $B ?>/logout.php" class="fk-usermenu-item danger">Sair</a>
        </div>
      </div>
    </header>
    <main class="fk-content<?= $fill ? ' fk-fill' : '' ?>">
<?php
}

function layout_end(): void {
  $toast = $GLOBALS['__toast'] ?? '';
  ?>
    </main>
  </div>
</div>
<?php if ($toast !== ''): ?>
  <div class="fk-toast" id="fk-toast"><?= h($toast) ?></div>
<?php endif; ?>
<script src="<?= base_url() ?>/assets/app.js?v=26"></script>
</body>
</html>
<?php
}
