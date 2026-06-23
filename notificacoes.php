<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/app.php';
require_login();

$me = current_user_id();
$isAdminUser = is_admin($db);

$notifications = [];
$followedProducts = [];

function loona_notification_link(array $n): string
{
    $conversationId = (int)($n['id_conversa'] ?? 0);
    $productId = (int)($n['id_produto'] ?? 0);
    $orderId = (int)($n['id_encomenda'] ?? 0);

    if ($conversationId > 0) {
        $url = '/PAP/mensagens.php?conversa=' . $conversationId;
        if ($productId > 0) {
            $url .= '&produto=' . $productId;
        }
        return $url;
    }

    if ($productId > 0) {
        return '/PAP/produto.php?id=' . $productId;
    }

    if ($orderId > 0) {
        return '/PAP/perfil.php?tab=encomendas';
    }

    return '/PAP/notificacoes.php';
}

function loona_notification_label(string $type): string
{
    return match ($type) {
        'mensagem' => 'Mensagem',
        'produto' => 'Produto',
        'encomenda' => 'Encomenda',
        'pagamento' => 'Venda',
        'avaliacao' => 'Avaliação',
        'denuncia' => 'Moderação',
        default => 'Sistema',
    };
}

if ($db) {
    try {
        $stmt = $db->prepare(
            'SELECT
                n.id_notificacao, n.tipo, n.texto, n.lida, n.id_conversa, n.id_produto, n.id_encomenda, n.criado_em,
                p.titulo AS produto_titulo,
                u.nome AS vendedor_nome,
                img.url_imagem
             FROM notificacoes n
             LEFT JOIN produtos p ON p.id_produto = n.id_produto
             LEFT JOIN utilizadores u ON u.id_utilizador = p.id_vendedor
             LEFT JOIN (
                SELECT id_produto, MIN(url_imagem) AS url_imagem
                FROM produto_imagens
                GROUP BY id_produto
             ) img ON img.id_produto = p.id_produto
             WHERE n.id_utilizador = ?
             ORDER BY n.criado_em DESC, n.id_notificacao DESC
             LIMIT 50'
        );
        $stmt->bind_param('i', $me);
        $stmt->execute();
        $notifications = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

        $mark = $db->prepare(
            'UPDATE notificacoes
                SET lida = 1
              WHERE id_utilizador = ?
                AND lida = 0'
        );
        $mark->bind_param('i', $me);
        $mark->execute();
    } catch (Throwable) {
        $notifications = [];
    }

    try {
        $stmt = $db->prepare(
            'SELECT
                p.id_produto, p.titulo, p.preco, p.moeda, p.criado_em,
                u.id_utilizador AS vendedor_id, u.nome AS vendedor_nome,
                img.url_imagem
             FROM seguidores s
             JOIN produtos p ON p.id_vendedor = s.id_seguido
             JOIN utilizadores u ON u.id_utilizador = p.id_vendedor
             LEFT JOIN (
                SELECT id_produto, MIN(url_imagem) AS url_imagem
                FROM produto_imagens
                GROUP BY id_produto
             ) img ON img.id_produto = p.id_produto
             WHERE s.id_seguidor = ?
               AND p.estado_anuncio = "ativo"
               AND p.criado_em >= s.criado_em
             ORDER BY p.criado_em DESC, p.id_produto DESC
             LIMIT 12'
        );
        $stmt->bind_param('i', $me);
        $stmt->execute();
        $followedProducts = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    } catch (Throwable) {
        $followedProducts = [];
    }
}

$pageTitle = 'Notificações';
$bodyClass = 'pg-notifications';
ob_start(); ?>
<div class="pbh">
  <span class="pbh-tag">Conta</span>
  <h1 class="pbh-title">Notificações</h1>
  <p class="pbh-sub">Mensagens, vendas e novas publicações dos perfis que segues.</p>
</div>
<?php $bannerContent = ob_get_clean();
require_once __DIR__ . '/includes/header.php'; ?>

<main class="notif-wrap">
  <section class="notif-section">
    <div class="notif-head">
      <h2>Atividade recente</h2>
      <span><?= count($notifications) ?> registos</span>
    </div>

    <?php if (!$notifications): ?>
      <div class="notif-empty">Ainda não tens notificações.</div>
    <?php else: ?>
      <div class="notif-list">
        <?php foreach ($notifications as $n):
            $type = (string)($n['tipo'] ?? 'sistema');
            $isUnread = (int)($n['lida'] ?? 1) === 0;
            $link = loona_notification_link($n);
            $img = (string)($n['url_imagem'] ?? '');
        ?>
          <a class="notif-item<?= $isUnread ? ' is-unread' : '' ?><?= $img !== '' ? ' has-img' : '' ?>" href="<?= esc($link) ?>">
            <span class="notif-icon notif-icon-<?= esc($type) ?>" aria-hidden="true"></span>
            <?php if ($img !== ''): ?>
              <img src="<?= esc($img) ?>" alt="" class="notif-img">
            <?php endif; ?>
            <span class="notif-copy">
              <span class="notif-meta">
                <strong><?= esc(loona_notification_label($type)) ?></strong>
                <span><?= esc(format_relative_time($n['criado_em'] ?? null)) ?></span>
              </span>
              <span class="notif-text"><?= esc((string)($n['texto'] ?? '')) ?></span>
              <?php if (!empty($n['produto_titulo'])): ?>
                <span class="notif-context"><?= esc((string)$n['produto_titulo']) ?></span>
              <?php endif; ?>
            </span>
          </a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>

  <section class="notif-section">
    <div class="notif-head">
      <h2>Publicações de quem segues</h2>
      <span><?= count($followedProducts) ?> produtos</span>
    </div>

    <?php if (!$followedProducts): ?>
      <div class="notif-empty">Quando os perfis que segues publicarem produtos, eles aparecem aqui.</div>
    <?php else: ?>
      <div class="followed-product-grid">
        <?php foreach ($followedProducts as $p): ?>
          <a class="followed-product" href="/PAP/produto.php?id=<?= (int)$p['id_produto'] ?>">
            <span class="followed-product-media">
              <?php if (!empty($p['url_imagem'])): ?>
                <img src="<?= esc((string)$p['url_imagem']) ?>" alt="">
              <?php else: ?>
                <span class="followed-product-placeholder">Loona</span>
              <?php endif; ?>
            </span>
            <span class="followed-product-copy">
              <strong><?= esc((string)$p['titulo']) ?></strong>
              <span><?= esc((string)$p['vendedor_nome']) ?> · <?= esc(format_relative_time($p['criado_em'] ?? null)) ?></span>
              <b><?= esc(format_price($p['preco'], (string)$p['moeda'])) ?></b>
            </span>
          </a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
