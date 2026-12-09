/* SPDX-License-Identifier: GPL-3.0-or-later */
/* Réglages (templates/membre/compte.php) : la rubrique en vue est marquée dans le sommaire (aria-current="true",
   dessin de la page courante, espace-membre.css) pendant le défilement, de la page ou de .defile sur téléphone. Rubrique
   en vue : la dernière dont le haut a passé le tiers de l'écran, la dernière de la page quand on est tout en bas. Sans
   JavaScript, le sommaire reste une liste d'ancres, sans marque. */
(() => {
  'use strict';
  const sommaire = document.querySelector('[data-reglages-sommaire]');
  if (!sommaire || sommaire.dataset.init !== undefined) return;
  sommaire.dataset.init = '';
  const liens = [...sommaire.querySelectorAll('a[href^="#"]')]
    .map((a) => [a, document.getElementById(a.getAttribute('href').slice(1))]).filter(([, r]) => r);
  if (liens.length === 0) return;
  let prevu = false;
  const marquer = () => {
    prevu = false;
    const ligne = window.innerHeight / 3;
    const dernier = liens[liens.length - 1][1].getBoundingClientRect();
    let courant = liens[0][0];
    liens.forEach(([a, r]) => { if (r.getBoundingClientRect().top <= ligne) courant = a; });
    if (dernier.bottom <= window.innerHeight + 1 && dernier.top < window.innerHeight / 2) courant = liens[liens.length - 1][0];
    liens.forEach(([a]) => { if (a === courant) a.setAttribute('aria-current', 'true'); else a.removeAttribute('aria-current'); });
  };
  // Défilement de la page ou de .defile (capture : l'événement scroll ne remonte pas), une mesure par image.
  document.addEventListener('scroll', () => { if (!prevu) { prevu = true; requestAnimationFrame(marquer); } }, { capture: true, passive: true });
  window.addEventListener('resize', marquer, { passive: true });
  marquer();
})();
