/* Loona — Theme switcher
   A lua/sol giram no lugar quando o tema troca.
   Anti-horário ao mudar para noturno, horário ao mudar para claro.
*/
(function(){
  'use strict';

  var KEY  = 'loona-theme';
  var root = document.documentElement;
  var mql  = window.matchMedia ? window.matchMedia('(prefers-color-scheme:dark)') : null;
  var busy = false;

  function get(){ try{ return localStorage.getItem(KEY); }catch(e){ return null; } }
  function set(v){ try{ localStorage.setItem(KEY,v); }catch(e){} }
  function preferred(){ return mql && mql.matches ? 'dark' : 'light'; }
  function current(){   return root.getAttribute('data-theme') === 'dark' ? 'dark' : 'light'; }

  /* ── Orb ─────────────────────────────────────────────────── */
  function getOrb(){ return document.getElementById('sky-orb'); }

  function setOrbAppearance(orb, theme){
    orb.classList.toggle('is-sun',  theme === 'light');
    orb.classList.toggle('is-moon', theme === 'dark');
  }

  /* ── Troca com animação ──────────────────────────────────── */
  function switchTheme(){
    if(busy) return;
    busy = true;

    var next = current() === 'dark' ? 'light' : 'dark';
    var orb  = getOrb();

    if(orb){
      /* Remove classes de spin anteriores */
      orb.classList.remove('spinning-to-dark','spinning-to-light');
      /* Força reflow */
      void orb.offsetWidth;

      /* Determina sentido:
         → noturno = anti-horário (spinCCW)
         → claro   = horário (spinCW)            */
      var spinClass = next === 'dark' ? 'spinning-to-dark' : 'spinning-to-light';
      orb.classList.add(spinClass);

      /* A meio da animação (~45%) troca a aparência e o tema */
      var halfDur = 400; /* ms — metade de 0.9s */
      setTimeout(function(){
        root.setAttribute('data-theme', next);
        set(next);
        setOrbAppearance(orb, next);
        /* Actualiza TODOS os botões de tema na página */
        document.querySelectorAll('[data-theme-toggle]').forEach(function(b){
          updateBtn(b, next);
        });
      }, halfDur);

      /* Após a animação completa, limpa */
      setTimeout(function(){
        orb.classList.remove('spinning-to-dark','spinning-to-light');
        busy = false;
      }, 920);

    } else {
      /* Sem orb: troca directa */
      root.setAttribute('data-theme', next);
      set(next);
      updateBtn(document.querySelector('[data-theme-toggle]'), next);
      busy = false;
    }
  }

  /* ── Aplicar sem animação (carregamento) ─────────────────── */
  function applyTheme(theme, persist){
    var t = theme === 'dark' ? 'dark' : 'light';
    root.setAttribute('data-theme', t);
    if(persist) set(t);
    var orb = getOrb();
    if(orb) setOrbAppearance(orb, t);
    document.querySelectorAll('[data-theme-toggle]').forEach(function(b){
      updateBtn(b, t);
    });
  }

  /* ── Botão ───────────────────────────────────────────────── */
  function updateBtn(btn, theme){
    if(!btn) return;
    var lbl = btn.querySelector('.theme-toggle-label');
    var orb = btn.querySelector('.ttb-orb');
    /* Texto: mostra o modo para onde vai mudar */
    var txt = theme === 'dark' ? 'Claro'   : 'Noturno';
    var ico = theme === 'dark' ? '\u2600' : '\u263E';
    if(lbl) lbl.textContent = txt;
    if(orb) orb.textContent = ico;
    btn.setAttribute('aria-label', 'Mudar para tema ' + txt.toLowerCase());
    btn.setAttribute('title', 'Mudar para tema ' + txt.toLowerCase());
    if(!lbl && !orb) btn.textContent = ico;
  }

  function ensureBtn(){
    /* Usa o botão já existente no topbar (header.php) se disponível */
    var ex = document.querySelector('[data-theme-toggle]');
    if(ex){
      ex.addEventListener('click', switchTheme);
      updateBtn(ex, current());
      return;
    }
    /* Fallback: cria um FAB se não houver nenhum no HTML */
    var btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'theme-toggle-fab';
    btn.setAttribute('data-theme-toggle','true');
    btn.innerHTML = '<span class="ttb-orb" aria-hidden="true">&#9728;</span>';
    btn.addEventListener('click', switchTheme);
    document.body.appendChild(btn);
    updateBtn(btn, current());
  }

  /* ── Init ────────────────────────────────────────────────── */
  applyTheme(get() || preferred(), false);

  if(document.readyState === 'loading'){
    document.addEventListener('DOMContentLoaded', function(){
      var orb = getOrb();
      if(orb) setOrbAppearance(orb, current());
      ensureBtn();
    }, { once:true });
  } else {
    var orb = getOrb();
    if(orb) setOrbAppearance(orb, current());
    ensureBtn();
  }

  if(mql){
    var fn = function(){ if(!get()) applyTheme(preferred(), false); };
    if(mql.addEventListener) mql.addEventListener('change', fn);
    else if(mql.addListener) mql.addListener(fn);
  }
})();
