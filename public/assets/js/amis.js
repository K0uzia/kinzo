/* SPDX-License-Identifier: GPL-3.0-or-later */
/* Page Amis (/amis/), amélioration progressive. Sans JavaScript, chaque action reste un vrai POST (jeton CSRF, garde
   d'origine) suivi d'une redirection vers la page, le tri est un lien, les menus des cartes sont des details.
   Avec : envoi sans rechargement (la page rendue par le serveur remplace la zone [data-amis], dans une transition de vue
   quand le navigateur la connaît et que le mouvement n'est pas réduit), tri sur place, recherche parmi les amis, repli
   au-delà de 12 amis, bouton « Copier » du pseudo. Menus des cartes (details[data-menu]) : Échap, clic ailleurs et
   ouverture d'un autre les ferment, par site.js (comme le menu du profil d'un ami).
   Aucune bulle : le message du serveur s'écrit sous le titre et reçoit le focus (décision du 2026-12-05). */
(() => {
  if (document.documentElement.dataset.amisPret) return;
  document.documentElement.dataset.amisPret = '1';

  const REPLI = 12;
  const zone = () => document.querySelector('[data-amis]');
  const reduit = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  let toutAffiche = false;

  // Tri : même ordre que le serveur (SocialController::amis), appliqué sur place.
  const comparer = {
    pseudo: (a, b) => a.dataset.amisCarte.localeCompare(b.dataset.amisCarte),
    recent: (a, b) => b.dataset.depuis.localeCompare(a.dataset.depuis) || a.dataset.amisCarte.localeCompare(b.dataset.amisCarte),
    commun: (a, b) => (Number(b.dataset.commun) - Number(a.dataset.commun)) || (Number(b.dataset.nombre) - Number(a.dataset.nombre)) || a.dataset.amisCarte.localeCompare(b.dataset.amisCarte),
  };
  const triCourant = () => {
    const t = new URL(location.href).searchParams.get('tri');
    return t && comparer[t] ? t : 'commun';
  };
  const trier = (racine, tri) => {
    const grille = racine.querySelector('[data-amis-grille]');
    if (!grille) return;
    [...grille.children].sort(comparer[tri]).forEach((carte) => grille.append(carte));
    racine.querySelectorAll('[data-amis-tri] [data-tri]').forEach((lien) => {
      if (lien.dataset.tri === tri) lien.setAttribute('aria-current', 'true');
      else lien.removeAttribute('aria-current');
    });
  };

  // Recherche et repli : une carte est visible si elle répond à la recherche ; sans recherche, les 12 premières
  // seulement tant que « Tout afficher » n'a pas servi. Tout reste dans le HTML.
  const afficher = (racine) => {
    const grille = racine.querySelector('[data-amis-grille]');
    if (!grille) return;
    const champ = racine.querySelector('#i-filtre-amis');
    const texte = champ ? champ.value.trim().toLowerCase().replace(/^@/, '') : '';
    const cartes = [...grille.children];
    let vues = 0;
    cartes.forEach((carte, i) => {
      const visible = texte !== '' ? carte.dataset.amisCarte.includes(texte) : (toutAffiche || i < REPLI);
      carte.hidden = !visible;
      if (visible) vues += 1;
    });
    const tout = racine.querySelector('[data-amis-tout]');
    if (tout) tout.hidden = texte !== '' || toutAffiche || cartes.length <= REPLI;
    const compte = racine.querySelector('[data-amis-compte]');
    if (compte) compte.textContent = texte === '' ? '' : (vues === 0 ? 'Aucun ami à ce nom.' : vues + (vues > 1 ? ' amis trouvés.' : ' ami trouvé.'));
  };

  const preparer = (racine) => {
    if (!racine) return;
    trier(racine, triCourant());
    const filtre = racine.querySelector('[data-amis-filtre]');
    if (filtre) filtre.hidden = false;
    afficher(racine);
    if (navigator.clipboard && window.isSecureContext) racine.querySelectorAll('[data-amis-copier]').forEach((b) => { b.hidden = false; });
  };

  // Noms de transition de vue : une demande acceptée et la carte d'ami qui la remplace portent le même nom, le
  // navigateur fait glisser l'une vers l'autre. Posés par le CSSOM (permis par la CSP, contrairement à un attribut style).
  const nommer = (racine) => {
    racine.querySelectorAll('[data-amis-carte]').forEach((el) => { el.style.viewTransitionName = 'amis-' + el.dataset.amisCarte; });
  };

  const remplacer = (nouvelle) => {
    const ancienne = zone();
    const echanger = () => {
      ancienne.replaceWith(nouvelle);
      preparer(nouvelle);
    };
    if (document.startViewTransition && !reduit()) {
      nommer(ancienne);
      nommer(nouvelle);
      const t = document.startViewTransition(echanger);
      return t.updateCallbackDone;
    }
    echanger();
    return Promise.resolve();
  };

  const focaliser = (racine) => {
    const champ = racine.querySelector('#i-pseudo-ami[aria-invalid="true"]');
    if (champ) { champ.focus(); return; }
    const message = racine.querySelector('.message');
    if (message) {
      message.tabIndex = -1;
      message.focus();
    }
  };

  document.addEventListener('submit', (e) => {
    const form = e.target;
    const racine = form instanceof HTMLFormElement ? form.closest('[data-amis]') : null;
    if (!racine || form.method !== 'post' || !window.fetch || !window.DOMParser || form.dataset.envoi === 'normal') return;
    e.preventDefault();
    if (form.getAttribute('aria-busy') === 'true') return;
    const bouton = form.querySelector('[type="submit"]');
    form.setAttribute('aria-busy', 'true');
    if (bouton) bouton.disabled = true;
    // Repli : l'envoi classique, qui mène à la même page (ou à la page d'erreur du site).
    const normal = () => {
      form.dataset.envoi = 'normal';
      form.removeAttribute('aria-busy');
      if (bouton) bouton.disabled = false;
      form.submit();
    };
    fetch(form.action, { method: 'POST', body: new FormData(form), credentials: 'same-origin', redirect: 'follow', headers: { Accept: 'text/html' } })
      .then((r) => {
        const arrivee = new URL(r.url, location.href);
        if (!r.ok || arrivee.origin !== location.origin) { normal(); return null; }
        if (arrivee.pathname !== '/amis/') { location.assign(arrivee.href); return null; }
        return r.text();
      })
      .then((html) => {
        if (html === null) return;
        // Exception à la règle sur l'analyse de HTML (web-code) : page du même site, rendue par le serveur, analysée
        // sans exécuter de script ; seule sa zone [data-amis] est reprise, telle quelle. lint-ok : page du même site.
        const doc = new DOMParser().parseFromString(html, 'text/html');
        const source = doc.querySelector('[data-amis]');
        if (!source) { location.assign('/amis/'); return; }
        const nouvelle = document.importNode(source, true);
        remplacer(nouvelle).then(() => focaliser(nouvelle));
      })
      .catch(normal);
  });

  document.addEventListener('click', (e) => {
    const cible = e.target instanceof Element ? e.target : null;
    if (!cible) return;
    const racine = cible.closest('[data-amis]');
    if (!racine) return;
    const lien = cible.closest('[data-amis-tri] [data-tri]');
    if (lien) {
      e.preventDefault();
      history.replaceState(history.state, '', lien.href);
      trier(racine, lien.dataset.tri);
      afficher(racine);
      return;
    }
    if (cible.closest('[data-amis-tout] button')) {
      toutAffiche = true;
      afficher(racine);
      const suivante = racine.querySelectorAll('[data-amis-grille] > *')[REPLI];
      const focus = suivante && suivante.querySelector('a, summary');
      if (focus) focus.focus();
      return;
    }
    const copier = cible.closest('[data-amis-copier]');
    if (copier) {
      navigator.clipboard.writeText(copier.dataset.amisCopier).then(() => {
        const texte = copier.querySelector('[data-amis-copier-texte]');
        if (texte) texte.textContent = 'Copié';
        // Le nom du bouton qui a le focus change sans être relu par les lecteurs d'écran : la région d'annonce de la page
        // (layout.php) le dit, vidée puis remplie pour être relue à chaque copie.
        const annonce = document.querySelector('[data-suivi-annonce]');
        if (annonce) {
          annonce.textContent = '';
          setTimeout(() => { annonce.textContent = 'Pseudo copié.'; }, 50);
        }
      }, () => { /* presse-papiers refusé : le pseudo reste lisible à côté */ });
    }
  });

  document.addEventListener('input', (e) => {
    if (e.target instanceof HTMLInputElement && e.target.id === 'i-filtre-amis') afficher(e.target.closest('[data-amis]'));
  });

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', () => preparer(zone()));
  else preparer(zone());
})();
