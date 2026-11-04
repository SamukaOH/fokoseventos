<?php
require __DIR__ . '/config.php';
require __DIR__ . '/inc/helpers.php';
require __DIR__ . '/inc/auth.php';
require __DIR__ . '/inc/layout.php';
require __DIR__ . '/inc/modal.php';

$me = require_staff();
$pdo = db();
$B = base_url();

$types   = load_types($pdo);
$demands = load_demands($pdo);
$inUse   = in_use_map($demands);

$tid = (int)($_GET['t'] ?? $_GET['edittype'] ?? ($types[0]['id'] ?? 0));
$t = type_by_id($types, $tid) ?: ($types[0] ?? null);
$edit = isset($_GET['edit']);

layout_start($me, 'estoque', 'Estoque de letras');
?>
<div class="fk-stk-top">
  <?php if ($types): ?>
    <select class="fk-stk-select" onchange="location.href='<?= $B ?>/estoque.php?t='+this.value">
      <?php foreach ($types as $x):
        $p = 0; foreach (type_keys($x) as $k) $p += $x['qty'][$k] ?? 0; ?>
        <option value="<?= $x['id'] ?>" <?= $t && (int)$x['id']===(int)$t['id']?'selected':'' ?>><?= h($x['name']) ?> · <?= h($x['size']) ?> · <?= $p ?> peças</option>
      <?php endforeach; ?>
    </select>
  <?php endif; ?>
  <a href="<?= $B ?>/estoque.php?newtype=1<?= $t?'&t='.$t['id']:'' ?>" class="fk-btn fk-btn-dark fk-stk-newbtn">+ Novo tipo</a>
</div>

<?php if (!$t): ?>
  <div class="fk-card"><div class="fk-empty">Nenhum tipo de letra cadastrado. Crie o primeiro acima.</div></div>
<?php else:
  $used = $inUse[$t['id']] ?? [];
  $pieces = 0; foreach (type_keys($t) as $k) $pieces += $t['qty'][$k] ?? 0;
  $uTot = array_sum($used);
  $facts = [['Peças',$pieces],['Em uso',$uTot],['Livres',$pieces-$uTot],['Custo',brl($t['cost'])],['Venda',brl($t['sale'])],['Locação/letra',brl($t['rent'])]];
  $activeUse = (bool)array_filter($demands, fn($d) => $d['status'] !== 'concluido' && array_filter($d['items'], fn($it) => (int)$it['typeId'] === (int)$t['id']));
?>
  <div class="fk-card">
    <div class="fk-stk-head">
      <div class="fk-h2"><?= h($t['name']) ?> <span class="fk-td-sub"><?= h($t['size']) ?></span></div>
      <div class="fk-menu" data-menu>
        <button type="button" class="fk-menu-trigger fk-btn fk-btn-ghost fk-btn-sm" onclick="fkMenu(this,event)">Ações
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 9l6 6 6-6"></path></svg>
        </button>
        <div class="fk-menu-pop">
          <a href="<?= $B ?>/estoque.php?t=<?= $t['id'] ?><?= $edit ? '' : '&edit=1' ?>" class="fk-btn <?= $edit ? 'fk-btn-ok' : 'fk-btn-dark' ?> fk-btn-sm fk-menu-item"><?= $edit ? 'Concluir edição' : 'Editar quantidades' ?></a>
          <a href="<?= $B ?>/estoque.php?edittype=<?= $t['id'] ?>" class="fk-btn fk-btn-ghost fk-btn-sm fk-menu-item">Editar tipo</a>
          <form method="post" action="<?= $B ?>/acoes/estoque.php" onsubmit="return <?= $activeUse ? 'false' : "confirm('Excluir este tipo e todas as quantidades?')" ?>">
            <input type="hidden" name="op" value="tipo_delete"><input type="hidden" name="id" value="<?= $t['id'] ?>">
            <button class="fk-btn fk-btn-danger fk-btn-sm fk-menu-item" <?= $activeUse ? 'disabled title="Tipo em uso em demandas ativas"' : '' ?>>Excluir tipo</button>
          </form>
        </div>
      </div>
    </div>

    <div class="fk-facts">
      <?php foreach ($facts as [$l,$v]): ?><div class="fk-fact"><div class="fk-fact-v"><?= $v ?></div><div class="fk-fact-l"><?= h($l) ?></div></div><?php endforeach; ?>
    </div>

    <form id="fk-qty-form" data-tipo="<?= $t['id'] ?>" onsubmit="return false">
      <input type="hidden" name="op" value="qty_bulk"><input type="hidden" name="tipo_id" value="<?= $t['id'] ?>">
      <?php
      $sections = [['Letras', LETTERS, false], ['Números', DIGITS, false], ['Símbolos', $t['symbols'] ?? [], true]];
      foreach ($sections as [$title, $chars, $isSym]): ?>
        <div class="fk-stk-section">
          <div class="fk-section-head">
            <span><?= $title ?></span>
            <?php if ($isSym && $edit): ?><button type="button" class="fk-btn fk-btn-ghost fk-btn-sm" onclick="var b=document.getElementById('fk-addsym');b.hidden=!b.hidden;if(!b.hidden)b.querySelector('input').focus();">+ Símbolo</button><?php endif; ?>
          </div>
          <?php if ($isSym): ?>
            <?php if ($edit): ?>
              <div class="fk-addsym-inline" id="fk-addsym" hidden>
                <div class="fk-presets">
                  <?php foreach (PRESETS as $p): ?>
                    <button type="button" class="fk-preset" onclick="document.getElementById('fk-sym-char').value=this.textContent.trim()"><?= h($p) ?></button>
                  <?php endforeach; ?>
                </div>
                <div class="fk-add-sym-row">
                  <input id="fk-sym-char" class="fk-field" maxlength="8" placeholder="símbolo">
                  <input id="fk-sym-qty" type="number" min="0" class="fk-field fk-field-sm" value="4" placeholder="qtd">
                  <button type="button" class="fk-btn fk-btn-dark fk-btn-sm" onclick="fkAddSym()">Adicionar</button>
                </div>
              </div>
            <?php endif; ?>
            <div class="fk-char-grid" id="fk-sym-grid">
              <?php if (!$chars): ?><div class="fk-empty-sm" id="fk-sym-empty">Nenhum símbolo cadastrado neste tipo.</div><?php endif; ?>
              <?php foreach ($chars as $c):
                $qty = $t['qty'][$c] ?? 0; $u = $used[$c] ?? 0; $free = $qty - $u;
                $freeFg = $free < 0 ? '#C8412E' : ($free === 0 ? ($qty ? '#C8412E' : '#9C9A94') : '#17694F');
                $pct = $qty ? min(100, $u/$qty*100) : 0; ?>
                <div class="fk-char-cell<?= $qty === 0 ? ' zero' : '' ?><?= $free < 0 ? ' neg' : '' ?>">
                  <div class="fk-char-top">
                    <span class="fk-char-sym"><?= h($c) ?></span>
                    <?php if ($edit): ?>
                      <button type="button" class="fk-char-rm" title="Remover símbolo" data-char="<?= h($c) ?>" <?= $u ? 'disabled' : '' ?> onclick="fkDelSym(this)">✕</button>
                    <?php endif; ?>
                  </div>
                  <?php if ($edit): ?>
                    <input type="number" min="0" name="qty[<?= h($c) ?>]" value="<?= $qty ?>" class="fk-char-input">
                  <?php else: ?>
                    <div class="fk-char-qty"><?= $qty ?></div>
                  <?php endif; ?>
                  <div class="fk-char-bar"><span style="width:<?= $pct ?>%"></span></div>
                  <div class="fk-char-free" style="color:<?= $freeFg ?>"><?= $free ?> livre<?= abs($free)===1?'':'s' ?></div>
                </div>
              <?php endforeach; ?>
            </div>
          <?php else: ?>
            <div class="fk-char-grid">
              <?php foreach ($chars as $c):
                $qty = $t['qty'][$c] ?? 0; $u = $used[$c] ?? 0; $free = $qty - $u;
                $freeFg = $free < 0 ? '#C8412E' : ($free === 0 ? ($qty ? '#C8412E' : '#9C9A94') : '#17694F');
                $pct = $qty ? min(100, $u/$qty*100) : 0; ?>
                <div class="fk-char-cell<?= $qty === 0 ? ' zero' : '' ?><?= $free < 0 ? ' neg' : '' ?>">
                  <div class="fk-char-top"><span class="fk-char-sym"><?= h($c) ?></span></div>
                  <?php if ($edit): ?>
                    <input type="number" min="0" name="qty[<?= h($c) ?>]" value="<?= $qty ?>" class="fk-char-input">
                  <?php else: ?>
                    <div class="fk-char-qty"><?= $qty ?></div>
                  <?php endif; ?>
                  <div class="fk-char-bar"><span style="width:<?= $pct ?>%"></span></div>
                  <div class="fk-char-free" style="color:<?= $freeFg ?>"><?= $free ?> livre<?= abs($free)===1?'':'s' ?></div>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
      <?php if ($edit): ?><div class="fk-form-foot"><button type="button" class="fk-btn fk-btn-dark" onclick="fkSaveQty()">Salvar quantidades</button></div><?php endif; ?>
    </form>
  </div>
<?php endif; ?>

<?php
/* ===================== MODAL · TIPO (novo/editar) ===================== */
$etype = null;
if (isset($_GET['edittype'])) { $etype = type_by_id($types, (int)$_GET['edittype']); }
if (isset($_GET['newtype']) || $etype):
  fk_modal_open(['title'=>$etype?'Editar tipo de letra':'Novo tipo de letra','close'=>$B.'/estoque.php'.($t?'?t='.$t['id']:''),'size'=>'sm',
    'form'=>['action'=>$B.'/acoes/estoque.php']]);
  echo '<input type="hidden" name="op" value="tipo_save">';
  if ($etype) echo '<input type="hidden" name="id" value="'.(int)$etype['id'].'">';
?>
  <label class="fk-field">Modelo da letra<input name="name" value="<?= h($etype['name']??'') ?>" list="sug-name" placeholder="Ex.: Caixa fechada"></label>
  <datalist id="sug-name"><?php foreach ($TYPE_SUG as $s): ?><option value="<?= h($s) ?>"><?php endforeach; ?></datalist>
  <label class="fk-field">Tamanho (altura)<input name="size" value="<?= h($etype['size']??'') ?>" list="sug-size" placeholder="Ex.: 1,00 m"></label>
  <datalist id="sug-size"><?php foreach ($SIZE_SUG as $s): ?><option value="<?= h($s) ?>"><?php endforeach; ?></datalist>
  <div class="fk-grid-auto">
    <label class="fk-field">Custo por peça (R$)<input type="number" min="0" step="0.01" name="cost" value="<?= h((string)($etype['cost']??'')) ?>"></label>
    <label class="fk-field">Venda por peça (R$)<input type="number" min="0" step="0.01" name="sale" value="<?= h((string)($etype['sale']??'')) ?>"></label>
    <label class="fk-field">Locação por letra (R$)<input type="number" min="0" step="0.01" name="rent" value="<?= h((string)($etype['rent']??'')) ?>"></label>
  </div>
<?php
  $foot = '<div class="fk-foot-btns"><a href="'.$B.'/estoque.php'.($t?'?t='.$t['id']:'').'" class="fk-btn fk-btn-ghost fk-flex1">Cancelar</a>'
    .'<button class="fk-btn fk-btn-dark fk-flex1">'.($etype?'Salvar':'Criar tipo').'</button></div>';
  fk_modal_close($foot);
endif;

/* ===================== MODAL · SÍMBOLO ===================== */
if (isset($_GET['addsym']) && $t):
  $presets = array_values(array_filter(PRESETS, fn($c)=>!array_key_exists($c, $t['qty'])));
  fk_modal_open(['title'=>'Adicionar símbolo · '.type_label($t),'close'=>$B.'/estoque.php?t='.$t['id'].'&edit=1','size'=>'sm',
    'form'=>['action'=>$B.'/acoes/estoque.php']]);
  echo '<input type="hidden" name="op" value="add_sym"><input type="hidden" name="tipo_id" value="'.$t['id'].'">';
?>
  <span class="fk-mut" style="font-size:13px">Escolha um formato comum ou digite/cole qualquer símbolo.</span>
  <div class="fk-sym-presets">
    <?php foreach ($presets as $p): ?>
      <button type="button" class="fk-sym-preset" onclick="var f=this.closest('form');f.sym_char.value=this.textContent.trim();f.sym_qty.focus();"><?= h($p) ?></button>
    <?php endforeach; ?>
  </div>
  <div class="fk-two-min">
    <label class="fk-field fk-flex1">Símbolo<input name="sym_char" maxlength="8" class="fk-sym-big"></label>
    <label class="fk-field fk-flex1">Quantidade<input type="number" min="0" name="sym_qty" value="4" class="fk-sym-big"></label>
  </div>
<?php
  $foot = '<div class="fk-foot-btns"><a href="'.$B.'/estoque.php?t='.$t['id'].'&edit=1" class="fk-btn fk-btn-ghost fk-flex1">Cancelar</a>'
    .'<button class="fk-btn fk-btn-dark fk-flex1">Adicionar</button></div>';
  fk_modal_close($foot);
endif;
layout_end();
