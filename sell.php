<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/app.php';
require_login();

$me          = current_user_id();
$isAdminUser = is_admin($db);
$minorPublicacaoBlock = user_action_block_reason($db, $me, 'publicacao');

// ── Modo editar ───────────────────────────────────────────────────
$editId  = (int)($_GET['editar'] ?? 0);
$editing = false;
$prod    = null;
$prodImgs = [];

if ($editId > 0 && $db) {
    $es = $db->prepare('SELECT * FROM produtos WHERE id_produto=? LIMIT 1');
    $es->bind_param('i', $editId);
    $es->execute();
    $prod = $es->get_result()->fetch_assoc();
    if ($prod && (int)$prod['id_vendedor'] !== $me && !$isAdminUser) $prod = null;
    if ($prod) {
        $editing = true;
        $im = $db->prepare('SELECT url_imagem FROM produto_imagens WHERE id_produto=? ORDER BY id_imagem ASC');
        $im->bind_param('i', $editId);
        $im->execute();
        $prodImgs = array_column($im->get_result()->fetch_all(MYSQLI_ASSOC), 'url_imagem');
    }
}

// ── Carregar categorias ───────────────────────────────────────────
$categories = [];
if ($db) {
    $r1 = $db->query('SELECT id_categoria, nome FROM categorias WHERE ativa=1 ORDER BY nome');
    if ($r1) $categories = $r1->fetch_all(MYSQLI_ASSOC);
}

// ── Nome da marca do produto em edição ───────────────────────────
$prodMarcaNome = '';
if ($db && isset($prod['id_marca']) && $prod['id_marca']) {
    $rm = $db->prepare('SELECT nome FROM marcas WHERE id_marca=? LIMIT 1');
    $rm->bind_param('i', $prod['id_marca']);
    $rm->execute();
    $row = $rm->get_result()->fetch_assoc();
    if ($row) $prodMarcaNome = $row['nome'];
}

// ── Condições disponíveis (chave = valor do enum na DB) ─────────
$conditions = [
    'novo'       => 'Novo',
    'como_novo'  => 'Como novo',
    'bom'        => 'Bom estado',
    'razoavel'   => 'Razoável',
    'para_pecas' => 'Para peças',
];

// ── Processar formulário ─────────────────────────────────────────
$errors = []; $success = false; $savedId = 0;

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && $db && $minorPublicacaoBlock === null) {
    $titulo    = trim($_POST['titulo']    ?? '');
    $descricao = trim($_POST['descricao'] ?? '');
    $preco     = str_replace(',', '.', trim($_POST['preco'] ?? ''));
    $moeda     = $_POST['moeda']     ?? 'EUR';
    $condicao  = $_POST['condicao']  ?? '';
    $catId     = (int)($_POST['id_categoria'] ?? 0);
    $marcaNome = trim($_POST['marca_nome'] ?? '');
    $marcaId   = null;
    if ($marcaNome !== '' && $db && loona_moderation_check($marcaNome)['ok']) {
        $mq = $db->prepare('SELECT id_marca FROM marcas WHERE nome=? LIMIT 1');
        $mq->bind_param('s', $marcaNome);
        $mq->execute();
        $mrow = $mq->get_result()->fetch_assoc();
        if ($mrow) {
            $marcaId = (int)$mrow['id_marca'];
        } else {
            $mi = $db->prepare('INSERT INTO marcas (nome) VALUES (?)');
            $mi->bind_param('s', $marcaNome);
            $mi->execute();
            $marcaId = (int)$mi->insert_id;
        }
    }
    $estado    = $_POST['estado_anuncio'] ?? 'ativo';
    $imgs      = $_POST['imagens']  ?? [];

    $contentMod = loona_moderation_check($titulo . ' ' . $descricao . ' ' . $marcaNome . ' ' . implode(' ', (array)$imgs));
    if (!$contentMod['ok']) $errors[] = loona_moderation_error_message($contentMod);

    if ($titulo === '')  $errors[] = 'O título é obrigatório.';
    if (!is_numeric($preco) || (float)$preco < 0) $errors[] = 'Preço inválido.';
    if ($catId <= 0)     $errors[] = 'Seleciona uma categoria.';
    if (!array_key_exists($condicao, $conditions)) $errors[] = 'Condição inválida.';

    // Upload de imagens (ficheiros): valida antes de mover para a pasta publica.
    $validImageFiles = [];
    $uploadDir = __DIR__ . '/uploads/produtos/';
    foreach (loona_uploaded_file_entries('imgs_file') as $file) {
        $valid = loona_validate_uploaded_file($file, loona_allowed_product_image_types(), 5 * 1024 * 1024, $titulo . ' ' . $descricao);
        if (!$valid['ok']) {
            $errors[] = $valid['err'];
            continue;
        }
        $validImageFiles[] = $valid;
    }

    // URLs manuais
    $manualUrls = [];
    foreach ((array)$imgs as $url) {
        $url = trim($url);
        if ($url === '') continue;
        $urlMod = loona_moderation_check($url . ' ' . $titulo . ' ' . $descricao);
        if (!$urlMod['ok']) {
            $errors[] = loona_moderation_error_message($urlMod);
            continue;
        }
        $urlExt = strtolower((string)pathinfo((string)(parse_url($url, PHP_URL_PATH) ?: ''), PATHINFO_EXTENSION));
        if (!in_array($urlExt, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true)) {
            $errors[] = 'URL de imagem invalido: usa JPEG, PNG, WebP ou GIF.';
            continue;
        }
        $manualUrls[] = $url;
    }

    if (empty($errors)) {
        $uploadedUrls = [];
        if ($validImageFiles !== []) {
            if (!is_dir($uploadDir)) @mkdir($uploadDir, 0755, true);
            if (!is_dir($uploadDir)) {
                $errors[] = 'Nao foi possivel preparar a pasta de imagens.';
            }
            foreach ($validImageFiles as $file) {
                $name = uniqid('p_', true) . '.' . $file['ext'];
                if (empty($errors) && move_uploaded_file($file['tmp_name'], $uploadDir . $name)) {
                    $uploadedUrls[] = '/PAP/uploads/produtos/' . $name;
                } else {
                    $errors[] = 'Nao foi possivel guardar a imagem ' . $file['name'] . '.';
                }
            }
        }
        $uploadedUrls = array_merge($uploadedUrls, $manualUrls);
    }

    if (empty($errors)) {
        $precoF = (float)$preco;

        if ($editing) {
            $previousState = (string)($prod['estado_anuncio'] ?? '');
            $upd = $db->prepare(
                'UPDATE produtos SET titulo=?,descricao=?,preco=?,moeda=?,condicao=?,
                 id_categoria=?,id_marca=?,estado_anuncio=? WHERE id_produto=?'
            );
            $upd->bind_param('ssdssiisi', $titulo, $descricao, $precoF, $moeda, $condicao, $catId, $marcaId, $estado, $editId);
            $upd->execute();
            $savedId = $editId;

            // Atualizar imagens
            if (!empty($uploadedUrls)) {
                $db->query('DELETE FROM produto_imagens WHERE id_produto=' . $editId);
                foreach ($uploadedUrls as $url) {
                    $ii = $db->prepare('INSERT INTO produto_imagens (id_produto, url_imagem) VALUES (?,?)');
                    $ii->bind_param('is', $editId, $url);
                    $ii->execute();
                }
            }
            if ($previousState !== 'vendido' && $estado === 'vendido') {
                notify_product_favorited_sold($db, $editId, $titulo, [$me]);
            }
        } else {
            $ins = $db->prepare(
                'INSERT INTO produtos (id_vendedor,titulo,descricao,preco,moeda,condicao,id_categoria,id_marca,estado_anuncio)
                 VALUES (?,?,?,?,?,?,?,?,?)'
            );
            $ins->bind_param('issdssiis', $me, $titulo, $descricao, $precoF, $moeda, $condicao, $catId, $marcaId, $estado);
            $ins->execute();
            $savedId = (int)$ins->insert_id;

            foreach ($uploadedUrls as $url) {
                $ii = $db->prepare('INSERT INTO produto_imagens (id_produto, url_imagem) VALUES (?,?)');
                $ii->bind_param('is', $savedId, $url);
                $ii->execute();
            }

            if ($estado === 'ativo') {
                try {
                    $seller = current_user($db);
                    $sellerName = trim((string)($seller['nome'] ?? 'um perfil que segues'));
                    $followers = $db->prepare(
                        'SELECT id_seguidor
                         FROM seguidores
                         WHERE id_seguido = ?
                           AND id_seguidor <> ?'
                    );
                    $followers->bind_param('ii', $me, $me);
                    $followers->execute();
                    $resFollowers = $followers->get_result();
                    while ($follower = $resFollowers->fetch_assoc()) {
                        create_notification(
                            $db,
                            (int)$follower['id_seguidor'],
                            'produto',
                            'Nova publicação de ' . $sellerName . ': ' . $titulo,
                            null,
                            $savedId
                        );
                    }
                } catch (Throwable) {
                    // Notificações não devem bloquear a publicação do produto.
                }
            }
        }

        $success = true;
        gamification_sync_user($db, $me);
        if (!$editing) {
            header("Location: /PAP/produto.php?id=$savedId&publicado=1");
            exit;
        }
    }
}
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && $minorPublicacaoBlock !== null) {
    $errors[] = $minorPublicacaoBlock;
}

$pageTitle = $editing ? 'Editar anúncio' : 'Publicar produto';
$bodyClass = 'pg-sell';
ob_start(); ?>
<div class="pbh">
  <span class="pbh-tag"><?= $editing ? 'Editar' : 'Vender' ?></span>
  <h1 class="pbh-title"><?= $editing ? 'Editar anúncio' : 'Publicar produto' ?></h1>
  <p class="pbh-sub"><?= $editing ? 'Atualiza os detalhes do teu anúncio.' : 'Partilha o que tens para vender com a comunidade Loona.' ?></p>
</div>
<?php $bannerContent = ob_get_clean();
require_once __DIR__ . '/includes/header.php'; ?>

<div class="sell-wrap">
  <?php if ($minorPublicacaoBlock !== null): ?>
    <div class="alert-box alert-e"><?= esc($minorPublicacaoBlock) ?></div>
  <?php endif; ?>
  <?php if ($success && $editing): ?>
    <div class="alert-box alert-s">✓ Anúncio atualizado com sucesso. <a href="/PAP/produto.php?id=<?= $savedId ?>">Ver produto →</a></div>
  <?php endif; ?>
  <?php if ($errors): ?>
    <div class="alert-box alert-e"><?= esc(implode(' ', $errors)) ?></div>
  <?php endif; ?>

  <form method="post" enctype="multipart/form-data" class="sell-form" novalidate>

    <!-- Informação básica -->
    <div class="sell-section">
      <h3>Informação do produto</h3>
      <div class="ff">
        <label>Título *</label>
        <input type="text" name="titulo" value="<?= esc($prod['titulo'] ?? '') ?>"
               required placeholder="Ex: iPhone 14 Pro Max 256GB — Preto" maxlength="150">
      </div>
      <div class="ff" style="margin-top:14px">
        <label>Descrição</label>
        <textarea name="descricao" rows="5"
                  placeholder="Descreve o produto: estado, características, motivo da venda, acessórios incluídos…"><?= esc($prod['descricao'] ?? '') ?></textarea>
      </div>
      <div class="sell-grid" style="margin-top:14px">
        <div class="ff">
          <label>Preço *</label>
          <input type="number" name="preco" value="<?= esc(number_format((float)($prod['preco'] ?? 0), 2, '.', '')) ?>"
                 required min="0" step="0.01" placeholder="0.00">
        </div>
        <div class="ff">
          <label>Moeda</label>
          <select name="moeda">
            <?php foreach (['EUR'=>'€ Euro','USD'=>'$ Dólar','GBP'=>'£ Libra','BRL'=>'R$ Real'] as $code => $label): ?>
              <option value="<?= esc($code) ?>" <?= ($prod['moeda'] ?? 'EUR') === $code ? 'selected' : '' ?>><?= esc($label) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
    </div>

    <!-- Classificação -->
    <div class="sell-section">
      <h3>Classificação</h3>
      <div class="sell-grid">
        <div class="ff">
          <label>Categoria *</label>
          <select name="id_categoria" required>
            <option value="">Seleciona…</option>
            <?php foreach ($categories as $cat): ?>
              <option value="<?= (int)$cat['id_categoria'] ?>"
                <?= (int)($prod['id_categoria'] ?? 0) === (int)$cat['id_categoria'] ? 'selected' : '' ?>>
                <?= esc($cat['nome']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="ff">
          <label>Marca (opcional)</label>
          <input type="text" name="marca_nome"
                 value="<?= esc($prodMarcaNome) ?>"
                 placeholder="Ex: Nike, Apple, Samsung…"
                 maxlength="120" autocomplete="off">
        </div>
      </div>

      <!-- Condição — visual com radio buttons estilizados -->
      <div class="ff" style="margin-top:14px">
        <label>Condição *</label>
        <div class="cond-picker">
          <?php foreach ($conditions as $val => $lbl):
            $ci = condition_info($val);
            $checked = ($prod['condicao'] ?? '') === $val || (!$editing && $val === 'bom'); ?>
            <label class="cond-option <?= $checked ? 'cond-option-sel' : '' ?>"
                   style="--col:<?= esc($ci['color']) ?>">
              <input type="radio" name="condicao" value="<?= esc($val) ?>" <?= $checked ? 'checked' : '' ?> required>
              <span class="cond-badge <?= esc($ci['class']) ?>"><?= esc($ci['label']) ?></span>
            </label>
          <?php endforeach; ?>
        </div>
      </div>

      <?php if ($editing || $isAdminUser): ?>
        <div class="ff" style="margin-top:14px">
          <label>Estado do anúncio</label>
          <select name="estado_anuncio">
            <option value="ativo"   <?= ($prod['estado_anuncio'] ?? '') === 'ativo'   ? 'selected' : '' ?>>Ativo</option>
            <option value="pausado" <?= ($prod['estado_anuncio'] ?? '') === 'pausado' ? 'selected' : '' ?>>Pausado</option>
            <option value="vendido" <?= ($prod['estado_anuncio'] ?? '') === 'vendido' ? 'selected' : '' ?>>Vendido</option>
          </select>
        </div>
      <?php endif; ?>
    </div>

    <!-- Imagens -->
    <div class="sell-section">
      <h3>Imagens</h3>
      <p style="color:var(--text3);font-size:.87rem;margin-bottom:16px">
        Carrega fotos do produto (JPEG, PNG, WebP — máx. 5MB cada) ou fornece URLs.
      </p>

      <!-- Upload de ficheiros -->
      <div class="img-upload-zone" id="upload-zone">
        <svg viewBox="0 0 48 48" fill="none"><path d="M16 32l8-8 8 8M24 24V40" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/><path d="M36 34a8 8 0 10-14.14-6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
        <span>Clica ou arrasta imagens aqui</span>
        <input type="file" name="imgs_file[]" id="img-input" multiple accept="image/*"
               style="position:absolute;inset:0;opacity:0;cursor:pointer">
      </div>
      <div class="img-preview-row" id="img-preview"></div>

      <!-- URLs manuais -->
      <p style="font-size:.83rem;color:var(--text3);margin:12px 0 8px">Ou adiciona por URL:</p>
      <?php for ($i = 0; $i < 4; $i++): ?>
        <div class="ff" style="margin-bottom:8px">
          <input type="url" name="imagens[]"
                 value="<?= esc($prodImgs[$i] ?? '') ?>"
                 placeholder="https://exemplo.com/foto.jpg">
        </div>
      <?php endfor; ?>
    </div>

    <div class="sell-actions">
      <button type="submit" class="btn-p" style="padding:13px 36px;font-size:1rem">
        <?= $editing ? 'Atualizar anúncio' : 'Publicar agora' ?>
      </button>
      <a href="<?= $editing ? '/PAP/produto.php?id='.$editId : '/PAP/perfil.php' ?>"
         class="btn-g" style="padding:12px 28px">Cancelar</a>
    </div>

  </form>
</div>

<script>
const input   = document.getElementById('img-input');
const preview = document.getElementById('img-preview');
const zone    = document.getElementById('upload-zone');

input?.addEventListener('change', () => showPreviews(input.files));
zone?.addEventListener('dragover',  e => { e.preventDefault(); zone.classList.add('drag-over'); });
zone?.addEventListener('dragleave', () => zone.classList.remove('drag-over'));
zone?.addEventListener('drop', e => {
  e.preventDefault(); zone.classList.remove('drag-over');
  if (e.dataTransfer.files.length) showPreviews(e.dataTransfer.files);
});

function showPreviews(files) {
  preview.innerHTML = '';
  Array.from(files).forEach(f => {
    const reader = new FileReader();
    reader.onload = e => {
      const div = document.createElement('div');
      div.className = 'img-preview-item';
      div.innerHTML = `<img src="${e.target.result}" alt="">`;
      preview.appendChild(div);
    };
    reader.readAsDataURL(f);
  });
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
