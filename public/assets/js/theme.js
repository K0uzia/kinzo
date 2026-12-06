/* SPDX-License-Identifier: GPL-3.0-or-later */
/* Thème : sombre par défaut. Le choix du thème clair reste dans ce navigateur (préférence légère, aucun cookie).
   Chargé dans le head sans defer, pour poser le thème avant le premier affichage. */
(function () {
  var racine = document.documentElement;
  var CLE = 'kinzo-theme';
  try {
    if (localStorage.getItem(CLE) === 'light') racine.setAttribute('data-theme', 'light');
  } catch (e) { /* stockage indisponible : thème sombre */ }

  document.addEventListener('DOMContentLoaded', function () {
    var bouton = document.querySelector('[data-theme-bascule]');
    if (!bouton || bouton.dataset.pret) return;
    bouton.dataset.pret = '1';
    var afficher = function () {
      bouton.setAttribute('aria-pressed', String(racine.getAttribute('data-theme') === 'light'));
    };
    afficher();
    bouton.hidden = false;
    bouton.addEventListener('click', function () {
      var theme = racine.getAttribute('data-theme') === 'light' ? 'dark' : 'light';
      racine.setAttribute('data-theme', theme);
      try { localStorage.setItem(CLE, theme); } catch (e) { /* choix gardé pour cette page seulement */ }
      afficher();
    });
  });
})();
