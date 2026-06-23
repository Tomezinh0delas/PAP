/* Loona — Page Loader
   Painel superior (sobe) + painel inferior (desce) com bordas de nuvens irregulares.

   Comportamento:
   • Abertura: painéis saem de cena (cima/baixo) revelando a página — SEMPRE ao carregar.
   • Fecho:    painéis entram de cima e de baixo cobrindo o ecrã — só em navegações
               para páginas principais (index, catálogo, perfil, login, etc.).
   • Navegação interna (paginação, filtros, sub-páginas admin) abre normalmente sem
     animação de fecho.
*/
(function(){
  'use strict';

  var loader  = document.getElementById('page-loader');
  if(!loader) return;

  var rm           = window.matchMedia('(prefers-reduced-motion:reduce)').matches;
  var HOLD         = rm ?  10 : 180;   /* pausa breve antes de abrir  */
  var OPEN_DUR     = rm ?  50 :  850;  /* duração da abertura (ms)    */
  var CLOSE_DUR    = rm ?  50 :  760;  /* duração do fecho  (ms) — igual à transition CSS */
  var FADE_DUR     =       380;        /* fade final depois de abrir  */

  var isOpen       = false;  /* true = painéis afastados (página visível) */
  var navigating   = false;  /* true = a meio de uma transição            */

  /* ── Páginas que activam a transição de fecho ───────────────── */
  var MAIN_PAGES = [
    '/index.php',
    '/catalogo.php',
    '/login.php',
    '/logout.php',
    '/perfil.php',
    '/sell.php',
    '/signup.php',
    '/admin/index.php'
  ];

  function isSignificantLink(a){
    if(!a) return false;
    var h = a.getAttribute('href');
    if(!h || h[0]==='#' || h.startsWith('javascript:')) return false;
    if(a.target==='_blank' || a.hasAttribute('download'))  return false;
    try{
      var url = new URL(a.href, location.href);
      if(url.origin !== location.origin) return false;
      /* Ignora se for a mesma página (ex.: paginação, filtros) */
      if(url.pathname === location.pathname) return false;
      /* Verifica se o destino é uma das páginas principais */
      return MAIN_PAGES.some(function(p){
        return url.pathname === p || url.pathname.endsWith(p);
      });
    } catch(e){ return false; }
  }

  /* ── Abre os painéis (revela a página) ──────────────────────── */
  function rise(){
    if(isOpen) return;
    isOpen = true;
    setTimeout(function(){
      loader.classList.add('is-parting');
      setTimeout(function(){
        loader.classList.add('is-gone');
        setTimeout(function(){
          loader.classList.add('is-hidden');
          navigating = false;
        }, FADE_DUR);
      }, rm ? 50 : OPEN_DUR + 80);
    }, HOLD);
  }

  /* ── Fecha os painéis (cobre o ecrã) e navega ───────────────── */
  function gatherAndGo(href){
    if(navigating) return;
    navigating = true;
    isOpen     = false;

    /* 1. Torna o loader visível mas mantém is-parting para que os painéis
          fiquem nas posições afastadas (fora do ecrã) */
    loader.classList.remove('is-gone','is-hidden');

    /* 2. Força reflow enquanto is-parting ainda está activo,
          para que o browser "veja" as posições actuais dos painéis */
    void loader.offsetWidth;

    /* 3. Remove is-parting → CSS dispara a transição de fecho (0.76s):
          painéis animam DO exterior DO ecrã ATÉ ao centro (efeito de nuvens a juntar-se) */
    loader.classList.remove('is-parting');

    /* 4. Após o fecho completo, navega */
    setTimeout(function(){
      window.location.href = href;
    }, rm ? 50 : CLOSE_DUR + 60);
  }

  /* ── Repõe o loader (ex.: botão back) ────────────────────────── */
  function reset(){
    navigating = false;
    isOpen     = false;
    loader.classList.remove('is-parting','is-gone','is-hidden');
  }

  /* ── Inicialização ───────────────────────────────────────────── */
  rise();

  /* Suporte ao botão back/forward (bfcache) */
  window.addEventListener('pageshow', function(e){
    if(e.persisted){ reset(); rise(); }
  });

  /* Intercepção de cliques em links significativos */
  document.addEventListener('click', function(e){
    var a = e.target.closest('a[href]');
    if(isSignificantLink(a)){
      e.preventDefault();
      gatherAndGo(a.href);
    }
  });

  /* Formulários (ex.: login, pesquisa) — sem animação de fecho,
     mas repõe o loader para a página seguinte poder abrir */
  document.addEventListener('submit', function(){
    reset();
  });

})();
