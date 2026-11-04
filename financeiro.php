<?php
require __DIR__ . '/config.php';
require __DIR__ . '/inc/helpers.php';
require __DIR__ . '/inc/auth.php';
require __DIR__ . '/inc/layout.php';
require __DIR__ . '/inc/modal.php';

$me = require_staff();
$pdo = db();
$B = base_url();

$demands  = load_demands($pdo);
$expenses = $pdo->query('SELECT * FROM despesas')->fetchAll();

$tab    = ($_GET['tab'] ?? 'geral') === 'desp' ? 'desp' : 'geral';
$period = in_array($_GET['p'] ?? '', ['semanal','mensal','anual'], true) ? $_GET['p'] : 'mensal';

$y = (int)date('Y'); $mo = (int)date('n');
$m0 = mktime(0,0,0,$mo,1,$y); $m1 = mktime(0,0,0,$mo+1,1,$y);
$inMonth = fn(?string $iso) => ($ts = pdate($iso)) !== null && $ts >= $m0 && $ts < $m1;

$monthD = array_filter($demands, fn($d) => $inMonth($d['dDate']));
$rev = 0.0; foreach ($monthD as $d) $rev += demand_total($d);
$rec = 0.0; foreach ($monthD as $d) if ($d['status'] === 'concluido') $rec += demand_total($d);
$recE = array_filter($expenses, fn($e) => $e['tipo'] === 'recorrente');
$recTot = 0.0; foreach ($recE as $e) if ((pdate($e['inicio']) ?? $m0) < $m1) $recTot += (float)$e['valor'];
$ponM = 0.0; foreach ($expenses as $e) if ($e['tipo']==='pontual' && $inMonth($e['data'])) $ponM += (float)$e['valor'];
$expM = $recTot + $ponM; $resM = $rev - $expM;

$chart = fin_report($demands, $expenses, $period, $MES);
$mesNome = $MES[$mo-1];

$kpis = [
  ['Receita de '.$mesNome, brl($rev), count($monthD).' demandas · ticket médio '.brl(count($monthD)?$rev/count($monthD):0), '#141414'],
  ['Recebido (concluídas)', brl($rec), 'A receber: '.brl($rev-$rec), '#141414'],
  ['Despesas de '.$mesNome, brl($expM), 'Recorrentes '.brl($recTot).' · pontuais '.brl($ponM), '#141414'],
  ['Resultado do mês', brl($resM), $rev ? 'Margem '.str_replace('.',',',number_format($resM/$rev*100,1)).'%' : 'Sem receita no mês', $resM>=0?'#17694F':'#A3321F'],
];

layout_start($me, 'financeiro', 'Financeiro', $tab === 'desp');
?>
<div class="fk-tabs">
  <a href="<?= $B ?>/financeiro.php?tab=geral" class="fk-tab<?= $tab==='geral'?' on':'' ?>">Geral</a>
  <a href="<?= $B ?>/financeiro.php?tab=desp" class="fk-tab<?= $tab==='desp'?' on':'' ?>">Despesas</a>
</div>

<?php if ($tab === 'geral'): ?>
  <div class="fk-grid-kpi">
    <?php foreach ($kpis as [$l,$v,$f2,$c]): ?>
      <div class="fk-card fk-kpi"><div class="fk-kpi-label"><?= h($l) ?></div><div class="fk-kpi-value" style="color:<?= $c ?>"><?= $v ?></div><div class="fk-kpi-foot"><?= h($f2) ?></div></div>
    <?php endforeach; ?>
  </div>
  <div class="fk-card">
    <div class="fk-section-head"><span>Receita × Despesas</span>
      <div class="fk-period">
        <?php foreach (['semanal'=>'Semanal','mensal'=>'Mensal','anual'=>'Anual'] as $k=>$l): ?>
          <a href="<?= $B ?>/financeiro.php?tab=geral&p=<?= $k ?>" class="fk-period-btn<?= $period===$k?' on':'' ?>"><?= $l ?></a>
        <?php endforeach; ?>
      </div>
    </div>
    <?php require __DIR__ . '/inc/_chart.php'; fk_chart($chart); ?>
    <div class="fk-fin-sum">
      <div><small>Receita</small><b><?= $chart['totRev'] ?></b></div>
      <div><small>Despesas</small><b><?= $chart['totExp'] ?></b></div>
      <div><small>Resultado</small><b style="color:<?= $chart['resFg'] ?>"><?= $chart['result'] ?></b></div>
      <div><small>Média</small><b><?= $chart['avg'] ?></b></div>
      <div class="fk-fin-pill" style="background:<?= $chart['trendBg'] ?>;color:<?= $chart['trendFg'] ?>"><?= h($chart['trendLabel']) ?> · <?= h($chart['varTxt']) ?></div>
    </div>
  </div>
<?php else:
  $pon = array_values(array_filter($expenses, fn($e)=>$e['tipo']==='pontual'));
  usort($pon, fn($a,$b)=>strcmp($b['data'],$a['data']));
  $recArr = array_values($recE);
  $per = 10;
  // recorrentes
  $recPages = max(1, (int)ceil(count($recArr)/$per));
  $rp = max(1, min($recPages, (int)($_GET['rp'] ?? 1)));
  // pontuais
  $ponPages = max(1, (int)ceil(count($pon)/$per));
  $pp = max(1, min($ponPages, (int)($_GET['pp'] ?? 1)));
  $recSlice = array_slice($recArr, ($rp-1)*$per, $per);
  $ponSlice = array_slice($pon, ($pp-1)*$per, $per);
  $recUrl = fn(int $p) => $B.'/financeiro.php?tab=desp&rp='.$p.($pp>1?'&pp='.$pp:'');
  $ponUrl = fn(int $p) => $B.'/financeiro.php?tab=desp&pp='.$p.($rp>1?'&rp='.$rp:'');
  $renderRow = function($e) use ($B,$tab){
    $when = $e['tipo']==='recorrente' ? 'Todo dia '.$e['dia_vencimento'] : fd($e['data']); ?>
    <div class="fk-exp-row">
      <div><div class="fk-td-strong"><?= h($e['descricao']) ?></div><div class="fk-td-sub"><?= h($e['categoria']) ?> · <?= h($when) ?></div></div>
      <div class="fk-exp-right">
        <span class="fk-mono"><?= brl($e['valor']) ?></span>
        <a href="<?= $B ?>/financeiro.php?tab=desp&editexp=<?= $e['id'] ?>" class="fk-icon-btn" title="Editar">✎</a>
        <form method="post" data-ajax action="<?= $B ?>/acoes/financeiro.php" onsubmit="return confirm('Excluir esta despesa?')">
          <input type="hidden" name="op" value="delete"><input type="hidden" name="id" value="<?= $e['id'] ?>"><input type="hidden" name="_back" value="<?= h($_SERVER['REQUEST_URI']) ?>">
          <button class="fk-icon-btn fk-icon-del" title="Excluir">✕</button>
        </form>
      </div>
    </div>
  <?php };
?>
  <div class="fk-desp">
    <div class="fk-desp-head">
      <h2>Despesas</h2>
      <a href="<?= $B ?>/financeiro.php?tab=desp&newexp=1" class="fk-btn fk-btn-dark fk-btn-sm">+ Nova despesa</a>
    </div>
    <div class="fk-desp-sum">
      <div class="fk-card"><div class="lbl">Recorrentes / mês</div><div class="val"><?= brl($recTot) ?></div></div>
      <div class="fk-card"><div class="lbl">Pontuais de <?= h($mesNome) ?></div><div class="val"><?= brl($ponM) ?></div></div>
      <div class="fk-card"><div class="lbl">Total de <?= h($mesNome) ?></div><div class="val"><?= brl($expM) ?></div></div>
    </div>
    <div class="fk-desp-grid">
      <div class="fk-card fk-grow fk-desp-col">
        <div class="fk-grow-head"><span class="fk-strong">Recorrentes</span><small class="fk-mut"><?= count($recArr) ?> mensais</small></div>
        <div class="fk-scroll">
          <div class="fk-exp-list"><?php foreach ($recSlice as $e) $renderRow($e); if(!$recArr) echo '<div class="fk-empty-sm">Nenhuma despesa recorrente.</div>'; ?></div>
        </div>
        <?php if ($recPages > 1) echo fk_paginator($recUrl, $rp, $recPages, count($recArr), $per); ?>
      </div>
      <div class="fk-card fk-grow fk-desp-col">
        <div class="fk-grow-head"><span class="fk-strong">Pontuais</span><small class="fk-mut"><?= count($pon) ?> lançamentos</small></div>
        <div class="fk-scroll">
          <div class="fk-exp-list"><?php foreach ($ponSlice as $e) $renderRow($e); if(!$pon) echo '<div class="fk-empty-sm">Nenhuma despesa pontual.</div>'; ?></div>
        </div>
        <?php if ($ponPages > 1) echo fk_paginator($ponUrl, $pp, $ponPages, count($pon), $per); ?>
      </div>
    </div>
  </div>
<?php endif; ?>

<?php
/* ===================== MODAL · DESPESA ===================== */
$eexp = null;
if (isset($_GET['editexp'])) { foreach ($expenses as $e) if ((int)$e['id']===(int)$_GET['editexp']) { $eexp=$e; break; } }
if (isset($_GET['newexp']) || $eexp):
  $k = $eexp['tipo'] ?? 'recorrente';
  fk_modal_open(['title'=>$eexp?'Editar despesa':'Nova despesa','close'=>$B.'/financeiro.php?tab=desp','size'=>'sm',
    'form'=>['action'=>$B.'/acoes/financeiro.php']]);
  echo '<input type="hidden" name="op" value="save">';
  if ($eexp) echo '<input type="hidden" name="id" value="'.(int)$eexp['id'].'">';
?>
  <div class="fk-toggle2">
    <label class="fk-tg<?= $k==='recorrente'?' on':'' ?>"><input type="radio" name="tipo" value="recorrente" <?= $k==='recorrente'?'checked':'' ?> onchange="fkExpType()">Recorrente (mensal)</label>
    <label class="fk-tg<?= $k==='pontual'?' on':'' ?>"><input type="radio" name="tipo" value="pontual" <?= $k==='pontual'?'checked':'' ?> onchange="fkExpType()">Pontual</label>
  </div>
  <label class="fk-field">Descrição<input name="desc" value="<?= h($eexp['descricao']??'') ?>" placeholder="Ex.: Aluguel do galpão"></label>
  <label class="fk-field">Categoria
    <select name="categoria"><?php foreach ($CATS as $c): ?><option <?= ($eexp['categoria']??'Estrutura')===$c?'selected':'' ?>><?= h($c) ?></option><?php endforeach; ?></select>
  </label>
  <div class="fk-two-min">
    <label class="fk-field fk-flex1">Valor (R$)<input type="number" min="0" step="0.01" name="amount" value="<?= h((string)($eexp['valor']??'')) ?>"></label>
    <label class="fk-field fk-flex1" id="fk-exp-rec" <?= $k==='recorrente'?'':'hidden' ?>>Dia do vencimento<input type="number" min="1" max="31" name="day" value="<?= h((string)($eexp['dia_vencimento']??5)) ?>"></label>
    <label class="fk-field fk-flex1" id="fk-exp-pon" <?= $k==='pontual'?'':'hidden' ?>>Data<input type="date" name="date" value="<?= h($eexp['data']??date('Y-m-d')) ?>"></label>
  </div>
<?php
  $foot = '<div class="fk-foot-btns"><a href="'.$B.'/financeiro.php?tab=desp" class="fk-btn fk-btn-ghost fk-flex1">Cancelar</a>'
    .'<button class="fk-btn fk-btn-dark fk-flex1">Salvar despesa</button></div>';
  fk_modal_close($foot);
endif;
layout_end();
?>
<script>
function fkExpType(){
  var rec=document.querySelector('[name=tipo][value=recorrente]').checked;
  document.getElementById('fk-exp-rec').hidden=!rec;
  document.getElementById('fk-exp-pon').hidden=rec;
  document.querySelectorAll('.fk-toggle2 .fk-tg').forEach(function(l){l.classList.toggle('on',l.querySelector('input').checked);});
}
</script>
