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

  /* ------------------------------------------------------------ recherche */
  const fr = document.querySelector('[data-recherche-fenetre]');
  if (fr) {
    const champ = fr.querySelector('[data-recherche-champ]');
    const liste = fr.querySelector('[data-recherche-liste]');
    const etat = fr.querySelector('[data-recherche-etat]');
    const tout = fr.querySelector('[data-recherche-tout]');
    const modele = fr.querySelector('template[data-recherche-modele]');
    const MAX = 8;
    let delai = 0;
    let requete = null;
    let derniere = '';

    const dire = (texte) => { etat.textContent = texte; };
    const vider = () => { liste.replaceChildren(); liste.hidden = true; };
    const afficher = (donnees, texte) => {
      const resultats = Array.isArray(donnees.resultats) ? donnees.resultats.slice(0, MAX) : [];
      vider();
      resultats.forEach((r) => {
        const li = modele.content.firstElementChild.cloneNode(true);
        const a = li.querySelector('a');
        // Lien local seulement : jamais une adresse d'un autre site, jamais javascript:.
        a.href = typeof r.lien === 'string' && /^\/(film|serie|anime)\/\d+\/$/.test(r.lien) ? r.lien : '/recherche/';
        const nom = li.querySelector('.fenetre-recherche__titre');
        nom.textContent = r.titre || '';
        if (typeof r.langueTitre === 'string' && /^[a-z]{2,3}$/.test(r.langueTitre)) nom.lang = r.langueTitre;
        li.querySelector('.fenetre-recherche__meta').textContent = [r.typeLibelle, r.annee, r.etat].filter(Boolean).join(' · ');
        const img = li.querySelector('img');
        if (r.affiche && typeof r.affiche.src === 'string' && r.affiche.src.startsWith('/images/')) {
          img.src = r.affiche.src;
          if (r.affiche.srcset) { img.srcset = r.affiche.srcset; img.sizes = '3rem'; }
          img.hidden = false;
        } else {
          img.remove();
        }
        liste.append(li);
      });
      liste.hidden = resultats.length === 0;
      const total = Number(donnees.total) || resultats.length;
      if (resultats.length === 0) dire('Rien trouvé pour « ' + texte + ' ». Vérifie l\'orthographe ou essaie le titre original.');
      else dire(total > resultats.length ? resultats.length + ' titres sur ' + total + '. Flèche bas pour les parcourir, Entrée pour tout voir.' : (resultats.length > 1 ? resultats.length + ' titres. Flèche bas pour les parcourir.' : '1 titre. Flèche bas pour l\'atteindre.'));
    };
    const chercher = () => {
      const texte = champ.value.trim();
      tout.href = texte.length > 0 ? '/recherche/?q=' + encodeURIComponent(texte) : '/recherche/';
      if (texte === derniere) return;
      derniere = texte;
      if (requete) requete.abort();
      if (texte.length < 2) {
        vider();
        dire('Tape au moins 2 lettres.');
        return;
      }
      requete = new AbortController();
      const signal = requete.signal;
      fr.setAttribute('aria-busy', 'true');
      fetch('/recherche/resultats.json?q=' + encodeURIComponent(texte), { headers: { Accept: 'application/json' }, credentials: 'same-origin', signal })
        .then((r) => {
          if (r.status === 429) throw new Error('debit');
          if (!r.ok) throw new Error('serveur');
          return r.json();
        })
        .then((donnees) => { if (!signal.aborted) afficher(donnees, texte); })
        .catch((err) => {
          if (signal.aborted) return;
          vider();
          dire(err.message === 'debit' ? 'Beaucoup de recherches d\'un coup : attends une minute.' : 'La recherche passe par TMDB, qui ne répond pas pour le moment. Réessaie dans une minute.');
          derniere = '';
        })
        .finally(() => { if (!signal.aborted) fr.removeAttribute('aria-busy'); });
    };
    champ.addEventListener('input', () => {
      clearTimeout(delai);
      delai = setTimeout(chercher, 220);
    });
    // Clavier : Échap ferme du premier coup (un champ de recherche le prendrait d'abord pour s'effacer) ;
    // flèches entre le champ et les liens de résultats.
    fr.addEventListener('keydown', (e) => {
      if (e.key === 'Escape') {
        e.preventDefault();
        fr.close();
        return;
      }
      if (e.key !== 'ArrowDown' && e.key !== 'ArrowUp') return;
      const liens = [...liste.querySelectorAll('a')];
      if (liste.hidden || liens.length === 0) return;
      const i = liens.indexOf(document.activeElement);
      if (document.activeElement !== champ && i < 0) return;
      e.preventDefault();
      if (e.key === 'ArrowDown') (i < 0 ? liens[0] : liens[Math.min(i + 1, liens.length - 1)]).focus();
      else if (i <= 0) champ.focus();
      else liens[i - 1].focus();
    });
    document.addEventListener('click', (e) => {
      const loupe = e.target.closest && e.target.closest('[data-recherche-ouvrir]');
      if (!loupe || modifie(e)) return;
      if (ouvrir(fr, loupe)) {
        e.preventDefault();
        champ.focus();
        champ.select();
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

  /* ------------------------------------------------------------ moments forts */
  // docs/maquettes/animations.md : badge gagné, défi réussi, série terminée, palier d'une liste. kinzoMoment(el, sorte) :
  // l'élément est salué une fois (site.css : data-moment-joue, sorte « texte » ou « point », sinon frappe) avec un éclat
  // décoratif dessous, retiré à la fin. Appelé par zones.js (élément [data-moment] apparu dans une zone relue), listes.js
  // et suivi.js ; au chargement, [data-moment-nouveau] (badge que le serveur vient d'attribuer) l'est à son arrivée à
  // l'écran. Mouvement réduit ou sans JavaScript : rien, l'élément est déjà là.
  const montre = () => (document.prerendering ? new Promise((ok) => document.addEventListener('prerenderingchange', ok, { once: true })) : Promise.resolve());
  // Élément hors de l'écran : faire() à son arrivée, et true ; à l'écran : false, rien n'est posé.
  const plusTard = (el, faire) => {
    const r = el.getBoundingClientRect();
    if ((r.bottom >= 0 && r.top <= window.innerHeight) || !('IntersectionObserver' in window)) return false;
    const io = new IntersectionObserver((e) => { if (e.some((x) => x.isIntersecting)) { io.disconnect(); faire(); } }, { rootMargin: '0px 0px -12% 0px' });
    io.observe(el);
    return true;
  };
  const moment = (el, sorte) => {
    if (reduit || !(el instanceof Element) || !el.isConnected || el.hasAttribute('data-moment-joue')) return false;
    // Hors de l'écran (zone relue plus bas) : salué à son arrivée.
    if (!el.hasAttribute('data-moment-attente') && plusTard(el, () => { el.removeAttribute('data-moment-attente'); moment(el, sorte); })) {
      el.setAttribute('data-moment-attente', '');
      return true;
    }
    const eclat = document.createElement('span');
    eclat.className = sorte === 'point' ? 'moment-eclat moment-eclat--point' : 'moment-eclat';
    eclat.setAttribute('aria-hidden', 'true');
    if (getComputedStyle(el).position === 'static') el.classList.add('moment-hote');
    // Carte qui porte une médaille (badge, palier, « Réussi ») : seule la médaille frappe (site.css), l'éclat part d'elle.
    const medaille = el.querySelector(':scope > .medaille');
    if (medaille) {
      const a = el.getBoundingClientRect();
      const m = medaille.getBoundingClientRect();
      eclat.style.setProperty('--mx', Math.round(m.left - a.left + m.width / 2) + 'px');
      eclat.style.setProperty('--my', Math.round(m.top - a.top + m.height / 2) + 'px');
    }
    el.setAttribute('data-moment-joue', sorte || '');
    el.prepend(eclat);
    setTimeout(() => { eclat.remove(); el.removeAttribute('data-moment-joue'); el.classList.remove('moment-hote'); }, 1600);
    return true;
  };
  window.kinzoMoment = moment;
  const nouveaux = document.querySelectorAll('[data-moment-nouveau]');
  // Plusieurs à la fois (paliers 25, 50 et 100 d'un coup) : l'un après l'autre.
  if (nouveaux.length && !reduit) montre().then(() => nouveaux.forEach((el, i) => setTimeout(() => moment(el, el.dataset.momentNouveau), i * 220)));

  /* ------------------------------------------------------------ chiffres qui montent */
  // [data-monte] : le premier texte en chiffres de l'élément compte de 0 à sa valeur (900 ms, freinage) quand il arrive à
  // l'écran, tout de suite s'il y est déjà. Reprise du récap : boîte à deux couches, le vrai texte garde la largeur et
  // reste lu, la copie décorative compte. Plusieurs nombres (« 12 h 05 ») : chacun compte. Mouvement réduit : rien.
  const NOMBRE = /\d{1,3}(?:[   ]\d{3})+(?:,\d+)?|\d+(?:,\d+)?/g;
  const ecrireNombre = (modele, p) => modele.replace(NOMBRE, (m) => {
    const sep = (m.match(/[   ]/) || [''])[0];
    const [ent, dec = ''] = m.replace(/[   ]/g, '').split(',');
    const [e2, d2 = ''] = (Number(ent + '.' + (dec || '0')) * p).toFixed(dec.length).split('.');
    const groupe = sep ? e2.replace(/\B(?=(\d{3})+(?!\d))/g, sep) : e2;
    return dec ? groupe + ',' + d2 : groupe;
  });
  const montes = [...document.querySelectorAll('[data-monte]')];
  if (montes.length && !reduit && !racine.hasAttribute('data-retour') && 'IntersectionObserver' in window) {
    const compter = (el) => {
      const n = [...el.childNodes].find((c) => c.nodeType === Node.TEXT_NODE && /\d/.test(c.data));
      if (!n || /^\D*0\D*$/.test(n.data)) return;
      const boite = document.createElement('span');
      const vrai = document.createElement('span');
      const vu = document.createElement('span');
      boite.className = 'monte monte--en-cours';
      vrai.className = 'monte__vrai';
      vu.className = 'monte__vu';
      vu.setAttribute('aria-hidden', 'true');
      vrai.textContent = n.data;
      vu.textContent = ecrireNombre(n.data, 0);
      boite.append(vrai, vu);
      n.replaceWith(boite);
      const debut = performance.now() + (Number(el.dataset.monte) || 0);
      const pas = (t) => {
        const p = Math.max(0, Math.min(1, (t - debut) / 900));
        vu.textContent = ecrireNombre(vrai.textContent, 1 - (1 - p) ** 3);
        if (p < 1) requestAnimationFrame(pas);
        else boite.classList.remove('monte--en-cours');
      };
      requestAnimationFrame(pas);
    };
    montre().then(() => {
      const io = new IntersectionObserver((entrees) => entrees.forEach((e) => {
        if (!e.isIntersecting) return;
        io.unobserve(e.target);
        compter(e.target);
      }), { rootMargin: '0px 0px -8% 0px' });
      montes.forEach((el) => { if (!el.closest('details:not([open])')) io.observe(el); });
    });
  }
  // kinzoCompte(el, avant) : compteur dont le texte vient de changer (« 4 / 5 » après une coche, suivi.js, listes.js,
  // zones.js) ; la copie posée dessus (site.css, data-compte-vu, jamais lue) compte de l'ancienne valeur à la nouvelle.
  // Un seul nombre entier ; un compte en cours repart de la valeur affichée ; hors de l'écran (on a coché plus bas), il
  // garde l'ancienne valeur et compte à son arrivée. Mouvement réduit : rien.
  const enCompte = new WeakMap();
  window.kinzoCompte = (el, avant) => {
    const t = el.textContent;
    const a = parseInt((el.getAttribute('data-compte-vu') || String(avant)).replace(/^\D+/, ''), 10);
    const b = parseInt(t.replace(/^\D+/, ''), 10);
    if (reduit || !/^\D*\d+\D*$/.test(t) || !(a >= 0) || a === b) return;
    const jeton = {};
    const poser = (n) => el.setAttribute('data-compte-vu', t.replace(/\d+/, n));
    let debut = 0;
    const pas = (now) => {
      if (enCompte.get(el) !== jeton) return;
      debut = debut || now;
      const p = Math.min(1, (now - debut) / Math.min(900, 350 + 30 * Math.abs(b - a)));
      if (p < 1 && el.isConnected) { poser(Math.round(a + (b - a) * (1 - (1 - p) ** 3))); requestAnimationFrame(pas); } else { el.removeAttribute('data-compte-vu'); enCompte.delete(el); }
    };
    enCompte.set(el, jeton);
    poser(a);
    const partir = () => requestAnimationFrame(pas);
    if (!plusTard(el, partir)) partir();
  };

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
})();
