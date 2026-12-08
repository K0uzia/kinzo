// SPDX-License-Identifier: GPL-3.0-or-later
// Mes stats : barres et colonnes poussent une fois quand leur graphique arrive à l'écran (transform seul, cascade courte
// plafonnée à 400 ms) ; déjà à l'écran au chargement : elles se remplissent aussitôt (graphe--entree, moment fort de la
// page, docs/maquettes/animations.md). Mouvement réduit ou sans JavaScript : rien ne bouge, tout est à sa place (stats.css).
(() => {
  if (!('IntersectionObserver' in window) || (window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches)) return;
  const graphes = document.querySelectorAll('[data-graphe]:not([data-graphe-pret])');
  if (!graphes.length) return;
  const io = new IntersectionObserver((entrees) => entrees.forEach((e) => {
    if (!e.isIntersecting) return;
    io.unobserve(e.target);
    e.target.classList.add('graphe--joue');
    e.target.classList.remove('graphe--attente');
  }), { rootMargin: '0px 0px -10% 0px' });
  const hauteur = window.innerHeight;
  graphes.forEach((g) => {
    g.setAttribute('data-graphe-pret', '');
    if (g.closest('details:not([open])')) return;
    const elements = [...g.children];
    const pas = Math.min(60, 400 / Math.max(1, elements.length));
    elements.forEach((el, i) => el.style.setProperty('--delai', Math.round(i * pas) + 'ms'));
    if (g.getBoundingClientRect().top < hauteur) { g.classList.add('graphe--entree'); return; }
    g.classList.add('graphe--attente');
    io.observe(g);
  });
})();
