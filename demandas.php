<?php
require __DIR__ . '/config.php';
require __DIR__ . '/inc/helpers.php';
require __DIR__ . '/inc/auth.php';
require __DIR__ . '/inc/demanda_save.php';
require __DIR__ . '/inc/layout.php';
require __DIR__ . '/inc/modal.php';

$me = require_staff();
$pdo = db();
$B = base_url();

$types   = load_types($pdo);
$demands = load_demands($pdo);
$users   = $pdo->query('SELECT id, nome FROM usuarios')->fetchAll();
$drivers = $pdo->query("SELECT id, nome, veiculo_modelo FROM usuarios WHERE papel='motorista' ORDER BY nome")->fetchAll();
$firstType = $types[0]['id'] ?? '';
$clientes  = load_clientes($pdo);

/* ---------- POST: salvar demanda (do modal em etapas) ---------- */
$wizErr = ''; $wizMiss = []; $wizData = null; $modalMode = ''; $wizConfirm = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['op'] ?? '') === 'save_demand') {
  $input = fk_read_demand_post((string)$firstType);
  $forcar = !empty($_POST['force']);
  $res = fk_save_demand($pdo, $types, $demands, $input, $forcar);
  if ($res['ok']) {
    if (!empty($res['shortStock'])) {
      /* salvou com letras faltando: o aviso precisa ser explícito */
      $faltam = [];
      foreach ($res['missing'] as $m) foreach ($m['list'] as $l) $faltam[] = $l['ch'];
      flash('Demanda salva com letras faltando (' . implode(' ', array_slice($faltam, 0, 12))
            . ') — atualize o estoque antes da entrega.');
    } else {
      flash($res['new'] ? 'Demanda criada · letras reservadas no estoque' : 'Demanda atualizada');
    }
    redirect($B . '/demandas.php');
  }
  $wizErr = $res['err']; $wizMiss = $res['missing']; $wizData = $res['data'];
  $wizConfirm = !empty($res['needsConfirm']);
  $modalMode = $input['id'] > 0 ? 'edit' : 'new';
  $demands = load_demands($pdo); // recarrega p/ lista
}

/* ---------- filtros / busca ---------- */
$FIL = [
  'ativas'    => ['Ativas',            fn($d) => $d['status'] !== 'concluido'],
  'pendente'  => ['Entrega pendente',  fn($d) => $d['status'] === 'pendente'],
  'andamento' => ['Em andamento',      fn($d) => $d['status'] === 'andamento'],
  'retirado'  => ['Retirados',         fn($d) => $d['status'] === 'retirado'],
  'concluido' => ['Concluídos',        fn($d) => $d['status'] === 'concluido'],
  'todas'     => ['Todas',             fn($d) => true],
];
$f = isset($FIL[$_GET['f'] ?? '']) ? $_GET['f'] : 'ativas';
$q = trim((string)($_GET['q'] ?? ''));
$limit = max(25, (int)($_GET['n'] ?? 25));
$match = function ($d) use ($q) {
  if ($q === '') return true;
  $hay = mb_strtolower($d['client'].' '.$d['event'].' '.$d['code'].' '.implode(' ', array_column($d['items'],'word')));
  return str_contains($hay, mb_strtolower($q));
};
$list = array_values(array_filter($demands, fn($d) => $FIL[$f][1]($d) && $match($d)));
/* Timeline: primeiro o que ainda vai acontecer (mais próximo no topo);
   os eventos já passados vêm depois, do mais recente para o mais antigo. */
$hojeIso = date('Y-m-d');
usort($list, function ($a, $b) use ($hojeIso) {
  $fa = ($a['dDate'] ?? '') >= $hojeIso ? 0 : 1;
  $fb = ($b['dDate'] ?? '') >= $hojeIso ? 0 : 1;
  if ($fa !== $fb) return $fa <=> $fb;                 // futuros antes dos passados
  $ka = ($a['dDate'] ?? '') . ' ' . ($a['dTime'] ?? '');
  $kb = ($b['dDate'] ?? '') . ' ' . ($b['dTime'] ?? '');
  return $fa === 0 ? strcmp($ka, $kb) : strcmp($kb, $ka);
});
$total = count($list);
$perPage = 12;
$totalPages = max(1, (int)ceil($total / $perPage));
$page = max(1, min($totalPages, (int)($_GET['pg'] ?? 1)));
$rows = array_slice($list, ($page - 1) * $perPage, $perPage);
/* base da querystring para os links do paginador (preserva filtro e busca) */
$qs = 'f=' . urlencode($f) . ($q !== '' ? '&q=' . urlencode($q) : '');
$pageUrl = fn(int $p) => $B . '/demandas.php?' . $qs . '&pg=' . $p;
/* janela de números: 1 … (cur-1 cur cur+1) … last */
$nums = [];
if ($totalPages <= 7) { $nums = range(1, $totalPages); }
else {
  $nums[] = 1;
  if ($page > 3) $nums[] = '…';
  foreach ([$page-1, $page, $page+1] as $p) if ($p > 1 && $p < $totalPages) $nums[] = $p;
  if ($page < $totalPages - 2) $nums[] = '…';
  $nums[] = $totalPages;
}

/* ---------- qual modal abrir ---------- */
if (!$modalMode) {
  if (isset($_GET['new'])) $modalMode = 'new';
  elseif (isset($_GET['edit'])) $modalMode = 'edit';
  elseif (isset($_GET['view'])) $modalMode = 'view';
}
$viewId = (int)($_GET['view'] ?? 0);
$editId = (int)($_GET['edit'] ?? ($wizData['id'] ?? 0));

/* ---------- modo de visualização: lista | letras | calendário (padrão: calendário) ---------- */
$modo = in_array($_GET['modo'] ?? '', ['cal','letras'], true) ? $_GET['modo'] : 'lista';

/* ---------- agregação de palavras/letras em uso (demandas ativas) ---------- */
$ativasDem = array_filter($demands, fn($d) => $d['status'] !== 'concluido');
$wordAgg = [];      // tipo|palavra => dados
$letterTot = [];    // tipoId => [char => qtd em uso]
foreach ($ativasDem as $d) {
  foreach ($d['items'] as $it) {
    $chars = word_chars($it['word']);
    if (!$chars) continue;
    $key = $it['typeId'] . '|' . $it['word'];
    if (!isset($wordAgg[$key])) {
      $wordAgg[$key] = ['word' => $it['word'], 'typeId' => $it['typeId'], 'count' => 0, 'chars' => $chars, 'pieces' => count($chars)];
    }
    $wordAgg[$key]['count']++;
    foreach ($chars as $c) $letterTot[$it['typeId']][$c] = ($letterTot[$it['typeId']][$c] ?? 0) + 1;
  }
}
usort($wordAgg, fn($a,$b) => strcmp($a['word'], $b['word']));
$wordAgg = array_values($wordAgg);
$totalPecasUso = 0; foreach ($wordAgg as $w) $totalPecasUso += $w['pieces'] * $w['count'];
$ym = $_GET['ym'] ?? date('Y-m');
if (!preg_match('/^\d{4}-\d{2}$/', $ym)) $ym = date('Y-m');
[$cy, $cm] = array_map('intval', explode('-', $ym));
$firstTs  = mktime(0,0,0, $cm, 1, $cy);
$daysIn   = (int)date('t', $firstTs);
$startW   = (int)date('w', $firstTs);              // 0=dom
$prevYm   = date('Y-m', mktime(0,0,0, $cm-1, 1, $cy));
$nextYm   = date('Y-m', mktime(0,0,0, $cm+1, 1, $cy));
$monthLbl = ucfirst($MES[$cm-1]) . ' ' . $cy;
$todayIso = date('Y-m-d');
/* contagem por dia — entregas E retiradas do mês exibido (1 por demanda/dia) */
$cntByDay = [];
foreach ($demands as $d) {
  $diasDem = [];
  foreach (['dDate','pDate'] as $k) {
    $v = $d[$k];
    if ($v && substr($v,0,7) === $ym) $diasDem[(int)substr($v,8,2)] = true;
  }
  foreach (array_keys($diasDem) as $dd) $cntByDay[$dd] = ($cntByDay[$dd] ?? 0) + 1;
}
/* matriz de células (semana começa no domingo) */
$totalCells = (int)(ceil(($startW + $daysIn) / 7) * 7);
$calCells = [];
for ($i = 0; $i < $totalCells; $i++) {
  $dayTs = mktime(0,0,0, $cm, 1 - $startW + $i, $cy);
  $iso = date('Y-m-d', $dayTs);
  $inMonth = (substr($iso,0,7) === $ym);
  $calCells[] = [
    'iso' => $iso, 'num' => (int)date('j', $dayTs), 'in' => $inMonth,
    'today' => $iso === $todayIso,
    'cnt' => $inMonth ? ($cntByDay[(int)date('j',$dayTs)] ?? 0) : count(array_filter($demands, fn($x)=>$x['dDate']===$iso || $x['pDate']===$iso)),
  ];
}

layout_start($me, 'demandas', 'Demandas', true, $modo === 'cal' ? 'cal-screen' : '');
?>
<div class="fk-dem fk-page">
  <div class="fk-seg fk-seg-3">
    <a href="<?= $B ?>/demandas.php?modo=lista<?= $f!=='ativas'?'&f='.$f:'' ?>" class="fk-seg-btn<?= $modo==='lista'?' on':'' ?>">Lista</a>
    <a href="<?= $B ?>/demandas.php?modo=letras" class="fk-seg-btn<?= $modo==='letras'?' on':'' ?>">Letras</a>
    <a href="<?= $B ?>/demandas.php?modo=cal&ym=<?= $ym ?>" class="fk-seg-btn<?= $modo==='cal'?' on':'' ?>">Calendário</a>
  </div>

<?php if ($modo === 'cal'): ?>
  <?php $MES_FULL = ['Janeiro','Fevereiro','Março','Abril','Maio','Junho','Julho','Agosto','Setembro','Outubro','Novembro','Dezembro']; ?>
  <div class="fk-cal">
    <div class="fk-cal-head">
      <div class="fk-cal-title"><?= h($MES_FULL[$cm-1]) ?> <span class="fk-cal-yr"><?= $cy ?></span></div>
      <div class="fk-cal-sp"></div>
      <a class="fk-cal-btn" href="<?= $B ?>/demandas.php?modo=cal&ym=<?= $prevYm ?>" aria-label="Mês anterior">‹</a>
      <a class="fk-cal-btn" href="<?= $B ?>/demandas.php?modo=cal&ym=<?= $nextYm ?>" aria-label="Próximo mês">›</a>
      <a class="fk-cal-today" href="<?= $B ?>/demandas.php?modo=cal&ym=<?= date('Y-m') ?>">Hoje</a>
    </div>
    <div class="fk-cal-wdays">
      <?php foreach (['D','S','T','Q','Q','S','S'] as $wd): ?><span><?= $wd ?></span><?php endforeach; ?>
    </div>
    <div class="fk-cal-grid">
      <?php foreach ($calCells as $c): ?>
        <a class="fk-cal-cell<?= $c['in']?'':' out' ?><?= $c['today']?' today':'' ?><?= $c['cnt']?' has':'' ?>" href="<?= $B ?>/demandas.php?modo=cal&ym=<?= $ym ?>&dia=<?= $c['iso'] ?>">
          <span class="fk-cal-num"><?= $c['num'] ?></span>
          <?php if ($c['cnt']): ?><span class="fk-cal-cnt"><?= $c['cnt'] ?></span><?php else: ?><span class="fk-cal-cnt-empty"></span><?php endif; ?>
        </a>
      <?php endforeach; ?>
    </div>
  </div>
<?php elseif ($modo === 'letras'): ?>
  <div class="fk-letras">
    <div class="fk-letras-head">
      <span class="fk-strong">Palavras em uso</span>
      <span class="fk-mut" style="font-size:12px"><?= count($wordAgg) ?> <?= count($wordAgg)===1?'palavra':'palavras' ?> · <?= $totalPecasUso ?> peças</span>
    </div>
    <?php if (!$wordAgg): ?>
      <div class="fk-card"><div class="fk-empty">Nenhuma palavra em uso nas demandas ativas.</div></div>
    <?php else: ?>
      <div class="fk-card fk-letras-list">
        <?php foreach ($wordAgg as $w): $tp = type_by_id($types, $w['typeId']); ?>
          <div class="fk-lw-row">
            <div class="fk-lw-main">
              <div class="fk-lw-top">
                <span class="fk-lw-word"><?= h($w['word']) ?></span>
                <span class="fk-lw-type"><?= h(type_label($tp)) ?></span>
              </div>
              <div class="fk-lw-chars">
                <?php foreach ($w['chars'] as $c): ?><span class="fk-lw-chip"><?= h($c) ?></span><?php endforeach; ?>
              </div>
            </div>
            <div class="fk-lw-end">
              <span class="fk-lw-count">×<?= $w['count'] ?></span>
              <span class="fk-lw-pieces"><?= $w['pieces'] ?> peças</span>
            </div>
          </div>
        <?php endforeach; ?>
      </div>

      <?php /* Total por letra (quantas de cada peça estão em uso) */ ?>
      <?php foreach ($types as $tp): if (empty($letterTot[$tp['id']])) continue; $m = $letterTot[$tp['id']]; ksort($m); ?>
        <div class="fk-card">
          <div class="fk-section-head"><span>Peças em uso · <?= h(type_label($tp)) ?></span>
            <small class="fk-mut"><?= array_sum($m) ?> peças</small></div>
          <div class="fk-lt-grid">
            <?php foreach ($m as $c => $q): ?>
              <div class="fk-lt-cell"><span class="fk-lt-ch"><?= h($c) ?></span><span class="fk-lt-q"><?= $q ?></span></div>
            <?php endforeach; ?>
          </div>
        </div>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>
<?php else: ?>
  <form method="get" class="fk-search">
    <svg viewBox="0 0 24 24" fill="none" stroke="#9C9A94" stroke-width="1.9" stroke-linecap="round"><circle cx="11" cy="11" r="7"></circle><path d="M21 21l-4-4"></path></svg>
    <input type="text" name="q" value="<?= h($q) ?>" placeholder="Buscar cliente, evento ou palavra">
    <?php if ($f !== 'ativas'): ?><input type="hidden" name="f" value="<?= h($f) ?>"><?php endif; ?>
  </form>
  <div class="fk-dem-row">
    <select class="fk-filter" onchange="location.href='<?= $B ?>/demandas.php?f='+this.value<?= $q!==''?"+'&q=".rawurlencode($q)."'":'' ?>">
      <?php foreach ($FIL as $k => [$label, $fn]): $c = count(array_filter($demands, $fn)); ?>
        <option value="<?= $k ?>" <?= $k===$f?'selected':'' ?>><?= h($label) ?> (<?= $c ?>)</option>
      <?php endforeach; ?>
    </select>
    <a href="<?= $B ?>/demandas.php?new=1" class="fk-btn fk-btn-yellow fk-dem-new">
      <svg viewBox="0 0 24 24" fill="none" stroke="#141414" stroke-width="2.2" stroke-linecap="round"><path d="M12 5v14M5 12h14"></path></svg>Nova demanda
    </a>
  </div>

  <div class="fk-dem-card">
    <div class="fk-dem-list">
    <?php if (!$rows): ?>
      <div class="fk-empty">Nenhuma demanda encontrada.</div>
    <?php else:
      /* ---- TIMELINE: agrupa por data de entrega, do mais próximo ao mais distante ---- */
      $grupos = [];
      foreach ($rows as $d) $grupos[$d['dDate'] ?: '0000-00-00'][] = $d;
      $hoje = date('Y-m-d'); $amanha = date('Y-m-d', strtotime('+1 day'));
      foreach ($grupos as $dia => $doDia):
        if ($dia === '0000-00-00') { $rotulo = 'Sem data de entrega'; $quando = ''; $cls = ' sem-data'; }
        else {
          $ts = strtotime($dia);
          $rotulo = $DIAS[(int)date('w',$ts)] . ', ' . (int)date('j',$ts) . ' ' . $MES[(int)date('n',$ts)-1] . ' ' . date('Y',$ts);
          $rotulo = ucfirst($rotulo);
          if ($dia === $hoje)        { $quando = 'Hoje';     $cls = ' hoje'; }
          elseif ($dia === $amanha)  { $quando = 'Amanhã';   $cls = ' amanha'; }
          elseif ($dia < $hoje)      { $dias = (int)floor((strtotime($hoje)-$ts)/86400); $quando = 'há ' . $dias . ' dia' . ($dias>1?'s':''); $cls = ' passado'; }
          else                       { $dias = (int)ceil(($ts-strtotime($hoje))/86400);  $quando = 'em ' . $dias . ' dia' . ($dias>1?'s':''); $cls = ''; }
        }
    ?>
      <div class="fk-tl-group<?= $cls ?>">
        <div class="fk-tl-date">
          <span class="fk-tl-dot"></span>
          <span class="fk-tl-day"><?= h($rotulo) ?></span>
          <?php if ($quando): ?><span class="fk-tl-when"><?= h($quando) ?></span><?php endif; ?>
          <span class="fk-tl-count"><?= count($doDia) ?> <?= count($doDia)===1?'demanda':'demandas' ?></span>
        </div>
        <?php foreach ($doDia as $d): $st = $STATUS[$d['status']]; ?>
          <a class="fk-tl-item" href="<?= $B ?>/demandas.php?view=<?= $d['id'] ?>&f=<?= h($f) ?>">
            <span class="fk-tl-time fk-mono"><?= h($d['dTime'] ?: '--:--') ?></span>
            <span class="fk-tl-main">
              <span class="fk-tl-ev"><?= h($d['event'] ?: 'Sem nome') ?> <span class="fk-tl-code"><?= h($d['code']) ?></span></span>
              <span class="fk-tl-sub">
                <?= h($d['client'] ?: 'Sem cliente') ?>
                <?php if ($d['pDate']): ?> · retirada <?= h(fd($d['pDate'])) ?><?= $d['pTime'] ? ' '.h($d['pTime']) : '' ?><?php endif; ?>
              </span>
              <span class="fk-tl-words">
                <?php foreach ($d['items'] as $it): ?><span class="fk-tl-w"><?= h($it['word']) ?></span><?php endforeach; ?>
              </span>
            </span>
            <span class="fk-tl-end">
              <span class="fk-tl-tot"><?= brl(demand_total($d)) ?></span>
              <span class="fk-tl-badges">
                <span class="fk-drow-st" style="color:<?= $st['fg'] ?>"><?= h($st['label']) ?></span>
                <span class="fk-pay <?= $d['paid'] ? 'ok' : 'no' ?>"><?= $d['paid'] ? 'Pago' : 'A receber' ?></span>
                <?php if (!empty($d['nfCount'])): ?><span class="fk-nf-tag" title="Nota fiscal anexada">NF</span><?php endif; ?>
              </span>
            </span>
          </a>
        <?php endforeach; ?>
      </div>
    <?php endforeach; endif; ?>
    </div>
    <?php if ($total > 0): ?>
      <nav class="fk-paginator" aria-label="Paginação">
        <span class="fk-pag-info"><?= ($page-1)*$perPage+1 ?>–<?= min($total,$page*$perPage) ?> de <?= $total ?></span>
        <div class="fk-pag-nums">
          <a class="fk-pag-btn<?= $page<=1?' disabled':'' ?>" <?= $page>1?'href="'.$pageUrl($page-1).'"':'' ?> aria-label="Anterior">‹</a>
          <?php foreach ($nums as $n): ?>
            <?php if ($n === '…'): ?><span class="fk-pag-gap">…</span>
            <?php else: ?><a class="fk-pag-btn<?= $n===$page?' on':'' ?>" href="<?= $pageUrl((int)$n) ?>"><?= $n ?></a><?php endif; ?>
          <?php endforeach; ?>
          <a class="fk-pag-btn<?= $page>=$totalPages?' disabled':'' ?>" <?= $page<$totalPages?'href="'.$pageUrl($page+1).'"':'' ?> aria-label="Próxima">›</a>
        </div>
      </nav>
    <?php endif; ?>
  </div>
<?php endif; /* fim modo lista/cal */ ?>
</div>

<?php
/* ===================== MODAL · DETALHES ===================== */
if ($modalMode === 'view' && $viewId) {
  $d = null; foreach ($demands as $row) if ((int)$row['id'] === $viewId) { $d = $row; break; }
  if ($d) {
    $st = $STATUS[$d['status']];
    $dg = preg_replace('/\D/', '', (string)$d['phone']); $addr = urlencode((string)$d['address']);
    $itemsTotal = 0.0; foreach ($d['items'] as $it) $itemsTotal += item_total($it);
    $wa = 'https://wa.me/' . (strlen($dg)<=11 ? '55'.$dg : $dg);
    fk_modal_open(['title'=>$d['event'] ?: 'Demanda', 'sub'=>$d['code'].' · '.($d['client'] ?: 'Sem cliente'), 'close'=>$B.'/demandas.php?f='.$f, 'size'=>'md']);
    ?>
    <form method="post" action="<?= $B ?>/acoes/demandas.php" class="fk-field" style="max-width:280px">
      <input type="hidden" name="op" value="status"><input type="hidden" name="id" value="<?= $d['id'] ?>">
      <input type="hidden" name="_back" value="<?= h($_SERVER['REQUEST_URI']) ?>">
      Status
      <select name="status" onchange="this.form.submit()" class="fk-status-pill" style="background:<?= $st['bg'] ?>;color:<?= $st['fg'] ?>">
        <?php foreach ($STATUS_ORDER as $k): ?><option value="<?= $k ?>" <?= $k===$d['status']?'selected':'' ?>><?= h($STATUS[$k]['label']) ?></option><?php endforeach; ?>
      </select>
    </form>
    <div class="fk-kcap">Letreiros</div>
    <div class="fk-box">
      <?php foreach ($d['items'] as $it): $t=type_by_id($types,$it['typeId']); $cnt=count(word_chars($it['word'])); ?>
        <div class="fk-box-row"><span><b class="fk-wspace"><?= h($it['word']) ?></b> <span class="fk-mut">· <?= h(type_label($t)) ?> · <?= $cnt ?> × <?= brl($it['unit']) ?></span></span><b><?= brl(item_total($it)) ?></b></div>
      <?php endforeach; ?>
      <div class="fk-box-row"><span class="fk-mut">Frete</span><b><?= brl($d['freight']) ?></b></div>
      <?php if ($d['extra'] > 0): ?>
        <div class="fk-box-row"><span class="fk-mut">Custo extra<?= $d['extraDesc'] ? ' · '.h($d['extraDesc']) : '' ?></span><b>+ <?= brl($d['extra']) ?></b></div>
      <?php endif; ?>
      <?php if ($d['discount'] > 0): ?>
        <div class="fk-box-row"><span class="fk-mut">Desconto</span><b style="color:var(--fk-danger)">− <?= brl($d['discount']) ?></b></div>
      <?php endif; ?>
      <div class="fk-box-total"><span>Total</span><span class="fk-box-total-v"><?= brl(demand_total($d)) ?></span></div>
    </div>

    <?php /* ---------- Pagamento ---------- */ ?>
    <div class="fk-kcap">Pagamento</div>
    <div class="fk-pay-row">
      <span class="fk-pay <?= $d['paid'] ? 'ok' : 'no' ?> fk-pay-lg">
        <?= $d['paid'] ? 'Pago' . ($d['paidAt'] ? ' em ' . h(fd($d['paidAt'])) : '') : 'A receber' ?>
      </span>
      <form method="post" action="<?= $B ?>/acoes/demandas.php">
        <input type="hidden" name="op" value="pagamento">
        <input type="hidden" name="id" value="<?= $d['id'] ?>">
        <input type="hidden" name="pago" value="<?= $d['paid'] ? '0' : '1' ?>">
        <input type="hidden" name="_back" value="<?= h($_SERVER['REQUEST_URI']) ?>">
        <button class="fk-btn fk-btn-sm <?= $d['paid'] ? 'fk-btn-ghost' : 'fk-btn-ok' ?>">
          <?= $d['paid'] ? 'Marcar como não pago' : 'Marcar como pago' ?>
        </button>
      </form>
    </div>

    <?php /* ---------- Nota fiscal / anexos ---------- */
      $anexos = [];
      try { $stn = $pdo->prepare('SELECT id,nome,mime,tamanho,enviado_em FROM demanda_anexos WHERE demanda_id=? ORDER BY id DESC');
            $stn->execute([$d['id']]); $anexos = $stn->fetchAll(); } catch (Throwable $e) {}
    ?>
    <div class="fk-kcap">Nota fiscal e anexos</div>
    <?php if ($anexos): ?>
      <div class="fk-nf-list">
        <?php foreach ($anexos as $a): ?>
          <div class="fk-nf-item">
            <span class="fk-nf-ico">NF</span>
            <span class="fk-nf-main">
              <span class="fk-nf-nome"><?= h($a['nome']) ?></span>
              <span class="fk-nf-meta"><?= h(bytes_label((int)$a['tamanho'])) ?> · <?= h(fd(substr((string)$a['enviado_em'],0,10))) ?></span>
            </span>
            <a class="fk-icon-btn" href="<?= $B ?>/nf.php?id=<?= (int)$a['id'] ?>" title="Baixar">↓</a>
            <form method="post" action="<?= $B ?>/acoes/demandas.php" onsubmit="return confirm('Remover este anexo?')">
              <input type="hidden" name="op" value="nf_delete"><input type="hidden" name="anexo" value="<?= (int)$a['id'] ?>">
              <input type="hidden" name="_back" value="<?= h($_SERVER['REQUEST_URI']) ?>">
              <button class="fk-icon-btn fk-icon-del" title="Remover">✕</button>
            </form>
          </div>
        <?php endforeach; ?>
      </div>
    <?php else: ?>
      <div class="fk-empty-sm">Nenhuma nota fiscal anexada.</div>
    <?php endif; ?>
    <form method="post" action="<?= $B ?>/acoes/demandas.php" enctype="multipart/form-data" class="fk-nf-up">
      <input type="hidden" name="op" value="nf_upload"><input type="hidden" name="id" value="<?= $d['id'] ?>">
      <input type="hidden" name="_back" value="<?= h($_SERVER['REQUEST_URI']) ?>">
      <input type="file" name="nf" class="fk-field" accept=".pdf,.xml,.jpg,.jpeg,.png,.zip" required>
      <button class="fk-btn fk-btn-ghost fk-btn-sm">Anexar</button>
    </form>
    <div class="fk-two">
      <div class="fk-pill-box"><span class="fk-kcap2">Entrega</span><b><?= h(when_($d['dDate'],$d['dTime'])) ?></b><span class="fk-mut"><?= h(user_name($users,$d['dDriver']) ?: 'Sem motorista') ?></span></div>
      <div class="fk-pill-box"><span class="fk-kcap2">Retirada</span><b><?= h(when_($d['pDate'],$d['pTime'])) ?></b><span class="fk-mut"><?= h(user_name($users,$d['pDriver']) ?: 'Sem motorista') ?></span></div>
    </div>
    <div class="fk-kcap">Contato e local</div>
    <div class="fk-contact">
      <span class="fk-strong"><?= h($d['contact'] ?: $d['client'] ?: '—') ?></span>
      <span class="fk-mut fk-mono"><?= h($d['phone'] ?: '—') ?></span>
      <?php if ($dg): ?><a href="<?= h($wa) ?>" target="_blank" rel="noopener" class="fk-tag-wa">WhatsApp</a><?php endif; ?>
    </div>
    <div class="fk-addr-txt"><?= h($d['address'] ?: 'Endereço não informado') ?></div>
    <?php if ($d['address']): ?>
      <div class="fk-ext-links">
        <a href="https://waze.com/ul?q=<?= $addr ?>&navigate=yes" target="_blank" rel="noopener" class="fk-btn fk-btn-dark fk-btn-sm">Waze</a>
        <a href="https://www.google.com/maps/search/?api=1&query=<?= $addr ?>" target="_blank" rel="noopener" class="fk-btn fk-btn-ghost fk-btn-sm">Google Maps</a>
      </div>
    <?php endif; ?>
    <?php if ($d['notes']): ?><div class="fk-note"><?= h($d['notes']) ?></div><?php endif; ?>
    <?php
    $footer = '<form method="post" action="'.$B.'/acoes/demandas.php" onsubmit="return confirm(\'Excluir a demanda '.h($d['code']).'? As letras reservadas voltam ao estoque.\')" style="margin-right:auto">'
      .'<input type="hidden" name="op" value="delete"><input type="hidden" name="id" value="'.$d['id'].'">'
      .'<button class="fk-btn fk-btn-danger">Excluir</button></form>'
      .'<a href="'.$B.'/demandas.php?f='.$f.'" class="fk-btn fk-btn-ghost">Fechar</a>'
      .'<a href="'.$B.'/demandas.php?edit='.$d['id'].'" class="fk-btn fk-btn-dark">Editar</a>';
    fk_modal_close($footer);
  }
}

/* ===================== MODAL · DEMANDA EM ETAPAS ===================== */
if ($modalMode === 'new' || $modalMode === 'edit') {
  if ($wizData) { $d = $wizData; }
  elseif ($modalMode === 'edit' && $editId) { $d = null; foreach ($demands as $row) if ((int)$row['id'] === $editId) { $d = $row; break; } }
  else { $d = null; }
  if ($d === null) {
    $d = ['id'=>0,'client'=>'','event'=>'','contact'=>'','phone'=>'','address'=>'','notes'=>'',
          'items'=>[['typeId'=>$firstType,'word'=>'','unit'=>$types[0]['rent']??0]],
          'freight'=>'','dDate'=>date('Y-m-d'),'dTime'=>'14:00','pDate'=>'','pTime'=>'10:00','dDriver'=>'','pDriver'=>'','status'=>'pendente'];
  }
  $isNew = (int)($d['id'] ?? 0) === 0;
  $free = fk_free_map($types, $demands, $isNew ? null : (int)$d['id']);
  $typesJs = array_map(fn($t)=>['id'=>$t['id'],'label'=>type_label($t),'rent'=>$t['rent'],'symbols'=>array_values($t['symbols'])], $types);

  fk_modal_open([
    'title'=> $isNew ? 'Nova demanda' : 'Editar demanda',
    'sub'  => $isNew ? 'Etapa 1 de 4' : $d['code'] ?? '',
    'close'=> $B.'/demandas.php?f='.$f, 'size'=>'lg',
    'form' => ['action'=>$B.'/demandas.php', 'id'=>'fk-wizard', 'onsubmit'=>'return fkWizardSubmit()'],
    'steps'=> ['Evento','Letreiros','Logística','Resumo'], 'active'=>0,
  ]);
  echo '<input type="hidden" name="op" value="save_demand">';
  echo '<input type="hidden" name="force" id="fk-force" value="' . ($wizConfirm ? '1' : '') . '">';
  if (!$isNew) echo '<input type="hidden" name="id" value="'.(int)$d['id'].'">';
  ?>
  <!-- Etapa 0: Evento -->
  <div class="fk-wstep" data-step="0">
    <div class="fk-grid-auto">
      <label class="fk-field fk-col-2">Cliente cadastrado
        <select name="cliente_id" id="fk-cliente-sel" onchange="fkPickCliente(this)">
          <option value="">— Digitar manualmente —</option>
          <?php foreach ($clientes as $c): ?>
            <option value="<?= (int)$c['id'] ?>"
              data-nome="<?= h($c['nome']) ?>" data-contato="<?= h($c['contato'] ?? '') ?>"
              data-fone="<?= h($c['telefone'] ?? '') ?>" data-end="<?= h($c['endereco'] ?? '') ?>"
              <?= (int)($d['clienteId'] ?? 0) === (int)$c['id'] ? 'selected' : '' ?>>
              <?= h($c['nome']) ?><?= !empty($c['documento']) ? ' · ' . h(mask_doc($c['documento'])) : '' ?>
            </option>
          <?php endforeach; ?>
        </select>
      </label>
      <label class="fk-field">Cliente *<input name="client" value="<?= h($d['client']) ?>" placeholder="Nome de quem contratou"></label>
      <label class="fk-field">Nome do evento *<input name="event" value="<?= h($d['event']) ?>" placeholder="Ex.: Casamento Ana & Leo"></label>
      <label class="fk-field">Responsável no evento<input name="contact" value="<?= h($d['contact']) ?>" placeholder="Quem recebe o motorista"></label>
      <label class="fk-field">WhatsApp do responsável<input name="phone" value="<?= h($d['phone']) ?>" placeholder="(11) 90000-0000" inputmode="tel"></label>
      <label class="fk-field fk-col-2">Endereço do evento<input name="address" value="<?= h($d['address']) ?>" placeholder="Rua, número, bairro, cidade"></label>
      <label class="fk-field fk-col-2">Observações para o motorista<textarea name="notes" rows="3" placeholder="Acesso, horário de montagem, contato do cerimonial…"><?= h($d['notes']) ?></textarea></label>
    </div>
  </div>
  <!-- Etapa 1: Letreiros -->
  <div class="fk-wstep" data-step="1" hidden>
    <div id="fk-items" class="fk-items">
      <?php foreach ($d['items'] as $i => $it): ?>
        <div class="fk-letreiro">
          <div class="fk-letreiro-head"><span class="fk-mono fk-kcap2">Letreiro <span class="fk-let-n"><?= $i+1 ?></span></span><button type="button" class="fk-rm-link" onclick="fkRmItem(this)">Remover</button></div>
          <div class="fk-letreiro-fields">
            <label class="fk-field fk-f-type">Tipo de letra
              <select name="tipo_id[]" onchange="fkTypeChange(this)">
                <?php foreach ($types as $t): ?><option value="<?= $t['id'] ?>" data-rent="<?= $t['rent'] ?>" <?= (int)$t['id']===(int)$it['typeId']?'selected':'' ?>><?= h(type_label($t)) ?> · <?= brl($t['rent']) ?>/letra</option><?php endforeach; ?>
              </select>
            </label>
            <label class="fk-field fk-f-word">Palavra
              <input name="palavra[]" value="<?= h($it['word']) ?>" placeholder="Ex.: AMOR" class="fk-word-input" oninput="fkWordInput(this)">
            </label>
            <label class="fk-field fk-f-unit">R$ por letra
              <input type="number" min="0" step="0.01" name="valor_letra[]" value="<?= h((string)$it['unit']) ?>" oninput="fkRecalc()">
            </label>
          </div>
          <div class="fk-syms"></div>
          <div class="fk-live-chips"></div>
          <div class="fk-letreiro-foot"><span class="fk-sub-count"></span><b class="fk-sub-total"></b></div>
        </div>
      <?php endforeach; ?>
    </div>
    <button type="button" class="fk-add-item" onclick="fkAddItem()">+ Adicionar outro tipo / palavra</button>
    <div class="fk-miss-live" hidden></div>
    <div class="fk-forced-live" id="fk-forced" <?= $wizConfirm ? '' : 'hidden' ?>>
      <b>Você optou por seguir com letras faltando.</b>
      A demanda será salva assim mesmo — <b>atualize o estoque</b> antes da entrega.
    </div>
    <div class="fk-ok-live" hidden>Todas as letras estão disponíveis no estoque.</div>
    <div class="fk-items-total">Subtotal dos letreiros&nbsp;<b id="fk-items-total">R$ 0,00</b></div>
  </div>
  <!-- Etapa 2: Logística -->
  <div class="fk-wstep" data-step="2" hidden>
    <div class="fk-two">
      <div class="fk-box-card">
        <span class="fk-strong">Entrega</span>
        <div class="fk-two-min">
          <label class="fk-field">Data *<input type="date" name="dDate" value="<?= h($d['dDate']) ?>"></label>
          <label class="fk-field fk-f-time">Horário<input type="time" name="dTime" value="<?= h($d['dTime']) ?>"></label>
        </div>
        <label class="fk-field">Motorista da entrega
          <select name="dDriver"><option value="">— Selecionar —</option><?php foreach ($drivers as $dr): ?><option value="<?= $dr['id'] ?>" <?= (int)$dr['id']===(int)$d['dDriver']?'selected':'' ?>><?= h($dr['nome']) ?><?= $dr['veiculo_modelo']?' · '.h($dr['veiculo_modelo']):'' ?></option><?php endforeach; ?></select>
        </label>
      </div>
      <div class="fk-box-card">
        <span class="fk-strong">Retirada</span>
        <div class="fk-two-min">
          <label class="fk-field">Data<input type="date" name="pDate" value="<?= h($d['pDate']) ?>"></label>
          <label class="fk-field fk-f-time">Horário<input type="time" name="pTime" value="<?= h($d['pTime']) ?>"></label>
        </div>
        <label class="fk-field">Motorista da retirada
          <select name="pDriver"><option value="">— Selecionar —</option><?php foreach ($drivers as $dr): ?><option value="<?= $dr['id'] ?>" <?= (int)$dr['id']===(int)$d['pDriver']?'selected':'' ?>><?= h($dr['nome']) ?><?= $dr['veiculo_modelo']?' · '.h($dr['veiculo_modelo']):'' ?></option><?php endforeach; ?></select>
        </label>
      </div>
    </div>
    <label class="fk-field" style="max-width:260px;margin-top:14px">Valor do frete (R$)<input type="number" min="0" step="0.01" name="freight" value="<?= h((string)$d['freight']) ?>" placeholder="0,00" oninput="fkRecalc()"></label>
  </div>
  <!-- Etapa 3: Resumo -->
  <div class="fk-wstep" data-step="3" hidden>
    <div class="fk-resumo-head"><span class="fk-strong" id="fk-res-event">—</span><span class="fk-mut" id="fk-res-sub"></span></div>
    <div class="fk-two">
      <div class="fk-pill-box"><span class="fk-kcap2">Entrega</span><b id="fk-res-dwhen">—</b><span id="fk-res-ddrv" class="fk-mut"></span></div>
      <div class="fk-pill-box"><span class="fk-kcap2">Retirada</span><b id="fk-res-pwhen">—</b><span id="fk-res-pdrv" class="fk-mut"></span></div>
    </div>
    <div class="fk-box" id="fk-res-items"></div>

    <div class="fk-kcap">Ajustes no valor</div>
    <div class="fk-grid-auto">
      <label class="fk-field">Custo extra (R$)
        <input type="number" min="0" step="0.01" name="extra" value="<?= h((string)($d['extra'] ?? '')) ?>" placeholder="0,00" oninput="fkBuildResumo()">
      </label>
      <label class="fk-field">Do que é o custo extra
        <input name="extra_desc" value="<?= h((string)($d['extraDesc'] ?? '')) ?>" placeholder="Ex.: ajudante, hora extra">
      </label>
      <label class="fk-field">Desconto (R$)
        <input type="number" min="0" step="0.01" name="discount" value="<?= h((string)($d['discount'] ?? '')) ?>" placeholder="0,00" oninput="fkBuildResumo()">
      </label>
    </div>

    <div class="fk-two">
      <label class="fk-field">Status
        <select name="status">
          <?php foreach ($STATUS_ORDER as $k): ?><option value="<?= $k ?>" <?= $k===$d['status']?'selected':'' ?>><?= h($STATUS[$k]['label']) ?></option><?php endforeach; ?>
        </select>
      </label>
      <label class="fk-field">Pagamento
        <span class="fk-check">
          <input type="checkbox" name="paid" value="1" id="fk-paid" <?= !empty($d['paid']) ? 'checked' : '' ?>>
          <label for="fk-paid">Já foi pago</label>
        </span>
      </label>
    </div>
  </div>
  <?php
  $foot = ($wizErr ? '<span class="fk-foot-err" id="fk-wiz-err">'.h($wizErr).'</span>' : '<span class="fk-foot-err" id="fk-wiz-err" hidden></span>')
    .'<div class="fk-foot-btns">'
    .'<button type="button" class="fk-btn fk-btn-ghost fk-flex1" id="fk-wiz-back" onclick="fkWizBack()">Cancelar</button>'
    .'<button type="button" class="fk-btn fk-btn-dark fk-flex1" id="fk-wiz-next" onclick="fkWizNext()">Próximo</button>'
    .'</div>';
  fk_modal_close($foot);
  ?>
  <script>
  window.fkTypes = <?= json_encode($typesJs, JSON_UNESCAPED_UNICODE) ?>;
  window.fkFree  = <?= json_encode($free, JSON_UNESCAPED_UNICODE) ?>;
  window.fkCloseUrl = <?= json_encode($B.'/demandas.php?f='.$f, JSON_UNESCAPED_UNICODE) ?>;
  <?php if ($wizMiss): ?>window.fkInitStep = 1;<?php endif; ?>
  fkWizardInit();
  </script>
<?php }

/* ===================== MODAL · DEMANDAS DO DIA (calendário) ===================== */
if (!empty($_GET['dia']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['dia'])) {
  $dia = $_GET['dia'];
  $dayList = array_values(array_filter($demands, fn($d) => $d['dDate'] === $dia || $d['pDate'] === $dia));
  usort($dayList, fn($a,$b) => strcmp(($a['dDate']===$dia?$a['dTime']:$a['pTime']) ?: '99', ($b['dDate']===$dia?$b['dTime']:$b['pTime']) ?: '99'));
  $diaFmt = substr($dia,8,2) . '/' . substr($dia,5,2) . '/' . substr($dia,0,4);
  fk_modal_open(['title'=>'Demandas de ' . $diaFmt, 'sub'=>count($dayList) . ($dayList && count($dayList)===1 ? ' demanda' : ' demandas'),
    'close'=>$B.'/demandas.php?modo=cal&ym='.$ym, 'size'=>'md']);
  if ($dayList) {
    echo '<div class="fk-day-list">';
    foreach ($dayList as $d) {
      $st = $STATUS[$d['status']];
      $tags = [];
      if ($d['dDate']===$dia) $tags[] = 'Entrega'.($d['dTime']?' '.$d['dTime']:'');
      if ($d['pDate']===$dia) $tags[] = 'Retirada'.($d['pTime']?' '.$d['pTime']:'');
      echo '<a class="fk-day-row" href="'.$B.'/demandas.php?view='.$d['id'].'">'
        .'<div class="fk-day-main"><div class="fk-today-ev">'.h($d['event'] ?: 'Sem nome').'</div>'
        .'<div class="fk-today-sub">'.h($d['client'] ?: '—').' · '.h(implode(' · ',$tags)).'</div></div>'
        .'<div class="fk-today-end"><span class="fk-drow-st" style="color:'.$st['fg'].'">'.h($st['label']).'</span>'
        .'<span class="fk-today-tot">'.brl(demand_total($d)).'</span></div></a>';
    }
    echo '</div>';
  } else {
    echo '<div class="fk-empty">Nenhuma demanda com entrega nesse dia.</div>';
  }
  $foot = '<a href="'.$B.'/demandas.php?modo=cal&ym='.$ym.'" class="fk-btn fk-btn-ghost fk-flex1">Fechar</a>'
    .'<a href="'.$B.'/demandas.php?new=1" class="fk-btn fk-btn-dark fk-flex1">+ Nova demanda</a>';
  fk_modal_close('<div class="fk-foot-btns">'.$foot.'</div>');
}
layout_end();
