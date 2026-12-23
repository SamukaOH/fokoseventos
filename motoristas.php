<?php
require __DIR__ . '/config.php';
require __DIR__ . '/inc/helpers.php';
require __DIR__ . '/inc/auth.php';
require __DIR__ . '/inc/layout.php';
require __DIR__ . '/inc/modal.php';

$me  = require_staff();
$pdo = db();
$B   = base_url();

$motoristas = $pdo->query("SELECT * FROM usuarios WHERE papel='motorista' ORDER BY nome")->fetchAll();
$demands    = load_demands($pdo);

/* carga de trabalho por motorista (entregas + retiradas ainda não concluídas) */
$carga = [];
foreach ($demands as $d) {
  if ($d['status'] === 'concluido') continue;
  foreach ([$d['dDriver'], $d['pDriver']] as $m) {
    if (!$m) continue;
    $carga[$m]['n'] = ($carga[$m]['n'] ?? 0) + 1;
    $prox = $carga[$m]['prox'] ?? null;
    if ($d['dDate'] && (!$prox || $d['dDate'] < $prox)) $carga[$m]['prox'] = $d['dDate'];
  }
}

$ed = null; $isForm = isset($_GET['novo']) || isset($_GET['edit']);
if (isset($_GET['edit'])) {
  foreach ($motoristas as $u) if ((int)$u['id'] === (int)$_GET['edit']) { $ed = $u; break; }
}

layout_start($me, 'motoristas', 'Motoristas');
?>
<div class="fk-toolbar">
  <span class="fk-mut"><?= count($motoristas) ?> <?= count($motoristas)===1?'motorista cadastrado':'motoristas cadastrados' ?></span>
  <?php if (is_admin($me)): ?><a href="<?= $B ?>/motoristas.php?novo=1" class="fk-btn fk-btn-dark fk-btn-sm">+ Novo motorista</a><?php endif; ?>
</div>

<?php if (!$motoristas): ?>
  <div class="fk-card"><div class="fk-empty">Nenhum motorista cadastrado. Cadastre para poder atribuir entregas e retiradas.</div></div>
<?php else: ?>
  <div class="fk-drv-grid">
    <?php foreach ($motoristas as $u): $c = $carga[(int)$u['id']] ?? ['n'=>0,'prox'=>null]; ?>
      <div class="fk-card fk-mot-card">
        <div class="fk-mot-head">
          <span class="fk-avatar fk-avatar-lg fk-avatar-y"><?= h(initials($u['nome'])) ?></span>
          <div class="fk-mot-id">
            <span class="fk-strong" style="font-size:1rem"><?= h($u['nome']) ?></span>
            <span class="fk-td-sub"><?= h($u['email']) ?></span>
            <span class="fk-td-sub fk-mono"><?= h($u['telefone'] ?: 'sem telefone') ?></span>
          </div>
          <?php if (is_admin($me)): ?>
            <a class="fk-icon-btn" href="<?= $B ?>/motoristas.php?edit=<?= (int)$u['id'] ?>" title="Editar">✎</a>
          <?php endif; ?>
        </div>

        <div class="fk-mot-grid">
          <div class="fk-pill-box"><span class="fk-kcap2">Veículo</span>
            <b><?= h($u['veiculo_modelo'] ?: '—') ?></b>
            <span class="fk-mut"><?= h(trim(($u['veiculo_tipo'] ?: '') . ' ' . ($u['veiculo_cor'] ? '· '.$u['veiculo_cor'] : ''))) ?: '—' ?></span>
          </div>
          <div class="fk-pill-box"><span class="fk-kcap2">Placa</span>
            <b class="fk-mono"><?= h($u['veiculo_placa'] ?: '—') ?></b>
            <span class="fk-mut">CNH <?= h($u['cnh_categoria'] ?: '—') ?></span>
          </div>
          <div class="fk-pill-box"><span class="fk-kcap2">Em aberto</span>
            <b><?= (int)$c['n'] ?> <?= (int)$c['n']===1?'tarefa':'tarefas' ?></b>
            <span class="fk-mut"><?= $c['prox'] ? 'próxima ' . h(fd($c['prox'])) : 'nada agendado' ?></span>
          </div>
        </div>

        <div class="fk-ext-links">
          <a class="fk-btn fk-btn-ghost fk-btn-sm" href="<?= $B ?>/demandas.php?q=<?= urlencode($u['nome']) ?>&f=todas">Ver demandas</a>
          <?php $dg = preg_replace('/\D/', '', (string)$u['telefone']); if ($dg): ?>
            <a class="fk-btn fk-btn-ghost fk-btn-sm" target="_blank" rel="noopener"
               href="https://wa.me/<?= strlen($dg) <= 11 ? '55'.$dg : $dg ?>">WhatsApp</a>
          <?php endif; ?>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<?php
/* ===================== MODAL · MOTORISTA ===================== */
if ($isForm && is_admin($me)):
  fk_modal_open([
    'title' => $ed ? 'Editar motorista' : 'Novo motorista',
    'sub'   => 'O motorista entra pelo app em /motorista/login.php',
    'close' => $B.'/motoristas.php', 'size' => 'md', 'sheet' => true,
    'form'  => ['action' => $B.'/acoes/usuarios.php'],
  ]);
  echo '<input type="hidden" name="op" value="save"><input type="hidden" name="papel" value="motorista">';
  echo '<input type="hidden" name="_back" value="' . h($B.'/motoristas.php') . '">';
  if ($ed) echo '<input type="hidden" name="id" value="'.(int)$ed['id'].'">';
?>
  <div class="fk-grid-auto">
    <label class="fk-field">Nome completo<input name="name" value="<?= h($ed['nome'] ?? '') ?>"></label>
    <label class="fk-field">Telefone<input name="phone" data-mask="tel" value="<?= h($ed['telefone'] ?? '') ?>" placeholder="(11) 90000-0000"></label>
    <label class="fk-field fk-col-2">E-mail (usado para entrar)<input type="email" name="email" value="<?= h($ed['email'] ?? '') ?>"></label>
    <label class="fk-field">Senha<input type="password" name="pass" placeholder="<?= $ed ? 'deixe em branco p/ manter' : 'mín. 6 caracteres' ?>"></label>
    <label class="fk-field">Confirmar senha<input type="password" name="pass2"></label>
  </div>
  <div class="fk-kcap">Veículo</div>
  <div class="fk-grid-auto">
    <label class="fk-field">Tipo
      <select name="vKind"><?php foreach ($KINDS as $k): ?><option <?= ($ed['veiculo_tipo'] ?? 'Utilitário')===$k?'selected':'' ?>><?= h($k) ?></option><?php endforeach; ?></select>
    </label>
    <label class="fk-field">Modelo<input name="vModel" value="<?= h($ed['veiculo_modelo'] ?? '') ?>" placeholder="Ex.: Fiat Fiorino"></label>
    <label class="fk-field">Placa<input name="vPlate" value="<?= h($ed['veiculo_placa'] ?? '') ?>" class="fk-upper" oninput="this.value=this.value.toUpperCase()"></label>
    <label class="fk-field">Cor<input name="vColor" value="<?= h($ed['veiculo_cor'] ?? '') ?>"></label>
    <label class="fk-field">Nº da CNH<input name="vCnh" value="<?= h($ed['cnh_numero'] ?? '') ?>" inputmode="numeric"></label>
    <label class="fk-field">Categoria da CNH
      <select name="vCat"><?php foreach (['A','B','AB','C','D','E'] as $c): ?><option <?= ($ed['cnh_categoria'] ?? 'B')===$c?'selected':'' ?>><?= $c ?></option><?php endforeach; ?></select>
    </label>
  </div>
<?php
  $foot = '<div class="fk-foot-btns"><a href="'.$B.'/motoristas.php" class="fk-btn fk-btn-ghost fk-flex1">Cancelar</a>'
        . '<button class="fk-btn fk-btn-dark fk-flex1">'.($ed ? 'Salvar alterações' : 'Cadastrar motorista').'</button></div>';
  fk_modal_close($foot);
endif;
layout_end();
