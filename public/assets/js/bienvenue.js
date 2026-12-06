/* SPDX-License-Identifier: GPL-3.0-or-later */
/* Bienvenue (F21) : flèche droite = « Vu », flèche gauche = « Pas vu ». Les boutons restent un vrai POST et un vrai lien :
   sans JavaScript tout fonctionne. Ignoré pendant une saisie ou avec une touche de modification. */
(() => {
  'use strict';
  const zone = document.querySelector('[data-bienvenue]');
  if (!zone || zone.dataset.bienvenuePret) return;
  zone.dataset.bienvenuePret = '1';
  const pasVu = zone.querySelector('[data-bienvenue-pasvu]');
  const vu = zone.querySelector('.bienvenue__vu button');
  if (pasVu) pasVu.setAttribute('aria-keyshortcuts', 'ArrowLeft');
  if (vu) vu.setAttribute('aria-keyshortcuts', 'ArrowRight');
  document.addEventListener('keydown', (e) => {
    if (e.defaultPrevented || e.altKey || e.ctrlKey || e.metaKey || e.shiftKey) return;
    const cible = e.target;
    if (cible instanceof HTMLElement && cible.closest('input, select, textarea, [contenteditable="true"], dialog')) return;
    if (e.key === 'ArrowRight' && vu) {
      e.preventDefault();
      vu.click();
    } else if (e.key === 'ArrowLeft' && pasVu) {
      e.preventDefault();
      pasVu.click();
    }
  });
})();
