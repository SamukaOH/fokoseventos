<?php
require __DIR__ . '/config.php';
require __DIR__ . '/inc/helpers.php';
require __DIR__ . '/inc/auth.php';
require __DIR__ . '/inc/layout.php';
require __DIR__ . '/inc/modal.php';

$me = require_admin();
$pdo = db();
$B = base_url();

$users = $pdo->query('SELECT * FROM usuarios ORDER BY nome')->fetchAll();
$f = in_array($_GET['f'] ?? 'todos', ['todos','admin','user','motorista'], true) ? ($_GET['f'] ?? 'todos') : 'todos';
$list = array_filter($users, fn($u) => $f === 'todos' || $u['papel'] === $f);

$ed = null; $isForm = isset($_GET['novo']) || isset($_GET['edit']);
if (isset($_GET['edit'])) { foreach ($users as $u) if ((int)$u['id'] === (int)$_GET['edit']) { $ed = $u; break; } }

layout_start($me, 'config', 'Configurações');
?>
<div class="fk-toolbar">
  <div class="fk-chips">
    <?php foreach (['todos'=>'Todos','admin'=>'Admin','user'=>'Usuário','motorista'=>'Motorista'] as $k=>$l):
      $c = $k==='todos' ? count($users) : count(array_filter($users, fn($u)=>$u['papel']===$k)); ?>
      <a href="<?= $B ?>/configuracoes.php?f=<?= $k ?>" class="fk-chip<?= $f===$k?' on':'' ?>"><?= $l ?> <b><?= $c ?></b></a>
    <?php endforeach; ?>
  </div>
  <a href="<?= $B ?>/configuracoes.php?novo=1" class="fk-btn fk-btn-dark fk-btn-sm">+ Novo usuário</a>
</div>

<div class="fk-card fk-table-wrap">
  <table class="fk-table">
    <thead><tr><th>Usuário</th><th>Contato</th><th>Perfil</th><th>Veículo</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($list as $u): $role = $ROLES[$u['papel']]; ?>
      <tr>
        <td><div class="fk-user-cell"><span class="fk-avatar fk-avatar-sm"><?= h(initials($u['nome'])) ?></span><span class="fk-td-strong"><?= h($u['nome']) ?></span></div></td>
        <td><?= h($u['email']) ?><div class="fk-td-sub"><?= h($u['telefone']) ?></div></td>
        <td><span class="fk-badge" style="background:<?= $role['bg'] ?>;color:<?= $role['fg'] ?>"><?= h($role['label']) ?></span></td>
        <td><?= $u['veiculo_modelo'] ? h($u['veiculo_modelo'].' · '.$u['veiculo_placa'].' · CNH '.$u['cnh_categoria']) : '<span class="fk-td-sub">—</span>' ?></td>
        <td class="fk-row-actions">
          <a href="<?= $B ?>/configuracoes.php?edit=<?= $u['id'] ?>" class="fk-icon-btn" title="Editar">✎</a>
          <?php if ((int)$u['id'] !== (int)$me['id']): ?>
            <form method="post" data-ajax action="<?= $B ?>/acoes/usuarios.php" onsubmit="return confirm('Excluir <?= h($u['nome']) ?>? Demandas atribuídas a ele ficam sem motorista.')">
              <input type="hidden" name="op" value="delete"><input type="hidden" name="id" value="<?= $u['id'] ?>">
              <button class="fk-icon-btn fk-icon-del" title="Excluir">✕</button>
            </form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>

<div class="fk-card">
  <div class="fk-section-head"><span>Dados de exemplo</span></div>
  <p class="fk-td-sub" style="margin:0 0 12px">Recria todas as tabelas com os dados de demonstração. Útil para testes — <b>apaga tudo</b> que estiver cadastrado.</p>
  <a href="<?= $B ?>/install.php" class="fk-btn fk-btn-ghost fk-btn-sm" onclick="return confirm('Isso recria o banco com os dados de exemplo. Continuar?')">Restaurar dados de exemplo</a>
</div>

<?php
/* ===================== MODAL · USUÁRIO (sheet) ===================== */
if ($isForm):
  $r = $ed['papel'] ?? 'user';
  fk_modal_open([
    'title' => $ed ? 'Editar usuário' : 'Novo usuário', 'close' => $B.'/configuracoes.php?f='.$f, 'size'=>'md', 'sheet'=>true,
    'form'  => ['action'=>$B.'/acoes/usuarios.php'],
  ]);
  echo '<input type="hidden" name="op" value="save">';
  if ($ed) echo '<input type="hidden" name="id" value="'.(int)$ed['id'].'">';
?>
  <label class="fk-field fk-col-2">Perfil de acesso
    <select name="papel" onchange="document.getElementById('fk-veic').hidden=this.value!=='motorista'">
      <?php foreach ($ROLES as $k=>$info): ?><option value="<?= $k ?>" <?= $r===$k?'selected':'' ?>><?= h($info['label']) ?> — <?= h($info['desc']) ?></option><?php endforeach; ?>
    </select>
  </label>
  <div class="fk-grid-auto">
    <label class="fk-field">Nome completo<input name="name" value="<?= h($ed['nome']??'') ?>"></label>
    <label class="fk-field">Telefone<input name="phone" data-mask="tel" value="<?= h($ed['telefone']??'') ?>" placeholder="(11) 90000-0000"></label>
    <label class="fk-field fk-col-2">E-mail<input type="email" name="email" value="<?= h($ed['email']??'') ?>"></label>
    <label class="fk-field">Senha<input type="password" name="pass" placeholder="<?= $ed?'deixe em branco p/ manter':'mín. 6 caracteres' ?>"></label>
    <label class="fk-field">Confirmar senha<input type="password" name="pass2"></label>
  </div>
  <div id="fk-veic" <?= $r==='motorista'?'':'hidden' ?>>
    <div class="fk-kcap" style="margin-bottom:10px">Veículo</div>
    <div class="fk-grid-auto">
      <label class="fk-field">Tipo
        <select name="vKind"><?php foreach ($KINDS as $k): ?><option <?= ($ed['veiculo_tipo']??'Utilitário')===$k?'selected':'' ?>><?= h($k) ?></option><?php endforeach; ?></select>
      </label>
      <label class="fk-field">Modelo<input name="vModel" value="<?= h($ed['veiculo_modelo']??'') ?>" placeholder="Ex.: Fiat Fiorino"></label>
      <label class="fk-field">Placa<input name="vPlate" value="<?= h($ed['veiculo_placa']??'') ?>" class="fk-upper" oninput="this.value=this.value.toUpperCase()"></label>
      <label class="fk-field">Cor<input name="vColor" value="<?= h($ed['veiculo_cor']??'') ?>"></label>
      <label class="fk-field">Nº da CNH<input name="vCnh" value="<?= h($ed['cnh_numero']??'') ?>" inputmode="numeric"></label>
      <label class="fk-field">Categoria da CNH
        <select name="vCat"><?php foreach (['A','B','AB','C','D','E'] as $c): ?><option <?= ($ed['cnh_categoria']??'B')===$c?'selected':'' ?>><?= $c ?></option><?php endforeach; ?></select>
      </label>
    </div>
  </div>
<?php
  $foot = '<div class="fk-foot-btns"><a href="'.$B.'/configuracoes.php?f='.$f.'" class="fk-btn fk-btn-ghost fk-flex1">Cancelar</a>'
    .'<button class="fk-btn fk-btn-dark fk-flex1">'.($ed?'Salvar alterações':'Cadastrar usuário').'</button></div>';
  fk_modal_close($foot);
endif;
layout_end();
