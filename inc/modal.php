<?php
/* ==========================================================================
   modal.php — modais em BOOTSTRAP 5 (renderizados já abertos pelo servidor).
   A API continua a mesma:
     fk_modal_open(['title'=>'...','sub'=>'...','close'=>$url,'size'=>'md',
                    'form'=>['method'=>'post','action'=>'...'], 'steps'=>[...], 'active'=>0]);
       ...corpo...
     fk_modal_close('<botões do rodapé>');
   ========================================================================== */

function fk_modal_open(array $o): void {
  $close = $o['close'] ?? '#';
  $sizeCls = ['sm' => '', 'md' => 'modal-lg', 'lg' => 'modal-lg'][$o['size'] ?? 'md'] ?? 'modal-lg';
  $sheet = !empty($o['sheet']);
  $z     = $o['z'] ?? null;

  $GLOBALS['__modal_tag'] = isset($o['form']) ? 'form' : 'div';

  /* wrapper .modal já aberto */
  echo '<div class="modal fade show d-block" tabindex="-1" role="dialog" data-close="' . h($close) . '"'
     . ($z ? ' style="z-index:' . (int)$z . '"' : '') . '>';

  $dialog = 'modal-dialog modal-dialog-centered modal-dialog-scrollable';
  if ($sizeCls !== '') $dialog .= ' ' . $sizeCls;
  if ($sheet) $dialog .= ' modal-fullscreen-sm-down';
  echo '<div class="' . $dialog . '">';

  /* o conteúdo pode ser um <form> (quando o modal envia dados) */
  $attrs = 'class="modal-content"';
  if (isset($o['form'])) {
    $f = $o['form'];
    $attrs .= ' method="' . h($f['method'] ?? 'post') . '" action="' . h($f['action'] ?? '') . '"';
    if (!empty($f['id']))       $attrs .= ' id="' . h($f['id']) . '"';
    if (!empty($f['onsubmit'])) $attrs .= ' onsubmit="' . h($f['onsubmit']) . '"';
  }
  echo '<' . $GLOBALS['__modal_tag'] . ' ' . $attrs . '>';

  /* cabeçalho */
  echo '<div class="modal-header">'
     . '<div class="fk-modal-titles">'
     . '<span class="fk-modal-title">' . h($o['title'] ?? '') . '</span>';
  if (!empty($o['sub'])) echo '<span class="fk-modal-sub fk-mono">' . h($o['sub']) . '</span>';
  echo '</div>'
     . '<a href="' . h($close) . '" class="btn-close" aria-label="Fechar"></a>'
     . '</div>';

  /* barra de etapas (assistente) */
  if (!empty($o['steps'])) {
    echo '<div class="fk-steps" id="fk-steps">';
    foreach ($o['steps'] as $i => $label) {
      $cls = $i < ($o['active'] ?? 0) ? ' done' : ($i === ($o['active'] ?? 0) ? ' active' : '');
      echo '<div class="fk-step' . $cls . '" data-i="' . $i . '"><span class="fk-step-bar"></span>'
         . '<span class="fk-step-lbl"><span class="fk-mono fk-step-n">' . sprintf('%02d', $i + 1) . '</span> ' . h($label) . '</span></div>';
    }
    echo '</div>';
  }

  echo '<div class="modal-body">';
}

function fk_modal_close(string $footer = ''): void {
  echo '</div>'; // modal-body
  if ($footer !== '') echo '<div class="modal-footer">' . $footer . '</div>';
  echo '</' . ($GLOBALS['__modal_tag'] ?? 'div') . '>'; // modal-content
  echo '</div>';  // modal-dialog
  echo '</div>';  // modal
  echo '<div class="modal-backdrop fade show"></div>';
}
