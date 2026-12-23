<?php
/* ==========================================================================
   helpers.php — utilidades e regras de negócio (porta das funções do protótipo)
   ========================================================================== */

declare(strict_types=1);

/* ---------- Formatação ---------- */
function h(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

function brl($v): string {
  return 'R$ ' . number_format((float)$v, 2, ',', '.');
}

/* data ISO (Y-m-d) -> dd/mm/aa */
function fd(?string $iso): string {
  if (!$iso) return '—';
  $p = explode('-', substr($iso, 0, 10));
  if (count($p) < 3) return '—';
  return $p[2] . '/' . $p[1] . '/' . substr($p[0], 2);
}

function when_(?string $d, ?string $t): string {
  return $d ? fd($d) . ($t ? ' · ' . $t : '') : 'Não agendada';
}

function initials(?string $n): string {
  $n = trim((string)($n ?: '?'));
  $parts = preg_split('/\s+/', $n);
  $out = '';
  foreach (array_slice($parts, 0, 2) as $p) $out .= mb_substr($p, 0, 1);
  return mb_strtoupper($out);
}

/* máscara (11) 9XXXX-XXXX a partir de dígitos */
function mask_phone(?string $v): string {
  $d = preg_replace('/\D/', '', (string)$v);
  $d = substr($d, 0, 11);
  $n = strlen($d);
  if ($n <= 2) return $n ? '(' . $d : '';
  if ($n <= 6) return '(' . substr($d,0,2) . ') ' . substr($d,2);
  if ($n <= 10) return '(' . substr($d,0,2) . ') ' . substr($d,2,4) . '-' . substr($d,6);
  return '(' . substr($d,0,2) . ') ' . substr($d,2,5) . '-' . substr($d,7);
}

/* ---------- Normalização de palavra -> array de caracteres ----------
   Maiúsculas, sem acento (Ç->C, Á->A), sem espaços, MAS mantém símbolos
   (♥ ★ & ! …). "José & ♥" => J,O,S,E,&,♥   "15 ANOS" => 1,5,A,N,O,S */
function word_chars(?string $w): array {
  $w = (string)$w;
  if ($w === '') return [];
  // mapa de acentos latinos -> base (mantém qualquer outro caractere, inclusive símbolos)
  static $map = [
    'Á'=>'A','À'=>'A','Â'=>'A','Ã'=>'A','Ä'=>'A','á'=>'A','à'=>'A','â'=>'A','ã'=>'A','ä'=>'A',
    'É'=>'E','È'=>'E','Ê'=>'E','Ë'=>'E','é'=>'E','è'=>'E','ê'=>'E','ë'=>'E',
    'Í'=>'I','Ì'=>'I','Î'=>'I','Ï'=>'I','í'=>'I','ì'=>'I','î'=>'I','ï'=>'I',
    'Ó'=>'O','Ò'=>'O','Ô'=>'O','Õ'=>'O','Ö'=>'O','ó'=>'O','ò'=>'O','ô'=>'O','õ'=>'O','ö'=>'O',
    'Ú'=>'U','Ù'=>'U','Û'=>'U','Ü'=>'U','ú'=>'U','ù'=>'U','û'=>'U','ü'=>'U',
    'Ç'=>'C','ç'=>'C','Ñ'=>'N','ñ'=>'N',
  ];
  $w = strtr($w, $map);
  $w = mb_strtoupper($w, 'UTF-8');
  $chars = preg_split('//u', $w, -1, PREG_SPLIT_NO_EMPTY);
  $out = [];
  foreach ($chars as $c) {
    if (trim($c) === '') continue; // ignora espaços
    $out[] = $c;
  }
  return $out;
}

/* ---------- Carregamento de dados base ---------- */

/* tipos_letra + quantidades por caractere, no formato usado pelas telas */
function load_types(PDO $pdo): array {
  $types = $pdo->query('SELECT * FROM tipos_letra ORDER BY id')->fetchAll();
  $items = $pdo->query('SELECT * FROM estoque_itens')->fetchAll();
  $byType = [];
  foreach ($items as $it) {
    $byType[(int)$it['tipo_id']]['qty'][$it['caractere']] = (int)$it['quantidade'];
    if ((int)$it['is_simbolo'] === 1) $byType[(int)$it['tipo_id']]['symbols'][] = $it['caractere'];
  }
  foreach ($types as &$t) {
    $id = (int)$t['id'];
    $t['id']      = $id;
    $t['name']    = $t['modelo'];
    $t['size']    = $t['tamanho'];
    $t['cost']    = (float)$t['custo_unit'];
    $t['sale']    = (float)$t['venda_unit'];
    $t['rent']    = (float)$t['locacao_unit'];
    $t['qty']     = $byType[$id]['qty'] ?? [];
    $t['symbols'] = $byType[$id]['symbols'] ?? [];
  }
  return $types;
}

function type_by_id(array $types, ?int $id): ?array {
  foreach ($types as $t) if ((int)$t['id'] === (int)$id) return $t;
  return null;
}
function type_label(?array $t): string {
  return $t ? $t['name'] . ' ' . $t['size'] : 'Tipo removido';
}
/* todas as "chaves" de um tipo: A-Z, 0-9 e símbolos */
function type_keys(array $t): array {
  return array_merge(LETTERS, DIGITS, $t['symbols'] ?? []);
}

/* demandas com itens, no formato das telas */
function load_demands(PDO $pdo): array {
  $rows = $pdo->query('SELECT * FROM demandas ORDER BY data_entrega, hora_entrega')->fetchAll();
  $items = $pdo->query('SELECT * FROM demanda_itens ORDER BY id')->fetchAll();
  $nfBy = [];
  try {
    foreach ($pdo->query('SELECT demanda_id, COUNT(*) n FROM demanda_anexos GROUP BY demanda_id')->fetchAll() as $r)
      $nfBy[(int)$r['demanda_id']] = (int)$r['n'];
  } catch (Throwable $e) { /* banco ainda sem a tabela de anexos */ }
  $byDem = [];
  foreach ($items as $it) {
    $byDem[(int)$it['demanda_id']][] = [
      'typeId' => $it['tipo_id'] !== null ? (int)$it['tipo_id'] : null,
      'word'   => $it['palavra'],
      'unit'   => (float)$it['valor_letra'],
    ];
  }
  foreach ($rows as &$d) {
    $id = (int)$d['id'];
    $d['id']      = $id;
    $d['code']    = $d['codigo'];
    $d['client']  = $d['cliente'];
    $d['event']   = $d['evento'];
    $d['contact'] = $d['responsavel'];
    $d['phone']   = $d['telefone'];
    $d['address'] = $d['endereco'];
    $d['notes']   = $d['observacoes'];
    $d['freight'] = (float)$d['frete'];
    $d['dDate']   = $d['data_entrega'];
    $d['dTime']   = $d['hora_entrega'];
    $d['pDate']   = $d['data_retirada'];
    $d['pTime']   = $d['hora_retirada'];
    $d['dDriver'] = $d['motorista_entrega_id'] !== null ? (int)$d['motorista_entrega_id'] : null;
    $d['pDriver'] = $d['motorista_retirada_id'] !== null ? (int)$d['motorista_retirada_id'] : null;
    /* campos novos (podem não existir em bancos antigos — por isso o ??) */
    $d['clienteId']  = isset($d['cliente_id']) && $d['cliente_id'] !== null ? (int)$d['cliente_id'] : null;
    $d['paid']       = (int)($d['pago'] ?? 0) === 1;
    $d['paidAt']     = $d['pago_em'] ?? null;
    $d['discount']   = (float)($d['desconto'] ?? 0);
    $d['extra']      = (float)($d['custo_extra'] ?? 0);
    $d['extraDesc']  = $d['custo_extra_desc'] ?? '';
    $d['nfCount']    = (int)($nfBy[$id] ?? 0);
    $d['items']   = $byDem[$id] ?? [];
  }
  return $rows;
}

function user_name(array $users, ?int $id): string {
  foreach ($users as $u) if ((int)$u['id'] === (int)$id) return $u['nome'];
  return '';
}

/* ---------- Totais ---------- */
function item_total(array $it): float {
  return count(word_chars($it['word'])) * (float)($it['unit'] ?? 0);
}
function demand_total(array $d): float {
  $t = 0.0;
  foreach ($d['items'] as $it) $t += item_total($it);
  $t += (float)($d['freight'] ?? 0);
  $t += (float)($d['extra'] ?? 0);        // custo extra (ajudante, hora extra…)
  $t -= (float)($d['discount'] ?? 0);     // desconto concedido
  return max(0, $t);
}

/* clientes cadastrados (lista para selects e para a tela de clientes) */
function load_clientes(PDO $pdo): array {
  try { return $pdo->query('SELECT * FROM clientes ORDER BY nome')->fetchAll(); }
  catch (Throwable $e) { return []; }   // banco ainda sem a tabela
}
function cliente_by_id(array $cs, ?int $id): ?array {
  foreach ($cs as $c) if ((int)$c['id'] === (int)$id) return $c;
  return null;
}
/* máscara de CNPJ/CPF a partir dos dígitos */
function mask_doc(?string $v): string {
  $d = preg_replace('/\D/', '', (string)$v);
  if ($d === '') return '';
  if (strlen($d) <= 11) {
    $d = str_pad($d, 11, '0', STR_PAD_LEFT);
    return substr($d,0,3).'.'.substr($d,3,3).'.'.substr($d,6,3).'-'.substr($d,9,2);
  }
  $d = substr(str_pad($d, 14, '0', STR_PAD_LEFT), 0, 14);
  return substr($d,0,2).'.'.substr($d,2,3).'.'.substr($d,5,3).'/'.substr($d,8,4).'-'.substr($d,12,2);
}

/* ==========================================================================
   REGRA DO ESTOQUE (a mais importante)
   "Em uso" NÃO é gravado: é a soma das letras das demandas com status
   != 'concluido'. Livre = cadastrado - em uso.
   ========================================================================== */

/* Mapa [tipo_id][caractere] = qtd em uso, somando demandas ativas.
   $excl = id de demanda a excluir do cálculo (ao editar). */
function in_use_map(array $demands, ?int $excl = null): array {
  $m = [];
  foreach ($demands as $d) {
    if ($d['status'] === 'concluido' || (int)$d['id'] === (int)$excl) continue;
    foreach ($d['items'] as $it) {
      $tid = $it['typeId'];
      if ($tid === null) continue;
      foreach (word_chars($it['word']) as $c) {
        $m[$tid][$c] = ($m[$tid][$c] ?? 0) + 1;
      }
    }
  }
  return $m;
}

/* Lista de faltantes para um conjunto de itens.
   Retorna [ ['type'=>label, 'list'=>[['ch'=>'A','txt'=>'falta 2'], ...]], ... ] */
function missing_items(array $types, array $demands, array $items, ?int $excl = null): array {
  $used = in_use_map($demands, $excl);
  $need = [];
  foreach ($items as $it) {
    $tid = $it['typeId'];
    if ($tid === null) continue;
    foreach (word_chars($it['word']) as $c) $need[$tid][$c] = ($need[$tid][$c] ?? 0) + 1;
  }
  $out = [];
  foreach ($need as $tid => $chars) {
    $t = type_by_id($types, (int)$tid);
    $list = [];
    foreach ($chars as $c => $qtyNeeded) {
      $has  = $t && array_key_exists($c, $t['qty']);
      $free = ($has ? $t['qty'][$c] : 0) - (($used[$tid][$c] ?? 0));
      $lack = $qtyNeeded - max(0, $free);
      if ($lack > 0) $list[] = ['ch' => $c, 'txt' => $has ? 'falta ' . $lack : 'não cadastrado'];
    }
    if ($list) $out[] = ['type' => type_label($t), 'list' => $list];
  }
  return $out;
}

/* ==========================================================================
   FINANCEIRO — agregação por período + tendência (regressão linear)
   Receita = total das demandas pela DATA DE ENTREGA.
   Despesa recorrente: 1x por mês desde 'inicio'; pontual: na data.
   ========================================================================== */
function pdate(?string $iso): ?int {
  if (!$iso) return null;
  $p = explode('-', substr($iso, 0, 10));
  if (count($p) < 3) return null;
  return (int)mktime(0,0,0, (int)$p[1], (int)$p[2], (int)$p[0]);
}

function fin_report(array $demands, array $expenses, string $period, array $MES): array {
  $now = mktime(0,0,0, (int)date('n'), (int)date('j'), (int)date('Y'));
  $y = (int)date('Y', $now); $mo = (int)date('n', $now) - 1; // 0-based
  $B = [];

  if ($period === 'semanal') {
    $dow = (int)date('w', $now);                 // 0=dom
    $startW = strtotime('-' . (($dow + 6) % 7) . ' day', $now);
    for ($i = 11; $i >= 0; $i--) {
      $a = strtotime('-' . (7 * $i) . ' day', $startW);
      $b = strtotime('+7 day', $a);
      $B[] = ['a' => $a, 'b' => $b, 'label' => date('d', $a) . '/' . date('m', $a)];
    }
  } elseif ($period === 'mensal') {
    for ($i = 11; $i >= 0; $i--) {
      $a = mktime(0,0,0, $mo - $i + 1, 1, $y);
      $b = mktime(0,0,0, $mo - $i + 2, 1, $y);
      $am = (int)date('n', $a) - 1;
      $lbl = $MES[$am] . (($am === 0 || $i === 11) ? ' ' . substr(date('Y', $a), 2) : '');
      $B[] = ['a' => $a, 'b' => $b, 'label' => $lbl];
    }
  } else { // anual
    for ($i = 2; $i >= 0; $i--) {
      $a = mktime(0,0,0, 1, 1, $y - $i);
      $b = mktime(0,0,0, 1, 1, $y - $i + 1);
      $B[] = ['a' => $a, 'b' => $b, 'label' => (string)($y - $i) . ($i === 0 ? ' *' : '')];
    }
  }
  foreach ($B as &$bk) { $bk['rev'] = 0.0; $bk['exp'] = 0.0; $bk['n'] = 0; } unset($bk);

  $findBucket = function (?int $dt) use (&$B) {
    if ($dt === null) return null;
    foreach ($B as $i => $bk) if ($dt >= $bk['a'] && $dt < $bk['b']) return $i;
    return null;
  };

  foreach ($demands as $d) {
    $i = $findBucket(pdate($d['dDate']));
    if ($i !== null) { $B[$i]['rev'] += demand_total($d); $B[$i]['n']++; }
  }
  foreach ($expenses as $e) {
    $amt = (float)$e['valor'];
    if ($e['tipo'] === 'pontual') {
      $i = $findBucket(pdate($e['data']));
      if ($i !== null) $B[$i]['exp'] += $amt;
      continue;
    }
    $s0 = pdate($e['inicio']) ?? mktime(0,0,0,1,1,2000);
    $s1 = mktime(0,0,0, (int)date('n', $s0), 1, (int)date('Y', $s0));
    foreach ($B as $idx => $bk) {
      if ($period === 'semanal') { if ($s0 < $bk['b']) $B[$idx]['exp'] += $amt * 12 / 52; }
      elseif ($period === 'mensal') { if ($s0 < $bk['b']) $B[$idx]['exp'] += $amt; }
      else { for ($m = 0; $m < 12; $m++) { $ms = mktime(0,0,0, $m+1, 1, (int)date('Y', $bk['a'])); if ($ms >= $s1 && $ms <= $now) $B[$idx]['exp'] += $amt; } }
    }
  }

  $n = count($B);
  $xm = ($n - 1) / 2;
  $ym = array_sum(array_column($B, 'rev')) / max(1, $n);
  $nu = 0.0; $de = 0.0;
  foreach ($B as $i => $bk) { $nu += ($i - $xm) * ($bk['rev'] - $ym); $de += ($i - $xm) ** 2; }
  $slope = $de ? $nu / $de : 0;
  $tr = [];
  foreach ($B as $i => $bk) $tr[$i] = max(0, $ym + $slope * ($i - $xm));

  $maxVals = array_merge(array_column($B, 'rev'), array_column($B, 'exp'), $tr, [1]);
  $max = max($maxVals) * 1.1;

  $last = $B[$n-1]['rev'];
  $prev = $n >= 2 ? $B[$n-2]['rev'] : 0;
  $vp = $prev ? ($last - $prev) / $prev * 100 : 0;
  $sp = $ym ? $slope / $ym * 100 : 0;
  $unit = ['semanal'=>'semana','mensal'=>'mês','anual'=>'ano'][$period];
  $pct = fn($v) => ($v >= 0 ? '+' : '') . str_replace('.', ',', number_format($v, 1, '.', '')) . '%';

  $totRev = array_sum(array_column($B, 'rev'));
  $totExp = array_sum(array_column($B, 'exp'));

  $buckets = [];
  foreach ($B as $bk) {
    $buckets[] = [
      'label' => $bk['label'],
      'revH'  => ($bk['rev'] / $max * 100),
      'expH'  => ($bk['exp'] / $max * 100),
      'tip'   => $bk['label'] . ' · Receita ' . brl($bk['rev']) . ' · Despesas ' . brl($bk['exp']) . ' · ' . $bk['n'] . ' demandas',
    ];
  }
  $pts = [];
  foreach ($tr as $i => $v) $pts[] = number_format(($i + 0.5) / $n * 100, 2, '.', '') . ',' . number_format(100 - $v / $max * 100, 2, '.', '');

  return [
    'buckets'    => $buckets,
    'trendPts'   => implode(' ', $pts),
    'trendLabel' => $slope >= 0 ? 'Crescendo' : 'Em queda',
    'trendTxt'   => $pct($sp) . ' por ' . $unit,
    'trendBg'    => $slope >= 0 ? '#DDF3EC' : '#FBE5E1',
    'trendFg'    => $slope >= 0 ? '#17694F' : '#A3321F',
    'varTxt'     => $pct($vp) . ' vs ' . $unit . ' anterior',
    'varFg'      => $vp >= 0 ? '#17694F' : '#A3321F',
    'totRev'     => brl($totRev),
    'totExp'     => brl($totExp),
    'result'     => brl($totRev - $totExp),
    'resFg'      => ($totRev - $totExp) >= 0 ? '#17694F' : '#A3321F',
    'avg'        => brl($totRev / max(1,$n)) . '/' . $unit,
    'isYear'     => $period === 'anual',
  ];
}

/* ---------- Paginador numérico reutilizável (‹ 1 2 3 ›) ---------- */
function fk_paginator(callable $url, int $page, int $pages, int $total, int $per): string {
  if ($total <= 0) return '';
  $nums = [];
  if ($pages <= 7) { $nums = range(1, $pages); }
  else {
    $nums[] = 1;
    if ($page > 3) $nums[] = '…';
    foreach ([$page-1, $page, $page+1] as $p) if ($p > 1 && $p < $pages) $nums[] = $p;
    if ($page < $pages - 2) $nums[] = '…';
    $nums[] = $pages;
  }
  $from = ($page-1)*$per + 1; $to = min($total, $page*$per);
  $h  = '<nav class="fk-paginator" aria-label="Paginação"><span class="fk-pag-info">' . $from . '–' . $to . ' de ' . $total . '</span><div class="fk-pag-nums">';
  $h .= '<a class="fk-pag-btn' . ($page<=1?' disabled':'') . '" ' . ($page>1?'href="'.h($url($page-1)).'"':'') . ' aria-label="Anterior">‹</a>';
  foreach ($nums as $n) {
    if ($n === '…') $h .= '<span class="fk-pag-gap">…</span>';
    else $h .= '<a class="fk-pag-btn' . ($n===$page?' on':'') . '" href="' . h($url((int)$n)) . '">' . $n . '</a>';
  }
  $h .= '<a class="fk-pag-btn' . ($page>=$pages?' disabled':'') . '" ' . ($page<$pages?'href="'.h($url($page+1)).'"':'') . ' aria-label="Próxima">›</a>';
  $h .= '</div></nav>';
  return $h;
}

/* ---------- AJAX ---------- */
function is_ajax(): bool {
  return !empty($_POST['ajax']) || (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch');
}
function json_out(array $d): never {
  header('Content-Type: application/json; charset=utf-8');
  echo json_encode($d, JSON_UNESCAPED_UNICODE);
  exit;
}

/* ---------- Flash / toast via sessão ---------- */
function flash(string $msg): void { $_SESSION['flash'] = $msg; }
function take_flash(): string { $m = $_SESSION['flash'] ?? ''; unset($_SESSION['flash']); return $m; }

/* redireciona de volta mantendo a origem */
function redirect(string $to): never { header('Location: ' . $to); exit; }
function back(string $fallback): never { redirect($_POST['_back'] ?? $_SERVER['HTTP_REFERER'] ?? $fallback); }

/* tamanho de arquivo legível (12,4 KB / 1,2 MB) */
function bytes_label(int $b): string {
  if ($b < 1024) return $b . ' B';
  if ($b < 1048576) return str_replace('.', ',', number_format($b / 1024, 1)) . ' KB';
  return str_replace('.', ',', number_format($b / 1048576, 1)) . ' MB';
}
