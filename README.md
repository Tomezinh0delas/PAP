# Loona — Marketplace de Moda

Marketplace português para comprar e vender roupa, sneakers e acessórios em segunda mão. Projeto desenvolvido no âmbito da Prova de Aptidão Profissional (PAP).

![Status](https://img.shields.io/badge/Status-PAP%20Final-22b573?style=flat-square)
![PHP](https://img.shields.io/badge/PHP-8.2-4898d4?style=flat-square)
![MySQL](https://img.shields.io/badge/MySQL-5.7%2B-4898d4?style=flat-square)
![License](https://img.shields.io/badge/License-Educational-aaaaaa?style=flat-square)

---

## Índice

1. [Visão Geral](#visão-geral)
2. [Funcionalidades](#funcionalidades)
3. [Stack Técnico](#stack-técnico)
4. [Estrutura do Projeto](#estrutura-do-projeto)
5. [Instalação](#instalação)
6. [Como Usar](#como-usar)
7. [Base de Dados](#base-de-dados)
8. [Segurança](#segurança)
9. [Desenvolvimento](#desenvolvimento)
10. [Responsividade](#responsividade)
11. [Autor](#autor)

---

## Visão Geral

Loona é uma plataforma de e-commerce C2C (consumidor para consumidor) inspirada em marketplaces como o Vinted ou o Depop. Os utilizadores podem registar-se, publicar produtos à venda, comunicar entre si, fazer encomendas, deixar avaliações e personalizar o seu feed com base em preferências pessoais.

O projeto demonstra competências em:
- Programação backend com **PHP 8.2** e prepared statements
- Modelação relacional com **MySQL** (~34 tabelas em 5 domínios)
- Desenvolvimento frontend responsivo (HTML5, CSS3, Vanilla JS)
- Segurança aplicacional (autenticação, autorização, validação)
- Design de interface centrado no utilizador

---

## Funcionalidades

### Utilizadores & Autenticação
- Registo com validação de email
- Login com `password_hash()` / `password_verify()`
- Sistema de roles: **admin**, **moderator**, **user**
- Bootstrap admin automático (primeiro utilizador registado)
- Perfis públicos com biografia, foto e estatísticas
- Preferências personalizadas (interesses, estilo, género, moeda, tamanhos)
- Sistema de amizades (pedidos, aceitar/rejeitar, lista de amigos)

### Catálogo & Produtos
- Listagem por categorias
- Filtros: categoria, vendedor, condição (novo / como novo / bom / razoável / para peças)
- Pesquisa por palavras-chave (`LIKE` em título, descrição, categoria e vendedor)
- Galeria de imagens por produto
- Variações de produto (tamanhos, cores)
- Contador de visualizações por produto

### Feed Personalizado ("Para ti")
- Scroll infinito implementado com **Intersection Observer**
- Ranking de produtos baseado em preferências do utilizador via expressões SQL `CASE`:
  - **18 pts** — categoria nas preferências do utilizador
  - **14 pts** — estilo de roupa correspondente
  - **12 pts** — palavra-chave no título
  - **7 pts** — género correspondente
  - **6 pts** — palavra-chave na descrição
  - **3 pts** — moeda preferida
- Carregamento incremental via `api/feed.php` (JSON endpoint)
- Layout adaptativo (1 / 2 / 3 colunas conforme viewport)

### Sistema de Mensagens
- Conversas privadas entre pares de utilizadores
- Contexto de produto opcional (ao iniciar conversa a partir de uma página de produto)
- Indicador de mensagens não lidas (badge no nav)
- Marcação de leitura via tabela `mensagem_lidas`
- Atualização quase-instantânea via polling (`api/msgs_poll.php`)
- Suporte para anexos (`mensagem_anexos`)

### Carrinho & Encomendas
- Adicionar/remover produtos ao carrinho
- Cálculo automático de totais
- Suporte multi-moeda
- Estados de encomenda: `pendente` → `paga` → `em_preparacao` → `enviada` → `concluida`
- Cancelamentos e reembolsos
- Tracking básico de envios

### Propostas
- Endpoint `api/proposta.php` permite enviar contrapropostas de preço ao vendedor
- Integrado com o sistema de mensagens

### Avaliações & Gamificação
- Ratings de 1 a 5 estrelas em vendedores/produtos
- Sistema de níveis baseado em volume de vendas (`user_level()`)
- Badges/conquistas (tabelas `badges` e `utilizador_badges`)
- Cálculo de "confiança" do vendedor

### Moderação & Admin
- Dashboard com estatísticas globais (`admin/index.php`)
- Gestão de utilizadores com filtros e ações (`admin/utilizadores.php`)
- Sistema de denúncias (`denuncias`)
- Registo de ações administrativas (`moderacao_acoes`)
- Log de auditoria (`audit_log`)

### Explorador de Base de Dados
- Vista em grelha de todas as tabelas (`admin/tabelas.php`)
- **Diagrama ER interativo** com SVG e linhas Bézier
- 5 domínios visuais codificados por cor:
  - 👤 Utilizadores · 📦 Produtos · 💳 Comércio · 💬 Mensagens · 🛡 Moderação
- Hover destaca tabelas relacionadas e desenha as ligações FK
- Filtro de domínios via legenda interativa

### Design & UX
- Tema claro/escuro com toggle persistente (`assets/js/theme.js`)
- Animações leves (nuvens em movimento na hero, transições)
- Tipografia DM Sans (Google Fonts)
- Navegação adaptativa: menu horizontal em desktop, drawer com hambúrguer em mobile
- Estados vazios cuidados em todas as listagens

---

## Stack Técnico

| Camada | Tecnologias |
|--------|-------------|
| **Backend** | PHP 8.2 (strict types) |
| **Base de Dados** | MySQL 5.7+ / MariaDB |
| **Acesso a Dados** | MySQLi com prepared statements |
| **Frontend** | HTML5, CSS3, Vanilla JavaScript |
| **Servidor Local** | Apache (XAMPP) |
| **Tipografia** | DM Sans (Google Fonts) |

**Métricas do projeto:**
- ~7 700 linhas de PHP
- ~6 100 linhas de CSS
- ~600 linhas de JavaScript
- 5 stylesheets e 4 scripts no frontend

---

## Estrutura do Projeto

```
PAP/
├── index.php              # Homepage (hero, categorias, trending)
├── feed.php               # Feed infinito "Para ti"
├── catalogo.php           # Catálogo com filtros e pesquisa
├── produto.php            # Página de detalhe de produto
├── sell.php               # Publicar / editar produto
├── perfil.php             # Perfil do utilizador + preferências
├── mensagens.php          # Inbox e chat
├── amigos.php             # Lista de amigos / pedidos
├── login.php              # Autenticação
├── signup.php             # Registo
├── logout.php             # Terminar sessão
│
├── admin/
│   ├── index.php          # Dashboard admin
│   ├── utilizadores.php   # Gestão de utilizadores
│   └── tabelas.php        # Explorador de BD + diagrama ER
│
├── api/
│   ├── feed.php           # JSON: scroll infinito
│   ├── msgs_poll.php      # JSON: polling de mensagens
│   ├── msgs_send.php      # JSON: enviar mensagem
│   ├── amigos.php         # JSON: CRUD de amizades
│   └── proposta.php       # JSON: propostas de preço
│
├── includes/
│   ├── app.php            # Funções globais (auth, queries, helpers)
│   ├── header.php         # Nav bar e <head>
│   ├── footer.php         # Footer global
│   └── feed_card.php      # Renderer de cards do feed
│
├── config/
│   └── db.php             # Conexão MySQL
│
├── assets/
│   ├── css/
│   │   ├── loona.css      # Stylesheet principal
│   │   ├── main.css       # Estilos legados / base
│   │   ├── profile.css    # Estilos do perfil
│   │   └── redesign.css   # Variante de design
│   └── js/
│       ├── theme.js       # Toggle dark/light
│       ├── carousel.js    # Carrossel da homepage
│       ├── clouds.js      # Animação de nuvens
│       └── page-loader.js # Transições entre páginas
│
├── pages/                 # 28 ficheiros (um por tabela) + table.php
│   ├── produtos.php
│   ├── utilizadores.php
│   ├── mensagens.php
│   └── ...
│
├── setup/                 # Scripts de migração e debug
│   ├── migrate.php
│   ├── migrate_propostas.php
│   ├── migrate_utilizadores.php
│   ├── seed_cats.php
│   ├── check_tables.php
│   ├── fix_products.php
│   └── debug_*.php        # Vários ficheiros de diagnóstico
│
└── README.md              # Este ficheiro
```

---

## Instalação

### Requisitos

- **PHP 8.2+** com a extensão `mysqli` ativa
- **MySQL 5.7+** ou **MariaDB 10.3+**
- **Apache** (recomendado: XAMPP no Windows)

### Passos

**1. Colocar o projeto no servidor local**

```
C:\xampp\htdocs\PAP\
```

**2. Iniciar o XAMPP**

Ativar os módulos **Apache** e **MySQL** no painel do XAMPP.

**3. Criar a base de dados**

Abrir o phpMyAdmin (`http://localhost/phpmyadmin`) e criar:

```sql
CREATE DATABASE loona_bd CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

**4. Configurar credenciais**

Editar `config/db.php` se necessário:

```php
$DB_HOST = 'localhost';
$DB_NAME = 'loona_bd';
$DB_USER = 'root';
$DB_PASS = '';
$DB_CHARSET = 'utf8mb4';
```

**5. Executar migrações**

Visitar no browser:

```
http://localhost/PAP/setup/migrate.php
http://localhost/PAP/setup/seed_cats.php
```

**6. Visitar a aplicação**

```
http://localhost/PAP/
```

**7. Criar o primeiro admin**

O primeiro utilizador registado (id = 1) torna-se admin automaticamente (bootstrap admin). Caso seja necessário promover manualmente:

```sql
UPDATE utilizadores SET id_role = (SELECT id_role FROM roles WHERE nome='admin')
WHERE id_utilizador = 1;
```

---

## Como Usar

### Fluxo do Comprador

1. Registo na página `signup.php`
2. Completar perfil em `perfil.php` (foto, bio, preferências)
3. Explorar via `feed.php` (recomendações) ou `catalogo.php` (filtros)
4. Adicionar ao carrinho ou contactar vendedor
5. Finalizar encomenda e acompanhar estado
6. Avaliar o vendedor após receção

### Fluxo do Vendedor

1. Publicar produto em `sell.php` com título, preço, imagens e categoria
2. Responder a mensagens recebidas em `mensagens.php`
3. Aceitar/recusar propostas
4. Marcar encomendas como enviadas
5. Acompanhar avaliações no perfil

### Fluxo do Admin

1. Aceder ao dashboard em `/PAP/admin/index.php`
2. Consultar estatísticas globais
3. Gerir utilizadores em `utilizadores.php` (alterar role, suspender, etc.)
4. Inspecionar a base de dados em `tabelas.php` (vista grelha ou diagrama ER)

---

## Base de Dados

A base de dados `loona_bd` está organizada em **5 domínios funcionais**, mapeados em `admin/tabelas.php`:

### 👤 Utilizadores (9 tabelas)

| Tabela | Descrição |
|--------|-----------|
| `utilizadores` | Dados principais da conta |
| `roles` | Papéis (admin, moderator, user) |
| `enderecos` | Moradas de envio |
| `sessoes` | Sessões ativas / histórico |
| `utilizador_seguranca` | Segurança adicional da conta |
| `gamificacao_perfil` | Pontuação e progresso |
| `badges` | Conquistas disponíveis |
| `utilizador_badges` | Conquistas atribuídas |
| `amizades` | Relações de amizade |

### 📦 Produtos (8 tabelas)

| Tabela | Descrição |
|--------|-----------|
| `produtos` | Anúncios publicados |
| `categorias` | Categorias hierárquicas |
| `marcas` | Marcas disponíveis |
| `tags` | Etiquetas livres |
| `produto_tags` | Associação produto ↔ tag |
| `produto_imagens` | Galerias |
| `produto_variacoes` | Variações (tamanho, cor) |
| `favoritos` | Wishlist por utilizador |

### 💳 Comércio (8 tabelas)

| Tabela | Descrição |
|--------|-----------|
| `carrinhos` | Carrinhos ativos |
| `carrinho_itens` | Itens em carrinho |
| `encomendas` | Encomendas finalizadas |
| `encomenda_itens` | Linhas de encomenda |
| `envios` | Tracking de envios |
| `pagamentos` | Pagamentos registados |
| `reembolsos` | Pedidos de devolução |
| `transacoes_vendedor` | Movimentos do vendedor |

### 💬 Mensagens (5 tabelas)

| Tabela | Descrição |
|--------|-----------|
| `conversas` | Pares de utilizadores |
| `mensagens` | Conteúdo + timestamp |
| `mensagem_anexos` | Ficheiros anexados |
| `mensagem_lidas` | Estado de leitura |
| `notificacoes` | Avisos ao utilizador |

### 🛡 Moderação (4 tabelas)

| Tabela | Descrição |
|--------|-----------|
| `avaliacoes` | Ratings de produtos/vendedores |
| `denuncias` | Reports submetidos |
| `moderacao_acoes` | Ações tomadas por staff |
| `audit_log` | Registo cronológico de eventos |

**Total: ~34 tabelas** (mapeamento exato disponível em `admin/tabelas.php`).

---

## Segurança

| Vetor | Mitigação |
|-------|-----------|
| **SQL Injection** | Prepared statements em todas as queries com input |
| **XSS** | Escaping com `htmlspecialchars()` via função `esc()` |
| **Password Storage** | `password_hash()` com algoritmo default (bcrypt) |
| **Autorização** | Funções `is_admin()`, `is_staff()`, `require_admin()` |
| **Validação de input** | Casts explícitos (`(int)`, `trim()`, `filter_var()`) |
| **Strict Types** | `declare(strict_types=1)` em todos os ficheiros PHP |

### Em aberto (melhorias possíveis)

- Tokens CSRF explícitos em formulários
- Rate limiting em endpoints de autenticação e API
- Headers de segurança (CSP, X-Frame-Options, Strict-Transport-Security)
- Migração para HTTPS em produção
- Logout automático por inatividade

---

## Desenvolvimento

### Funções globais (`includes/app.php`)

**Autenticação & Autorização**
```php
is_logged_in(): bool
current_user(?mysqli $db): ?array            // cached
current_user_id(): int
is_admin(?mysqli $db): bool
is_staff(?mysqli $db): bool
require_login(): void
require_admin(): void
```

**Feed personalizado**
```php
feed_user_preferences(?mysqli $db, int $userId): array
feed_products(?mysqli $db, array $prefs, int $excludeUserId, int $offset, int $limit): array
```

**Mensagens**
```php
unread_message_count(?mysqli $db, ?int $userId = null): int
get_or_create_conversation(?mysqli $db, int $userA, int $userB, ?int $productId = null): ?int
mark_conversation_read(?mysqli $db, int $conversationId, ?int $userId = null): void
```

**Amizades**
```php
friendship_status(?mysqli $db, int $userId, int $otherId): string
send_friend_request(?mysqli $db, int $from, int $to): bool
respond_friend_request(?mysqli $db, int $requestId, int $userId, string $action): bool
get_friends(?mysqli $db, int $userId): array
```

**Formatação**
```php
esc(?string $value): string                      // XSS-safe escape
format_price($value, string $currency = 'EUR'): string
format_datetime(?string $value, string $format = 'd/m/Y H:i'): string
format_relative_time(?string $value): string    // "2 h", "3 d"
```

### Criar uma nova página

```php
<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/app.php';

// (opcional) require_login();

$pageTitle = 'Título da Página';
$bodyClass = 'minha-pagina';
require_once __DIR__ . '/includes/header.php';
?>

<!-- HTML aqui -->

<?php require_once __DIR__ . '/includes/footer.php'; ?>
```

### Criar um novo endpoint JSON

```php
<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/app.php';

header('Content-Type: application/json; charset=utf-8');

$user = current_user($db);
if (!$user) {
    http_response_code(401);
    echo json_encode(['error' => 'unauthorized']);
    exit;
}

echo json_encode(['status' => 'ok', 'data' => /* ... */]);
```

---

## Responsividade

Testado nos seguintes intervalos:

| Tipo | Largura | Layout |
|------|---------|--------|
| **Mobile** | ≤ 720 px | 1 coluna, drawer com hambúrguer, cards verticais |
| **Tablet** | 721 – 1023 px | 2 colunas, navegação adaptada |
| **Desktop** | ≥ 1024 px | 3-4 colunas, nav horizontal completa |

Breakpoints declarados:

```css
/* Mobile-first */
@media (min-width: 721px)  { /* Tablet  */ }
@media (min-width: 1024px) { /* Desktop */ }
```

Tabelas críticas (ex.: `admin/utilizadores.php`) usam o padrão `data-label` para se converterem em cards no mobile, mantendo a leitura sem scroll horizontal.

---

## Autor

**Tomé Fonseca Garrido**

Prova de Aptidão Profissional · 2025/2026

---

## Licença

Projeto desenvolvido para fins educacionais (PAP). Disponibilizado para consulta académica.
