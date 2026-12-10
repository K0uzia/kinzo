/* SPDX-License-Identifier: GPL-3.0-or-later */
/* Kinzo : moments forts (kinzoMoment) et chiffres qui comptent ([data-monte], kinzoCompte). Chargé avec la page qui en
   montre dès son arrivée ([data-monte], [data-moment-nouveau] : templates/layout.php) ; sinon demandé par site.js avec
   suivi.js et zones.js, au premier geste : ils l'appellent après une action. Sans JavaScript ou en mouvement réduit,
   rien ne bouge, tout est déjà là. */
(() => {
  'use strict';
  const racine = document.documentElement;
  if (racine.dataset.momentsPret !== undefined) return;
  racine.dataset.momentsPret = '';
  const reduit = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches;
  /* ------------------------------------------------------------ moments forts */
  // docs/maquettes/animations.md : badge gagné, défi réussi, série terminée, palier d'une liste. kinzoMoment(el, sorte) :
  // l'élément est salué une fois (gestes.css : data-moment-joue, sorte « texte » ou « point », sinon frappe) avec un éclat
  // décoratif dessous, retiré à la fin. Appelé par zones.js (élément [data-moment] apparu dans une zone relue), listes.js
  // et suivi.js ; au chargement, [data-moment-nouveau] (badge que le serveur vient d'attribuer) l'est à son arrivée à
  // l'écran. Mouvement réduit ou sans JavaScript : rien, l'élément est déjà là.
  const montre = () => (document.prerendering ? new Promise((ok) => document.addEventListener('prerenderingchange', ok, { once: true })) : Promise.resolve());
  // Élément hors de l'écran : faire() à son arrivée, et true ; à l'écran : false, rien n'est posé.
  const plusTard = (el, faire) => {
    const r = el.getBoundingClientRect();
    if ((r.bottom >= 0 && r.top <= window.innerHeight) || !('IntersectionObserver' in window)) return false;
    const io = new IntersectionObserver((e) => { if (e.some((x) => x.isIntersecting)) { io.disconnect(); faire(); } }, { rootMargin: '0px 0px -12% 0px' });
    io.observe(el);
    return true;
  };
  const moment = (el, sorte) => {
    if (reduit || !(el instanceof Element) || !el.isConnected || el.hasAttribute('data-moment-joue')) return false;
    // Hors de l'écran (zone relue plus bas) : salué à son arrivée.
    if (!el.hasAttribute('data-moment-attente') && plusTard(el, () => { el.removeAttribute('data-moment-attente'); moment(el, sorte); })) {
      el.setAttribute('data-moment-attente', '');
      return true;
    }
    const eclat = document.createElement('span');
    eclat.className = sorte === 'point' ? 'moment-eclat moment-eclat--point' : 'moment-eclat';
    eclat.setAttribute('aria-hidden', 'true');
    if (getComputedStyle(el).position === 'static') el.classList.add('moment-hote');
    // Carte qui porte une médaille (badge, palier, « Réussi ») : seule la médaille frappe (gestes.css), l'éclat part d'elle.
    const medaille = el.querySelector(':scope > .medaille');
    if (medaille) {
      const a = el.getBoundingClientRect();
      const m = medaille.getBoundingClientRect();
      eclat.style.setProperty('--mx', Math.round(m.left - a.left + m.width / 2) + 'px');
      eclat.style.setProperty('--my', Math.round(m.top - a.top + m.height / 2) + 'px');
    }
    el.setAttribute('data-moment-joue', sorte || '');
    el.prepend(eclat);
    setTimeout(() => { eclat.remove(); el.removeAttribute('data-moment-joue'); el.classList.remove('moment-hote'); }, 1600);
    return true;
  };
  window.kinzoMoment = moment;
  const nouveaux = document.querySelectorAll('[data-moment-nouveau]');
  // Plusieurs à la fois (paliers 25, 50 et 100 d'un coup) : l'un après l'autre.
  if (nouveaux.length && !reduit) montre().then(() => nouveaux.forEach((el, i) => setTimeout(() => moment(el, el.dataset.momentNouveau), i * 220)));

  /* ------------------------------------------------------------ chiffres qui montent */
  // [data-monte] : le premier texte en chiffres de l'élément compte de 0 à sa valeur (900 ms, freinage) quand il arrive à
  // l'écran, tout de suite s'il y est déjà. Reprise du récap : boîte à deux couches, le vrai texte garde la largeur et
  // reste lu, la copie décorative compte. Plusieurs nombres (« 12 h 05 ») : chacun compte. Mouvement réduit : rien.
  const NOMBRE = /\d{1,3}(?:[   ]\d{3})+(?:,\d+)?|\d+(?:,\d+)?/g;
  const ecrireNombre = (modele, p) => modele.replace(NOMBRE, (m) => {
    const sep = (m.match(/[   ]/) || [''])[0];
    const [ent, dec = ''] = m.replace(/[   ]/g, '').split(',');
    const [e2, d2 = ''] = (Number(ent + '.' + (dec || '0')) * p).toFixed(dec.length).split('.');
    const groupe = sep ? e2.replace(/\B(?=(\d{3})+(?!\d))/g, sep) : e2;
    return dec ? groupe + ',' + d2 : groupe;
  });
  const montes = [...document.querySelectorAll('[data-monte]')];
  if (montes.length && !reduit && !racine.hasAttribute('data-retour') && 'IntersectionObserver' in window) {
    const compter = (el) => {
      const n = [...el.childNodes].find((c) => c.nodeType === Node.TEXT_NODE && /\d/.test(c.data));
      if (!n || /^\D*0\D*$/.test(n.data)) return;
      const boite = document.createElement('span');
      const vrai = document.createElement('span');
      const vu = document.createElement('span');
      boite.className = 'monte monte--en-cours';
      vrai.className = 'monte__vrai';
      vu.className = 'monte__vu';
      vu.setAttribute('aria-hidden', 'true');
      vrai.textContent = n.data;
      vu.textContent = ecrireNombre(n.data, 0);
      boite.append(vrai, vu);
      n.replaceWith(boite);
      const debut = performance.now() + (Number(el.dataset.monte) || 0);
      const pas = (t) => {
        const p = Math.max(0, Math.min(1, (t - debut) / 900));
        vu.textContent = ecrireNombre(vrai.textContent, 1 - (1 - p) ** 3);
        if (p < 1) requestAnimationFrame(pas);
        else boite.classList.remove('monte--en-cours');
      };
      requestAnimationFrame(pas);
    };
    montre().then(() => {
      const io = new IntersectionObserver((entrees) => entrees.forEach((e) => {
        if (!e.isIntersecting) return;
        io.unobserve(e.target);
        compter(e.target);
      }), { rootMargin: '0px 0px -8% 0px' });
      montes.forEach((el) => { if (!el.closest('details:not([open])')) io.observe(el); });
    });
  }
  // kinzoCompte(el, avant) : compteur dont le texte vient de changer (« 4 / 5 » après une coche, suivi.js, listes.js,
  // zones.js) ; la copie posée dessus (site.css, data-compte-vu, jamais lue) compte de l'ancienne valeur à la nouvelle.
  // Un seul nombre entier ; un compte en cours repart de la valeur affichée ; hors de l'écran (on a coché plus bas), il
  // garde l'ancienne valeur et compte à son arrivée. Mouvement réduit : rien.
  const enCompte = new WeakMap();
  window.kinzoCompte = (el, avant) => {
    const t = el.textContent;
    const a = parseInt((el.getAttribute('data-compte-vu') || String(avant)).replace(/^\D+/, ''), 10);
    const b = parseInt(t.replace(/^\D+/, ''), 10);
    if (reduit || !/^\D*\d+\D*$/.test(t) || !(a >= 0) || a === b) return;
    const jeton = {};
    const poser = (n) => el.setAttribute('data-compte-vu', t.replace(/\d+/, n));
    let debut = 0;
    const pas = (now) => {
      if (enCompte.get(el) !== jeton) return;
      debut = debut || now;
      const p = Math.min(1, (now - debut) / Math.min(900, 350 + 30 * Math.abs(b - a)));
      if (p < 1 && el.isConnected) { poser(Math.round(a + (b - a) * (1 - (1 - p) ** 3))); requestAnimationFrame(pas); } else { el.removeAttribute('data-compte-vu'); enCompte.delete(el); }
    };
    enCompte.set(el, jeton);
    poser(a);
    const partir = () => requestAnimationFrame(pas);
    if (!plusTard(el, partir)) partir();
  };
})();
