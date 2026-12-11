/* SPDX-License-Identifier: GPL-3.0-or-later */
/* Kinzo, toutes les pages : en-tête collant, fenêtres (dialog natif, showModal), recherche, menu du téléphone,
   entrées au défilement, envoi en cours des formulaires (images qui arrivent et transitions entre pages : theme.js).
   Fenêtres reprises de la brique composants/dialogue de la boîte à outils (ouverture, retour du focus, fermeture au fond)
   et de la recherche serveur de composants/palette-commandes (2 caractères, délai court, requête précédente annulée) ;
   vues de la fenêtre du compte : fenetre-compte.js (visiteur seul). Entrées : brique composants/apparition-defilement.
   Sans JavaScript : en-tête à fond plein, loupe et « Se connecter » en liens vers les vraies pages, tout visible. */
(() => {
  'use strict';
  const racine = document.documentElement;
  if (racine.dataset.siteInit !== undefined) return;
  racine.dataset.siteInit = '';
  const modifie = (e) => e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey;

  /* ------------------------------------------------------------ en-tête */
  const entete = document.querySelector('[data-entete]');
  const defile = document.querySelector('.defile');
  if (entete) {
    // Hauteur réelle (texte agrandi, ligne repliée) : scroll-padding-top et décalage du haut de page la suivent.
    const mesurer = () => racine.style.setProperty('--entete-h', entete.offsetHeight + 'px');
    mesurer();
    if (window.ResizeObserver) new ResizeObserver(mesurer).observe(entete);
    // Défilement de la page (fenêtre ou .defile sur téléphone) : ombre dès qu'on a défilé ; haut plein cadre : en-tête
    // transparent tant que data-defile est absent (site.css, dès la première image).
    let image = 0;
    const suivre = (e) => {
      if (e && e.target !== document && e.target !== defile) return;
      cancelAnimationFrame(image);
      image = requestAnimationFrame(() => {
        const haut = Math.max(window.scrollY, defile ? defile.scrollTop : 0) < 8;
        entete.toggleAttribute('data-defile', !haut);
      });
    };
    document.addEventListener('scroll', suivre, { capture: true, passive: true });
    suivre();
    // Fondu de l'en-tête (site.css, data-anime) seulement après le chargement : la position que le navigateur rend à une
    // page rouverte (retour arrière) se pose sans fondu.
    const animer = () => requestAnimationFrame(() => requestAnimationFrame(() => entete.setAttribute('data-anime', '')));
    if (document.readyState === 'complete') animer();
    else window.addEventListener('load', animer, { once: true });
  }

  /* ------------------------------------------------------------ images à l'approche */
  // template[data-approche] (Affiches::differee) : l'image est posée quand son cadre approche de l'écran (ou de la zone
  // visible d'une rangée qui défile), jamais au chargement de la page.
  const differees = new Map();
  document.querySelectorAll('template[data-approche]').forEach((t) => { if (t.parentElement) differees.set(t.parentElement, t); });
  const poser = (cadre) => { const t = differees.get(cadre); differees.delete(cadre); if (t && t.isConnected) t.replaceWith(t.content.cloneNode(true)); };
  if (differees.size && 'IntersectionObserver' in window) {
    const io = new IntersectionObserver((entrees) => entrees.forEach((e) => { if (e.isIntersecting) { io.unobserve(e.target); poser(e.target); } }), { rootMargin: '200px' });
    differees.forEach((t, cadre) => io.observe(cadre));
  } else {
    [...differees.keys()].forEach(poser);
  }
  // Image de TMDB indisponible (503, 404) : masquée plutôt qu'une icône d'image cassée ; son cadre (affiche, 16:9) garde sa
  // place et sa couleur. Écoute en capture (l'événement error ne remonte pas), images posées plus tard comprises.
  const cassee = (img) => { if (img instanceof HTMLImageElement && (img.currentSrc || img.src).includes('/images/')) img.hidden = true; };
  document.addEventListener('error', (e) => cassee(e.target), true);
  [...document.images].forEach((img) => { if (img.complete && img.naturalWidth === 0 && img.getAttribute('src') !== 'data:,') cassee(img); });

  /* ------------------------------------------------------------ message de la page */
  // Phrase posée par le serveur après un envoi (partials/messages.php, sous le titre) : une région role="status" déjà
  // remplie au chargement n'est pas lue par les lecteurs d'écran. Sa phrase est redite par la région d'annonce de la page
  // (layout.php), vide au chargement. Une phrase qui prend le focus (autofocus) se lit d'elle-même.
  const messagePage = document.querySelector('main .message[role="status"]:not([autofocus])');
  const regionPage = document.querySelector('[data-suivi-annonce]');
  if (messagePage && regionPage && !messagePage.closest('dialog, [hidden]') && messagePage.textContent.trim() !== '') {
    setTimeout(() => { if (regionPage.textContent === '') regionPage.textContent = messagePage.textContent.replace(/\s+/g, ' ').trim(); }, 600);
  }

  /* ------------------------------------------------------------ fenêtres */
  const declencheurs = new WeakMap();
  const ouvrir = (fenetre, origine) => {
    if (!fenetre || typeof fenetre.showModal !== 'function') return false;
    if (!fenetre.open) {
      declencheurs.set(fenetre, origine);
      fenetre.showModal();
    }
    return true;
  };
  document.querySelectorAll('dialog.fenetre').forEach((fenetre) => {
    fenetre.addEventListener('close', () => {
      const origine = declencheurs.get(fenetre);
      declencheurs.delete(fenetre);
      // Retour du focus au déclencheur (natif dans les navigateurs récents, assuré ici pour les autres).
      if (origine && origine.isConnected) origine.focus();
    });
    // Piège du focus : le reste de la page est inerte (showModal) ; Tab boucle aussi dans la fenêtre au lieu de partir
    // vers la barre du navigateur.
    fenetre.addEventListener('keydown', (e) => {
      if (e.key !== 'Tab') return;
      const focalisables = [...fenetre.querySelectorAll('a[href], button, input:not([type="hidden"]), select, textarea, [tabindex]:not([tabindex="-1"])')]
        .filter((el) => !el.disabled && el.tabIndex >= 0 && el.getClientRects().length > 0);
      if (focalisables.length === 0) return;
      const premier = focalisables[0];
      const dernier = focalisables[focalisables.length - 1];
      if (e.shiftKey && document.activeElement === premier) { e.preventDefault(); dernier.focus(); }
      else if (!e.shiftKey && document.activeElement === dernier) { e.preventDefault(); premier.focus(); }
    });
    // Clic ou toucher sur le fond (hors du cadre, appui commencé sur le fond aussi) : ferme la recherche, et la fenêtre
    // du compte tant que rien n'y est saisi ; une saisie en cours n'est jamais perdue ainsi (croix et Échap restent).
    // Croix « Fermer » : ferme la fenêtre, le focus revient au déclencheur par l'événement close.
    const surFond = (e) => {
      if (e.target !== fenetre) return false;
      const r = fenetre.getBoundingClientRect();
      return e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom;
    };
    const saisie = () => [...fenetre.querySelectorAll('input:not([type="hidden"]), textarea, select')]
      .some((c) => (c.type === 'checkbox' || c.type === 'radio' ? c.checked !== c.defaultChecked : c.value !== c.defaultValue));
    let appuiFond = false;
    fenetre.addEventListener('pointerdown', (e) => { appuiFond = surFond(e); });
    fenetre.addEventListener('click', (e) => {
      if (e.target instanceof Element && e.target.closest('[data-fenetre-fermer]')) { fenetre.close(); return; }
      if (!appuiFond || !surFond(e)) return;
      appuiFond = false;
      if (fenetre.hasAttribute('data-recherche-fenetre') || !saisie()) fenetre.close();
    });
  });

  /* ------------------------------------------------------------ fenêtre des formulaires, chargée à la demande */
  // avis-fenetre.js (templates/partials/fenetre-formulaire.php) n'est demandé qu'à la première ouverture d'un volet
  // [data-fenetre-titre] (résumé, ou lien [data-fenetre-volet]) : la page ne le charge pas. Survol ou focus d'un
  // déclencheur : demandé d'avance. Chargé, il prend la main (fen.dataset.init). Échec du chargement : le volet se déplie
  // dans la page, comme sans JavaScript.
  const fenForm = document.querySelector('[data-avis-fenetre][data-avis-fenetre-script]');
  if (fenForm && typeof fenForm.showModal === 'function') {
    let module = null;
    const charger = () => module || (module = import(fenForm.dataset.avisFenetreScript).catch((x) => { module = null; throw x; }));
    const volet = (cible) => {
      if (!(cible instanceof Element) || fenForm.open || fenForm.dataset.init !== undefined) return null;
      const resume = cible.closest('details[data-fenetre-titre]:not([open]) > summary');
      const lien = resume ? null : cible.closest('a[data-fenetre-volet]');
      const v = resume ? resume.parentElement : lien && document.getElementById(lien.dataset.fenetreVolet);
      return v && v.matches('details[data-fenetre-titre]:not([open])') ? [v, resume || lien] : null;
    };
    document.addEventListener('click', (e) => {
      const trouve = volet(e.target);
      if (!trouve) return;
      e.preventDefault();
      const [v, declencheur] = trouve;
      const deplier = () => {
        if (declencheur.matches('a[href]')) { location.assign(declencheur.href); return; }
        v.open = true;
      };
      charger().then((m) => { if (fenForm.open) return; if (typeof m.ouvrirVolet === 'function' && fenForm.dataset.init !== undefined) m.ouvrirVolet(v, declencheur); else deplier(); }, deplier);
    });
    const prevoir = (e) => { if (!module && volet(e.target)) charger().catch(() => {}); };
    document.addEventListener('pointerover', prevoir, { passive: true });
    document.addEventListener('focusin', prevoir);
  }

  /* ------------------------------------------------------------ suivi et zones, au premier geste */
  // Coche sans rechargement (suivi.js) et zones relues après une action (zones.js), membre : déclarés par la page
  // (data-suivi-script, data-zones-script, sur main ou sur le haut d'une fiche), demandés au premier geste (appui, touche,
  // focus) s'ils y servent, jamais avec la page. Un envoi ou un lien « Noter » utilisé avant leur arrivée attend les
  // scripts puis repart, avec le même bouton ; script en échec : l'envoi suit son cours, comme sans JavaScript.
  // Moments forts et chiffres qui comptent (moments.js, main[data-moments-script]) : appelés par eux après une action,
  // demandés en même temps. Leurs styles (gestes.css, main[data-feuille-gestes]) aussi : prêts avant le premier envoi.
  const principal = document.getElementById('contenu') || { dataset: {}, hasAttribute: () => false };
  const srcSuivi = (document.querySelector('[data-suivi-script]') || { dataset: {} }).dataset.suiviScript;
  const srcZones = (document.querySelector('[data-zones-script]') || { dataset: {} }).dataset.zonesScript;
  const srcMoments = principal.dataset.momentsScript;
  const srcGestes = principal.dataset.feuilleGestes;
  // Entrée au défilement (plus bas) encore en cours autour d'un bouton utilisé : finie tout de suite, sinon sa fin le
  // déplacerait juste après le geste (suivi.js, puis l'envoi qui attend ses scripts : la page garde le bouton où il était).
  window.kinzoFinirEntree = (el) => {
    const a = el.closest('.apparition');
    if (a) { a.classList.add('apparu'); a.getAnimations().forEach((x) => { if (x.transitionProperty) x.finish(); }); }
  };
  if (srcSuivi || srcZones) {
    let pret = false;
    let attente = null;
    const script = (src) => new Promise((fini) => {
      const s = document.createElement('script');
      s.src = src;
      s.onload = s.onerror = () => fini();
      document.head.append(s);
    });
    const feuille = (href) => new Promise((fini) => {
      const l = document.createElement('link');
      l.rel = 'stylesheet';
      l.href = href;
      l.onload = l.onerror = () => fini();
      document.head.append(l);
    });
    const charger = () => attente || (attente = Promise.all([
      srcGestes ? feuille(srcGestes) : null,
      !srcMoments || window.kinzoMoment ? null : script(srcMoments),
      !srcZones || window.kinzoZones ? null : script(srcZones),
      !srcSuivi || racine.dataset.suiviPret ? null : script(srcSuivi),
    ]).then(() => { pret = true; }));
    const pris = (form) => (srcSuivi && form.hasAttribute('data-suivi')) || (srcZones && (form.hasAttribute('data-geste') || !!form.closest('[data-zone]')));
    const sert = [srcSuivi && 'form[data-suivi], a.geste__lien', srcZones && '[data-zone], form[data-geste]'].filter(Boolean).join(', ');
    const geste = () => { if (document.querySelector(sert)) charger(); };
    ['pointerdown', 'keydown', 'focusin', 'touchstart'].forEach((t) => document.addEventListener(t, geste, { capture: true, once: true, passive: true }));
    document.addEventListener('submit', (e) => {
      const form = e.target;
      if (pret || e.defaultPrevented || !(form instanceof HTMLFormElement) || form.method !== 'post' || !pris(form)) return;
      e.preventDefault();
      e.stopImmediatePropagation();
      const bouton = e.submitter && e.submitter.form === form ? e.submitter : null;
      const el = bouton || form;
      const vu = el.getBoundingClientRect().top;
      window.kinzoFinirEntree(el);
      const ecart = Math.round(el.getBoundingClientRect().top - vu);
      if (ecart) (defile && defile.contains(el) && getComputedStyle(defile).overflowY === 'auto' ? defile : document.scrollingElement).scrollBy(0, ecart);
      charger().then(() => { if (form.isConnected) form.requestSubmit(bouton); });
    }, true);
    if (srcSuivi) {
      document.addEventListener('click', (e) => {
        const lien = !pret && e.target instanceof Element ? e.target.closest('a.geste__lien') : null;
        if (!lien || lien.pathname !== location.pathname || !lien.hash || e.button || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
        e.preventDefault();
        e.stopImmediatePropagation();
        charger().then(() => lien.click());
      }, true);
    }
    // Page à zones rendue depuis l'historique (main[data-zones-script]) : ses zones sont relues, comme zones.js le fait
    // une fois chargé (compteurs et affiches à jour après une coche faite ailleurs).
    if (srcZones && principal.hasAttribute('data-zones-script')) {
      window.addEventListener('pageshow', (e) => {
        if (!e.persisted || window.kinzoZones || !document.querySelector('[data-zone]')) return;
        charger().then(() => { if (window.kinzoZones) window.kinzoZones.rafraichir({}); });
      });
    }
  }

  /* ------------------------------------------------------------ recherche */
  // La loupe ouvre la fenêtre tout de suite, focus dans le champ pendant le geste (clavier du téléphone). Recherche pendant
  // la frappe et flèches entre les résultats : recherche-fenetre.js (module, data-recherche-module), demandé au survol, au
  // focus ou à l'appui de la loupe, au plus tard à l'ouverture, jamais avec la page.
  const fr = document.querySelector('[data-recherche-fenetre][data-recherche-module]');
  if (fr) {
    const champ = fr.querySelector('[data-recherche-champ]');
    let module = null;
    const charger = () => module || (module = import(fr.dataset.rechercheModule).then((m) => m.brancher(fr), (x) => { module = null; throw x; }));
    const prevoir = (e) => { if (!module && e.target instanceof Element && e.target.closest('[data-recherche-ouvrir]')) charger().catch(() => {}); };
    ['pointerover', 'pointerdown', 'focusin'].forEach((t) => document.addEventListener(t, prevoir, { passive: true }));
    // Clavier : Échap ferme du premier coup (un champ de recherche le prendrait d'abord pour s'effacer).
    fr.addEventListener('keydown', (e) => {
      if (e.key !== 'Escape') return;
      e.preventDefault();
      fr.close();
    });
    document.addEventListener('click', (e) => {
      const loupe = e.target.closest && e.target.closest('[data-recherche-ouvrir]');
      if (!loupe || modifie(e)) return;
      if (ouvrir(fr, loupe)) {
        e.preventDefault();
        champ.focus();
        champ.select();
        charger().catch(() => {});
      }
    });
  }

  // Menus en details (details[data-menu] : menu du compte, menus d'actions des cartes et du profil) : Échap ferme
  // le menu ouvert et rend le focus à son bouton, sans fermer autre chose (fenêtre) ; un clic ailleurs le ferme ;
  // en ouvrir un ferme les autres. Sans JavaScript : details natif.
  const MENU = 'details[data-menu]';
  const fermerMenus = (sauf) => document.querySelectorAll(MENU).forEach((m) => { if (m.open && m !== sauf) m.open = false; });
  document.addEventListener('keydown', (e) => {
    if (e.key !== 'Escape') return;
    const ouverts = [...document.querySelectorAll(MENU)].filter((m) => m.open);
    const menu = ouverts.find((m) => m.contains(document.activeElement)) || ouverts[0];
    if (!menu) return;
    e.stopPropagation();
    menu.open = false;
    const bouton = menu.querySelector('summary');
    if (bouton) bouton.focus();
  }, true);
  document.addEventListener('click', (e) => {
    const cible = e.target instanceof Element ? e.target : null;
    fermerMenus(cible ? cible.closest(MENU) : null);
  });
  // L'événement toggle ne remonte pas : capture.
  document.addEventListener('toggle', (e) => {
    if (e.target instanceof HTMLDetailsElement && e.target.open && e.target.matches(MENU)) fermerMenus(e.target);
    // Menu du compte ouvert : la page sous l'en-tête est inerte, aucune cible n'y reste à moitié couverte par le panneau
    // (WCAG 2.5.8). Un clic dessus ne touche que .defile, qui n'est pas inerte : le menu se ferme ; Échap aussi.
    if (e.target instanceof HTMLDetailsElement && e.target.matches('.menu-compte')) {
      const ouvert = e.target.open;
      document.querySelectorAll('main, .pied, body > .onglets, body > .prochain-barre').forEach((el) => { el.inert = ouvert; });
    }
  }, true);

  // « Se déconnecter » (menu du compte, Réglages) : l'adresse d'envoi des notifications de cet appareil part avec le
  // formulaire, Kinzo retire l'abonnement (MembreController::deconnexion). Lue une fois au chargement, jamais au clic :
  // l'envoi reste celui du navigateur. Sans autorisation accordée, aucun abonnement : rien à lire.
  const deconnexions = document.querySelectorAll('form[data-deconnexion]');
  if (deconnexions.length && 'serviceWorker' in navigator && window.Notification && Notification.permission === 'granted') {
    navigator.serviceWorker.getRegistration('/')
      .then((reg) => (reg && reg.pushManager ? reg.pushManager.getSubscription() : null))
      .then((abonnement) => { if (abonnement) deconnexions.forEach((f) => { if (f.elements.endpoint) f.elements.endpoint.value = abonnement.endpoint; }); })
      .catch(() => {});
  }

  const reduit = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches;

  // Volet ouvert par un geste (clic, Entrée ou Espace sur son summary) : son contenu entre en fondu (site.css).
  document.addEventListener('click', (e) => {
    const resume = e.target.closest ? e.target.closest('summary') : null;
    const volet = resume && resume.parentElement;
    if (!volet || volet.tagName !== 'DETAILS' || volet.open || volet.matches('[data-menu]')) return;
    volet.dataset.ouverture = '';
    setTimeout(() => { delete volet.dataset.ouverture; }, 400);
  }, true);

  /* ------------------------------------------------------------ panneau « Ton suivi » d'une fiche */
  // Grand écran : le panneau est posé en bas de la scène, le titre aussi (oeuvres.css). Quand le panneau grandit sans
  // rechargement (la note apparaît après le premier « Vu », zone relue par zones.js), la scène grandit vers le bas :
  // les positions au repos sont relevées puis gardées (data-ancre), ni le bouton utilisé ni le titre ne bougent.
  // Remesuré si la largeur change ; sans JavaScript, la page rechargée pose tout au repos.
  if (document.querySelector('.fiche-heros__panneau')) {
    let ancre = null;
    let largeur = 0;
    const poser = (haut) => {
      haut.style.setProperty('--panneau-haut', ancre.panneau + 'px');
      haut.style.setProperty('--texte-haut', ancre.texte + 'px');
      haut.dataset.ancre = '';
    };
    // Hauteur dans la mise en page, sans la transformation propre de l'élément (entrée du haut de fiche, oeuvres.css : le
    // panneau et la première ligne du texte montent et grandissent) : transformation coupée le temps de la mesure (style
    // en ligne prioritaire sur l'animation, remis aussitôt, rien n'est affiché entre les deux), mesurable dès le premier
    // affichage, à la position exacte du repos (parents jamais transformés : la cellule et la colonne de texte).
    const PROPRIETES = ['transform', 'translate', 'scale', 'rotate'];
    const hauteur = (el) => {
      const avant = PROPRIETES.map((p) => [p, el.style.getPropertyValue(p), el.style.getPropertyPriority(p)]);
      PROPRIETES.forEach((p) => el.style.setProperty(p, 'none', 'important'));
      const y = el.getBoundingClientRect().top;
      avant.forEach(([p, v, prio]) => { if (v) el.style.setProperty(p, v, prio); else el.style.removeProperty(p); });
      if (!el.getAttribute('style')) el.removeAttribute('style');
      return y;
    };
    const ecart = (parent, enfant) => (enfant ? hauteur(enfant) - parent.getBoundingClientRect().top : 0);
    const mesurer = () => {
      const haut = document.querySelector('.fiche-heros');
      const cellule = haut && haut.querySelector('.fiche-heros__panneau');
      const texte = haut && haut.querySelector('.fiche-heros__texte');
      ancre = null;
      if (!cellule || !texte || !cellule.querySelector('.p10-panneau')) return;
      delete haut.dataset.ancre;
      // Seulement quand le panneau est posé sur la scène (grand écran), aligné en bas.
      if (getComputedStyle(cellule).alignContent !== 'end') return;
      ancre = { panneau: ecart(cellule, cellule.querySelector('.p10-panneau')), texte: ecart(texte, texte.firstElementChild) };
      poser(haut);
    };
    // Positions relevées tout de suite (un « Vu » dès l'ouverture de la fiche ne fait pas sauter la page), puis remesurées
    // une fois les polices chargées (hauteur des lignes du titre).
    const pret = document.fonts && document.fonts.ready ? document.fonts.ready : Promise.resolve();
    largeur = window.innerWidth;
    mesurer();
    pret.then(() => { largeur = window.innerWidth; mesurer(); });
    window.addEventListener('resize', () => { if (window.innerWidth !== largeur) { largeur = window.innerWidth; mesurer(); } });
    // Zone relue : le nouveau haut de fiche reprend les positions relevées avant d'être affiché (microtâche, avant le rendu).
    new MutationObserver(() => {
      const haut = document.querySelector('.fiche-heros');
      if (ancre !== null && haut && !('ancre' in haut.dataset)) poser(haut);
    }).observe(document.querySelector('main') || document.body, { childList: true, subtree: true });
  }

  /* ------------------------------------------------------------ entrées au défilement */
  // Brique composants/apparition-defilement : une fois, jamais ce qui est à l'écran au chargement, ni un volet fermé, ni
  // [data-sans-apparition] ; sans JavaScript ou en mouvement réduit, tout est visible.
  if (!reduit && 'IntersectionObserver' in window) {
    const io = new IntersectionObserver((entrees) => entrees.forEach((e) => {
      if (!e.isIntersecting) return;
      e.target.classList.add('apparu');
      io.unobserve(e.target);
    // Marge haute de 100 % : un bloc dépassé par un défilement rapide (jamais vu dans la bande visible) apparaît quand même.
    }), { rootMargin: '100% 0px -8% 0px' });
    const hauteur = window.innerHeight;
    document.querySelectorAll('main :is([data-apparition], .p10-bloc .titre-ligne, :is(.ma-liste__grille, .titres-peu, .resultats) > li)').forEach((el) => {
      if (el.closest('details:not([open]), [data-sans-apparition], [data-moment-nouveau]') || el.getBoundingClientRect().top < hauteur) return;
      el.style.setProperty('--rang', String(Math.min([...el.parentElement.children].indexOf(el), 4)));
      el.classList.add('apparition');
      io.observe(el);
    });
  }

  /* ------------------------------------------------------------ moments forts et chiffres qui montent */
  // moments.js (kinzoMoment, [data-monte], kinzoCompte) : avec la page qui en montre dès son arrivée, sinon demandé avec
  // suivi.js et zones.js au premier geste (plus haut).

  /* ------------------------------------------------------------ envoi en cours */
  // POST classique (sur window : un script qui envoie lui-même a déjà annulé) : bouton en aria-busy, deuxième envoi refusé.
  // Pas de disabled (sa valeur doit partir). Retiré au retour arrière et après 10 s (réponse sans changement de page).
  const enCours = new Set();
  const liberer = (form) => {
    enCours.delete(form);
    delete form.dataset.envoiEnCours;
    form.querySelectorAll('[aria-busy="true"]').forEach((b) => b.removeAttribute('aria-busy'));
  };
  window.addEventListener('submit', (e) => {
    const form = e.target;
    if (!(form instanceof HTMLFormElement) || form.method !== 'post' || (form.target && form.target !== '_self') || form.hasAttribute('data-envoi-libre')) return;
    if (enCours.has(form)) { e.preventDefault(); return; }
    if (e.defaultPrevented) return;
    enCours.add(form);
    form.dataset.envoiEnCours = '';
    const bouton = e.submitter || form.querySelector('[type="submit"]');
    if (bouton) bouton.setAttribute('aria-busy', 'true');
    setTimeout(() => liberer(form), 10000);
  });
  window.addEventListener('pageshow', (e) => { if (e.persisted) [...enCours].forEach(liberer); });

  /* ------------------------------------------------------------ navigation qui tarde */
  // Lien du site suivi ou formulaire envoyé : si la page suivante tarde plus de 150 ms, barre de progression dans
  // l'en-tête (site.css, data-navigation). Jamais pour un lien pris par un script, une ancre, un nouvel onglet.
  let attenteNav = 0;
  // Réponse qui ne change pas de page (téléchargement) : la barre part au bout de 15 s.
  const partir = () => {
    clearTimeout(attenteNav);
    attenteNav = setTimeout(() => { racine.setAttribute('data-navigation', ''); attenteNav = setTimeout(() => racine.removeAttribute('data-navigation'), 15000); }, 150);
  };
  document.addEventListener('click', (e) => {
    const a = e.target.closest ? e.target.closest('a[href]') : null;
    if (!a || e.defaultPrevented || modifie(e) || (a.target && a.target !== '_self') || a.hasAttribute('download') || a.origin !== location.origin) return;
    if (a.hash && a.pathname === location.pathname && a.search === location.search) return;
    partir();
  });
  window.addEventListener('submit', (e) => { if (!e.defaultPrevented && !(e.target.target && e.target.target !== '_self')) partir(); });
  window.addEventListener('pageshow', () => { clearTimeout(attenteNav); racine.removeAttribute('data-navigation'); });

  /* ------------------------------------------------------------ appli installable */
  // Service worker (/sw.js, portée : tout le site) : page « Pas de réseau » et notifications de nouveaux épisodes.
  // Enregistré une fois la page chargée (le navigateur l'attend lui-même pour une page rendue d'avance) ; le site marche
  // de la même façon sans lui.
  // Déconnexion (rule lecons-securite, « Service worker ») : le bouton joint l'adresse d'envoi de cet appareil, posée par
  // notifications.js (le serveur retire son abonnement) ; la page qui suit (meta kinzo-appli, posée une fois par le serveur) désabonne le navigateur,
  // désinscrit le service worker et vide Cache Storage. Le stockage local (thème, raccourcis) reste.
  if ('serviceWorker' in navigator && window.isSecureContext) {
    if (document.querySelector('meta[name="kinzo-appli"][content="retirer"]')) {
      (async () => {
        try {
          for (const reg of await navigator.serviceWorker.getRegistrations()) {
            const abonnement = reg.pushManager && window.Notification && Notification.permission === 'granted' ? await reg.pushManager.getSubscription().catch(() => null) : null;
            if (abonnement) await abonnement.unsubscribe().catch(() => {});
            await reg.unregister();
          }
          if (window.caches) for (const nom of await caches.keys()) await caches.delete(nom);
        } catch (e) { /* rien à retirer */ }
      })();
    } else {
      const enregistrer = () => { navigator.serviceWorker.register('/sw.js', { scope: '/', updateViaCache: 'all' }).catch(() => {}); };
      if (document.readyState === 'complete') enregistrer();
      else window.addEventListener('load', enregistrer, { once: true });
    }
  }

  /* ------------------------------------------------------------ préchargement */
  // Une action change l'état des pages déjà préchargées (fiche, liste) : à chaque envoi, les règles sont retirées (Chromium
  // abandonne ce qu'il a préchargé) puis reposées, même texte (même empreinte dans la CSP), une fois l'envoi fini
  // (aria-busy retiré du formulaire par le script qui envoie), sinon après 10 s.
  let regles = document.querySelector('script[type="speculationrules"]');
  if (regles && HTMLScriptElement.supports && HTMLScriptElement.supports('speculationrules')) {
    const texte = regles.textContent;
    let attente = 0;
    const reposer = () => {
      clearTimeout(attente);
      if (regles.isConnected) return;
      const s = document.createElement('script');
      s.type = 'speculationrules';
      s.textContent = texte;
      document.head.append(s);
      regles = s;
    };
    document.addEventListener('submit', (e) => {
      const form = e.target;
      regles.remove();
      clearTimeout(attente);
      attente = setTimeout(reposer, 10000);
      if (!(form instanceof HTMLFormElement)) return;
      // L'envoi par script pose aria-busy pendant la requête : on attend qu'il l'enlève.
      const suivre = new MutationObserver(() => { if (!form.hasAttribute('aria-busy')) { suivre.disconnect(); reposer(); } });
      requestAnimationFrame(() => { if (form.hasAttribute('aria-busy')) suivre.observe(form, { attributes: true, attributeFilter: ['aria-busy'] }); });
    }, true);
  }

  /* ------------------------------------------------------------ déclencheurs de fenêtres */
  // aria-haspopup="dialog" sur ce qui ouvre une fenêtre quand JavaScript est là (sans lui : lien vers la page, volet
  // déplié dans la page, envoi direct) : recherche, volets des formulaires, images de la galerie, coches qui demandent
  // « Vu quand ? » ou une confirmation. Posé au chargement et sur ce qu'une zone relue ajoute (zones.js).
  if (typeof HTMLDialogElement === 'function' && 'showModal' in HTMLDialogElement.prototype) {
    const ouvreFenetre = [
      fr ? '[data-recherche-ouvrir]' : '',
      fenForm ? 'details[data-fenetre-titre]:not([open]) > summary, a[data-fenetre-volet]' : '',
      '[data-galerie] a[href]',
      srcSuivi ? 'form[data-suivi][data-suivi-confirmer] > button[type="submit"], form[data-suivi] > fieldset[data-suivi-quand] ~ button[type="submit"]' : '',
    ].filter(Boolean).join(', ');
    const marquer = (racineMarque) => {
      if (racineMarque.matches && racineMarque.matches(ouvreFenetre)) racineMarque.setAttribute('aria-haspopup', 'dialog');
      if (racineMarque.querySelectorAll) racineMarque.querySelectorAll(ouvreFenetre).forEach((el) => el.setAttribute('aria-haspopup', 'dialog'));
    };
    marquer(document);
    const principalMarque = document.getElementById('contenu');
    if (principalMarque) {
      new MutationObserver((changements) => changements.forEach((c) => c.addedNodes.forEach((n) => { if (n.nodeType === 1) marquer(n); })))
        .observe(principalMarque, { childList: true, subtree: true });
    }
  }
})();
