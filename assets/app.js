/* app.js — utilitários do painel FOKOS. Sem template literals (convenção). */
(function () {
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
  // fecha menu do usuário ao clicar fora
  document.addEventListener('click', function (e) {
    var m = document.getElementById('fk-usermenu');
    if (m && m.classList.contains('open') && !m.contains(e.target)) m.classList.remove('open');
  });
  // ESC fecha modal
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
      var ov = document.querySelector('.fk-modal-ov');
      if (ov && ov.dataset.close) location.href = ov.dataset.close;
    }
  });
})();

function fkToggleMenu(e) {
  e.stopPropagation();
  var m = document.getElementById('fk-usermenu');
  if (m) m.classList.toggle('open');
}
function fkOvClose(e, ov) {
  if (e.target === ov && ov.dataset.close) location.href = ov.dataset.close;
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
    if (fkStatus() !== 'concluido' && document.querySelectorAll('#fk-items .fk-miss-type').length) return 'Estoque insuficiente. Ajuste as palavras ou o estoque.';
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
  // desfaz o dropdown estilizado herdado no clone (handlers não são clonados)
  clone.querySelectorAll('.fk-cs').forEach(function (cs) {
    var s = cs.querySelector('select');
    if (s) { s.removeAttribute('data-fk'); cs.parentNode.insertBefore(s, cs); }
    cs.remove();
  });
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
  var freight = Number(fkVal('freight')) || 0;
  html += '<div class="fk-box-row"><span class="fk-mut">Frete</span><b>' + fkBRL(freight) + '</b></div>';
  html += '<div class="fk-box-total"><span>Total</span><span class="fk-box-total-v">' + fkBRL(itemsTotal + freight) + '</span></div>';
  document.getElementById('fk-res-items').innerHTML = html;
}

/* ===================== Dropdowns estilizados (não-nativos) ===================== */
function fkCloseMenus(except){
  document.querySelectorAll('.fk-cs.open').forEach(function(x){ if(x!==except) x.classList.remove('open'); });
  document.querySelectorAll('.fk-cs-pop.open').forEach(function(p){ p.classList.remove('open'); });
  document.querySelectorAll('.fk-menu.open').forEach(function(m){
    if(m===except) return;
    m.classList.remove('open');
    if(m._pop && m._home && m._pop.parentNode === document.body){
      m._pop.removeAttribute('style'); m._pop.classList.remove('fk-menu-portal'); m._home.appendChild(m._pop);
    }
  });
}
// clique fora fecha tudo (cliques internos usam stopPropagation)
document.addEventListener('click', function(){ fkCloseMenus(); });

// menu de acoes (kebab)
function fkMenu(btn, e){
  e.stopPropagation();
  var m = btn.closest('.fk-menu');
  var wasOpen = m.classList.contains('open');
  fkCloseMenus();
  if(wasOpen) return;
  m.classList.add('open');
  if(window.innerWidth < 900){
    var pop = m.querySelector('.fk-menu-pop');
    if(pop){
      if(!m._pop){ m._pop = pop; m._home = pop.parentNode; }
      document.body.appendChild(pop);
      pop.classList.add('fk-menu-portal');
      var r = btn.getBoundingClientRect(), margin = 8, vw = window.innerWidth, vh = window.innerHeight;
      var w = Math.max(200, Math.min(260, vw - 2*margin));
      var left = Math.min(Math.max(margin, r.right - w), vw - w - margin);
      var below = vh - r.bottom - 6 - margin, above = r.top - 6 - margin, up = below < 180 && above > below;
      pop.style.position = 'fixed'; pop.style.zIndex = '400'; pop.style.display = 'flex';
      pop.style.flexDirection = 'column'; pop.style.width = w + 'px';
      pop.style.left = Math.round(left) + 'px'; pop.style.right = 'auto';
      if(up){ pop.style.top = 'auto'; pop.style.bottom = Math.round(vh - r.top + 6) + 'px'; }
      else  { pop.style.bottom = 'auto'; pop.style.top = Math.round(r.bottom + 6) + 'px'; }
      pop.style.maxHeight = Math.round(Math.max(140, Math.min(320, up ? above : below))) + 'px';
      pop.style.overflowY = 'auto';
    }
  }
}

// transforma <select> nativo em dropdown estilizado (mantem o select real por baixo).
// A lista (pop) e movida para o <body> ("portal") e posicionada com coordenadas
// fixas travadas na tela, para nunca abrir fora dela nem ser cortada por ancestrais.
function fkEnhanceSelects(root){
  (root||document).querySelectorAll('select:not([data-fk])').forEach(function(sel){
    try{
      sel.setAttribute('data-fk','1');
      var wrap = document.createElement('div'); wrap.className = 'fk-cs';
      var btn = document.createElement('button'); btn.type = 'button'; btn.className = 'fk-cs-btn';
      var lbl = document.createElement('span'); lbl.className = 'fk-cs-lbl'; btn.appendChild(lbl);
      btn.insertAdjacentHTML('beforeend','<svg class="fk-cs-chev" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 9l6 6 6-6"></path></svg>');
      var pop = document.createElement('div'); pop.className = 'fk-cs-pop';
      sel.parentNode.insertBefore(wrap, sel);
      wrap.appendChild(sel); wrap.appendChild(btn);
      document.body.appendChild(pop);               // portal: fora de qualquer overflow/transform
      if(sel.style.background){ btn.style.background = sel.style.background; btn.style.color = sel.style.color; btn.classList.add('fk-cs-colored'); }
      function render(){
        var o = sel.options[sel.selectedIndex];
        lbl.textContent = o ? o.text : '';
        pop.innerHTML = '';
        Array.prototype.forEach.call(sel.options, function(op, i){
          var it = document.createElement('div');
          it.className = 'fk-cs-opt' + (i===sel.selectedIndex ? ' on' : '');
          it.textContent = op.text;
          it.addEventListener('click', function(ev){
            ev.stopPropagation();
            close();
            if(sel.selectedIndex !== i){ sel.selectedIndex = i; render(); sel.dispatchEvent(new Event('change',{bubbles:true})); }
          });
          pop.appendChild(it);
        });
      }
      function place(){
        var r = btn.getBoundingClientRect();
        var gap = 6, margin = 8;
        var vw = window.innerWidth, vh = window.innerHeight;
        var width = Math.min(r.width, vw - 2*margin);
        var left = Math.min(Math.max(margin, r.left), vw - width - margin);
        var below = vh - r.bottom - gap - margin;
        var above = r.top - gap - margin;
        var up = below < 200 && above > below;
        var maxH = Math.max(140, Math.min(320, up ? above : below));
        pop.style.position = 'fixed';
        pop.style.zIndex = '400';
        pop.style.overflowY = 'auto';
        pop.style.left = Math.round(left) + 'px';
        pop.style.right = 'auto';
        pop.style.width = Math.round(width) + 'px';
        pop.style.maxHeight = Math.round(maxH) + 'px';
        if(up){ pop.style.top = 'auto'; pop.style.bottom = Math.round(vh - r.top + gap) + 'px'; }
        else  { pop.style.bottom = 'auto'; pop.style.top = Math.round(r.bottom + gap) + 'px'; }
      }
      function close(){ wrap.classList.remove('open'); pop.classList.remove('open'); }
      btn.addEventListener('click', function(ev){
        ev.stopPropagation();
        var isOpen = pop.classList.contains('open');
        fkCloseMenus();
        if(!isOpen){ place(); wrap.classList.add('open'); pop.classList.add('open'); }
      });
      // a lista usa posicao fixa: fecha ao rolar/redimensionar para nao "flutuar"
      window.addEventListener('scroll', function(){ if(pop.classList.contains('open')) close(); }, true);
      window.addEventListener('resize', function(){ if(pop.classList.contains('open')) close(); });
      sel.addEventListener('change', render);
      render();
    }catch(err){ sel.removeAttribute('data-fk'); }
  });
}

document.addEventListener('DOMContentLoaded', function(){ fkEnhanceSelects(document); });
// fallback caso o DOM ja esteja pronto quando o script roda (script no fim do body)
if(document.readyState !== 'loading') fkEnhanceSelects(document);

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
