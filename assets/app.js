/* app.js — utilitários do painel FOKOS (Bootstrap 5). Sem template literals. */
(function () {
  // toast some sozinho
  var t = document.getElementById('fk-toast');
  if (t) {
    setTimeout(function () { t.classList.add('hide'); }, 2800);
    setTimeout(function () { if (t && t.parentNode) t.parentNode.removeChild(t); }, 3200);
  }
  // relógio ao vivo
  var clock = document.getElementById('fk-clock');
  if (clock) setInterval(function () {
    var d = new Date(), z = function (n) { return (n < 10 ? '0' : '') + n; };
    clock.textContent = z(d.getHours()) + ':' + z(d.getMinutes()) + ':' + z(d.getSeconds());
  }, 1000);

  fkMaskInit();

  // ----- modais renderizados abertos pelo servidor -----
  // Levamos modal e fundo para o <body>: assim nenhum contexto de
  // empilhamento do conteúdo impede o fundo de cobrir a tela inteira.
  document.querySelectorAll('.modal.show, .modal-backdrop').forEach(function (el) {
    if (el.parentElement !== document.body) document.body.appendChild(el);
  });
  var modal = document.querySelector('.modal.show');
  if (modal) {
    document.body.classList.add('fk-locked');
    // clique no fundo fecha
    modal.addEventListener('click', function (e) {
      if (e.target === modal && modal.dataset.close) location.href = modal.dataset.close;
    });
    // foca o primeiro campo util
    var first = modal.querySelector('input:not([type=hidden]):not([readonly]), select, textarea');
    if (first) { try { first.focus({ preventScroll: true }); } catch (err) {} }
  }
  // ESC fecha o modal
  document.addEventListener('keydown', function (e) {
    if (e.key !== 'Escape') return;
    var m = document.querySelector('.modal.show');
    if (m && m.dataset.close) location.href = m.dataset.close;
  });
})();

/* Compatibilidade: o menu do usuário agora é um dropdown do Bootstrap. */
function fkToggleMenu(e) { if (e && e.stopPropagation) e.stopPropagation(); }
function fkOvClose(e, ov) {
  if (e.target === ov && ov.dataset && ov.dataset.close) location.href = ov.dataset.close;
}

/* ===================== Dinheiro / normalização ===================== */
function fkBRL(v) {
  v = Number(v) || 0;
  var s = v.toFixed(2).split('.');
  s[0] = s[0].replace(/\B(?=(\d{3})+(?!\d))/g, '.');
  return 'R$ ' + s[0] + ',' + s[1];
}
var FK_ACC = {
  'Á':'A','À':'A','Â':'A','Ã':'A','Ä':'A','É':'E','È':'E','Ê':'E','Ë':'E',
  'Í':'I','Ì':'I','Î':'I','Ï':'I','Ó':'O','Ò':'O','Ô':'O','Õ':'O','Ö':'O',
  'Ú':'U','Ù':'U','Û':'U','Ü':'U','Ç':'C','Ñ':'N'
};
function fkChars(w) {
  w = (w || '').toUpperCase();
  var out = [], i, c;
  for (i = 0; i < w.length; i++) {
    c = w[i];
    if (FK_ACC[c]) c = FK_ACC[c];
    if (c.trim() === '') continue;
    out.push(c);
  }
  return out;
}

/* ===================== Wizard de demanda ===================== */
var fkStep = 0, fkAllowSubmit = false;

function fkWizardInit() {
  fkStep = window.fkInitStep || 0;
  fkShowStep(fkStep);
  fkRecalc();
  // Enter não deve enviar o form no meio do wizard
  var form = document.getElementById('fk-wizard');
  if (form) form.addEventListener('keydown', function (e) {
    if (e.key === 'Enter' && e.target.tagName !== 'TEXTAREA') { e.preventDefault(); fkWizNext(); }
  });
}
function fkWizardSubmit() { return fkAllowSubmit; }

function fkShowStep(n) {
  fkStep = n;
  var steps = document.querySelectorAll('#fk-wizard .fk-wstep');
  steps.forEach(function (el) { el.hidden = (parseInt(el.dataset.step, 10) !== n); });
  document.querySelectorAll('#fk-steps .fk-step').forEach(function (el) {
    var i = parseInt(el.dataset.i, 10);
    el.classList.toggle('done', i < n);
    el.classList.toggle('active', i === n);
  });
  var back = document.getElementById('fk-wiz-back'), next = document.getElementById('fk-wiz-next');
  if (back) back.textContent = n > 0 ? 'Voltar' : 'Cancelar';
  if (next) next.textContent = n === 3 ? 'Salvar demanda' : 'Próximo';
  if (n === 3) fkBuildResumo();
  var err = document.getElementById('fk-wiz-err'); if (err && n !== 1) { err.hidden = true; }
}
function fkWizBack() {
  if (fkStep > 0) fkShowStep(fkStep - 1);
  else if (window.fkCloseUrl) location.href = window.fkCloseUrl;
}
function fkWizNext() {
  var e = fkValidate(fkStep);
  var err = document.getElementById('fk-wiz-err');
  if (e === '@ESTOQUE') {
    var faltam = fkMissingList();
    var msg = 'Não há letras suficientes no estoque' + (faltam ? ' (' + faltam + ')' : '') + '.\n\n' +
              'Deseja prosseguir mesmo assim?';
    if (!confirm(msg)) { if (err) { err.textContent = 'Ajuste as palavras ou atualize o estoque.'; err.hidden = false; } return; }
    fkSetForce(true);
    alert('Tudo bem, a demanda será salva assim mesmo.\n\nLembre-se de ATUALIZAR O ESTOQUE antes da entrega — as letras que faltam precisam ser compradas ou produzidas.');
    if (err) err.hidden = true;
    fkShowStep(fkStep + 1);
    return;
  }
  if (e) { if (err) { err.textContent = e; err.hidden = false; } return; }
  if (err) err.hidden = true;
  if (fkStep < 3) { fkShowStep(fkStep + 1); return; }
  fkAllowSubmit = true;
  document.getElementById('fk-wizard').submit();
}
function fkVal(name) { var el = document.querySelector('#fk-wizard [name="' + name + '"]'); return el ? el.value : ''; }

function fkValidate(n) {
  if (n === 0) {
    if (!fkVal('client').trim()) return 'Informe o nome do cliente.';
    if (!fkVal('event').trim()) return 'Informe o nome do evento.';
  }
  if (n === 1) {
    var rows = document.querySelectorAll('#fk-items .fk-letreiro'), i;
    for (i = 0; i < rows.length; i++) {
      if (!rows[i].querySelector('[name="tipo_id[]"]').value) return 'Selecione o tipo de letra.';
      if (!fkChars(rows[i].querySelector('[name="palavra[]"]').value).length) return 'Preencha a palavra de todos os letreiros.';
    }
    // faltar letra não trava mais: devolve um marcador para pedir confirmação
    if (fkStatus() !== 'concluido' && fkForce() !== '1' &&
        document.querySelectorAll('#fk-items .fk-miss-type').length) return '@ESTOQUE';
  }
  if (n === 2) {
    if (!fkVal('dDate')) return 'Informe a data de entrega.';
    var p = fkVal('pDate'); if (p && p < fkVal('dDate')) return 'A retirada não pode ser antes da entrega.';
  }
  return '';
}
function fkStatus() { var s = document.querySelector('#fk-wizard [name="status"]'); return s ? s.value : 'pendente'; }

function fkTypeMeta(id) {
  var i; for (i = 0; i < window.fkTypes.length; i++) if (String(window.fkTypes[i].id) === String(id)) return window.fkTypes[i];
  return null;
}

function fkAddItem() {
  var box = document.getElementById('fk-items');
  var clone = box.querySelector('.fk-letreiro').cloneNode(true);
  clone.querySelectorAll('input').forEach(function (i) { i.value = ''; });
  var sel = clone.querySelector('select'); if (sel) sel.selectedIndex = 0;
  clone.querySelector('.fk-syms').innerHTML = '';
  clone.querySelector('.fk-live-chips').innerHTML = '';
  box.appendChild(clone);
  if (typeof fkEnhanceSelects === 'function') fkEnhanceSelects(clone);
  fkRenumber();
  var ns = clone.querySelector('select'); if (ns) fkTypeChange(ns);
  fkRecalc();
}
function fkRmItem(btn) {
  var box = document.getElementById('fk-items');
  if (box.querySelectorAll('.fk-letreiro').length <= 1) return;
  btn.closest('.fk-letreiro').remove();
  fkRenumber(); fkRecalc();
}
function fkRenumber() {
  document.querySelectorAll('#fk-items .fk-letreiro').forEach(function (row, i) {
    row.querySelector('.fk-let-n').textContent = i + 1;
    var rm = row.querySelector('.fk-rm-link');
    rm.style.display = document.querySelectorAll('#fk-items .fk-letreiro').length > 1 ? '' : 'none';
  });
}
function fkTypeChange(sel) {
  var row = sel.closest('.fk-letreiro');
  var opt = sel.options[sel.selectedIndex];
  var rent = opt ? opt.getAttribute('data-rent') : '';
  var unit = row.querySelector('[name="valor_letra[]"]');
  if (rent && (!unit.value || unit.value === '0')) unit.value = rent;
  // botões de símbolo do tipo
  var meta = fkTypeMeta(sel.value), syms = row.querySelector('.fk-syms');
  syms.innerHTML = '';
  if (meta && meta.symbols && meta.symbols.length) {
    var label = document.createElement('span'); label.className = 'fk-syms-lbl'; label.textContent = 'Inserir símbolo'; syms.appendChild(label);
    meta.symbols.forEach(function (ch) {
      var b = document.createElement('button'); b.type = 'button'; b.className = 'fk-sym-btn'; b.textContent = ch;
      b.onclick = function () { var w = row.querySelector('[name="palavra[]"]'); w.value = (w.value || '') + ch; fkRecalc(); };
      syms.appendChild(b);
    });
  }
  fkRecalc();
}
function fkWordInput(inp) { inp.value = inp.value.toUpperCase(); fkRecalc(); }

function fkRecalc() {
  var rows = document.querySelectorAll('#fk-items .fk-letreiro');
  var run = {}, itemsTotal = 0, miss = {};
  rows.forEach(function (row) {
    var tid = row.querySelector('[name="tipo_id[]"]').value;
    var word = row.querySelector('[name="palavra[]"]').value;
    var unit = Number(row.querySelector('[name="valor_letra[]"]').value) || 0;
    var chars = fkChars(word);
    var free = (window.fkFree && window.fkFree[tid]) || {};
    var chipBox = row.querySelector('.fk-live-chips'); chipBox.innerHTML = '';
    var hasMissRow = false;
    chars.forEach(function (ch) {
      var key = tid + '|' + ch; run[key] = (run[key] || 0) + 1;
      var registered = Object.prototype.hasOwnProperty.call(free, ch);
      var ok = registered && run[key] <= free[ch];
      var chip = document.createElement('span');
      chip.className = 'fk-chip-char' + (ok ? '' : ' bad');
      chip.textContent = ch;
      chip.title = registered ? (free[ch] + ' livres') : 'não cadastrado';
      chipBox.appendChild(chip);
      if (!ok && fkStatus() !== 'concluido') {
        hasMissRow = true;
        var meta = fkTypeMeta(tid); var label = meta ? meta.label : 'Tipo';
        if (!miss[label]) miss[label] = {};
        miss[label][ch] = registered ? ('falta ' + (run[key] - free[ch])) : 'não cadastrado';
      }
    });
    row.classList.toggle('fk-miss-type', hasMissRow);
    var sub = chars.length * unit; itemsTotal += sub;
    row.querySelector('.fk-sub-count').textContent = chars.length + ' peças × ' + fkBRL(unit);
    row.querySelector('.fk-sub-total').textContent = fkBRL(sub);
  });
  var tot = document.getElementById('fk-items-total'); if (tot) tot.textContent = fkBRL(itemsTotal);
  // bloco de faltantes
  var missBox = document.querySelector('.fk-miss-live'), okBox = document.querySelector('.fk-ok-live');
  var keys = Object.keys(miss);
  if (missBox) {
    if (keys.length && fkStatus() !== 'concluido') {
      var html = '<span class="fk-miss-title">Estoque insuficiente</span>';
      keys.forEach(function (tp) {
        html += '<div class="fk-miss-line"><span class="fk-miss-tp">' + tp + ':</span>';
        Object.keys(miss[tp]).forEach(function (ch) { html += '<span class="fk-miss-pill">' + ch + ' <span>' + miss[tp][ch] + '</span></span>'; });
        html += '</div>';
      });
      missBox.innerHTML = html; missBox.hidden = false;
      if (okBox) okBox.hidden = true;
    } else {
      missBox.hidden = true;
      var anyChars = itemsTotal >= 0 && document.querySelectorAll('#fk-items .fk-chip-char').length > 0;
      if (okBox) okBox.hidden = !(anyChars && fkStatus() !== 'concluido');
    }
  }
  /* se não falta mais nada, o "prosseguir mesmo assim" deixa de ser necessário */
  var forcedBox = document.getElementById('fk-forced');
  var forceEl = document.getElementById('fk-force');
  if (forcedBox && forceEl) {
    if (!keys.length) { forceEl.value = ''; forcedBox.hidden = true; }
    else if (forceEl.value === '1') { forcedBox.hidden = false; if (missBox) missBox.hidden = true; }
  }
}

function fkBuildResumo() {
  var ev = fkVal('event') || '—', cl = fkVal('client'), addr = fkVal('address') || 'sem endereço';
  document.getElementById('fk-res-event').textContent = ev;
  document.getElementById('fk-res-sub').textContent = cl + ' · ' + addr;
  var fd = function (iso) { if (!iso) return 'Não agendada'; var p = iso.split('-'); return p[2] + '/' + p[1] + '/' + p[0].slice(2); };
  var when = function (d, t) { return d ? fd(d) + (t ? ' · ' + t : '') : 'Não agendada'; };
  var drvName = function (sel) { var el = document.querySelector('#fk-wizard [name="' + sel + '"]'); return el && el.value ? el.options[el.selectedIndex].text.split(' · ')[0] : 'Sem motorista'; };
  document.getElementById('fk-res-dwhen').textContent = when(fkVal('dDate'), fkVal('dTime'));
  document.getElementById('fk-res-pwhen').textContent = when(fkVal('pDate'), fkVal('pTime'));
  document.getElementById('fk-res-ddrv').textContent = drvName('dDriver');
  document.getElementById('fk-res-pdrv').textContent = drvName('pDriver');
  var rows = document.querySelectorAll('#fk-items .fk-letreiro'), itemsTotal = 0, html = '';
  rows.forEach(function (row) {
    var tid = row.querySelector('[name="tipo_id[]"]').value;
    var word = row.querySelector('[name="palavra[]"]').value;
    var unit = Number(row.querySelector('[name="valor_letra[]"]').value) || 0;
    var chars = fkChars(word); var sub = chars.length * unit; itemsTotal += sub;
    var meta = fkTypeMeta(tid); var label = meta ? meta.label : 'Tipo';
    html += '<div class="fk-box-row"><span><b class="fk-wspace">' + word + '</b> <span class="fk-mut">· ' + label + ' · ' + chars.length + ' × ' + fkBRL(unit) + '</span></span><b>' + fkBRL(sub) + '</b></div>';
  });
  var freight  = Number(fkVal('freight'))  || 0;
  var extra    = Number(fkVal('extra'))    || 0;
  var discount = Number(fkVal('discount')) || 0;
  var extraTxt = (fkVal('extra_desc') || '').trim();
  html += '<div class="fk-box-row"><span class="fk-mut">Frete</span><b>' + fkBRL(freight) + '</b></div>';
  if (extra > 0) {
    html += '<div class="fk-box-row"><span class="fk-mut">Custo extra' + (extraTxt ? ' · ' + extraTxt : '') +
            '</span><b>+ ' + fkBRL(extra) + '</b></div>';
  }
  if (discount > 0) {
    html += '<div class="fk-box-row"><span class="fk-mut">Desconto</span>' +
            '<b style="color:var(--fk-danger)">- ' + fkBRL(discount) + '</b></div>';
  }
  var total = Math.max(0, itemsTotal + freight + extra - discount);
  html += '<div class="fk-box-total"><span>Total</span><span class="fk-box-total-v">' + fkBRL(total) + '</span></div>';
  document.getElementById('fk-res-items').innerHTML = html;
}

/* ===================== Dropdowns estilizados (não-nativos) ===================== */
/* ==========================================================================
   Selects: agora sao nativos (estilizados pelo CSS). O menu de acoes usa o
   dropdown do Bootstrap. As funcoes abaixo ficam como no-op por compatibilidade.
   ========================================================================== */
function fkCloseMenus(){}
function fkEnhanceSelects(){}
function fkMenu(btn, e){ if (e && e.stopPropagation) e.stopPropagation(); }

/* ===================== AJAX (sem recarregar a página) ===================== */
function fkToast(msg){
  var t=document.createElement('div'); t.className='fk-toast'; t.textContent=msg; document.body.appendChild(t);
  setTimeout(function(){t.classList.add('hide');},2200); setTimeout(function(){if(t.parentNode)t.remove();},2600);
}
function fkPost(url, data){
  var fd;
  if(data instanceof FormData){ fd=data; } else { fd=new FormData(); for(var k in data) fd.append(k, data[k]); }
  fd.append('ajax','1');
  return fetch(url,{method:'POST',headers:{'X-Requested-With':'fetch'},body:fd,credentials:'same-origin'})
    .then(function(r){return r.json();});
}

/* ---- Estoque: salvar quantidades / add / del símbolo, tudo sem reload ---- */
function fkSaveQty(){
  var form=document.getElementById('fk-qty-form'); if(!form) return;
  fkPost('acoes/estoque.php', new FormData(form))
    .then(function(j){ fkToast(j&&j.ok ? (j.msg||'Salvo') : (j&&j.msg||'Erro ao salvar')); })
    .catch(function(){ fkToast('Erro de conexão ao salvar'); });
}
function fkDelSym(btn){
  var ch=btn.getAttribute('data-char');
  var tipo=document.getElementById('fk-qty-form').getAttribute('data-tipo');
  if(!confirm('Remover o símbolo '+ch+'?')) return;
  fkPost('acoes/estoque.php',{op:'del_sym',tipo_id:tipo,del_char:ch}).then(function(j){
    if(j&&j.ok){ var cell=btn.closest('.fk-char-cell'); if(cell)cell.remove(); fkToast(j.msg||'Removido'); }
    else fkToast(j&&j.msg||'Não foi possível remover');
  }).catch(function(){fkToast('Erro de conexão');});
}
function fkAddSym(){
  var tipo=document.getElementById('fk-qty-form').getAttribute('data-tipo');
  var chEl=document.getElementById('fk-sym-char'), qEl=document.getElementById('fk-sym-qty');
  var ch=(chEl.value||'').trim(); var q=qEl.value||'0';
  if(!ch){ fkToast('Digite um símbolo'); return; }
  fkPost('acoes/estoque.php',{op:'add_sym',tipo_id:tipo,sym_char:ch,sym_qty:q}).then(function(j){
    if(j&&j.ok){
      var grid=document.getElementById('fk-sym-grid');
      var empty=document.getElementById('fk-sym-empty'); if(empty)empty.remove();
      // se o símbolo já existe na grade, só atualiza a quantidade; senão injeta
      var found=null, inputs=grid.querySelectorAll('input.fk-char-input');
      for(var i=0;i<inputs.length;i++){ if(inputs[i].name==='qty['+j.char+']'){ found=inputs[i]; break; } }
      if(found){ found.value=j.qty; } else { grid.appendChild(fkSymCell(j.char, j.qty)); }
      chEl.value=''; qEl.value='4';
      fkToast(j.msg||'Símbolo adicionado');
    } else fkToast(j&&j.msg||'Não foi possível adicionar');
  }).catch(function(){fkToast('Erro de conexão');});
}
function fkSymCell(ch, qty){
  qty=parseInt(qty,10)||0;
  var cell=document.createElement('div'); cell.className='fk-char-cell'+(qty===0?' zero':'');
  var top=document.createElement('div'); top.className='fk-char-top';
  var sym=document.createElement('span'); sym.className='fk-char-sym'; sym.textContent=ch;
  var rm=document.createElement('button'); rm.type='button'; rm.className='fk-char-rm'; rm.title='Remover símbolo';
  rm.setAttribute('data-char',ch); rm.textContent='✕'; rm.onclick=function(){fkDelSym(rm);};
  top.appendChild(sym); top.appendChild(rm);
  var inp=document.createElement('input'); inp.type='number'; inp.min='0'; inp.name='qty['+ch+']'; inp.value=qty; inp.className='fk-char-input';
  var bar=document.createElement('div'); bar.className='fk-char-bar'; var bi=document.createElement('span'); bi.style.width='0%'; bar.appendChild(bi);
  var free=document.createElement('div'); free.className='fk-char-free'; free.style.color='#17694F'; free.textContent=qty+' livre'+(qty===1?'':'s');
  cell.appendChild(top); cell.appendChild(inp); cell.appendChild(bar); cell.appendChild(free);
  return cell;
}

/* ---- Genérico: formulários com data-ajax (apagar/editar em listas) ---- */
/*       envia por fetch e atualiza só o conteúdo, sem recarregar a página  */
document.addEventListener('submit', function(e){
  var form=e.target;
  if(!form.matches || !form.matches('form[data-ajax]')) return;
  e.preventDefault();
  var action=form.getAttribute('action')||location.href;
  fkPost(action, new FormData(form)).then(function(j){
    if(j&&j.ok){ fkToast(j.msg||'Feito'); fkRefreshContent(); }
    else fkToast(j&&j.msg||'Não foi possível concluir');
  }).catch(function(){ form.submit(); /* fallback seguro */ });
});
function fkRefreshContent(){
  fetch(location.href,{credentials:'same-origin'}).then(function(r){return r.text();}).then(function(html){
    var doc=new DOMParser().parseFromString(html,'text/html');
    var cur=document.querySelector('.fk-content'), neu=doc.querySelector('.fk-content');
    if(cur&&neu){ cur.innerHTML=neu.innerHTML; if(typeof fkEnhanceSelects==='function') fkEnhanceSelects(cur); }
  }).catch(function(){});
}


/* Preenche os dados do evento a partir do cliente cadastrado escolhido. */
/* ---- Máscaras de digitação (CNPJ/CPF, telefone, CEP) ----
   Regra: só dígitos entram, e nunca mais que o tamanho do documento.
   O cursor é reposicionado pela contagem de dígitos, então dá para
   editar no meio do campo sem o texto "pular" para o fim. */
function fkDigits(v) { return String(v == null ? '' : v).replace(/\D+/g, ''); }

function fkMaskDoc(v, pf) {
  var d = fkDigits(v).slice(0, pf ? 11 : 14), o = '', i;
  if (pf) {
    for (i = 0; i < d.length; i++) {
      if (i === 3 || i === 6) o += '.';
      if (i === 9) o += '-';
      o += d.charAt(i);
    }
  } else {
    for (i = 0; i < d.length; i++) {
      if (i === 2 || i === 5) o += '.';
      if (i === 8) o += '/';
      if (i === 12) o += '-';
      o += d.charAt(i);
    }
  }
  return o;
}

function fkMaskTel(v) {
  var d = fkDigits(v).slice(0, 11);
  if (!d) return '';
  var cut = d.length > 10 ? 7 : 6, o = '(' + d.slice(0, 2);
  if (d.length > 2) o += ') ' + d.slice(2, cut);
  if (d.length > cut) o += '-' + d.slice(cut);
  return o;
}

function fkMaskCep(v) {
  var d = fkDigits(v).slice(0, 8);
  return d.length > 5 ? d.slice(0, 5) + '-' + d.slice(5) : d;
}

/* o tipo do documento vem do seletor PJ/PF, quando existe na tela */
function fkIsPF() {
  var r = document.querySelector('[name=tipo][value=pf]');
  return !!(r && r.checked);
}

function fkMaskValue(kind, v) {
  if (kind === 'doc') return fkMaskDoc(v, fkIsPF());
  if (kind === 'tel') return fkMaskTel(v);
  if (kind === 'cep') return fkMaskCep(v);
  return v;
}

/* aplica a máscara preservando a posição do cursor */
function fkMaskApply(el, keepCaret) {
  var kind = el.getAttribute('data-mask');
  if (!kind) return;
  var caret = null;
  if (keepCaret) {
    try { caret = fkDigits(el.value.slice(0, el.selectionStart)).length; } catch (e) { caret = null; }
  }
  el.value = fkMaskValue(kind, el.value);
  if (caret === null) return;
  var pos = 0, seen = 0;
  while (pos < el.value.length && seen < caret) {
    if (el.value.charAt(pos) >= '0' && el.value.charAt(pos) <= '9') seen++;
    pos++;
  }
  try { el.setSelectionRange(pos, pos); } catch (e) {}
}

function fkMaskLen(kind) {
  if (kind === 'doc') return fkIsPF() ? 14 : 18;
  if (kind === 'tel') return 15;
  if (kind === 'cep') return 9;
  return 40;
}

/* liga a máscara em todo input com data-mask e já formata o valor vindo do banco */
function fkMaskInit() {
  document.querySelectorAll('input[data-mask]').forEach(function (el) {
    if (el.getAttribute('data-mask-on')) return;
    el.setAttribute('data-mask-on', '1');
    el.setAttribute('inputmode', 'numeric');
    el.setAttribute('maxlength', String(fkMaskLen(el.getAttribute('data-mask'))));
    el.addEventListener('input', function () { fkMaskApply(el, true); });
    el.addEventListener('blur', function () { fkMaskApply(el, false); });
    fkMaskApply(el, false);
  });
}

/* quantos dígitos o documento precisa ter para estar completo */
function fkDocOk(el) {
  var d = fkDigits(el.value);
  if (!d.length) return true;                 /* documento é opcional */
  return d.length === (fkIsPF() ? 11 : 14);
}

function fkPickCliente(sel) {
  var o = sel.options[sel.selectedIndex];
  if (!o || !o.value) return;
  var set = function (name, val) {
    if (!val) return;
    var el = document.querySelector('#fk-wizard [name="' + name + '"]');
    if (el && !el.value) el.value = val;      // não sobrescreve o que já foi digitado
  };
  var nome = o.getAttribute('data-nome');
  var cli = document.querySelector('#fk-wizard [name="client"]');
  if (cli) cli.value = nome || cli.value;     // o nome do cliente sempre acompanha a escolha
  set('contact', o.getAttribute('data-contato'));
  set('phone',   o.getAttribute('data-fone'));
  set('address', o.getAttribute('data-end'));
}


/* ---- "prosseguir mesmo assim" quando faltam letras no estoque ---- */
function fkForce() {
  var el = document.getElementById('fk-force');
  return el ? el.value : '';
}
function fkSetForce(on) {
  var el = document.getElementById('fk-force');
  if (el) el.value = on ? '1' : '';
  var box = document.getElementById('fk-forced');
  if (box) box.hidden = !on;
  fkRecalc();
}
/* resumo das letras que faltam, para mostrar na pergunta */
function fkMissingList() {
  var out = [];
  document.querySelectorAll('#fk-items .fk-chip-char.bad').forEach(function (c) {
    var ch = c.textContent.trim();
    if (ch && out.indexOf(ch) < 0) out.push(ch);
  });
  return out.slice(0, 12).join(' ');
}
