/* =========================================================
   LOONA — CARROSSEL 3D AUTO-ROTATIVO
   Roda automaticamente de 4 em 4 segundos. Pausa em hover.
   Clica num card lateral para o trazer para o centro.
   ========================================================= */
(function () {
  'use strict';

  const carousel = document.getElementById('carousel');
  if (!carousel) return;

  const cards = Array.from(carousel.querySelectorAll('.carousel-card'));
  if (cards.length === 0) return;

  let activeIdx = 0;
  let intervalId = null;
  let paused = false;

  // Cria os pontos
  const dotsWrap = document.createElement('div');
  dotsWrap.className = 'carousel-dots';
  cards.forEach((_, i) => {
    const dot = document.createElement('button');
    dot.type = 'button';
    dot.className = 'carousel-dot';
    dot.setAttribute('aria-label', 'Ir para item ' + (i + 1));
    dot.addEventListener('click', (e) => { e.preventDefault(); goTo(i); });
    dotsWrap.appendChild(dot);
  });
  carousel.appendChild(dotsWrap);

  function updatePositions() {
    const n = cards.length;
    cards.forEach((card, i) => {
      const diff = ((i - activeIdx) % n + n) % n;
      let pos = 'hidden';
      if (diff === 0) pos = 'center';
      else if (diff === 1) pos = 'right';
      else if (diff === n - 1 && n > 2) pos = 'left';
      card.classList.remove('pos-center', 'pos-right', 'pos-left', 'pos-hidden');
      card.classList.add('pos-' + pos);
    });
    dotsWrap.querySelectorAll('.carousel-dot').forEach((dot, i) => {
      dot.classList.toggle('active', i === activeIdx);
    });
  }

  function goTo(i) {
    activeIdx = i;
    updatePositions();
    restartAuto();
  }

  function next() {
    if (paused) return;
    activeIdx = (activeIdx + 1) % cards.length;
    updatePositions();
  }

  function restartAuto() {
    clearInterval(intervalId);
    intervalId = setInterval(next, 4000);
  }

  // Card central não navega ao clicar; laterais centralizam-se
  cards.forEach((card, i) => {
    card.addEventListener('click', (e) => {
      if (i !== activeIdx) {
        e.preventDefault();
        goTo(i);
      }
    });
  });

  carousel.addEventListener('mouseenter', () => { paused = true; });
  carousel.addEventListener('mouseleave', () => { paused = false; });

  updatePositions();
  restartAuto();
})();
