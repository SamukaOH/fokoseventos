<?php
/* ==========================================================================
   FOKOS · Sistema de Gestão de Letreiros
   config.php — conexão PDO, sessão e constantes do app
   --------------------------------------------------------------------------
   Ajuste as credenciais abaixo conforme o seu XAMPP (padrão: root sem senha).
   ========================================================================== */

declare(strict_types=1);

/* ---------- Credenciais do banco ----------
   Em produção (Railway) lê das variáveis de ambiente do serviço MySQL.
   Localmente (XAMPP) usa os padrões abaixo. */
$__pass = getenv('MYSQLPASSWORD');
if ($__pass === false) $__pass = getenv('DB_PASS');
if ($__pass === false) $__pass = '';
define('DB_HOST', getenv('MYSQLHOST') ?: getenv('DB_HOST') ?: '127.0.0.1');
define('DB_PORT', getenv('MYSQLPORT') ?: getenv('DB_PORT') ?: '3306');
define('DB_NAME', getenv('MYSQLDATABASE') ?: getenv('DB_NAME') ?: 'fokos_letreiros');
define('DB_USER', getenv('MYSQLUSER') ?: getenv('DB_USER') ?: 'root');
define('DB_PASS', $__pass);
define('DB_CHARSET', 'utf8mb4');

/* ---------- Constantes de domínio (espelham o K do protótipo) ---------- */
const LETTERS = ['A','B','C','D','E','F','G','H','I','J','K','L','M','N','O','P','Q','R','S','T','U','V','W','X','Y','Z'];
const DIGITS  = ['0','1','2','3','4','5','6','7','8','9'];
const PRESETS = ['♥','!','?','&','★','#','@','+','♪','☺'];

$STATUS = [
  'pendente'  => ['label' => 'Entrega pendente', 'fg' => '#8A5A00', 'bg' => '#FFF1CC'],
  'andamento' => ['label' => 'Em andamento',     'fg' => '#1F47A8', 'bg' => '#E3EAFB'],
  'retirado'  => ['label' => 'Retirado',         'fg' => '#5B3AA6', 'bg' => '#ECE6FA'],
  'concluido' => ['label' => 'Concluído',        'fg' => '#17694F', 'bg' => '#DDF3EC'],
];
$STATUS_ORDER = ['pendente','andamento','retirado','concluido'];

$ROLES = [
  'admin'     => ['label' => 'Admin',     'fg' => '#141414', 'bg' => '#F2A900', 'desc' => 'Acesso total, inclusive gestão de usuários.'],
  'user'      => ['label' => 'Usuário',   'fg' => '#1F47A8', 'bg' => '#E3EAFB', 'desc' => 'Demandas, estoque e financeiro.'],
  'motorista' => ['label' => 'Motorista', 'fg' => '#17694F', 'bg' => '#DDF3EC', 'desc' => 'App do motorista com entregas e retiradas atribuídas.'],
];

$TITLES = [
  'dashboard'  => 'Visão geral',
  'demandas'   => 'Demandas',
  'estoque'    => 'Estoque de letras',
  'financeiro' => 'Financeiro',
  'config'     => 'Configurações',
  'perfil'     => 'Meu perfil',
];

$MES  = ['jan','fev','mar','abr','mai','jun','jul','ago','set','out','nov','dez'];
$DIAS = ['dom','seg','ter','qua','qui','sex','sáb'];
$KINDS = ['Carro','Utilitário','Van','Caminhão','Moto'];
$CATS  = ['Estrutura','Veículos','Combustível','Manutenção','Pessoal','Marketing','Serviços','Outros'];
$TYPE_SUG = ['Caixa fechada','Caixa aberta','Lâmpadas','Neon LED','Acrílico'];
$SIZE_SUG = ['40 cm','60 cm','1,00 m','1,20 m','1,50 m'];

/* ---------- Conexão PDO ---------- */
function db(): PDO {
  static $pdo = null;
  if ($pdo !== null) return $pdo;
  $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;
  try {
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
      PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
      PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
      PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
  } catch (PDOException $e) {
    http_response_code(500);
    exit('Falha ao conectar no banco. Rode <a href="install.php">install.php</a> e confira as credenciais em config.php. Detalhe: ' . htmlspecialchars($e->getMessage()));
  }
  return $pdo;
}

/* ---------- Sessão ---------- */
if (session_status() === PHP_SESSION_NONE) {
  session_name('fokos_sess');
  session_start();
}

/* URL base do app (para montar links/redirects corretamente em subpastas) */
function base_url(): string {
  $dir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
  // sobe um nível quando estivermos dentro de /motorista ou /acoes
  if (preg_match('#/(motorista|acoes)$#', $dir)) $dir = dirname($dir);
  return rtrim($dir, '/');
}
