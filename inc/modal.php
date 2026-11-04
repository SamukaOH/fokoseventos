<?php
/* ==========================================================================
   modal.php — overlay + card, no estilo do protótipo (sheet no mobile).
   Uso:
     fk_modal_open(['title'=>'...','sub'=>'...','close'=>$url,'size'=>'md',
                    'form'=>['method'=>'post','action'=>'...'], 'steps'=>[...], 'active'=>0]);
       ...corpo...
     fk_modal_close('<botões do rodapé>');
   ========================================================================== */

function fk_modal_open(array $o): void {
  $close = $o['close'] ?? '#';
  $size  = ['sm' => '520px', 'md' => '640px', 'lg' => '760px'][$o['size'] ?? 'md'];
  $sheet = !empty($o['sheet']);
  $z     = $o['z'] ?? 200;
  $GLOBALS['__modal_tag'] = isset($o['form']) ? 'form' : 'div';
  $attrs = 'class="fk-modal' . ($sheet ? ' sheet' : '') . '" style="max-width:' . $size . '"';
  if (isset($o['form'])) {
    $f = $o['form'];
    $attrs .= ' method="' . h($f['method'] ?? 'post') . '" action="' . h($f['action'] ?? '') . '"';
    if (!empty($f['id'])) $attrs .= ' id="' . h($f['id']) . '"';
    if (!empty($f['onsubmit'])) $attrs .= ' onsubmit="' . h($f['onsubmit']) . '"';
  }
  echo '<div class="fk-modal-ov" style="z-index:' . $z . '" data-close="' . h($close) . '" onclick="fkOvClose(event,this)">';
  echo '<' . $GLOBALS['__modal_tag'] . ' ' . $attrs . '>';
  if ($sheet) echo '<div class="fk-sheet-grip"><span></span></div>';
  echo '<div class="fk-modal-head"><div class="fk-modal-titles"><span class="fk-modal-title">' . h($o['title'] ?? '') . '</span>';
  if (!empty($o['sub'])) echo '<span class="fk-modal-sub fk-mono">' . h($o['sub']) . '</span>';
  echo '</div><a href="' . h($close) . '" class="fk-modal-x" aria-label="Fechar">×</a></div>';
  if (!empty($o['steps'])) {
    echo '<div class="fk-steps" id="fk-steps">';
    foreach ($o['steps'] as $i => $label) {
      $cls = $i < ($o['active'] ?? 0) ? ' done' : ($i === ($o['active'] ?? 0) ? ' active' : '');
      echo '<div class="fk-step' . $cls . '" data-i="' . $i . '"><span class="fk-step-bar"></span>'
         . '<span class="fk-step-lbl"><span class="fk-mono fk-step-n">' . sprintf('%02d', $i + 1) . '</span> ' . h($label) . '</span></div>';
    }
    echo '</div>';
  }
  echo '<div class="fk-modal-body">';
}

function fk_modal_close(string $footer = ''): void {
  echo '</div>'; // body
  if ($footer !== '') echo '<div class="fk-modal-foot">' . $footer . '</div>';
  echo '</' . ($GLOBALS['__modal_tag'] ?? 'div') . '></div>';
}
