<?php
/* ==========================================================================
   install.php — cria o banco, as tabelas e popula os dados de exemplo
   (porta a função seed() do protótipo). Rode UMA vez após ajustar config.php.
   Abra http://localhost/fokos-letreiros/install.php
   ========================================================================== */

declare(strict_types=1);
require __DIR__ . '/config.php';
require __DIR__ . '/inc/helpers.php';

header('Content-Type: text/html; charset=utf-8');
echo '<meta charset="utf-8"><body style="font-family:system-ui;max-width:760px;margin:40px auto;line-height:1.6;color:#141414">';
echo '<h1 style="font-weight:800">FOKOS · Instalação</h1>';

/* 1) cria o database (no Railway o banco já existe; ignore se não tiver permissão) */
try {
  $root = new PDO('mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';charset=' . DB_CHARSET, DB_USER, DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
  $root->exec('CREATE DATABASE IF NOT EXISTS `' . DB_NAME . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
  echo '<p>✅ Banco <b>' . DB_NAME . '</b> pronto.</p>';
} catch (PDOException $e) {
  // Railway/host gerenciado: o database já existe e o usuário pode não poder criá-lo. Seguimos.
  echo '<p>ℹ️ Usando o banco <b>' . DB_NAME . '</b> já existente.</p>';
}

try {
  $pdo = db();
} catch (Throwable $e) {
  exit('<p style="color:#A3321F">❌ Não consegui conectar no banco <b>' . h(DB_NAME) . '</b>. Confira as variáveis de ambiente / credenciais.<br>' . h($e->getMessage()) . '</p>');
}

/* 2) roda o schema (sem o CREATE DATABASE, que já fizemos) */
$sql = file_get_contents(__DIR__ . '/schema.sql');
$sql = preg_replace('/CREATE DATABASE.*?;/s', '', $sql, 1);
$sql = preg_replace('/USE\s+`?[^;]+`?;/', '', $sql, 1);
$pdo->exec($sql);
echo '<p>✅ Tabelas criadas.</p>';

/* ---------- SEED (porta do protótipo) ---------- */
$x = 20261028;
$r = function () use (&$x) { $x = ($x * 16807) % 2147483647; return ($x - 1) / 2147483646; };
$pick = function (array $a) use ($r) { return $a[(int)floor($r() * count($a))]; };
$today = mktime(0,0,0, (int)date('n'), (int)date('j'), (int)date('Y'));
$iso = fn(int $ts) => date('Y-m-d', $ts);
$off = fn(int $n) => date('Y-m-d', strtotime(($n>=0?'+':'') . $n . ' day', $today));

$mkQty = function (int $base, array $syms) {
  $q = [];
  foreach (LETTERS as $c) $q[$c] = (strpos('AEIOSRNML', $c) !== false) ? $base * 2 : $base;
  foreach (DIGITS as $c)  $q[$c] = max(2, $base - 1);
  foreach ($syms as $c)   $q[$c] = 4;
  return $q;
};

/* 2a) tipos de letra + estoque_itens */
$typesSeed = [
  ['Caixa fechada', '1,00 m', 180, 390, 90, ['♥','!'], $mkQty(4, ['♥','!'])],
  ['Caixa fechada', '60 cm',  110, 240, 55, ['♥','★'], $mkQty(3, ['♥','★'])],
  ['Caixa aberta (lâmpadas)', '1,20 m', 260, 520, 120, ['♥','&'], $mkQty(2, ['♥','&'])],
];
$typesSeed[0][6]['Y'] = 1; $typesSeed[0][6]['W'] = 1; // t1 tem só 1 Y e 1 W

$insType = $pdo->prepare('INSERT INTO tipos_letra (modelo,tamanho,custo_unit,venda_unit,locacao_unit) VALUES (?,?,?,?,?)');
$insItem = $pdo->prepare('INSERT INTO estoque_itens (tipo_id,caractere,is_simbolo,quantidade) VALUES (?,?,?,?)');
$typeIds = [];
foreach ($typesSeed as $ts) {
  [$modelo,$tam,$cost,$sale,$rent,$syms,$qty] = $ts;
  $insType->execute([$modelo,$tam,$cost,$sale,$rent]);
  $tid = (int)$pdo->lastInsertId();
  $typeIds[] = $tid;
  foreach (array_merge(LETTERS, DIGITS) as $c) $insItem->execute([$tid, $c, 0, $qty[$c] ?? 0]);
  foreach ($syms as $c) $insItem->execute([$tid, $c, 1, $qty[$c] ?? 0]);
}
echo '<p>✅ ' . count($typeIds) . ' tipos de letra + estoque cadastrados.</p>';

/* 2b) usuários */
$hash = fn(string $p) => password_hash($p, PASSWORD_DEFAULT);
$usersSeed = [
  ['Ana Fokos',   'admin@fokos.com',   '(11) 98888-1000', 'admin',     null],
  ['Bruno Lima',  'bruno@fokos.com',   '(11) 97777-2000', 'user',      null],
  ['Carlos Souza','carlos@fokos.com',  '(11) 96666-3000', 'motorista', ['Utilitário','Fiat Fiorino','FKS-2A19','Branco','04512378890','B']],
  ['Diego Alves', 'diego@fokos.com',   '(11) 95555-4000', 'motorista', ['Van','Renault Master','LTR-8C42','Prata','07788123345','D']],
];
$insUser = $pdo->prepare('INSERT INTO usuarios (nome,email,telefone,senha_hash,papel,veiculo_tipo,veiculo_modelo,veiculo_placa,veiculo_cor,cnh_numero,cnh_categoria) VALUES (?,?,?,?,?,?,?,?,?,?,?)');
$userIds = [];
foreach ($usersSeed as $us) {
  [$nome,$email,$tel,$papel,$v] = $us;
  $insUser->execute([$nome,$email,$tel,$hash('123456'),$papel, $v[0]??null,$v[1]??null,$v[2]??null,$v[3]??null,$v[4]??null,$v[5]??null]);
  $userIds[] = (int)$pdo->lastInsertId();
}
$drivers = [$userIds[2], $userIds[3]]; // Carlos, Diego
echo '<p>✅ ' . count($userIds) . ' usuários (senha de todos: <b>123456</b>).</p>';

/* 2c) demandas (histórico concluído + ativas) */
$clients = ['Júlia Martins','Pedro Henrique','Camila Rocha','Ricardo Nunes','Fernanda Dias','Lucas Prado','Mariana Costa','Bianca Teixeira','Rafael Gomes','Patrícia Melo','Thiago Ramos','Larissa Pinto'];
$events  = ['Casamento','Aniversário de 15 anos','Chá revelação','Formatura','Evento corporativo','Aniversário infantil','Noivado','Bodas de prata'];
$words   = ['AMOR','LOVE','SIM','FELIZ','BABY','NOIVOS','FESTA','15 ANOS','30','MARIA','JOAO','CASA'];
$addrs   = ['Rua Augusta, 1500 - Consolação, São Paulo - SP','Av. Paulista, 900 - Bela Vista, São Paulo - SP','Rua dos Pinheiros, 420 - Pinheiros, São Paulo - SP','Alameda Santos, 77 - Jardins, São Paulo - SP','Rua Harmonia, 250 - Vila Madalena, São Paulo - SP','Av. Brigadeiro Faria Lima, 3000 - Itaim Bibi, São Paulo - SP'];
$phoneGen = function () use ($r) { return '(11) 9' . (1000 + (int)floor($r()*8999)) . '-' . (1000 + (int)floor($r()*8999)); };
$rentOf = fn(int $tid) => (float)$typesSeed[array_search($tid, $typeIds)][4];

$insDem  = $pdo->prepare('INSERT INTO demandas (codigo,cliente,evento,responsavel,telefone,endereco,observacoes,frete,data_entrega,hora_entrega,data_retirada,hora_retirada,motorista_entrega_id,motorista_retirada_id,status,valor_total,criado_em) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
$insDemItem = $pdo->prepare('INSERT INTO demanda_itens (demanda_id,tipo_id,palavra,valor_letra,qtd_pecas,subtotal) VALUES (?,?,?,?,?,?)');

$pdo->beginTransaction();
$n = 1;
$addDemand = function (array $d) use (&$n, $insDem, $insDemItem) {
  $itemsTotal = 0.0; $pcs = [];
  foreach ($d['items'] as $it) {
    $cnt = count(word_chars($it['word']));
    $sub = $cnt * $it['unit'];
    $itemsTotal += $sub;
    $pcs[] = [$it['typeId'], $it['word'], $it['unit'], $cnt, $sub];
  }
  $total = $itemsTotal + $d['freight'];
  $insDem->execute([$d['code'],$d['client'],$d['event'],$d['contact'],$d['phone'],$d['address'],$d['notes'],$d['freight'],$d['dDate'],$d['dTime'],$d['pDate'],$d['pTime'],$d['dDriver'],$d['pDriver'],$d['status'],$total,$d['createdAt']]);
  $did = (int)db()->lastInsertId();
  foreach ($pcs as $p) $insDemItem->execute([$did,$p[0],$p[1],$p[2],$p[3],$p[4]]);
};

for ($k = 36; $k >= 0; $k--) {
  $m0 = mktime(0,0,0, (int)date('n') - $k, 1, (int)date('Y'));
  $daysInMonth = (int)date('t', $m0);
  $days = $k === 0 ? ((int)date('j') - 1) : $daysInMonth;
  if ($days <= 0) continue;
  $mon = (int)date('n', $m0) - 1;
  $season = in_array($mon, [11,4,5], true) ? 1.35 : 1;
  $cnt = (int)round((5 + (36 - $k) * 0.32 + $r() * 3) * $season * ($k === 0 ? $days / 30 : 1));
  for ($i = 0; $i < $cnt; $i++) {
    $ddTs = mktime(0,0,0, (int)date('n', $m0), 1 + (int)floor($r() * $days), (int)date('Y', $m0));
    $pdTs = strtotime('+1 day', $ddTs);
    $items = [];
    $ni = $r() < 0.25 ? 2 : 1;
    for ($j = 0; $j < $ni; $j++) { $tid = $pick($typeIds); $items[] = ['typeId'=>$tid,'word'=>$pick($words),'unit'=>$rentOf($tid)]; }
    $cl = $pick($clients);
    $addDemand([
      'code' => '#' . (1000 + $n), 'client' => $cl, 'event' => $pick($events), 'contact' => $cl,
      'phone' => $phoneGen(), 'address' => $pick($addrs), 'notes' => '',
      'items' => $items, 'freight' => 60 + (int)floor($r() * 12) * 10,
      'dDate' => $iso($ddTs), 'dTime' => '14:00', 'pDate' => $iso($pdTs), 'pTime' => '10:00',
      'dDriver' => $pick($drivers), 'pDriver' => $pick($drivers), 'status' => 'concluido', 'createdAt' => $iso($ddTs) . ' 09:00:00',
    ]);
    $n++;
  }
}

/* demandas ativas fixas */
$act = [
  ['pendente',  1, [[0,'LOVE'],[1,'♥']],     'Júlia Martins',   'Casamento Júlia & Pedro'],
  ['pendente',  2, [[1,'FELIZ 15']],          'Fernanda Dias',   'Aniversário de 15 anos'],
  ['pendente',  5, [[0,'ISABELA']],           'Camila Rocha',    'Chá revelação'],
  ['andamento',-1, [[0,'SIM'],[1,'AMOR']],    'Ricardo Nunes',   'Noivado Ricardo & Lia'],
  ['andamento', 0, [[2,'MR & MRS']],          'Bianca Teixeira', 'Casamento Bianca & Rafa'],
  ['retirado', -3, [[1,'BABY']],              'Larissa Pinto',   'Chá de bebê'],
];
foreach ($act as $i => $a) {
  [$st,$o,$its,$cl,$ev] = $a;
  $items = [];
  foreach ($its as $pair) { $tid = $typeIds[$pair[0]]; $items[] = ['typeId'=>$tid,'word'=>$pair[1],'unit'=>$rentOf($tid)]; }
  $addDemand([
    'code' => '#' . (1000 + $n), 'client' => $cl, 'event' => $ev, 'contact' => $cl,
    'phone' => $phoneGen(), 'address' => $addrs[$i % count($addrs)],
    'notes' => $i === 0 ? 'Entrada pela doca lateral. Falar com a cerimonialista antes de montar.' : '',
    'items' => $items, 'freight' => 120 + $i * 10,
    'dDate' => $off($o), 'dTime' => '15:00', 'pDate' => $off($o + 1), 'pTime' => '10:00',
    'dDriver' => $i % 2 ? $drivers[1] : $drivers[0], 'pDriver' => $i % 2 ? $drivers[0] : $drivers[1],
    'status' => $st, 'createdAt' => $off($o - 10) . ' 09:00:00',
  ]);
  $n++;
}
$pdo->commit();
echo '<p>✅ ' . ($n - 1) . ' demandas geradas (histórico + ativas).</p>';

/* 2d) despesas */
$start = date('Y-m-d', mktime(0,0,0, (int)date('n'), 1, (int)date('Y') - 3));
$insExp = $pdo->prepare('INSERT INTO despesas (tipo,descricao,categoria,valor,dia_vencimento,data,inicio) VALUES (?,?,?,?,?,?,?)');
$exp = [
  ['recorrente','Aluguel do galpão','Estrutura',2400,5,null,$start],
  ['recorrente','Internet e telefone','Estrutura',180,10,null,$start],
  ['recorrente','Seguro dos veículos','Veículos',420,15,null,$start],
  ['recorrente','Contabilidade','Serviços',650,20,null,$start],
  ['pontual','Manutenção de lâmpadas','Manutenção',380,null,$off(-12),null],
  ['pontual','Impulsionamento Instagram','Marketing',300,null,$off(-8),null],
  ['pontual','Novas letras 60 cm','Estrutura',1800,null,$off(-40),null],
  ['pontual','Troca de pneus','Veículos',960,null,$off(-70),null],
];
foreach ($exp as $e) $insExp->execute($e);
for ($k = 36; $k >= 0; $k--) {
  $d = $k === 0 ? strtotime($off(-2)) : mktime(0,0,0, (int)date('n') - $k, 12, (int)date('Y'));
  $insExp->execute(['pontual','Combustível','Combustível', 380 + (int)floor($r()*30)*10, null, date('Y-m-d',$d), null]);
}
echo '<p>✅ Despesas recorrentes e pontuais cadastradas.</p>';

echo '<hr><p style="font-size:18px">🎉 Instalação concluída.</p>';
echo '<p><a href="' . base_url() . '/login.php" style="display:inline-block;background:#141414;color:#fff;padding:12px 20px;border-radius:10px;font-weight:700;text-decoration:none">Ir para o login →</a></p>';
echo '<p style="color:#77756F;font-size:13px">Equipe: <b>admin@fokos.com</b> · Motorista: <b>carlos@fokos.com</b> · senha <b>123456</b>.</p>';
echo '</body>';
