/* SPDX-License-Identifier: GPL-3.0-or-later */
/* Fiches (docs/maquettes/fiches.md) : flèches des rangées ([data-defileur], aria-disabled au bout pour garder le focus)
   et onglets des titres liés (motif APG Tabs). Sans JavaScript : rangées au doigt, rangées l'une sous l'autre. */
(() => {
  'use strict';
  const racine = document.documentElement;
  if (racine.dataset.fichePret) return;
  racine.dataset.fichePret = '1';
  const doux = () => !window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  // Coche sans rechargement (suivi.js) et zones relues après une action (zones.js), membre (data-suivi-script,
  // data-zones-script) : demandés au premier geste sur la page (appui, touche, focus), jamais avec elle (environ 9 Ko de
  // moins). Un envoi ou un lien « Noter » utilisé avant leur arrivée attend les scripts puis repart, avec le même bouton ;
  // script en échec : l'envoi suit son cours, comme sans JavaScript.
  const gestes = document.querySelector('[data-zones-script]');
  if (gestes) {
    let pret = false;
    let attente = null;
    const script = (src) => new Promise((fini) => {
      if (!src) { fini(); return; }
      const s = document.createElement('script');
      s.src = src;
      s.onload = s.onerror = () => fini();
      document.head.append(s);
    });
    const charger = () => attente || (attente = Promise.all([
      window.kinzoZones ? null : script(gestes.dataset.zonesScript),
      racine.dataset.suiviPret ? null : script(gestes.dataset.suiviScript),
    ]).then(() => { pret = true; }));
    ['pointerdown', 'keydown', 'focusin', 'touchstart'].forEach((t) => document.addEventListener(t, charger, { capture: true, once: true, passive: true }));
    document.addEventListener('submit', (e) => {
      const form = e.target;
      if (pret || e.defaultPrevented || !(form instanceof HTMLFormElement) || form.method !== 'post') return;
      e.preventDefault();
      e.stopImmediatePropagation();
      const bouton = e.submitter && e.submitter.form === form ? e.submitter : null;
      charger().then(() => { if (form.isConnected) form.requestSubmit(bouton); });
    }, true);
    document.addEventListener('click', (e) => {
      const lien = !pret && e.target instanceof Element ? e.target.closest('a.geste__lien') : null;
      if (!lien || lien.pathname !== location.pathname || !lien.hash || e.button || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
      e.preventDefault();
      e.stopImmediatePropagation();
      charger().then(() => lien.click());
    }, true);
  }

  const defileurs = [];
  document.querySelectorAll('[data-defileur]').forEach((boite) => {
    const rangee = document.getElementById(boite.dataset.defileur);
    if (!rangee) return;
    const boutons = boite.querySelectorAll('[data-defileur-sens]');
    const maj = () => {
      const max = rangee.scrollWidth - rangee.clientWidth;
      const deborde = max > 2;
      boite.hidden = !deborde;
      const x = Math.abs(rangee.scrollLeft);
      const debut = !deborde || x <= 2;
      const fin = !deborde || x >= max - 2;
      rangee.toggleAttribute('data-pret', true);
      rangee.toggleAttribute('data-debut', debut);
      rangee.toggleAttribute('data-fin', fin);
      boutons.forEach((b) => b.setAttribute('aria-disabled', String(b.dataset.defileurSens === '-1' ? debut : fin)));
    };
    boutons.forEach((b) => b.addEventListener('click', () => {
      if (b.getAttribute('aria-disabled') === 'true') return;
      rangee.scrollBy({ left: Number(b.dataset.defileurSens) * Math.max(rangee.clientWidth * 0.85, 120), behavior: doux() ? 'smooth' : 'auto' });
    }));
    let image = 0;
    rangee.addEventListener('scroll', () => {
      if (image) return;
      image = requestAnimationFrame(() => { image = 0; maj(); });
    }, { passive: true });
    defileurs.push(maj);
    maj();
  });
  if (defileurs.length && 'ResizeObserver' in window) {
    let attente = 0;
    new ResizeObserver(() => {
      cancelAnimationFrame(attente);
      attente = requestAnimationFrame(() => defileurs.forEach((m) => m()));
    }).observe(document.body);
  }

  document.querySelectorAll('[data-onglets]').forEach((bloc) => {
    const liste = bloc.querySelector('[role="tablist"]');
    const onglets = liste ? [...liste.querySelectorAll('[role="tab"]')] : [];
    const panneaux = onglets.map((o) => document.getElementById(o.getAttribute('aria-controls')));
    if (!onglets.length || panneaux.some((p) => !p)) return;
    panneaux.forEach((p, i) => {
      p.setAttribute('role', 'tabpanel');
      p.setAttribute('aria-labelledby', onglets[i].id);
      p.tabIndex = -1;
    });
    const choisir = (i, focus) => {
      onglets.forEach((o, j) => {
        o.setAttribute('aria-selected', String(i === j));
        o.tabIndex = i === j ? 0 : -1;
        panneaux[j].hidden = i !== j;
      });
      if (focus) onglets[i].focus();
      defileurs.forEach((m) => m());
    };
    liste.hidden = false;
    bloc.dataset.ongletsPret = '';
    liste.addEventListener('click', (e) => {
      const o = e.target instanceof Element ? e.target.closest('[role="tab"]') : null;
      if (o) choisir(onglets.indexOf(o), false);
    });
    liste.addEventListener('keydown', (e) => {
      const i = onglets.indexOf(document.activeElement);
      if (i < 0) return;
      const n = onglets.length;
      const cible = { ArrowRight: (i + 1) % n, ArrowLeft: (i - 1 + n) % n, Home: 0, End: n - 1 }[e.key];
      if (cible === undefined) return;
      e.preventDefault();
      choisir(cible, true);
    });
    choisir(0, false);
  });

  // « Noter », « Changer » (« Ton suivi ») et « Noter » de la phrase d'un film coché (#note-<id>, les étoiles) : la carte
  // « Ta note » placée entière sous l'en-tête fixe (hauteur réelle mesurée), focus sur les étoiles (la note choisie,
  // sinon la première). Sans JavaScript : même ancre, scroll-margin-top de suivi.css. Arrivée d'une autre page sur
  // #note-<id> : la carte replacée de même, focus sur les étoiles.
  const placerNote = (cible, anime) => {
    const carte = cible.closest('.p10-carte') || cible;
    const entete = document.querySelector('[data-entete]');
    let boite = document.scrollingElement || document.documentElement;
    for (let p = carte.parentElement; p && p !== document.body; p = p.parentElement) {
      const o = getComputedStyle(p).overflowY;
      if ((o === 'auto' || o === 'scroll') && p.scrollHeight > p.clientHeight) { boite = p; break; }
    }
    const ecart = carte.getBoundingClientRect().top - (entete ? entete.getBoundingClientRect().bottom : 0) - 16;
    const etoile = cible.querySelector('input[name="note"]:checked:not([value=""])') || cible.querySelector('input[name="note"]');
    if (etoile) etoile.focus({ preventScroll: true });
    if (Math.abs(ecart) >= 0.5) boite.scrollBy({ top: Math.round(ecart), behavior: anime && doux() && racine.dataset.prefMouvement !== 'reduit' ? 'smooth' : 'instant' });
  };
  document.addEventListener('click', (e) => {
    const lien = e.target instanceof Element ? e.target.closest('a[href*="#note-"]') : null;
    if (!lien || e.defaultPrevented || lien.pathname !== location.pathname || e.button || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
    const cible = document.getElementById(lien.hash.slice(1));
    if (!cible || !cible.matches('.etoiles-saisie')) return;
    e.preventDefault();
    placerNote(cible, true);
  });
  const arrivee = /^#note-\d+$/.test(location.hash) ? document.getElementById(location.hash.slice(1)) : null;
  if (arrivee && arrivee.matches('.etoiles-saisie')) placerNote(arrivee, false);

  // Délégation (vaut aussi après une relecture de zone). Miniature floutée d'un épisode pas encore vu (episodes.php) : un
  // clic la révèle avec le titre caché (même volet que « Afficher », que le clavier utilise), sans rien cocher.
  // Image du bas de la fiche : galerie plein écran (galerie.js, module demandé au premier clic, jamais avec la page) ;
  // clic modifié (nouvel onglet), module ou galerie indisponible : le lien ouvre l'image seule.
  document.addEventListener('click', (e) => {
    const cible = e.target instanceof Element ? e.target : null;
    const volet = cible && cible.closest('.episode__vignette--cachee')?.parentElement.querySelector('details.episode__cache');
    if (volet) volet.open = true;
    const lien = cible && cible.closest('[data-galerie] a[href]');
    if (!lien || e.button || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
    e.preventDefault();
    const vers = () => location.assign(lien.href);
    import(lien.closest('[data-galerie]').dataset.galerie).then((m) => m.ouvrir(lien)).then((ok) => ok || vers(), vers);
  });

  // Miniature floutée servie en petit (episodes.php, data-sizes) : volet de l'épisode ouvert (« Afficher », clic, coche),
  // sa vraie taille ; le navigateur prend alors la copie nette qui convient. L'événement toggle ne remonte pas : capture.
  document.addEventListener('toggle', (e) => {
    const volet = e.target;
    if (!(volet instanceof HTMLDetailsElement) || !volet.open || !volet.matches('.episode__cache')) return;
    const img = volet.closest('.episode')?.querySelector('img[data-sizes]');
    if (img) img.sizes = img.dataset.sizes;
  }, true);
  // Spoilers montrés par le réglage du navigateur (data-pref-spoilers, theme.js et affichage.js ; visiteur) : toutes les
  // miniatures à leur vraie taille, tout de suite et quand le réglage change.
  const nettes = () => {
    if (racine.hasAttribute('data-pref-spoilers')) document.querySelectorAll('.episode img[data-sizes]').forEach((img) => { img.sizes = img.dataset.sizes; });
  };
  nettes();
  if ('MutationObserver' in window) new MutationObserver(nettes).observe(racine, { attributes: true, attributeFilter: ['data-pref-spoilers'] });

  // Page d'une saison ([data-page-saison], saison.php) : une autre saison (pastille) ou une autre page d'épisodes se relit
  // sans recharger (saisons.js, module demandé au premier choix, jamais avec la page) ; l'adresse suit, retour arrière
  // compris. Clic modifié, module ou relecture en échec : le lien mène à la page, rechargée.
  const pageSaison = document.querySelector('[data-page-saison][data-saisons-module]');
  if (pageSaison && window.fetch && window.DOMParser && history.pushState) {
    const modulePage = () => import(pageSaison.dataset.saisonsModule);
    const sansAncre = (u) => { const a = new URL(u, location.href); a.hash = ''; return a.href; };
    let montree = sansAncre(location.href);
    document.addEventListener('click', (e) => {
      const lien = e.target instanceof Element ? e.target.closest('[data-page-saison] a:is([data-saison], [data-page])') : null;
      if (!lien || e.defaultPrevented || e.button || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
      e.preventDefault();
      if (lien.hasAttribute('aria-current')) {
        lien.closest('details')?.removeAttribute('open');
        return;
      }
      const vers = () => location.assign(lien.href);
      montree = sansAncre(lien.href);
      modulePage().then((m) => m.changer(lien.href, lien, true)).then((ok) => ok || vers(), vers);
    });
    history.replaceState({ ...(history.state || {}), pageSaison: montree }, '');
    window.addEventListener('popstate', (e) => {
      if (!e.state || !e.state.pageSaison || e.state.pageSaison === montree) return;
      montree = e.state.pageSaison;
      const recharger = () => location.reload();
      modulePage().then((m) => m.changer(e.state.pageSaison, null, false)).then((ok) => ok || recharger(), recharger);
    });
  }

  // Choix d'une saison sur la fiche ([data-fiche-saisons], serie.php) : la fiche reste ouverte, seule la zone des
  // épisodes est relue (saisons.js, module demandé au premier choix, jamais avec la page) ; l'adresse suit (?saison=n,
  // retour arrière : la saison d'avant). Clic modifié, module ou relecture en échec : le lien mène à la page de la saison.
  const saisons = document.querySelector('[data-fiche-saisons][data-saisons-module]');
  if (!saisons || !window.fetch || !window.DOMParser || !history.pushState) return;
  const module = () => import(saisons.dataset.saisonsModule);
  document.addEventListener('click', (e) => {
    const lien = e.target instanceof Element ? e.target.closest('[data-fiche-saisons] a[data-saison]') : null;
    if (!lien || e.defaultPrevented || e.button || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
    e.preventDefault();
    if (lien.getAttribute('aria-current') === 'true') {
      lien.closest('details')?.removeAttribute('open');
      return;
    }
    const vers = () => location.assign(lien.href);
    module().then((m) => m.montrer(lien.dataset.saison, lien, true)).then((ok) => ok || vers(), vers);
  });
  history.replaceState({ ...(history.state || {}), saison: new URL(location.href).searchParams.get('saison') }, '');
  window.addEventListener('popstate', (e) => {
    if (!e.state || !('saison' in e.state)) return;
    const recharger = () => location.reload();
    module().then((m) => m.montrer(e.state.saison, null, false)).then((ok) => ok || recharger(), recharger);
  });
})();
