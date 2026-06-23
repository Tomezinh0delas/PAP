<?php $_adm = !empty($isAdminUser); ?>
<footer class="site-footer loona-footer">
  <div class="footer-brand">
    <strong>Loona</strong>
    <p>Marketplace social para descobrir produtos, vender com estilo e falar diretamente com quem esta do outro lado.</p>
    <span class="footer-note">Projeto em evolucao dentro de XAMPP.</span>
  </div>

  <div class="footer-links">
    <a href="/PAP/index.php">Inicio</a>
    <a href="/PAP/feed.php">Para ti</a>
    <a href="/PAP/catalogo.php">Catalogo</a>
    <a href="/PAP/sell.php">Vender</a>
    <?php if (is_logged_in()): ?>
      <a href="/PAP/mensagens.php">Mensagens</a>
      <a href="/PAP/perfil.php">Perfil</a>
    <?php else: ?>
      <a href="/PAP/login.php">Entrar</a>
    <?php endif; ?>
    <?php if ($_adm): ?><a href="/PAP/admin/index.php">Admin</a><?php endif; ?>
  </div>

  <div class="footer-actions">
    <?php if (is_logged_in()): ?>
      <a class="btn-g" href="/PAP/pages/favoritos.php">Favoritos</a>
      <a class="btn-p" href="/PAP/sell.php">Publicar</a>
    <?php else: ?>
      <a class="btn-g" href="/PAP/login.php">Entrar</a>
      <a class="btn-p" href="/PAP/signup.php">Criar conta</a>
    <?php endif; ?>
  </div>
</footer>
<script src="/PAP/assets/js/theme.js" defer></script>
<script src="/PAP/assets/js/carousel.js" defer></script>
<script src="/PAP/assets/js/notifications.js" defer></script>
</body></html>