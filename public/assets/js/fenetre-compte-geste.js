/* SPDX-License-Identifier: GPL-3.0-or-later */
/* Fenêtre du compte chargée au premier geste, à la place de sa feuille et de ses scripts (layout.php : récap ouvert par
   un lien secret, page déjà lourde). La fenêtre est dans la page ; sa feuille et ses scripts (data-compte-feuille,
   data-compte-scripts) sont demandés au survol ou au focus d'un lien vers la connexion, la création de compte ou le mot
   de passe oublié, au plus tard au clic : le clic attend leur arrivée puis est rejoué, et fenetre-compte.js ouvre la
   fenêtre. Échec du chargement : la vraie page, comme sans JavaScript. Feuille posée avant fenetres.css, au même rang
   dans la cascade que sur les autres pages. */
(() => {
  'use strict';
  const fc = document.querySelector('[data-compte-fenetre][data-compte-scripts]');
  if (!fc || typeof fc.showModal !== 'function') return;
  const pages = new Set([...fc.querySelectorAll('[data-compte-vue]')].map((v) => v.dataset.page));
  const pret = () => fc.dataset.compteInit !== undefined;
  const lienCompte = (cible) => {
    const a = cible instanceof Element ? cible.closest('a[href]') : null;
    return a && a.origin === location.origin && pages.has(a.pathname) ? a : null;
  };
  const arrivee = (el) => new Promise((ok, echec) => { el.onload = ok; el.onerror = echec; });
  let attente = null;
  const charger = () => {
    if (attente) return attente;
    const feuille = Object.assign(document.createElement('link'), { rel: 'stylesheet', href: fc.dataset.compteFeuille });
    const avant = [...document.querySelectorAll('link[rel="stylesheet"]')].find((l) => new URL(l.href, location.href).pathname.endsWith('/fenetres.css'));
    const fichiers = [arrivee(feuille)];
    document.head.insertBefore(feuille, avant || null);
    fc.dataset.compteScripts.split(' ').filter(Boolean).forEach((src) => {
      const s = Object.assign(document.createElement('script'), { src, async: false });
      fichiers.push(arrivee(s));
      document.head.append(s);
    });
    attente = Promise.all(fichiers);
    return attente;
  };
  document.addEventListener('click', (e) => {
    if (pret() || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
    const lien = lienCompte(e.target);
    if (!lien) return;
    e.preventDefault();
    const page = () => location.assign(lien.href);
    charger().then(() => { if (pret()) lien.click(); else page(); }, page);
  });
  const prevoir = (e) => { if (!attente && lienCompte(e.target)) charger().catch(() => {}); };
  document.addEventListener('pointerover', prevoir, { passive: true });
  document.addEventListener('focusin', prevoir);
})();
