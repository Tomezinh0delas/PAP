/* Loona — Scroll + Cloud animations */
(function(){
  'use strict';
  // Scroll reveal
  var obs = new IntersectionObserver(function(entries){
    entries.forEach(function(e){
      if(e.isIntersecting){ e.target.classList.add('v'); obs.unobserve(e.target); }
    });
  },{threshold:0.09,rootMargin:'0px 0px -24px 0px'});
  document.querySelectorAll('.sr,.src').forEach(function(el){ obs.observe(el); });

  if(window.matchMedia('(prefers-reduced-motion:reduce)').matches) return;

  // Cloud parallax
  var bcs=document.querySelectorAll('.bc');
  var spd=[.009,.015,.006,.012,.020,.017,.005,.009,.022,.018,.028,.025];
  var raf=null;
  function tick(){
    var sy=window.scrollY||0;
    bcs.forEach(function(c,i){ c.style.transform='translateY('+(sy*spd[i%spd.length])+'px)'; });
    raf=null;
  }
  window.addEventListener('scroll',function(){ if(!raf) raf=requestAnimationFrame(tick); },{passive:true});

  // Sky veil fade
  var veil=document.createElement('div');
  veil.style.cssText='position:fixed;top:0;left:0;right:0;height:100vh;background:linear-gradient(180deg,rgba(74,150,216,0.11) 0%,transparent 100%);pointer-events:none;z-index:0;will-change:opacity';
  document.body.appendChild(veil);
  window.addEventListener('scroll',function(){ veil.style.opacity=Math.max(0,1-(window.scrollY/500)).toFixed(3); },{passive:true});
})();
