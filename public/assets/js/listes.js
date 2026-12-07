/* SPDX-License-Identifier: GPL-3.0-or-later */
/* Liste d'un genre (F14) : après une coche sans rechargement (suivi.js met à jour [data-suivi-libelle]), l'affiche passe
   « Vu » et la progression avance : chiffre, barre, paliers, phrase du prochain palier, nombres des filtres.
   Chaque titre ne compte qu'une fois (un revisionnage ne change rien). Textes seulement, jamais de HTML.
   Sans JavaScript ou après une action qui recharge la page, le serveur affiche le même état. */
(() => {
  'use strict';
  const page = document.querySelector('[data-listes]');
  if (!page || page.dataset.listesPret || !('MutationObserver' in window)) return;
  page.dataset.listesPret = '1';
  const total = Number(page.dataset.listesTotal) || 0;
  const paliers = [25, 50, 100];

  function ecrire(selecteur, valeur) {
    page.querySelectorAll(selecteur).forEach((el) => { el.textContent = String(valeur); });
  }

  function progression(vus) {
    const part = total > 0 ? Math.floor((100 * Math.min(vus, total)) / total) : 0;
    ecrire('[data-listes-vus]', vus);
    ecrire('[data-listes-compte="vus"]', vus);
    ecrire('[data-listes-compte="pas-vus"]', total - vus);
    page.querySelectorAll('[data-listes-barre]').forEach((r) => r.setAttribute('width', String(vus > 0 ? Math.max(2, part) : 0)));
    page.querySelectorAll('[data-listes-palier]').forEach((p) => {
      p.classList.toggle('listes-barre__palier--atteint', part >= Number(p.dataset.listesPalier));
    });
    const prochain = paliers.find((p) => part < p);
    const reste = prochain === undefined ? 0 : Math.max(0, Math.ceil((total * prochain) / 100) - vus);
    ecrire('[data-listes-phrase]', prochain === undefined
      ? 'Liste complétée. Bravo !'
      : `Prochain palier : ${prochain} %, encore ${reste} ${reste > 1 ? 'titres' : 'titre'}.`);
  }

  function marquer(libelle) {
    const li = libelle.closest('[data-listes-titre]');
    if (!li || li.classList.contains('liste-titre--vu') || !/^Vu/.test(libelle.textContent || '')) return;
    li.classList.add('liste-titre--vu');
    libelle.className = 'statut-titre statut-titre--vu';
    const bouton = li.querySelector('.liste-titre__cocher');
    const nom = li.querySelector('.liste-titre__nom');
    if (bouton && nom) bouton.setAttribute('aria-label', `${nom.textContent}, vu. Cocher un nouveau visionnage`);
    const vus = Number((page.querySelector('[data-listes-vus]') || {}).textContent) || 0;
    progression(vus + 1);
  }

  new MutationObserver((changements) => {
    changements.forEach((c) => {
      const cible = c.target.nodeType === Node.ELEMENT_NODE ? c.target : c.target.parentElement;
      const libelle = cible && cible.closest('[data-suivi-libelle]');
      if (libelle) marquer(libelle);
    });
  }).observe(page, { subtree: true, childList: true, characterData: true });
})();
