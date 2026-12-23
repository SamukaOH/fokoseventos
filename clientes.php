<?php
require __DIR__ . '/config.php';
require __DIR__ . '/inc/helpers.php';
require __DIR__ . '/inc/auth.php';
require __DIR__ . '/inc/layout.php';
require __DIR__ . '/inc/modal.php';

$me  = require_staff();
$pdo = db();
$B   = base_url();

$clientes = load_clientes($pdo);
$demands  = load_demands($pdo);

/* quantas demandas e quanto já foi faturado por cliente */
$porCliente = [];
foreach ($demands as $d) {
  $k = $d['clienteId'] ?: null;
  if ($k === null) continue;
  $porCliente[$k]['n'] = ($porCliente[$k]['n'] ?? 0) + 1;
  $porCliente[$k]['v'] = ($porCliente[$k]['v'] ?? 0) + demand_total($d);
}

$q = trim((string)($_GET['q'] ?? ''));
$lista = array_values(array_filter($clientes, function ($c) use ($q) {
  if ($q === '') return true;
  $hay = mb_strtolower($c['nome'].' '.($c['razao_social'] ?? '').' '.($c['documento'] ?? '').' '.($c['cidade'] ?? ''));
  return str_contains($hay, mb_strtolower($q));
}));

/* cliente em edição / novo */
$ed = null; $isForm = isset($_GET['novo']) || isset($_GET['edit']);
if (isset($_GET['edit'])) $ed = cliente_by_id($clientes, (int)$_GET['edit']);

layout_start($me, 'clientes', 'Clientes');
?>
<div class="fk-toolbar">
  <form method="get" class="fk-search" style="max-width:420px">
    <svg viewBox="0 0 24 24" fill="none" stroke="#9aa6bd" stroke-width="1.9" stroke-linecap="round"><circle cx="11" cy="11" r="7"></circle><path d="M21 21l-4-4"></path></svg>
    <input type="text" name="q" value="<?= h($q) ?>" placeholder="Buscar por nome, CNPJ ou cidade">
  </form>
  <a href="<?= $B ?>/clientes.php?novo=1" class="fk-btn fk-btn-dark fk-btn-sm">+ Novo cliente</a>
</div>

<?php if (!$lista): ?>
  <div class="fk-card"><div class="fk-empty">
    <?= $q !== '' ? 'Nenhum cliente encontrado para essa busca.' : 'Nenhum cliente cadastrado ainda. Cadastre o primeiro para puxar os dados direto na demanda.' ?>
  </div></div>
<?php else: ?>
  <div class="fk-card fk-table-wrap">
    <table class="fk-table">
      <thead><tr><th>Cliente</th><th>CNPJ / CPF</th><th>Contato</th><th>Cidade</th><th>Demandas</th><th></th></tr></thead>
      <tbody>
        <?php foreach ($lista as $c): $st = $porCliente[(int)$c['id']] ?? ['n'=>0,'v'=>0]; ?>
          <tr>
            <td>
              <div class="fk-user-cell">
                <span class="fk-avatar fk-avatar-sm"><?= h(initials($c['nome'])) ?></span>
                <span>
                  <span class="fk-td-strong"><?= h($c['nome']) ?></span>
                  <?php if (!empty($c['razao_social'])): ?><div class="fk-td-sub"><?= h($c['razao_social']) ?></div><?php endif; ?>
                </span>
              </div>
            </td>
            <td class="fk-mono"><?= $c['documento'] ? h(mask_doc($c['documento'])) : '<span class="fk-td-sub">—</span>' ?>
              <div class="fk-td-sub"><?= $c['tipo'] === 'pf' ? 'Pessoa física' : 'Pessoa jurídica' ?></div>
            </td>
            <td><?= h($c['contato'] ?: '—') ?><div class="fk-td-sub"><?= h($c['telefone'] ?: ($c['email'] ?: '')) ?></div></td>
            <td><?= h($c['cidade'] ?: '—') ?><?= $c['uf'] ? '<div class="fk-td-sub">'.h($c['uf']).'</div>' : '' ?></td>
            <td><span class="fk-td-strong"><?= (int)$st['n'] ?></span><div class="fk-td-sub"><?= brl($st['v']) ?></div></td>
            <td class="fk-row-actions">
              <a class="fk-icon-btn" href="<?= $B ?>/demandas.php?q=<?= urlencode($c['nome']) ?>&f=todas" title="Ver demandas">⌕</a>
              <a class="fk-icon-btn" href="<?= $B ?>/clientes.php?edit=<?= (int)$c['id'] ?>" title="Editar">✎</a>
              <form method="post" action="<?= $B ?>/acoes/clientes.php" onsubmit="return confirm('Excluir <?= h($c['nome']) ?>? As demandas continuam, apenas sem o vínculo.')">
                <input type="hidden" name="op" value="delete"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                <button class="fk-icon-btn fk-icon-del" title="Excluir">✕</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif; ?>

<?php
/* ===================== MODAL · CLIENTE ===================== */
if ($isForm):
  $tipo = $ed['tipo'] ?? 'pj';
  fk_modal_open([
    'title' => $ed ? 'Editar cliente' : 'Novo cliente',
    'sub'   => $ed ? ($ed['documento'] ? mask_doc($ed['documento']) : '') : 'Os dados são reaproveitados ao criar uma demanda',
    'close' => $B.'/clientes.php', 'size' => 'md',
    'form'  => ['action' => $B.'/acoes/clientes.php'],
  ]);
  echo '<input type="hidden" name="op" value="save">';
  if ($ed) echo '<input type="hidden" name="id" value="'.(int)$ed['id'].'">';
?>
  <div class="fk-toggle2">
    <label class="fk-tg<?= $tipo==='pj'?' on':'' ?>"><input type="radio" name="tipo" value="pj" <?= $tipo==='pj'?'checked':'' ?> onchange="fkTipoCliente()">Pessoa jurídica</label>
    <label class="fk-tg<?= $tipo==='pf'?' on':'' ?>"><input type="radio" name="tipo" value="pf" <?= $tipo==='pf'?'checked':'' ?> onchange="fkTipoCliente()">Pessoa física</label>
  </div>
  <div class="fk-grid-auto">
    <label class="fk-field fk-col-2">Nome / Apelido comercial *<input name="nome" value="<?= h($ed['nome'] ?? '') ?>" placeholder="Como você chama esse cliente"></label>
    <label class="fk-field" id="fk-cli-razao" <?= $tipo==='pf'?'hidden':'' ?>>Razão social<input name="razao_social" value="<?= h($ed['razao_social'] ?? '') ?>"></label>
    <label class="fk-field"><span id="fk-cli-doclbl"><?= $tipo==='pf' ? 'CPF' : 'CNPJ' ?></span>
      <input name="documento" data-mask="doc" value="<?= h($ed['documento'] ?? '') ?>" placeholder="<?= $tipo==='pf' ? '000.000.000-00' : '00.000.000/0000-00' ?>">
    </label>
    <label class="fk-field" id="fk-cli-ie" <?= $tipo==='pf'?'hidden':'' ?>>Inscrição estadual<input name="ie" value="<?= h($ed['ie'] ?? '') ?>"></label>
    <label class="fk-field">Pessoa de contato<input name="contato" value="<?= h($ed['contato'] ?? '') ?>"></label>
    <label class="fk-field">Telefone / WhatsApp<input name="telefone" data-mask="tel" value="<?= h($ed['telefone'] ?? '') ?>" placeholder="(11) 90000-0000"></label>
    <label class="fk-field">E-mail<input type="email" name="email" value="<?= h($ed['email'] ?? '') ?>"></label>
    <label class="fk-field fk-col-2">Endereço<input name="endereco" value="<?= h($ed['endereco'] ?? '') ?>" placeholder="Rua, número, bairro"></label>
    <label class="fk-field">Cidade<input name="cidade" value="<?= h($ed['cidade'] ?? '') ?>"></label>
    <label class="fk-field">UF<input name="uf" value="<?= h($ed['uf'] ?? '') ?>" maxlength="2" class="fk-upper" oninput="this.value=this.value.toUpperCase()"></label>
    <label class="fk-field">CEP<input name="cep" data-mask="cep" value="<?= h($ed['cep'] ?? '') ?>" placeholder="00000-000"></label>
    <label class="fk-field fk-col-2">Observações<textarea name="observacoes" rows="2"><?= h($ed['observacoes'] ?? '') ?></textarea></label>
  </div>
<?php
  $foot = '<div class="fk-foot-btns"><a href="'.$B.'/clientes.php" class="fk-btn fk-btn-ghost fk-flex1">Cancelar</a>'
        . '<button class="fk-btn fk-btn-dark fk-flex1">'.($ed ? 'Salvar alterações' : 'Cadastrar cliente').'</button></div>';
  fk_modal_close($foot);
endif;
layout_end();
?>
<script>
document.addEventListener('submit', function (e) {
  var doc = e.target.querySelector && e.target.querySelector('[name=documento]');
  if (doc && !fkDocOk(doc)) {
    e.preventDefault();
    alert((fkIsPF() ? 'O CPF precisa ter 11 dígitos.' : 'O CNPJ precisa ter 14 dígitos.')
          + '\n\nComplete o número ou deixe o campo vazio.');
    doc.focus();
  }
});

function fkTipoCliente(){
  var pf = document.querySelector('[name=tipo][value=pf]').checked;
  document.getElementById('fk-cli-razao').hidden = pf;
  document.getElementById('fk-cli-ie').hidden = pf;
  document.getElementById('fk-cli-doclbl').textContent = pf ? 'CPF' : 'CNPJ';
  var doc = document.querySelector('[name=documento]');
  doc.placeholder = pf ? '000.000.000-00' : '00.000.000/0000-00';
  doc.maxLength = pf ? 14 : 18;
  fkMaskApply(doc, false);
  document.querySelectorAll('.fk-toggle2 .fk-tg').forEach(function(l){ l.classList.toggle('on', l.querySelector('input').checked); });
}
</script>
