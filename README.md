# FOKOS · Sistema de Gestão de Letreiros

Reconstrução em **PHP 8 + MySQL/MariaDB (PDO)** para **XAMPP** do protótipo *Fokos Letreiros* —
ERP de letreiros iluminados para eventos. Sem framework, JS sem template literals.

## Como rodar no XAMPP

1. Copie a pasta `fokos-letreiros/` para dentro de `htdocs/`
   (ex.: `C:\xampp\htdocs\fokos-letreiros`).
2. Inicie **Apache** e **MySQL** pelo painel do XAMPP.
3. (Opcional) Ajuste as credenciais do banco em `config.php` — o padrão do XAMPP
   já é `root` sem senha, então normalmente não precisa mexer.
4. Abra no navegador: **http://localhost/fokos-letreiros/install.php**
   Isso cria o banco `fokos_letreiros`, todas as tabelas e os **dados de exemplo**
   (≈3 anos de demandas, tipos de letra, usuários e despesas).
5. Clique em **“Ir para o login”** ou acesse **http://localhost/fokos-letreiros/login.php**.

> Se mudar o nome da pasta, tudo continua funcionando — os links usam caminho relativo.

## Acessos de teste (senha de todos: `123456`)

| Papel      | E-mail             | O que vê                                         |
|------------|--------------------|--------------------------------------------------|
| Admin      | `admin@fokos.com`  | Tudo, incluindo **Configurações** (usuários)     |
| Usuário    | `bruno@fokos.com`  | Demandas, estoque e financeiro                   |
| Motorista  | `carlos@fokos.com` | Só o **app do motorista** (entregas/retiradas)   |
| Motorista  | `diego@fokos.com`  | idem                                             |

Equipe entra em `login.php`; motoristas em `motorista/login.php`.

## Estrutura

```
config.php            Conexão PDO, sessão, constantes (STATUS, ROLES, categorias…)
schema.sql            Migração do banco (6 tabelas, utf8mb4)
install.php           Cria banco + schema + popula dados de exemplo
inc/
  helpers.php         Formatação, normalização de palavras, REGRA DE ESTOQUE, financeiro
  auth.php            Login e permissões (admin / user / motorista)
  layout.php          Casca do painel (sidebar + topbar, responsivo)
  _chart.php          Gráfico SVG (barras receita/despesa + tendência)
login.php logout.php  Login da equipe
index.php             Dashboard (KPIs, estoque, receita anual, eventos em andamento)
demandas.php          Lista de demandas (filtros, busca, paginação)
demanda.php           Detalhe (status, Waze/Maps/WhatsApp, editar, excluir)
demanda_form.php      Criar/editar demanda (valida estoque em transação)
estoque.php           Estoque por tipo (A–Z, 0–9, símbolos) com livre/em-uso calculado
financeiro.php        KPIs do mês, gráfico semanal/mensal/anual, despesas
perfil.php            Editar o próprio perfil
configuracoes.php     Admin: usuários (CRUD) + restaurar dados de exemplo
acoes/                Handlers POST: demandas, estoque, financeiro, usuarios
motorista/            App do motorista: login, index (a fazer/concluídas), status
assets/               app.css, app.js, logo.png
```

## Regras de negócio (iguais ao protótipo)

- **Estoque “em uso” não é gravado** — é calculado somando as letras das demandas com
  status ≠ *concluído* (`in_use_map()`). Criar uma demanda “reserva” letras; concluir
  “devolve”. Ao salvar uma demanda ativa, o sistema valida **dentro de uma transação**
  que há letras livres suficientes para cada caractere; se faltar, mostra a lista de
  faltantes (`missing_items()`). Reativar uma demanda concluída refaz essa checagem.
- **Palavras** são normalizadas: maiúsculas, sem acento (José → J O S E), sem espaços,
  **mantendo símbolos** (♥ ★ & …). Total do item = nº de peças × valor por letra.
- **Financeiro**: receita = total das demandas pela **data de entrega**
  (semana/mês/ano); despesa recorrente conta 1×/mês desde o início; pontual na data.
  A tendência é uma **regressão linear** sobre a receita dos períodos.
- **Permissões**: `admin` (tudo), `user` (tudo menos Configurações), `motorista`
  (somente o app). Senhas com `password_hash()` / `password_verify()`.

## Observações técnicas

- Requer extensões `pdo_mysql` e `mbstring` (ambas já habilitadas no XAMPP padrão).
- `utf8mb4` em todo o banco para aceitar qualquer símbolo de letreiro.
- Para **restaurar os dados de exemplo** a qualquer momento: Configurações →
  “Restaurar dados de exemplo” (ou rode `install.php` de novo). **Isso apaga tudo.**
- Deploy (Railway/`php:8.2-apache`): basta apontar o `DocumentRoot` para esta pasta e
  ajustar as credenciais em `config.php` pelas variáveis do ambiente, se preferir.

## Deploy no Railway (Docker, php:8.2-apache)

O projeto já vem pronto para o Railway:
- `Dockerfile` usa `php:8.2-apache` com `pdo_mysql` e `mbstring`.
- `docker-entrypoint.sh` faz o Apache ouvir na porta que o Railway injeta (`$PORT`).
- `config.php` lê as credenciais do banco das variáveis de ambiente do Railway
  (`MYSQLHOST`, `MYSQLPORT`, `MYSQLDATABASE`, `MYSQLUSER`, `MYSQLPASSWORD`),
  com fallback para o XAMPP local.

Passos:
1. No Railway, no mesmo projeto, adicione um banco **MySQL** (New → Database → MySQL).
2. No serviço do app (este reppositório), em **Variables**, use *Reference* para
   herdar do MySQL: `MYSQLHOST`, `MYSQLPORT`, `MYSQLDATABASE`, `MYSQLUSER`, `MYSQLPASSWORD`.
   (Ou o Railway já injeta se os serviços estiverem no mesmo projeto.)
3. Faça o deploy (push para o GitHub conectado ao Railway).
4. Abra uma vez `https://SEU-APP.up.railway.app/install.php` para criar as tabelas
   e os dados de exemplo. (Depois pode acessar `/login.php`.)
5. (Se vier do XAMPP com símbolos/emojis) rode uma vez `/migracao-simbolos.php`.

Acessos de teste: `admin@fokos.com` / `123456` (e `carlos@fokos.com` para o motorista).
