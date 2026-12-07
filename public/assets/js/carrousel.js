/* SPDX-License-Identifier: GPL-3.0-or-later */
/* Carrousel du haut de page (motif APG Carousel), repris de la brique sections/carrousel de la boîte à outils, sans
   défilement automatique ni points : « Précédent », « Suivant » et « 2 sur 5 » sur la bande de pellicule.
   <section aria-roledescription="carrousel" data-carrousel> : [data-carrousel-precedent], [data-carrousel-suivant],
   [data-carrousel-position] (span = numéro courant), .heros__commandes (hidden sans JavaScript), .heros__piste >
   .heros__diapo (role="group", déjà nommées « 2 sur 5 : titre » par le serveur). Défilement natif gardé (doigt,
   pavé) : la position suit. Parcours en boucle : « Suivant » sur la dernière mène à la première, « Précédent » sur la
   première à la dernière (saut sans glissement à travers toute la piste). Diapositives hors vue inertes ; après un
   clic, « 2 sur 5 : titre » est annoncé dans la zone [data-carrousel-annonce] (aria-live polite). */
(() => {
  'use strict';
  const media = window.matchMedia ? matchMedia('(prefers-reduced-motion: reduce)') : null;

  const init = (c) => {
    if (c.dataset.carrouselInit !== undefined) return;
    c.dataset.carrouselInit = '';
    const piste = c.querySelector('.heros__piste');
    const diapos = piste ? [...piste.children] : [];
    const commandes = c.querySelector('.heros__commandes');
    if (diapos.length < 2 || !commandes) return;
    const precedent = c.querySelector('[data-carrousel-precedent]');
    const suivant = c.querySelector('[data-carrousel-suivant]');
    const position = c.querySelector('[data-carrousel-position] span');
    const annonce = c.querySelector('[data-carrousel-annonce]');
    c.classList.add('carrousel--js');
    commandes.hidden = false;

    let courant = 0;
    let visee = -1;
    const pas = () => piste.clientWidth || 1;
    // Image d'une diapositive gardée dans un template : posée à l'approche (diapositive visée et sa suivante).
    const charger = (i) => {
      [i, i + 1].forEach((k) => {
        const t = diapos[k] && diapos[k].querySelector('template[data-heros-image]');
        if (t) t.replaceWith(t.content.cloneNode(true));
      });
    };
    const maj = (i) => {
      courant = i;
      diapos.forEach((d, k) => { d.inert = k !== i; });
      if (position) position.textContent = String(i + 1);
    };
    // Boucle : au-delà de la dernière, la première ; avant la première, la dernière. Le tour complet saute sans glisser.
    const aller = (i, annoncer) => {
      const n = diapos.length;
      const cible = ((i % n) + n) % n;
      const tour = Math.abs(cible - courant) > 1;
      visee = cible;
      // Légende de la diapositive qui arrive animée (heros.css), seulement après un bouton ou une flèche.
      if (annoncer) c.dataset.bouge = '';
      charger(cible);
      piste.scrollTo({ left: cible * pas(), behavior: tour || (media && media.matches) ? 'auto' : 'smooth' });
      maj(cible);
      if (annoncer && annonce) annonce.textContent = diapos[cible].getAttribute('aria-label') || '';
    };

    let image = 0;
    piste.addEventListener('scroll', () => {
      cancelAnimationFrame(image);
      image = requestAnimationFrame(() => {
        const i = Math.min(Math.round(piste.scrollLeft / pas()), diapos.length - 1);
        charger(i);
        // Glissement demandé par un bouton : les positions de passage ne changent pas le compteur.
        if (visee >= 0) {
          if (i === visee) visee = -1;
          return;
        }
        if (i !== courant) { delete c.dataset.bouge; maj(i); }
      });
    }, { passive: true });

    const naviguer = (sens) => () => aller(courant + sens, true);
    // Intention de parcourir (survol, toucher, focus) : la diapositive suivante se prépare.
    ['pointerenter', 'touchstart', 'focusin'].forEach((type) => c.addEventListener(type, () => charger(courant), { once: true, passive: true }));
    precedent.addEventListener('click', naviguer(-1));
    suivant.addEventListener('click', naviguer(1));
    commandes.addEventListener('keydown', (e) => {
      if (e.key !== 'ArrowLeft' && e.key !== 'ArrowRight') return;
      e.preventDefault();
      aller(courant + (e.key === 'ArrowRight' ? 1 : -1), true);
    });

    // Geste au bord (doigt, pavé tactile, molette horizontale) : le défilement natif s'arrête à la première et à la
    // dernière diapositive ; glisser au-delà fait le tour, comme « Précédent » et « Suivant ».
    const n = diapos.length;
    let depart = null;
    piste.addEventListener('touchstart', (e) => {
      const t = e.touches[0];
      depart = e.touches.length === 1 ? { x: t.clientX, y: t.clientY, i: courant, gauche: piste.scrollLeft } : null;
    }, { passive: true });
    piste.addEventListener('touchend', (e) => {
      if (!depart) return;
      const t = e.changedTouches[0];
      const dx = t.clientX - depart.x;
      const immobile = Math.abs(piste.scrollLeft - depart.gauche) < 2;
      if (immobile && Math.abs(dx) > 48 && Math.abs(dx) > 2 * Math.abs(t.clientY - depart.y)) {
        if (dx > 0 && depart.i === 0) aller(n - 1, true);
        else if (dx < 0 && depart.i === n - 1) aller(0, true);
      }
      depart = null;
    }, { passive: true });
    let cumul = 0;
    let calme = 0;
    let finDuTour = 0;
    piste.addEventListener('wheel', (e) => {
      if (Math.abs(e.deltaX) <= Math.abs(e.deltaY)) return;
      // Élan du pavé tactile après un tour : absorbé, la diapositive atteinte ne bouge pas.
      if (Date.now() < finDuTour) { e.preventDefault(); return; }
      const fin = piste.scrollWidth - piste.clientWidth - 2;
      const auBord = (e.deltaX < 0 && courant === 0 && piste.scrollLeft <= 2) || (e.deltaX > 0 && courant === n - 1 && piste.scrollLeft >= fin);
      if (!auBord) { cumul = 0; return; }
      // Au bord, le défilement natif ne mène nulle part : rien ne reste en cours quand le tour se fait (Firefox).
      e.preventDefault();
      cumul += e.deltaX;
      clearTimeout(calme);
      calme = setTimeout(() => { cumul = 0; }, 300);
      if (Math.abs(cumul) > 120) {
        cumul = 0;
        finDuTour = Date.now() + 700;
        aller(e.deltaX < 0 ? n - 1 : 0, true);
      }
    }, { passive: false });

    // Largeur changée : on reste sur la même diapositive.
    if (window.ResizeObserver) new ResizeObserver(() => { piste.scrollLeft = courant * pas(); }).observe(piste);
    maj(0);
  };

  document.querySelectorAll('[data-carrousel]').forEach(init);
})();
