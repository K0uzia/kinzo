/* SPDX-License-Identifier: GPL-3.0-or-later */
/* Liste d'un genre (F14) : après une coche sans rechargement (suivi.js met à jour [data-suivi-libelle]), l'affiche passe
   « Vu » et la progression avance : chiffre, barre, paliers, phrase du prochain palier, nombres des filtres, « Entre amis ».
   Chaque titre ne compte qu'une fois (un revisionnage ne change rien). Textes seulement, jamais de HTML.
   Sans JavaScript ou après une action qui recharge la page, le serveur affiche le même état. */
(() => {
  'use strict';
  const page = document.querySelector('[data-listes]');
  if (!page || page.dataset.listesPret || !('MutationObserver' in window)) return;
  page.dataset.listesPret = '1';
  const total = Number(page.dataset.listesTotal) || 0;
  const paliers = [25, 50, 100];

  /** compte : le nombre compte jusqu'à sa nouvelle valeur (site.js). */
  function ecrire(selecteur, valeur, compte) {
    page.querySelectorAll(selecteur).forEach((el) => {
      const avant = el.textContent;
      el.textContent = String(valeur);
      if (compte && window.kinzoCompte) window.kinzoCompte(el, avant);
    });
  }

  function progression(vus) {
    const part = total > 0 ? Math.floor((100 * Math.min(vus, total)) / total) : 0;
    ecrire('[data-listes-vus]', vus, true);
    ecrire('[data-listes-compte="vus"]', vus);
    ecrire('[data-listes-compte="pas-vus"]', total - vus);
    page.querySelectorAll('[data-listes-barre]').forEach((r) => r.setAttribute('width', String(vus > 0 ? Math.max(2, part) : 0)));
    // Palier qui vient d'être atteint : son point est salué ; liste complétée : la phrase aussi (moments forts, site.js).
    const salues = [];
    page.querySelectorAll('[data-listes-palier]').forEach((p) => {
      const atteint = part >= Number(p.dataset.listesPalier);
      if (atteint && !p.classList.contains('listes-barre__palier--atteint')) salues.push(p);
      p.classList.toggle('listes-barre__palier--atteint', atteint);
    });
    const prochain = paliers.find((p) => part < p);
    const reste = prochain === undefined ? 0 : Math.max(0, Math.ceil((total * prochain) / 100) - vus);
    ecrire('[data-listes-phrase]', prochain === undefined
      ? 'Liste complétée. Bravo !'
      : `Prochain palier : ${prochain} %, encore ${reste} ${reste > 1 ? 'titres' : 'titre'}.`);
    if (window.kinzoMoment) {
      salues.forEach((p) => window.kinzoMoment(p, 'point'));
      if (prochain === undefined && salues.length) page.querySelectorAll('[data-listes-phrase]').forEach((el) => window.kinzoMoment(el, 'texte'));
    }
    classement(vus);
  }

  /* « Entre amis » : ma ligne prend le nouveau nombre, puis rangs et ordre comme au serveur (vus, puis pseudo ; ex aequo
     au même rang). */
  function classement(vus) {
    const corps = page.querySelector('[data-listes-amis]');
    const moi = corps && corps.querySelector('.liste-amis__moi');
    if (!moi) return;
    moi.dataset.vus = String(vus);
    const cellule = moi.querySelector('.liste-amis__vus');
    if (cellule) cellule.textContent = `${vus} / ${total}`;
    const avant = [...corps.rows];
    const lignes = [...avant].sort((a, b) => (Number(b.dataset.vus) - Number(a.dataset.vus))
      || (a.dataset.pseudo < b.dataset.pseudo ? -1 : a.dataset.pseudo > b.dataset.pseudo ? 1 : 0));
    let rang = 0;
    lignes.forEach((l, i) => {
      if (i === 0 || l.dataset.vus !== lignes[i - 1].dataset.vus) rang = i + 1;
      const r = l.querySelector('.liste-amis__rang');
      if (r) r.textContent = String(rang);
      l.classList.toggle('liste-amis__ligne--podium', rang <= 3);
      l.classList.toggle('liste-amis__ligne--premier', rang === 1);
    });
    if (lignes.some((l, i) => l !== avant[i])) lignes.forEach((l) => corps.appendChild(l));
  }

  function marquer(libelle) {
    const li = libelle.closest('[data-listes-titre]');
    if (!li || li.classList.contains('liste-titre--vu') || !/^Vu/.test(libelle.textContent || '')) return;
    li.classList.add('liste-titre--vu');
    libelle.className = 'statut-titre statut-titre--vu';
    const bouton = li.querySelector('.liste-titre__cocher');
    const nom = li.dataset.listesNom || (li.querySelector('.liste-titre__nom') || {}).textContent;
    if (bouton && nom) bouton.setAttribute('aria-label', `${nom}, vu. Cocher un nouveau visionnage`);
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
