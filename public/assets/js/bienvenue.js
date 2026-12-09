/* SPDX-License-Identifier: GPL-3.0-or-later */
/* Remplir ma liste (F21, page /bienvenue/) : flèche droite = « Vu », flèche gauche = « Pas vu ». Les boutons restent un
   vrai POST et un vrai lien : sans JavaScript tout fonctionne (page suivante à chaque réponse). Avec JavaScript, « Vu »,
   « Pas vu » et « Annuler » ne rechargent pas la page : la réponse du serveur (même adresse, titre suivant) est relue et
   seule la carte est remplacée ; l'adresse suit (?n=), le focus reste sur le bouton du même rôle et le titre suivant est
   annoncé. Échec ou autre page : envoi classique. Raccourcis ignorés pendant une saisie ou avec une touche de modification. */
(() => {
  'use strict';
  const racine = document.documentElement;
  if (racine.dataset.bienvenuePret || !document.querySelector('[data-bienvenue]')) return;
  racine.dataset.bienvenuePret = '1';
  const zone = () => document.querySelector('[data-bienvenue]');
  const boutonVu = (z) => z && z.querySelector('.bienvenue__vu button');
  const lienPasVu = (z) => z && z.querySelector('[data-bienvenue-pasvu]');
  const marquer = () => {
    const z = zone();
    const p = lienPasVu(z);
    const v = boutonVu(z);
    if (p) p.setAttribute('aria-keyshortcuts', 'ArrowLeft');
    if (v) v.setAttribute('aria-keyshortcuts', 'ArrowRight');
  };
  marquer();
  let enCours = false;

  function annoncer(message) {
    const region = document.querySelector('[data-suivi-annonce]');
    if (!region || !message) return;
    region.textContent = '';
    window.setTimeout(() => { region.textContent = message; }, 50);
  }

  /** Relit la page renvoyée par url (GET du lien, ou POST du formulaire suivi de sa redirection) et pose sa carte. */
  async function aller(url, options, role, occupe, repli) {
    const vieille = zone();
    if (!vieille) { repli(); return; }
    enCours = true;
    occupe.setAttribute('aria-busy', 'true');
    let copie = null;
    let arrivee = null;
    try {
      const r = await fetch(url, { credentials: 'same-origin', headers: { Accept: 'text/html' }, ...options });
      arrivee = new URL(r.url, location.href);
      if (!r.ok || arrivee.origin !== location.origin || arrivee.pathname !== location.pathname) throw new Error(String(r.status));
      // Exception à la règle sur l'analyse de HTML (web-code) : page du même site, rendue par le serveur, analysée sans
      // exécuter de script ; seule sa carte [data-bienvenue] est reprise (scripts retirés). lint-ok : page du même site.
      const doc = new DOMParser().parseFromString(await r.text(), 'text/html');
      const neuve = doc.querySelector('[data-bienvenue]');
      if (!neuve) throw new Error('carte absente');
      neuve.querySelectorAll('script').forEach((s) => s.remove());
      neuve.querySelectorAll('[autofocus]').forEach((el) => el.removeAttribute('autofocus'));
      copie = document.importNode(neuve, true);
    } catch (erreur) {
      occupe.removeAttribute('aria-busy');
      enCours = false;
      repli();
      return;
    }
    vieille.replaceWith(copie);
    // Retiré aussi de l'élément sorti de la page : site.js attend sa disparition pour reposer le préchargement.
    occupe.removeAttribute('aria-busy');
    history.replaceState(history.state, '', arrivee.pathname + arrivee.search);
    marquer();
    enCours = false;
    // Focus : le bouton du même rôle sur la carte suivante (on enchaîne au clavier), sinon le titre (fin).
    const titre = copie.querySelector('h1');
    const cible = (role === 'pasvu' ? lienPasVu(copie) : boutonVu(copie)) || titre;
    if (cible === titre && titre) titre.tabIndex = -1;
    if (cible) cible.focus({ preventScroll: true });
    if (cible === titre && titre) titre.scrollIntoView({ block: 'nearest' });
    const geste = copie.querySelector('.geste__texte, [data-geste]');
    const nom = copie.querySelector('.bienvenue__nom');
    const compteur = copie.querySelector('.bienvenue__compteur');
    annoncer([geste && geste.textContent.trim().replace(/\s+Annuler$/, ''), compteur && compteur.textContent.trim(),
      nom ? `Tu l'as vu ? ${nom.textContent.trim()}` : (titre && titre.textContent.trim())].filter(Boolean).join('. '));
  }

  // « Pas vu » : lien vers le titre suivant.
  document.addEventListener('click', (e) => {
    const lien = e.target instanceof Element ? e.target.closest('[data-bienvenue] [data-bienvenue-pasvu]') : null;
    if (!lien || e.defaultPrevented || e.button !== 0 || e.altKey || e.ctrlKey || e.metaKey || e.shiftKey || !window.fetch || !window.DOMParser) return;
    e.preventDefault();
    if (enCours) return;
    aller(lien.href, {}, 'pasvu', lien, () => location.assign(lien.href));
  });

  // « Vu » et « Annuler » : vrais formulaires POST, envoyés sans recharger.
  document.addEventListener('submit', (e) => {
    const form = e.target;
    if (!(form instanceof HTMLFormElement) || e.defaultPrevented || !form.closest('[data-bienvenue]') || form.method !== 'post' || !window.fetch || !window.DOMParser) return;
    e.preventDefault();
    if (enCours) return;
    let corps;
    try { corps = new FormData(form, e.submitter || null); } catch (x) { corps = new FormData(form); }
    aller(form.action, { method: 'POST', body: corps }, 'vu', form, () => form.submit());
  });

  document.addEventListener('keydown', (e) => {
    if (e.defaultPrevented || e.altKey || e.ctrlKey || e.metaKey || e.shiftKey) return;
    const cible = e.target;
    if (cible instanceof HTMLElement && cible.closest('input, select, textarea, [contenteditable="true"], dialog')) return;
    const z = zone();
    const vu = boutonVu(z);
    const pasVu = lienPasVu(z);
    if (e.key === 'ArrowRight' && vu) {
      e.preventDefault();
      vu.click();
    } else if (e.key === 'ArrowLeft' && pasVu) {
      e.preventDefault();
      pasVu.click();
    }
  });
})();
