<?php
require __DIR__ . '/config.php';
require __DIR__ . '/inc/helpers.php';
require __DIR__ . '/inc/auth.php';
require __DIR__ . '/inc/layout.php';

$me = require_staff();
$pdo = db();

$types    = load_types($pdo);
$demands  = load_demands($pdo);
$users    = $pdo->query('SELECT id, nome FROM usuarios')->fetchAll();
$expenses = $pdo->query('SELECT * FROM despesas')->fetchAll();
$inUse    = in_use_map($demands);

$countBy = fn(string $st) => count(array_filter($demands, fn($d) => $d['status'] === $st));
$active  = array_filter($demands, fn($d) => $d['status'] !== 'concluido');

/* próxima entrega pendente */
$pend = array_filter($demands, fn($d) => $d['status'] === 'pendente');
usort($pend, fn($a,$b) => strcmp($a['dDate'].$a['dTime'], $b['dDate'].$b['dTime']));
$nextP = $pend[0] ?? null;

/* resumo de estoque */
$pieces = 0; $used = 0; $cost = 0.0; $sale = 0.0; $typeRows = [];
foreach ($types as $t) {
  $p = 0; foreach (type_keys($t) as $k) $p += $t['qty'][$k] ?? 0;
  $u = array_sum($inUse[$t['id']] ?? []);
  $pieces += $p; $used += $u; $cost += $p * $t['cost']; $sale += $p * $t['sale'];
  $typeRows[] = ['name'=>$t['name'],'size'=>$t['size'],'pieces'=>$p,'used'=>$u,
                 'pct'=>($p ? min(100, $u/$p*100) : 0),'cost'=>brl($p*$t['cost']),'sale'=>brl($p*$t['sale'])];
}
$alloc = 0.0;
foreach ($active as $d) foreach ($d['items'] as $it) $alloc += item_total($it);

/* eventos em andamento */
$andamento = array_values(array_filter($demands, fn($d) => $d['status'] === 'andamento'));
usort($andamento, fn($a,$b) => strcmp($a['dDate'].$a['dTime'], $b['dDate'].$b['dTime']));

$annual = fin_report($demands, $expenses, 'anual', $MES);

$kpis = [
  ['Total de demandas',       count($demands),          count($active).' ativas no momento', '#141414', 'todas'],
  ['Entregas pendentes',      $countBy('pendente'),     $nextP ? 'Próxima: '.when_($nextP['dDate'],$nextP['dTime']) : 'Nenhuma entrega agendada', '#F2A900', 'pendente'],
  ['Eventos em andamento',    $countBy('andamento'),    'Letreiros montados nos eventos', '#2F5FD0', 'andamento'],
  ['Retirados e concluídos',  $countBy('retirado')+$countBy('concluido'), $countBy('retirado').' retirados · '.$countBy('concluido').' concluídos', '#1F8A70', 'retirado'],
];
$stockCards = [
  ['Valor do estoque', brl($cost), $pieces.' peças · custo de aquisição', false],
  ['Valor de venda total do estoque', brl($sale), 'Se todas as peças fossem vendidas', false],
  ['Valor agregado de alocação', brl($alloc), $used.' peças alocadas em '.count($active).' demandas ativas', true],
];
$B = base_url();
$evPer   = 8;
$evTotal = count($andamento);
$evPages = max(1, (int)ceil($evTotal / $evPer));
$evPage  = max(1, min($evPages, (int)($_GET['evp'] ?? 1)));
$andShown = array_slice($andamento, ($evPage - 1) * $evPer, $evPer);
$evUrl = fn(int $p) => $B . '/index.php?evp=' . $p . '#ev';
$evNums = [];
if ($evPages <= 7) { $evNums = range(1, $evPages); }
else {
  $evNums[] = 1;
  if ($evPage > 3) $evNums[] = '…';
  foreach ([$evPage-1, $evPage, $evPage+1] as $p) if ($p > 1 && $p < $evPages) $evNums[] = $p;
  if ($evPage < $evPages - 2) $evNums[] = '…';
  $evNums[] = $evPages;
}
/* Hoje: entregas e/ou retiradas de hoje */
$todayStr = date('Y-m-d');
$todayList = array_values(array_filter($demands, fn($d) => $d['dDate'] === $todayStr || $d['pDate'] === $todayStr));
usort($todayList, function($a,$b){
  $ta = ($a['dDate']===$GLOBALS['todayStr']?$a['dTime']:$a['pTime']) ?: '99:99';
  $tb = ($b['dDate']===$GLOBALS['todayStr']?$b['dTime']:$b['pTime']) ?: '99:99';
  return strcmp($ta,$tb);
});

/* Próximos 7 dias: quantidade de demandas por data de entrega */
$next7 = [];
for ($i = 0; $i < 7; $i++) {
  $ts = strtotime('+' . $i . ' day');
  $iso = date('Y-m-d', $ts);
  $cnt = count(array_filter($demands, fn($d) => $d['dDate'] === $iso));
  $next7[] = ['label' => ($i===0 ? 'Hoje' : $DIAS[(int)date('w',$ts)]), 'date' => date('d/m', $ts), 'cnt' => $cnt, 'iso' => $iso];
}
$week7max = max(1, max(array_column($next7, 'cnt')));
$week7total = array_sum(array_column($next7, 'cnt'));

layout_start($me, 'dashboard', 'Visão geral', false);
?>
<div class="fk-grid-kpi">
  <?php foreach ($kpis as [$label,$value,$foot,$dot,$filter]): ?>
    <a class="fk-card fk-kpi" href="<?= $B ?>/demandas.php?f=<?= $filter ?>">
      <span class="fk-dot" style="background:<?= $dot ?>"></span>
      <div class="fk-kpi-label"><?= h($label) ?></div>
      <div class="fk-kpi-value"><?= $value ?></div>
      <div class="fk-kpi-foot"><?= h($foot) ?></div>
    </a>
  <?php endforeach; ?>
</div>

<div class="fk-row">
  <div class="fk-card">
    <div class="fk-section-head"><span>Hoje</span>
      <span class="fk-mut" style="font-size:12px"><?= count($todayList) ?> <?= count($todayList)===1?'demanda':'demandas' ?></span></div>
    <?php if ($todayList): ?>
      <div class="fk-today">
        <?php foreach ($todayList as $d): $st = $STATUS[$d['status']];
          $tags = [];
          if ($d['dDate']===$todayStr) $tags[] = 'Entrega'.($d['dTime']?' '.$d['dTime']:'');
          if ($d['pDate']===$todayStr) $tags[] = 'Retirada'.($d['pTime']?' '.$d['pTime']:''); ?>
          <a class="fk-today-row" href="<?= $B ?>/demandas.php?view=<?= $d['id'] ?>">
            <div class="fk-today-main">
              <div class="fk-today-ev"><?= h($d['event'] ?: 'Sem nome') ?></div>
              <div class="fk-today-sub"><?= h($d['client'] ?: '—') ?> · <?= h(implode(' · ', $tags)) ?></div>
            </div>
            <div class="fk-today-end">
              <span class="fk-drow-st" style="color:<?= $st['fg'] ?>"><?= h($st['label']) ?></span>
              <span class="fk-today-tot"><?= brl(demand_total($d)) ?></span>
            </div>
          </a>
        <?php endforeach; ?>
      </div>
    <?php else: ?>
      <div class="fk-empty-sm">Nenhuma entrega ou retirada para hoje.</div>
    <?php endif; ?>
  </div>

  <div class="fk-card">
    <div class="fk-section-head"><span>Próximos 7 dias</span>
      <span class="fk-mut" style="font-size:12px"><?= $week7total ?> <?= $week7total===1?'demanda':'demandas' ?></span></div>
    <div class="fk-week">
      <?php foreach ($next7 as $w): ?>
        <a class="fk-week-row" href="<?= $B ?>/demandas.php?f=todas">
          <span class="fk-week-day"><?= h($w['label']) ?> <span class="fk-week-date"><?= h($w['date']) ?></span></span>
          <span class="fk-week-bar"><span style="width:<?= $w['cnt'] ? max(6, $w['cnt']/$week7max*100) : 0 ?>%"></span></span>
          <span class="fk-week-cnt"><?= $w['cnt'] ?></span>
        </a>
      <?php endforeach; ?>
    </div>
  </div>
</div>

<div class="fk-row">
  <div class="fk-card fk-dark-card">
    <div class="fk-section-head"><span>Estoque</span><a href="<?= $B ?>/estoque.php" class="fk-link-y">Ver estoque →</a></div>
    <div class="fk-stock-cards">
      <?php foreach ($stockCards as [$l,$v,$s,$accent]): ?>
        <div class="fk-stock-card">
          <div class="fk-stock-label"><?= h($l) ?></div>
          <div class="fk-stock-value" style="color:<?= $accent ? '#F2A900' : '#fff' ?>"><?= $v ?></div>
          <div class="fk-stock-sub"><?= h($s) ?></div>
        </div>
      <?php endforeach; ?>
    </div>
    <div class="fk-type-table">
      <?php foreach ($typeRows as $t): ?>
        <div class="fk-type-row">
          <div class="fk-type-name"><?= h($t['name']) ?> <span><?= h($t['size']) ?></span></div>
          <div class="fk-type-bar"><span style="width:<?= $t['pct'] ?>%"></span></div>
          <div class="fk-type-nums"><?= $t['used'] ?>/<?= $t['pieces'] ?> em uso</div>
          <div class="fk-type-money"><?= $t['sale'] ?></div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>

  <div class="fk-card fk-fin-mini">
    <div class="fk-section-head"><span>Receita anual</span><a href="<?= $B ?>/financeiro.php" class="fk-link">Financeiro →</a></div>
    <?php require __DIR__ . '/inc/_chart.php'; fk_chart($annual); ?>
    <div class="fk-fin-mini-foot">
      <div><span class="fk-mono"><?= $annual['totRev'] ?></span><small>Receita (3 anos)</small></div>
      <div><span class="fk-mono" style="color:<?= $annual['resFg'] ?>"><?= $annual['result'] ?></span><small>Resultado</small></div>
    </div>
  </div>
</div>

<div class="fk-card" id="ev">
  <div class="fk-grow-head fk-section-head"><span>Eventos em andamento</span>
    <a href="<?= $B ?>/demandas.php?f=andamento" class="fk-link">Ver todos →</a></div>
  <div class="fk-scroll">
  <?php if ($andShown): ?>
    <div class="fk-mini-list">
      <?php foreach ($andShown as $d): ?>
        <a class="fk-mini-item" href="<?= $B ?>/demandas.php?view=<?= $d['id'] ?>">
          <div>
            <div class="fk-mini-title"><?= h($d['event'] ?: 'Sem nome') ?></div>
            <div class="fk-mini-sub"><?= h($d['client'] ?: 'Sem cliente') ?> · entrega <?= h(when_($d['dDate'],$d['dTime'])) ?></div>
          </div>
          <div class="fk-mini-right">
            <div class="fk-mono"><?= brl(demand_total($d)) ?></div>
            <div class="fk-mini-driver"><?= h(user_name($users,$d['dDriver']) ?: 'Sem motorista') ?></div>
          </div>
        </a>
      <?php endforeach; ?>
    </div>
  <?php else: ?>
    <div class="fk-empty">Nenhum evento em andamento no momento.</div>
  <?php endif; ?>
  </div>
  <?php if ($evTotal > 0): ?>
    <nav class="fk-paginator" aria-label="Paginação">
      <span class="fk-pag-info"><?= ($evPage-1)*$evPer+1 ?>–<?= min($evTotal,$evPage*$evPer) ?> de <?= $evTotal ?></span>
      <div class="fk-pag-nums">
        <a class="fk-pag-btn<?= $evPage<=1?' disabled':'' ?>" <?= $evPage>1?'href="'.$evUrl($evPage-1).'"':'' ?> aria-label="Anterior">‹</a>
        <?php foreach ($evNums as $n): ?>
          <?php if ($n === '…'): ?><span class="fk-pag-gap">…</span>
          <?php else: ?><a class="fk-pag-btn<?= $n===$evPage?' on':'' ?>" href="<?= $evUrl((int)$n) ?>"><?= $n ?></a><?php endif; ?>
        <?php endforeach; ?>
        <a class="fk-pag-btn<?= $evPage>=$evPages?' disabled':'' ?>" <?= $evPage<$evPages?'href="'.$evUrl($evPage+1).'"':'' ?> aria-label="Próxima">›</a>
      </div>
    </nav>
  <?php endif; ?>
</div>
<?php layout_end(); ?>
