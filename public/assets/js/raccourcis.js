/* SPDX-License-Identifier: GPL-3.0-or-later */
/* Raccourcis clavier (F32), pour un compte connecté, sur ordinateur :
   /      ouvre la fenêtre de recherche (sur la page Recherche : son champ) ;
   V      appuie sur le bouton principal « Vu » du panneau « Ton suivi » d'une fiche (film vu, ou épisode suivant) ;
   ← →    sur la page d'une saison, épisode précédent ou suivant : le focus passe à la case de l'épisode voisin.
   Jamais dans un champ de saisie ou une zone modifiable, jamais avec Ctrl, Alt ou Cmd (Maj permise : « / » la demande
   sur un clavier AZERTY), jamais quand une fenêtre est ouverte, ni quand la touche sert déjà à l'élément qui a le focus.
   WCAG 2.1.4 (raccourcis d'une seule touche) : désactivables dans Réglages, case « Raccourcis clavier » (choix gardé
   dans ce navigateur, sans cookie) ; annoncés dans Réglages et sur la page Accessibilité, et par aria-keyshortcuts sur
   la loupe et le bouton Vu tant qu'ils sont actifs. Repris du principe de sections/admin-moderation de la boîte. */
(() => {
  'use strict';
  const racine = document.documentElement;
  if (racine.dataset.raccourcisInit !== undefined) return;
  racine.dataset.raccourcisInit = '';
  const CLE = 'kinzo-raccourcis';
  const lire = () => { try { return localStorage.getItem(CLE) !== '0'; } catch (e) { return true; } };
  const ecrire = (actifs) => { try { localStorage.setItem(CLE, actifs ? '1' : '0'); } catch (e) { /* stockage indisponible */ } };
  let actifs = lire();

  const loupe = () => document.querySelector('[data-recherche-ouvrir]');
  const boutonVu = () => document.querySelector('.suivi-panneau form .bouton-vu');
  const pageSaison = /^\/serie\/\d+\/saison\/\d+\/$/.test(location.pathname);
  // Raccourci annoncé aux technologies d'assistance sur la commande qu'il déclenche, seulement quand il est actif.
  const annoncer = () => {
    [[loupe(), '/'], [boutonVu(), 'V']].forEach(([el, touche]) => {
      if (!el) return;
      if (actifs) el.setAttribute('aria-keyshortcuts', touche);
      else el.removeAttribute('aria-keyshortcuts');
    });
  };

  // Réglages : la case n'apparaît qu'avec JavaScript (sans lui, aucun raccourci n'existe).
  const reglage = document.querySelector('[data-raccourcis-reglage]');
  if (reglage) {
    const caseRaccourcis = reglage.querySelector('input[type="checkbox"]');
    caseRaccourcis.checked = actifs;
    reglage.hidden = false;
    caseRaccourcis.addEventListener('change', () => { actifs = caseRaccourcis.checked; ecrire(actifs); annoncer(); });
  }
  annoncer();

  const saisie = (el) => el instanceof Element && (el.isContentEditable || el.closest('input, textarea, select, [contenteditable]:not([contenteditable="false"])') !== null);
  // Éléments qui se servent déjà des flèches : jamais détournées quand ils ont le focus.
  const flechesPrises = (el) => el instanceof Element && el.closest('[role="tablist"], [role="slider"], [role="listbox"], [role="menu"], [data-carrousel]') !== null;

  const episodes = () => [...document.querySelectorAll('[data-suivi-episodes] > .episode')]
    .map((li) => li.querySelector('.episode__coche button, .episode__coche a'))
    .filter((c) => c !== null && c.getClientRects().length > 0);
  const voisin = (sens) => {
    const cases = episodes();
    if (cases.length === 0) return null;
    const i = cases.findIndex((c) => c.closest('.episode').contains(document.activeElement));
    if (i >= 0) return cases[Math.min(cases.length - 1, Math.max(0, i + sens))];
    // Rien de choisi : on part de l'épisode à cocher (ou du premier), et de celui d'avant avec ←.
    const suivant = cases.findIndex((c) => c.closest('.episode--suivant') !== null);
    const depart = suivant >= 0 ? suivant : 0;
    return cases[Math.max(0, sens < 0 && suivant > 0 ? depart - 1 : depart)];
  };

  document.addEventListener('keydown', (e) => {
    if (!actifs || e.defaultPrevented || e.isComposing || e.ctrlKey || e.altKey || e.metaKey) return;
    if (saisie(e.target) || document.querySelector('dialog[open]')) return;
    if (e.key === '/' && !e.repeat) {
      const champ = document.querySelector('[data-recherche-page] input[type="search"], [data-recherche-page] input[name="q"]');
      if (champ) { e.preventDefault(); champ.focus(); champ.select(); return; }
      const l = loupe();
      if (l) { e.preventDefault(); l.click(); }
      return;
    }
    if ((e.key === 'v' || e.key === 'V') && !e.repeat) {
      const b = boutonVu();
      if (!b || b.disabled || b.getClientRects().length === 0) return;
      e.preventDefault();
      b.focus();
      b.click();
      return;
    }
    if ((e.key === 'ArrowLeft' || e.key === 'ArrowRight') && pageSaison && !e.shiftKey && !flechesPrises(e.target)) {
      const cible = voisin(e.key === 'ArrowRight' ? 1 : -1);
      if (!cible) return;
      e.preventDefault();
      cible.focus();
    }
  });
})();
