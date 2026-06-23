/* =========================================================
   LOONA MARKETPLACE — VANILLA JS
   - Theme toggle
   - 3D product carousel (auto-rotates every 4s)
   - Trending product grid
   ========================================================= */

// ---- DATA ----
const PRODUCTS = [
  { id: 1, title: 'Stüssy Basic Logo Hoodie',  brand: 'Stüssy',       price: 65,  oldPrice: 95,  size: 'M',  condition: 'Muito bom',  seller: 'maria.s',  avatar: 'M', likes: 24, tag: 'hot',      tone: 'cream' },
  { id: 2, title: 'Nike Dunk Low Panda',       brand: 'Nike',         price: 145,                size: '42', condition: 'Novo',       seller: 'tomas_k',  avatar: 'T', likes: 89, tag: 'new',      tone: 'mint' },
  { id: 3, title: 'Carhartt Detroit Jacket',   brand: 'Carhartt WIP', price: 110, oldPrice: 180, size: 'L',  condition: 'Bom',        seller: 'rita.f',   avatar: 'R', likes: 42, tag: null,       tone: 'rust' },
  { id: 4, title: 'Y2K Low-rise Cargo Pants',  brand: 'Vintage',      price: 38,                 size: '38', condition: 'Bom',        seller: 'lulu.99',  avatar: 'L', likes: 67, tag: 'trending', tone: 'tan' },
  { id: 5, title: "Arc'teryx Beta AR Shell",   brand: "Arc'teryx",    price: 320, oldPrice: 550, size: 'M',  condition: 'Como novo',  seller: 'pedro.m',  avatar: 'P', likes: 31, tag: 'hot',      tone: 'sky' },
];

const TONES = {
  cream: { bg: '#F0E6D2', fg: '#A8855E' },
  mint:  { bg: '#CDE8DC', fg: '#3F7A65' },
  rust:  { bg: '#E5C9A8', fg: '#8A4B2C' },
  tan:   { bg: '#DCC8A8', fg: '#6E5235' },
  sky:   { bg: '#C8DCEC', fg: '#3D6A8A' },
  rose:  { bg: '#EBD0D2', fg: '#8E4A55' },
  lilac: { bg: '#D8CFE8', fg: '#5A4980' },
  denim: { bg: '#A8BDD2', fg: '#33476A' },
};

// Build a placeholder SVG for a product image (replace with real <img> in production)
function productSVG(tone, w = 300, h = 380) {
  const t = TONES[tone] || TONES.cream;
  const svg =
    `<svg xmlns="http://www.w3.org/2000/svg" width="${w}" height="${h}" viewBox="0 0 ${w} ${h}">
      <defs>
        <linearGradient id="g" x1="0" y1="0" x2="0" y2="1">
          <stop offset="0%" stop-color="${t.bg}" stop-opacity="1"/>
          <stop offset="100%" stop-color="${t.bg}" stop-opacity="0.6"/>
        </linearGradient>
        <pattern id="p" x="0" y="0" width="14" height="14" patternUnits="userSpaceOnUse" patternTransform="rotate(35)">
          <line x1="0" y="0" x2="0" y2="14" stroke="${t.fg}" stroke-opacity="0.08" stroke-width="2"/>
        </pattern>
      </defs>
      <rect width="${w}" height="${h}" fill="url(#g)"/>
      <rect width="${w}" height="${h}" fill="url(#p)"/>
      <g opacity="0.35" fill="none" stroke="${t.fg}" stroke-width="1.5">
        <path d="M${w * 0.3} ${h * 0.35} L${w * 0.5} ${h * 0.25} L${w * 0.7} ${h * 0.35} L${w * 0.7} ${h * 0.7} L${w * 0.3} ${h * 0.7} Z"/>
      </g>
    </svg>`;
  return 'data:image/svg+xml;utf8,' + encodeURIComponent(svg);
}

const TAG_LABELS = {
  new:      { cls: 'tag-new',      label: 'NOVO' },
  hot:      { cls: 'tag-hot',      label: '🔥 HOT' },
  trending: { cls: 'tag-trending', label: '↑ TRENDING' },
};

// ===========================================================
// THEME TOGGLE
// ===========================================================
const toggleBtn = document.getElementById('theme-toggle');
const themeIcon = document.getElementById('theme-icon');
const themeLabel = document.getElementById('theme-label');

toggleBtn.addEventListener('click', () => {
  const isDark = document.body.dataset.theme === 'dark';
  document.body.dataset.theme = isDark ? 'light' : 'dark';
  themeIcon.textContent = isDark ? '☀' : '☾';
  themeLabel.textContent = isDark ? 'Claro' : 'Noturno';
});

// ===========================================================
// 3D CAROUSEL
// ===========================================================
const carousel = document.getElementById('carousel');
let activeIdx = 0;
let intervalId = null;
let paused = false;

// Build carousel cards once
PRODUCTS.forEach((p, i) => {
  const card = document.createElement('div');
  card.className = 'carousel-card';
  card.dataset.idx = i;

  const tag = TAG_LABELS[p.tag];
  card.innerHTML = `
    <div class="card-inner">
      <div class="card-image" style="background-image: url('${productSVG(p.tone, 280, 260)}')">
        ${tag ? `<div class="card-tag ${tag.cls}">${tag.label}</div>` : ''}
        <div class="card-like" aria-label="Guardar">♡</div>
      </div>
      <div class="card-body">
        <div>
          <div class="card-brand">${p.brand}</div>
          <div class="card-title">${p.title}</div>
        </div>
        <div class="card-row">
          <span class="card-price">€${p.price}</span>
          <span class="card-meta">Tam. ${p.size} · ${p.condition}</span>
        </div>
      </div>
    </div>
  `;

  card.addEventListener('click', () => {
    if (i !== activeIdx) goTo(i);
  });
  carousel.appendChild(card);
});

// Dots
const dotsWrap = document.createElement('div');
dotsWrap.className = 'carousel-dots';
PRODUCTS.forEach((_, i) => {
  const dot = document.createElement('div');
  dot.className = 'carousel-dot';
  dot.addEventListener('click', () => goTo(i));
  dotsWrap.appendChild(dot);
});
carousel.appendChild(dotsWrap);

// Pause on hover
carousel.addEventListener('mouseenter', () => {
  paused = true;
});
carousel.addEventListener('mouseleave', () => {
  paused = false;
});

function updatePositions() {
  const n = PRODUCTS.length;
  const cards = carousel.querySelectorAll('.carousel-card');
  cards.forEach((card, i) => {
    const diff = ((i - activeIdx) % n + n) % n;
    let pos = 'hidden';
    if (diff === 0)       pos = 'center';
    else if (diff === 1)  pos = 'right';
    else if (diff === n - 1) pos = 'left';
    card.classList.remove('pos-center', 'pos-right', 'pos-left', 'pos-hidden');
    card.classList.add('pos-' + pos);
  });
  // Update dots
  const dots = dotsWrap.querySelectorAll('.carousel-dot');
  dots.forEach((dot, i) => dot.classList.toggle('active', i === activeIdx));
}

function goTo(i) {
  activeIdx = i;
  updatePositions();
  restartAuto();
}

function next() {
  if (paused) return;
  activeIdx = (activeIdx + 1) % PRODUCTS.length;
  updatePositions();
}

function restartAuto() {
  clearInterval(intervalId);
  intervalId = setInterval(next, 4000);
}

updatePositions();
restartAuto();

// ===========================================================
// TRENDING GRID
// ===========================================================
const grid = document.getElementById('product-grid');
PRODUCTS.slice(0, 4).forEach((p) => {
  const card = document.createElement('div');
  card.className = 'product-card';
  const tag = TAG_LABELS[p.tag];
  const seller = TONES[p.tone];
  card.innerHTML = `
    <div class="product-image" style="background-image: url('${productSVG(p.tone, 280, 350)}')">
      ${tag ? `<div class="card-tag ${tag.cls}">${tag.label}</div>` : ''}
      <div class="product-like">♡ <span class="product-like-count">${p.likes}</span></div>
    </div>
    <div class="product-meta">
      <span class="product-brand">${p.brand}</span>
      <span class="product-size">Tam. ${p.size}</span>
    </div>
    <div class="product-title">${p.title}</div>
    <div class="product-row">
      <div>
        <span class="product-price">€${p.price}</span>
        ${p.oldPrice ? `<span class="product-oldprice">€${p.oldPrice}</span>` : ''}
      </div>
      <div class="product-seller">
        <div class="seller-avatar" style="background: ${seller.fg}">${p.avatar}</div>
        ${p.seller}
      </div>
    </div>
  `;
  grid.appendChild(card);
});

// ===========================================================
// FILTERS (visual only — wire to backend as needed)
// ===========================================================
document.querySelectorAll('.filter').forEach(f => {
  f.addEventListener('click', () => {
    document.querySelectorAll('.filter').forEach(x => x.classList.remove('active'));
    f.classList.add('active');
  });
});

// Category clicks (visual ripple)
document.querySelectorAll('.category-card').forEach(c => {
  c.addEventListener('click', () => {
    c.style.transform = 'scale(0.97)';
    setTimeout(() => c.style.transform = '', 150);
  });
});
