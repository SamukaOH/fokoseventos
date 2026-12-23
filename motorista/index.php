<?php
require __DIR__ . '/../config.php';
require __DIR__ . '/../inc/helpers.php';
require __DIR__ . '/../inc/auth.php';

$me = require_driver();
$pdo = db();
$B = base_url();

$types   = load_types($pdo);
$demands = load_demands($pdo);
$mid = (int)$me['id'];

$mine = array_filter($demands, fn($d) => (int)$d['dDriver'] === $mid || (int)$d['pDriver'] === $mid);
$todo = array_values(array_filter($mine, fn($d) => $d['status'] !== 'concluido'));
usort($todo, fn($a,$b) => strcmp($a['dDate'].$a['dTime'], $b['dDate'].$b['dTime']));
$done = array_values(array_filter($mine, fn($d) => $d['status'] === 'concluido'));
usort($done, fn($a,$b) => strcmp($b['dDate'], $a['dDate']));
$done = array_slice($done, 0, 20);

$tab = ($_GET['tab'] ?? 'afazer') === 'feitas' ? 'feitas' : 'afazer';
$list = $tab === 'afazer' ? $todo : $done;
$first = explode(' ', $me['nome'])[0];
$veic = $me['veiculo_modelo'] ? $me['veiculo_modelo'] . ' · ' . $me['veiculo_placa'] : 'Sem veículo cadastrado';
$toast = take_flash();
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
<body class="fk-driver-body">
<div class="fk-drv-top">
  <div class="fk-drv-top-in">
    <div class="fk-drv-bar">
      <img src="<?= $B ?>/assets/logo.png" alt="FOKOS" class="fk-drv-logo">
      <a href="<?= $B ?>/motorista/logout.php" class="fk-btn fk-btn-ghost-dk fk-btn-sm">Sair</a>
    </div>
    <div class="fk-drv-hello">Olá, <?= h($first) ?></div>
    <div class="fk-drv-veic fk-mono"><?= h($veic) ?></div>
    <div class="fk-drv-tabs">
      <a href="<?= $B ?>/motorista/index.php?tab=afazer" class="fk-drv-tab<?= $tab==='afazer'?' on':'' ?>">A fazer · <?= count($todo) ?></a>
      <a href="<?= $B ?>/motorista/index.php?tab=feitas" class="fk-drv-tab<?= $tab==='feitas'?' on':'' ?>">Concluídas · <?= count($done) ?></a>
    </div>
  </div>
</div>

<div class="fk-drv-list">
  <?php if (!$list): ?>
    <div class="fk-drv-empty"><?= $tab==='afazer' ? 'Nenhuma entrega ou retirada pendente. 🎉' : 'Nenhuma demanda concluída ainda.' ?></div>
  <?php endif; ?>
  <?php foreach ($list as $d):
    $dg = preg_replace('/\D/','',(string)$d['phone']);
    $addr = urlencode((string)$d['address']);
    $wa = 'https://wa.me/' . (strlen($dg)<=11 ? '55'.$dg : $dg) . '?text=' . rawurlencode('Olá ' . ($d['contact'] ?? '') . '! Sou ' . $first . ', motorista da FOKOS, sobre o letreiro do evento ' . $d['event'] . '.');
  ?>
    <div class="fk-drv-card">
      <div class="fk-drv-card-head">
        <div><div class="fk-drv-ev"><?= h($d['event']) ?></div><div class="fk-td-sub"><?= h($d['code']) ?> · <?= h($d['client']) ?></div></div>
      </div>
      <div class="fk-drv-tags">
        <?php if ((int)$d['dDriver']===$mid): ?><span class="fk-drv-tag<?= $d['status']==='pendente'?' hot':'' ?>">Entrega · <?= h(when_($d['dDate'],$d['dTime'])) ?></span><?php endif; ?>
        <?php if ((int)$d['pDriver']===$mid): ?><span class="fk-drv-tag<?= $d['status']==='andamento'?' hot':'' ?>">Retirada · <?= h(when_($d['pDate'],$d['pTime'])) ?></span><?php endif; ?>
      </div>
      <div class="fk-drv-words">
        <?php foreach ($d['items'] as $it): ?>
          <div class="fk-drv-word"><b><?= h($it['word']) ?></b><span><?= h(type_label(type_by_id($types,$it['typeId']))) ?></span></div>
        <?php endforeach; ?>
      </div>
      <div class="fk-drv-addr"><?= h($d['address'] ?: 'Endereço não informado') ?></div>
      <div class="fk-drv-actions">
        <?php if ($d['address']): ?>
          <a href="https://waze.com/ul?q=<?= $addr ?>&navigate=yes" target="_blank" class="fk-drv-link">Waze</a>
          <a href="https://www.google.com/maps/search/?api=1&query=<?= $addr ?>" target="_blank" class="fk-drv-link">Maps</a>
        <?php endif; ?>
        <?php if ($dg): ?><a href="<?= h($wa) ?>" target="_blank" class="fk-drv-link wa">WhatsApp</a><?php endif; ?>
      </div>
      <?php if ($d['notes']): ?><div class="fk-drv-note"><?= h($d['notes']) ?></div><?php endif; ?>
      <form method="post" action="<?= $B ?>/motorista/status.php" class="fk-drv-status">
        <input type="hidden" name="id" value="<?= $d['id'] ?>">
        <input type="hidden" name="tab" value="<?= h($tab) ?>">
        <?php foreach ($STATUS_ORDER as $k): $on = $d['status']===$k; ?>
          <button name="status" value="<?= $k ?>" class="fk-drv-st<?= $on?' on':'' ?>" <?= $on?'disabled':'' ?>><?= h($STATUS[$k]['label']) ?></button>
        <?php endforeach; ?>
      </form>
    </div>
  <?php endforeach; ?>
</div>
<?php if ($toast): ?><div class="fk-toast" id="fk-toast"><?= h($toast) ?></div><?php endif; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= $B ?>/assets/app.js"></script>
</body>
</html>
