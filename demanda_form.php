<?php
require __DIR__ . '/config.php';
require __DIR__ . '/inc/helpers.php';
require __DIR__ . '/inc/auth.php';
require __DIR__ . '/inc/layout.php';

$me = require_staff();
$pdo = db();
$B = base_url();

$types   = load_types($pdo);
$drivers = $pdo->query("SELECT id, nome, veiculo_modelo FROM usuarios WHERE papel='motorista' ORDER BY nome")->fetchAll();
$allDemands = load_demands($pdo);

$id = (int)($_GET['id'] ?? ($_POST['id'] ?? 0));
$editing = $id > 0;

/* valores default (novo) ou carregados (editar) */
$firstType = $types[0]['id'] ?? '';
$firstRent = $types[0]['rent'] ?? 0;
$d = [
  'client'=>'','event'=>'','contact'=>'','phone'=>'','address'=>'','notes'=>'',
  'items'=>[['typeId'=>$firstType,'word'=>'','unit'=>$firstRent]],
  'freight'=>'','dDate'=>date('Y-m-d'),'dTime'=>'14:00','pDate'=>'','pTime'=>'10:00',
  'dDriver'=>'','pDriver'=>'','status'=>'pendente',
];
if ($editing && $_SERVER['REQUEST_METHOD'] !== 'POST') {
  foreach ($allDemands as $row) if ((int)$row['id'] === $id) { $d = $row; break; }
}

$err = '';

/* ---------- POST: salvar ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $d['client']  = trim((string)($_POST['client'] ?? ''));
  $d['event']   = trim((string)($_POST['event'] ?? ''));
  $d['contact'] = trim((string)($_POST['contact'] ?? ''));
  $d['phone']   = mask_phone($_POST['phone'] ?? '');
  $d['address'] = trim((string)($_POST['address'] ?? ''));
  $d['notes']   = trim((string)($_POST['notes'] ?? ''));
  $d['freight'] = (float)str_replace(',', '.', (string)($_POST['freight'] ?? 0));
  $d['dDate']   = $_POST['dDate'] ?: null;
  $d['dTime']   = $_POST['dTime'] ?: null;
  $d['pDate']   = $_POST['pDate'] ?: null;
  $d['pTime']   = $_POST['pTime'] ?: null;
  $d['dDriver'] = $_POST['dDriver'] !== '' ? (int)$_POST['dDriver'] : null;
  $d['pDriver'] = $_POST['pDriver'] !== '' ? (int)$_POST['pDriver'] : null;
  $d['status']  = in_array($_POST['status'] ?? '', $STATUS_ORDER, true) ? $_POST['status'] : 'pendente';

  $items = [];
  $tids = $_POST['tipo_id'] ?? []; $wds = $_POST['palavra'] ?? []; $uns = $_POST['valor_letra'] ?? [];
  for ($i = 0; $i < count($tids); $i++) {
    $w = strtoupper(trim((string)($wds[$i] ?? '')));
    if ($tids[$i] === '' && $w === '') continue;
    $items[] = ['typeId' => $tids[$i] !== '' ? (int)$tids[$i] : null, 'word' => $w, 'unit' => (float)str_replace(',', '.', (string)($uns[$i] ?? 0))];
  }
  if (!$items) $items[] = ['typeId'=>$firstType?:null,'word'=>'','unit'=>$firstRent];
  $d['items'] = $items;

  /* validação */
  if ($d['client'] === '') $err = 'Informe o nome do cliente.';
  elseif ($d['event'] === '') $err = 'Informe o nome do evento.';
  elseif (array_filter($items, fn($it) => !$it['typeId'])) $err = 'Selecione o tipo de letra em todos os letreiros.';
  elseif (array_filter($items, fn($it) => !count(word_chars($it['word'])))) $err = 'Preencha a palavra de todos os letreiros.';
  elseif (!$d['dDate']) $err = 'Informe a data de entrega.';
  elseif ($d['pDate'] && $d['pDate'] < $d['dDate']) $err = 'A retirada não pode ser antes da entrega.';

  $missing = [];
  if (!$err && $d['status'] !== 'concluido') {
    $missing = missing_items($types, $allDemands, $items, $editing ? $id : null);
    if ($missing) $err = 'Estoque insuficiente. Ajuste as palavras ou o estoque.';
  }

  if (!$err) {
    try {
      $pdo->beginTransaction();
      /* re-checa dentro da transação (concorrência) */
      if ($d['status'] !== 'concluido') {
        $fresh = load_demands($pdo);
        $m2 = missing_items(load_types($pdo), $fresh, $items, $editing ? $id : null);
        if ($m2) { $pdo->rollBack(); throw new RuntimeException('estoque'); }
      }
      $itemsTotal = 0.0;
      foreach ($items as $it) $itemsTotal += item_total($it);
      $total = $itemsTotal + $d['freight'];

      if ($editing) {
        $pdo->prepare('UPDATE demandas SET cliente=?,evento=?,responsavel=?,telefone=?,endereco=?,observacoes=?,frete=?,data_entrega=?,hora_entrega=?,data_retirada=?,hora_retirada=?,motorista_entrega_id=?,motorista_retirada_id=?,status=?,valor_total=? WHERE id=?')
            ->execute([$d['client'],$d['event'],$d['contact'],$d['phone'],$d['address'],$d['notes'],$d['freight'],$d['dDate'],$d['dTime'],$d['pDate'],$d['pTime'],$d['dDriver'],$d['pDriver'],$d['status'],$total,$id]);
        $pdo->prepare('DELETE FROM demanda_itens WHERE demanda_id=?')->execute([$id]);
        $did = $id;
      } else {
        $max = 1000;
        foreach ($pdo->query('SELECT codigo FROM demandas')->fetchAll(PDO::FETCH_COLUMN) as $cod) {
          $num = (int)preg_replace('/\D/', '', (string)$cod);
          if ($num > $max) $max = $num;
        }
        $code = '#' . ($max + 1);
        $pdo->prepare('INSERT INTO demandas (codigo,cliente,evento,responsavel,telefone,endereco,observacoes,frete,data_entrega,hora_entrega,data_retirada,hora_retirada,motorista_entrega_id,motorista_retirada_id,status,valor_total) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
            ->execute([$code,$d['client'],$d['event'],$d['contact'],$d['phone'],$d['address'],$d['notes'],$d['freight'],$d['dDate'],$d['dTime'],$d['pDate'],$d['pTime'],$d['dDriver'],$d['pDriver'],$d['status'],$total]);
        $did = (int)$pdo->lastInsertId();
      }
      $insItem = $pdo->prepare('INSERT INTO demanda_itens (demanda_id,tipo_id,palavra,valor_letra,qtd_pecas,subtotal) VALUES (?,?,?,?,?,?)');
      foreach ($items as $it) {
        $cnt = count(word_chars($it['word']));
        $insItem->execute([$did, $it['typeId'], $it['word'], $it['unit'], $cnt, $cnt * $it['unit']]);
      }
      $pdo->commit();
      flash($editing ? 'Demanda atualizada' : 'Demanda criada · letras reservadas no estoque');
      redirect($B . '/demanda.php?id=' . $did);
    } catch (Throwable $e) {
      if ($pdo->inTransaction()) $pdo->rollBack();
      $err = 'Estoque insuficiente no momento de salvar. Revise as palavras.';
    }
  }
}

layout_start($me, 'demandas', $editing ? 'Editar demanda' : 'Nova demanda');
?>
<div class="fk-detail">
  <div class="fk-detail-head">
    <a href="<?= $editing ? $B.'/demanda.php?id='.$id : $B.'/demandas.php' ?>" class="fk-back">← Cancelar</a>
  </div>
  <?php if ($err): ?><div class="fk-alert"><?= h($err) ?></div><?php endif; ?>
  <?php if (!empty($missing)): ?>
    <div class="fk-card fk-miss">
      <div class="fk-sub-head">Faltando no estoque</div>
      <?php foreach ($missing as $m): ?>
        <div class="fk-miss-row"><b><?= h($m['type']) ?>:</b>
          <?php foreach ($m['list'] as $l): ?><span class="fk-miss-chip"><?= h($l['ch']) ?> · <?= h($l['txt']) ?></span><?php endforeach; ?>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <form method="post" class="fk-form" id="fk-demand-form">
    <?php if ($editing): ?><input type="hidden" name="id" value="<?= $id ?>"><?php endif; ?>

    <div class="fk-card">
      <div class="fk-sub-head">Evento</div>
      <div class="fk-form-grid">
        <label class="fk-field">Cliente <input type="text" name="client" value="<?= h($d['client']) ?>" required></label>
        <label class="fk-field">Evento <input type="text" name="event" value="<?= h($d['event']) ?>" required></label>
        <label class="fk-field">Responsável (contato) <input type="text" name="contact" value="<?= h($d['contact']) ?>"></label>
        <label class="fk-field">Telefone <input type="text" name="phone" value="<?= h($d['phone']) ?>" placeholder="(11) 90000-0000"></label>
        <label class="fk-field fk-col-2">Endereço <input type="text" name="address" value="<?= h($d['address']) ?>"></label>
        <label class="fk-field fk-col-2">Observações <textarea name="notes" rows="2"><?= h($d['notes']) ?></textarea></label>
      </div>
    </div>

    <div class="fk-card">
      <div class="fk-section-head"><span>Letreiros</span><button type="button" class="fk-btn fk-btn-ghost fk-btn-sm" onclick="fkAddItem()">+ Adicionar letreiro</button></div>
      <div id="fk-items">
        <?php foreach ($d['items'] as $i => $it): ?>
          <div class="fk-item-edit">
            <select name="tipo_id[]" class="fk-field">
              <option value="">— Tipo —</option>
              <?php foreach ($types as $t): ?>
                <option value="<?= $t['id'] ?>" data-rent="<?= $t['rent'] ?>" <?= (int)$t['id'] === (int)$it['typeId'] ? 'selected' : '' ?>><?= h(type_label($t)) ?> · <?= brl($t['rent']) ?>/letra</option>
              <?php endforeach; ?>
            </select>
            <input type="text" name="palavra[]" value="<?= h($it['word']) ?>" placeholder="PALAVRA" class="fk-field fk-upper" oninput="this.value=this.value.toUpperCase()">
            <input type="text" name="valor_letra[]" value="<?= h((string)$it['unit']) ?>" placeholder="valor/letra" class="fk-field fk-field-sm">
            <button type="button" class="fk-item-rm" onclick="fkRmItem(this)" aria-label="Remover">✕</button>
          </div>
        <?php endforeach; ?>
      </div>
    </div>

    <div class="fk-card">
      <div class="fk-sub-head">Logística</div>
      <div class="fk-form-grid">
        <label class="fk-field">Data de entrega <input type="date" name="dDate" value="<?= h($d['dDate']) ?>" required></label>
        <label class="fk-field">Hora de entrega <input type="time" name="dTime" value="<?= h($d['dTime']) ?>"></label>
        <label class="fk-field">Data de retirada <input type="date" name="pDate" value="<?= h($d['pDate']) ?>"></label>
        <label class="fk-field">Hora de retirada <input type="time" name="pTime" value="<?= h($d['pTime']) ?>"></label>
        <label class="fk-field">Motorista da entrega
          <select name="dDriver"><option value="">— Selecionar —</option>
            <?php foreach ($drivers as $dr): ?><option value="<?= $dr['id'] ?>" <?= (int)$dr['id']===(int)$d['dDriver']?'selected':'' ?>><?= h($dr['nome']) ?><?= $dr['veiculo_modelo']?' · '.h($dr['veiculo_modelo']):'' ?></option><?php endforeach; ?>
          </select>
        </label>
        <label class="fk-field">Motorista da retirada
          <select name="pDriver"><option value="">— Selecionar —</option>
            <?php foreach ($drivers as $dr): ?><option value="<?= $dr['id'] ?>" <?= (int)$dr['id']===(int)$d['pDriver']?'selected':'' ?>><?= h($dr['nome']) ?><?= $dr['veiculo_modelo']?' · '.h($dr['veiculo_modelo']):'' ?></option><?php endforeach; ?>
          </select>
        </label>
        <label class="fk-field">Frete (R$) <input type="text" name="freight" value="<?= h((string)$d['freight']) ?>" placeholder="0,00"></label>
        <label class="fk-field">Status
          <select name="status">
            <?php foreach ($STATUS_ORDER as $k): ?><option value="<?= $k ?>" <?= $k===$d['status']?'selected':'' ?>><?= h($STATUS[$k]['label']) ?></option><?php endforeach; ?>
          </select>
        </label>
      </div>
    </div>

    <div class="fk-form-foot">
      <a href="<?= $editing ? $B.'/demanda.php?id='.$id : $B.'/demandas.php' ?>" class="fk-btn fk-btn-ghost">Cancelar</a>
      <button type="submit" class="fk-btn fk-btn-dark"><?= $editing ? 'Salvar alterações' : 'Salvar demanda' ?></button>
    </div>
  </form>
</div>
<script>
function fkAddItem(){
  var box=document.getElementById('fk-items');
  var first=box.querySelector('.fk-item-edit');
  var clone=first.cloneNode(true);
  clone.querySelectorAll('input').forEach(function(i){ i.value=''; });
  var sel=clone.querySelector('select'); sel.selectedIndex=0;
  box.appendChild(clone);
}
function fkRmItem(btn){
  var box=document.getElementById('fk-items');
  if(box.querySelectorAll('.fk-item-edit').length<=1) return;
  btn.closest('.fk-item-edit').remove();
}
// ao trocar o tipo, sugere o valor de locação
document.addEventListener('change',function(e){
  if(e.target.name==='tipo_id[]'){
    var opt=e.target.options[e.target.selectedIndex];
    var rent=opt.getAttribute('data-rent');
    var row=e.target.closest('.fk-item-edit');
    var unit=row.querySelector('input[name="valor_letra[]"]');
    if(rent && (!unit.value || unit.value==='0')) unit.value=rent;
  }
});
</script>
<?php layout_end(); ?>
