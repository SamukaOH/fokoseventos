<?php
/* nf.php — baixa um anexo (nota fiscal) guardado no banco. */
require __DIR__ . '/config.php';
require __DIR__ . '/inc/helpers.php';
require __DIR__ . '/inc/auth.php';

$me = require_staff();
$id = (int)($_GET['id'] ?? 0);

$st = db()->prepare('SELECT nome, mime, tamanho, conteudo FROM demanda_anexos WHERE id = ?');
$st->execute([$id]);
$a = $st->fetch();
if (!$a) { http_response_code(404); exit('Anexo não encontrado.'); }

$nome = preg_replace('/[^A-Za-z0-9 ._-]/u', '_', (string)$a['nome']);
header('Content-Type: ' . ($a['mime'] ?: 'application/octet-stream'));
header('Content-Length: ' . strlen((string)$a['conteudo']));
header('Content-Disposition: attachment; filename="' . $nome . '"');
header('X-Content-Type-Options: nosniff');
echo $a['conteudo'];
