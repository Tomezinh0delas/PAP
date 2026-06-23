(function () {
  const msgBadges = Array.from(document.querySelectorAll('[data-msg-badge]'));
  const notifBadges = Array.from(document.querySelectorAll('[data-notif-badge]'));
  if (!msgBadges.length && !notifBadges.length) return;

  let timer = null;

  function setMessageBadge(value) {
    setBadge(msgBadges, value);
  }

  function setNotificationBadge(value) {
    setBadge(notifBadges, value);
  }

  function setBadge(badges, value) {
    const count = Math.max(0, parseInt(value, 10) || 0);
    badges.forEach((badge) => {
      badge.textContent = count > 99 ? '99+' : String(count);
      badge.hidden = count <= 0;
    });
  }

  async function refreshNotifications() {
    try {
      const res = await fetch('/PAP/api/notificacoes_poll.php', {
        cache: 'no-store',
        credentials: 'same-origin',
      });
      const data = await res.json();
      if (data && data.ok) {
        setMessageBadge(data.mensagens_nao_lidas);
        setNotificationBadge(data.notificacoes_nao_lidas);
      }
    } catch (e) {}
  }

  function schedule() {
    window.clearInterval(timer);
    timer = window.setInterval(refreshNotifications, document.hidden ? 30000 : 5000);
  }

  window.loonaRefreshNotifications = refreshNotifications;
  window.loonaUpdateMessageBadge = setMessageBadge;
  window.loonaUpdateNotificationBadge = setNotificationBadge;
  document.addEventListener('visibilitychange', () => {
    refreshNotifications();
    schedule();
  });
  window.addEventListener('focus', refreshNotifications);
  refreshNotifications();
  schedule();
})();
