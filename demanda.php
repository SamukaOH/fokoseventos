<?php
require __DIR__ . '/config.php';
require __DIR__ . '/inc/helpers.php';
require __DIR__ . '/inc/auth.php';
require __DIR__ . '/inc/layout.php';

$me = require_staff();
$pdo = db();
$B = base_url();

$id = (int)($_GET['id'] ?? 0);
$types   = load_types($pdo);
$users   = $pdo->query('SELECT id, nome FROM usuarios')->fetchAll();
$demands = load_demands($pdo);
$d = null; foreach ($demands as $row) if ((int)$row['id'] === $id) { $d = $row; break; }
if (!$d) { http_response_code(404); layout_start($me,'demandas','Demanda'); echo '<div class="fk-card"><div class="fk-empty">Demanda não encontrada.</div></div>'; layout_end(); exit; }

$st = $STATUS[$d['status']];
$dg = preg_replace('/\D/', '', (string)$d['phone']);
$addr = urlencode((string)$d['address']);
$itemsTotal = 0.0;
foreach ($d['items'] as $it) $itemsTotal += item_total($it);

layout_start($me, 'demandas', 'Demanda ' . $d['code']);
?>
<div class="fk-detail">
  <div class="fk-detail-head">
    <a href="<?= $B ?>/demandas.php" class="fk-back">← Demandas</a>
    <div class="fk-detail-actions">
      <a href="<?= $B ?>/demanda_form.php?id=<?= $d['id'] ?>" class="fk-btn fk-btn-ghost fk-btn-sm">Editar</a>
      <form method="post" action="<?= $B ?>/acoes/demandas.php" onsubmit="return confirm('Excluir a demanda <?= h($d['code']) ?>? As letras reservadas voltam ao estoque.')">
        <input type="hidden" name="op" value="delete"><input type="hidden" name="id" value="<?= $d['id'] ?>">
        <button class="fk-btn fk-btn-danger fk-btn-sm">Excluir</button>
      </form>
    </div>
  </div>

  <div class="fk-card">
    <div class="fk-detail-title">
      <div>
        <div class="fk-h2"><?= h($d['event'] ?: 'Demanda') ?></div>
        <div class="fk-td-sub"><?= h($d['code']) ?> · <?= h($d['client'] ?: 'Sem cliente') ?></div>
      </div>
      <form method="post" action="<?= $B ?>/acoes/demandas.php" class="fk-status-select">
        <input type="hidden" name="op" value="status"><input type="hidden" name="id" value="<?= $d['id'] ?>">
        <input type="hidden" name="_back" value="<?= h($_SERVER['REQUEST_URI']) ?>">
        <select name="status" onchange="this.form.submit()" style="background:<?= $st['bg'] ?>;color:<?= $st['fg'] ?>">
          <?php foreach ($STATUS_ORDER as $k): ?>
            <option value="<?= $k ?>" <?= $k === $d['status'] ? 'selected' : '' ?>><?= h($STATUS[$k]['label']) ?></option>
          <?php endforeach; ?>
        </select>
      </form>
    </div>

    <div class="fk-detail-grid">
      <div class="fk-detail-col">
        <div class="fk-sub-head">Letreiros</div>
        <?php foreach ($d['items'] as $it):
          $t = type_by_id($types, $it['typeId']); $cnt = count(word_chars($it['word'])); ?>
          <div class="fk-item-line">
            <div><div class="fk-word-big"><?= h($it['word']) ?></div><div class="fk-td-sub"><?= h(type_label($t)) ?> · <?= $cnt ?> peças × <?= brl($it['unit']) ?></div></div>
            <div class="fk-mono"><?= brl(item_total($it)) ?></div>
          </div>
        <?php endforeach; ?>
        <div class="fk-item-line fk-sum"><div>Subtotal letreiros</div><div class="fk-mono"><?= brl($itemsTotal) ?></div></div>
        <div class="fk-item-line"><div>Frete</div><div class="fk-mono"><?= brl($d['freight']) ?></div></div>
        <div class="fk-item-line fk-total"><div>Total</div><div class="fk-mono"><?= brl($itemsTotal + $d['freight']) ?></div></div>
      </div>

      <div class="fk-detail-col">
        <div class="fk-sub-head">Logística</div>
        <div class="fk-kv"><span>Entrega</span><b><?= h(when_($d['dDate'],$d['dTime'])) ?></b></div>
        <div class="fk-kv"><span>Motorista entrega</span><b><?= h(user_name($users,$d['dDriver']) ?: 'Sem motorista') ?></b></div>
        <div class="fk-kv"><span>Retirada</span><b><?= h(when_($d['pDate'],$d['pTime'])) ?></b></div>
        <div class="fk-kv"><span>Motorista retirada</span><b><?= h(user_name($users,$d['pDriver']) ?: 'Sem motorista') ?></b></div>

        <div class="fk-sub-head" style="margin-top:18px">Contato</div>
        <div class="fk-kv"><span>Responsável</span><b><?= h($d['contact'] ?: $d['client'] ?: '—') ?></b></div>
        <div class="fk-kv"><span>Telefone</span><b><?= h($d['phone'] ?: '—') ?></b></div>
        <div class="fk-kv fk-kv-addr"><span>Endereço</span><b><?= h($d['address'] ?: 'Não informado') ?></b></div>
        <?php if ($d['notes']): ?><div class="fk-note"><?= h($d['notes']) ?></div><?php endif; ?>
        <div class="fk-ext-links">
          <?php if ($d['address']): ?>
            <a href="https://waze.com/ul?q=<?= $addr ?>&navigate=yes" target="_blank" class="fk-btn fk-btn-ghost fk-btn-sm">Waze</a>
            <a href="https://www.google.com/maps/search/?api=1&query=<?= $addr ?>" target="_blank" class="fk-btn fk-btn-ghost fk-btn-sm">Maps</a>
          <?php endif; ?>
          <?php if ($dg): ?>
            <a href="https://wa.me/<?= strlen($dg) <= 11 ? '55'.$dg : $dg ?>" target="_blank" class="fk-btn fk-btn-ghost fk-btn-sm">WhatsApp</a>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>
</div>
<?php layout_end(); ?>
