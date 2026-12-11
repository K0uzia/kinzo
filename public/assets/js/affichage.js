/* SPDX-License-Identifier: GPL-3.0-or-later */
/* Fenêtre « Réglages d'affichage » de l'en-tête (brique composants/panneau-accessibilite, adaptée à Kinzo) : thème, taille
   du texte, police plus lisible, contraste renforcé, liens soulignés, espacement du texte, mouvement réduit, spoilers des
   épisodes, en cinq groupes (Thème, Texte, Lecture, Mouvement, Épisodes). Seule commande du thème de l'en-tête.
   Chargé par theme.js au premier clic sur [data-affichage-ouvrir] (ou quand un membre change de thème) ; charge sa
   feuille (data-feuille du bouton) puis dessine la fenêtre, une seule fois, en DOM construit (aucun innerHTML) : dialog
   natif ouvert par showModal (focus gardé dedans, Échap et clic sur le fond la ferment, focus rendu au bouton).
   Réglages posés en data-pref-* sur html tout de suite, sans recharger ; gardés dans ce navigateur (clé kinzo-affichage,
   lue par theme.js avant le premier affichage) et, pour un membre (data-url du bouton), enregistrés avec son compte
   (POST avec le jeton CSRF ; App\Membre\MembreController::affichage), posés ensuite par le serveur sur chaque appareil.
   Le thème passe par theme.js (window.KinzoTheme), qui garde ses autres commandes à jour.
   API : Affichage.basculer(), .enregistrer(), .lire(), .mouvementReduit(). */
(() => {
  'use strict';
  if (window.Affichage) return;
  const racine = document.documentElement;
  const bouton = document.querySelector('[data-affichage-ouvrir]');
  if (!bouton) return;
  const CLE = 'kinzo-affichage';
  const TAILLES = [['100', 'Normale'], ['115', 'Grande'], ['130', 'Très grande']];
  const THEMES = [['dark', 'Sombre'], ['light', 'Clair']];
  // Même liste que App\Membre\Preferences::OPTIONS : nom => [valeur sur html, libellé, aide].
  const OPTIONS = {
    contraste: ['renforce', 'Contraste renforcé', 'Textes discrets, filets et contours plus nets.'],
    liens: ['souligne', 'Souligner les liens', 'Tous les liens, pas seulement ceux du texte.'],
    espacement: ['large', 'Espacer le texte', 'Plus d’air entre lignes, mots et lettres.'],
    mouvement: ['reduit', 'Réduire les animations', 'Aucun effet animé, quel que soit ton appareil.'],
    police: ['lisible', 'Police plus lisible', 'Celle de ton appareil, aux lettres plus ouvertes.'],
    spoilers: ['visibles', 'Cacher les spoilers des épisodes pas vus', 'Image et résumé derrière « Afficher ».'],
  };
  // Même liste que Preferences::INVERSES : case cochée quand la valeur est fausse (« Cacher… », cochée au départ).
  const INVERSES = ['spoilers'];
  // Groupes de la fenêtre : légende => interrupteurs (la taille du texte ouvre le groupe Texte).
  const GROUPES = [['Texte', ['police']], ['Lecture', ['contraste', 'liens', 'espacement']], ['Mouvement', ['mouvement']], ['Épisodes', ['spoilers']]];
  const membre = Boolean(bouton.dataset.url && bouton.dataset.jeton);
  const media = window.matchMedia ? matchMedia('(prefers-reduced-motion: reduce)') : null;
  let panneau = null;

  /* ------------------------------------------------------------ état : lu sur html, seule vérité de la page */
  const lire = () => {
    const p = { theme: racine.getAttribute('data-theme') === 'light' ? 'light' : 'dark', texte: racine.getAttribute('data-pref-texte') || '100' };
    Object.keys(OPTIONS).forEach((nom) => { p[nom] = racine.hasAttribute('data-pref-' + nom); });
    return p;
  };
  const poser = (p) => {
    if (p.texte === '115' || p.texte === '130') racine.setAttribute('data-pref-texte', p.texte);
    else racine.removeAttribute('data-pref-texte');
    Object.entries(OPTIONS).forEach(([nom, [valeur]]) => {
      if (p[nom] === true) racine.setAttribute('data-pref-' + nom, valeur);
      else racine.removeAttribute('data-pref-' + nom);
    });
  };
  const garder = (p) => {
    const copie = { texte: p.texte };
    Object.keys(OPTIONS).forEach((nom) => { copie[nom] = p[nom]; });
    try { localStorage.setItem(CLE, JSON.stringify(copie)); } catch (e) { /* le choix vaut pour cette page */ }
  };

  /* ------------------------------------------------------------ compte du membre : un envoi à la fois, le dernier état */
  let envoi = null;
  let encore = false;
  const annoncer = (texte) => {
    const zone = panneau && panneau.querySelector('[data-affichage-annonce]');
    if (!zone) return;
    zone.textContent = '';
    setTimeout(() => { zone.textContent = texte; }, 50);
  };
  // Phrase d'état du formulaire de Réglages (rubrique Préférences), sous les réglages : résultat de l'enregistrement.
  const etat = (texte) => {
    const zone = document.querySelector('[data-affichage-formulaire] [data-affichage-etat]');
    if (!zone) return;
    zone.textContent = '';
    setTimeout(() => { zone.textContent = texte; }, 50);
  };
  const ECHEC = 'Pas enregistré avec ton compte (connexion perdue ou session expirée) : gardé dans ce navigateur. Recharge la page pour réessayer.';
  const envoyer = () => {
    const p = lire();
    const corps = new URLSearchParams({ _csrf: bouton.dataset.jeton, theme: p.theme, texte: p.texte });
    Object.keys(OPTIONS).forEach((nom) => { if (p[nom]) corps.set(nom, '1'); });
    return fetch(bouton.dataset.url, { method: 'POST', body: corps, credentials: 'same-origin', headers: { Accept: 'application/json' } })
      .then((r) => r.json().catch(() => ({})).then((d) => {
        if (!r.ok || !d.ok) throw new Error(d.message || 'refus');
        // Réglages désormais tenus par le compte : posés par le serveur sur chaque appareil.
        racine.setAttribute('data-preferences', 'compte');
        etat('Enregistré avec ton compte, pour tous tes appareils.');
      }))
      .catch(() => { annoncer(ECHEC); etat(ECHEC); });
  };
  const enregistrer = () => {
    if (!membre) return Promise.resolve();
    if (envoi) { encore = true; return envoi; }
    envoi = envoyer().finally(() => {
      envoi = null;
      if (encore) { encore = false; enregistrer(); }
    });
    return envoi;
  };

  const changer = (nom, valeur) => {
    // La phrase d'un geste précédent (Réinitialiser, refus) ne reste pas sous un autre réglage.
    const phrase = panneau && panneau.querySelector('[data-affichage-annonce]');
    if (phrase) phrase.textContent = '';
    if (nom === 'theme') {
      // theme.js pose le thème, met ses commandes à jour et enregistre (kinzo:theme ramène ce panneau à jour).
      if (window.KinzoTheme) window.KinzoTheme.poser(valeur);
      return;
    }
    const p = { ...lire(), [nom]: valeur };
    poser(p);
    garder(p);
    synchroniser();
    enregistrer();
  };

  /* ------------------------------------------------------------ panneau, construit une fois */
  const el = (balise, attributs = {}, ...enfants) => {
    const e = document.createElement(balise);
    Object.entries(attributs).forEach(([k, v]) => { if (v !== null && v !== false) e.setAttribute(k, v === true ? '' : v); });
    enfants.forEach((x) => e.append(x));
    return e;
  };
  // Icône de la croix (tracé de partials/icone.php, « fermer »), décorative : le nom est porté par le bouton.
  const croix = () => {
    const ns = 'http://www.w3.org/2000/svg';
    const svg = document.createElementNS(ns, 'svg');
    const trace = document.createElementNS(ns, 'path');
    Object.entries({ class: 'ico', width: '1.25em', height: '1.25em', viewBox: '0 0 24 24', 'aria-hidden': 'true', focusable: 'false' }).forEach(([k, v]) => svg.setAttribute(k, v));
    Object.entries({ d: 'M6 6 L18 18 M18 6 L6 18', fill: 'none', stroke: 'currentColor', 'stroke-width': '2.2', 'stroke-linecap': 'round' }).forEach(([k, v]) => trace.setAttribute(k, v));
    svg.append(trace);
    return svg;
  };
  // Commande segmentée (radios natifs : flèches du clavier) ; la taille du texte montre chaque choix à sa taille.
  const rail = (nom, choix) => el('div', { class: 'affichage__segments' + (nom === 'texte' ? ' affichage__segments--tailles' : '') },
    ...choix.map(([valeur, libelle]) => el('label', { class: 'affichage__segment' },
      el('input', { type: 'radio', name: 'affichage-' + nom, value: valeur, 'data-affichage': nom }),
      nom === 'texte'
        ? el('span', { class: 'affichage__choix' }, el('span', { class: 'affichage__exemple', 'aria-hidden': 'true' }, 'Aa'), el('span', {}, libelle))
        : el('span', { class: 'affichage__choix' }, libelle))));
  // Interrupteur : toute la ligne est son libellé (un clic n'importe où la bascule) ; nom court, aide en description.
  const interrupteur = (nom) => {
    const [, libelle, aide] = OPTIONS[nom];
    return el('li', {}, el('label', { class: 'affichage__option' },
      el('span', { class: 'affichage__texte' },
        el('span', { class: 'affichage__libelle', id: 'affichage-' + nom + '-nom' }, libelle),
        el('span', { class: 'affichage__aide', id: 'affichage-' + nom + '-aide' }, aide)),
      el('input', { class: 'affichage__interrupteur', type: 'checkbox', role: 'switch', 'data-affichage': nom, 'data-affichage-inverse': INVERSES.includes(nom), 'aria-labelledby': 'affichage-' + nom + '-nom', 'aria-describedby': 'affichage-' + nom + '-aide' })));
  };
  const groupe = (legende, ...contenu) => el('fieldset', { class: 'affichage__groupe' }, el('legend', { class: 'affichage__legende' }, legende), ...contenu);
  const construire = () => {
    const [texte, lecture, mouvement, episodes] = GROUPES.map(([, noms]) => el('ul', { class: 'affichage__options' }, ...noms.map(interrupteur)));
    const p = el('dialog', { class: 'fenetre fenetre--affichage', id: 'affichage-panneau', 'aria-labelledby': 'affichage-titre', 'aria-describedby': 'affichage-intro' },
      el('div', { class: 'affichage__tete' },
        el('h2', { class: 'affichage__titre', id: 'affichage-titre' }, 'Réglages d’affichage'),
        el('button', { class: 'icone-bouton affichage__fermer', type: 'button', 'aria-label': 'Fermer', title: 'Fermer', 'data-affichage-fermer': true }, croix())),
      el('div', { class: 'affichage__corps' },
        groupe('Thème', rail('theme', THEMES)),
        groupe(GROUPES[0][0], el('fieldset', { class: 'affichage__sous-groupe' }, el('legend', { class: 'sr' }, 'Taille du texte'), rail('texte', TAILLES)), texte),
        groupe(GROUPES[1][0], lecture),
        groupe(GROUPES[2][0], mouvement),
        groupe(GROUPES[3][0], episodes)),
      el('div', { class: 'affichage__pied' },
        el('p', { class: 'affichage__intro', id: 'affichage-intro' }, membre ? 'Enregistrés avec ton compte, sur tous tes appareils.' : 'Gardés dans ce navigateur, sans cookie.'),
        el('button', { class: 'bouton-secondaire', type: 'button', 'data-affichage-reinitialiser': true }, 'Réinitialiser'),
        // Résultat de Réinitialiser ou d'un enregistrement refusé : une phrase dans la fenêtre, lue aussi (status).
        el('p', { class: 'affichage__annonce', role: 'status', 'data-affichage-annonce': true })));
    document.body.append(p);
    bouton.setAttribute('aria-controls', p.id);
    // Fermé (Échap, croix, clic sur le fond) : focus rendu au bouton de l'en-tête.
    p.addEventListener('close', () => {
      bouton.setAttribute('aria-expanded', 'false');
      bouton.focus();
    });
    // Comme les autres fenêtres (site.js) : Tab boucle dans la fenêtre ; fond touché (appui commencé dessus) : fermée.
    p.addEventListener('keydown', (e) => {
      if (e.key !== 'Tab') return;
      const f = [...p.querySelectorAll('button, input')].filter((x) => !x.disabled && x.getClientRects().length > 0 && (x.type !== 'radio' || x.checked));
      if (f.length === 0) return;
      if (e.shiftKey && document.activeElement === f[0]) { e.preventDefault(); f[f.length - 1].focus(); }
      else if (!e.shiftKey && document.activeElement === f[f.length - 1]) { e.preventDefault(); f[0].focus(); }
    });
    const surFond = (e) => {
      if (e.target !== p) return false;
      const r = p.getBoundingClientRect();
      return e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom;
    };
    let appuiFond = false;
    p.addEventListener('pointerdown', (e) => { appuiFond = surFond(e); });
    p.addEventListener('click', (e) => {
      const cible = e.target instanceof Element ? e.target : null;
      if (!cible) return;
      if (cible === p) {
        if (appuiFond && surFond(e)) basculer(false);
        appuiFond = false;
        return;
      }
      if (cible.closest('[data-affichage-fermer]')) { basculer(false); return; }
      if (cible.closest('[data-affichage-reinitialiser]')) {
        const depart = { ...lire(), texte: '100' };
        Object.keys(OPTIONS).forEach((nom) => { depart[nom] = false; });
        poser(depart);
        garder(depart);
        synchroniser();
        enregistrer();
        annoncer('Remis comme au départ. Le thème ne change pas.');
      }
    });
    return p;
  };
  // Commandes du panneau et du formulaire de Réglages (rubrique Préférences) : même état, celui de html.
  const COMMANDES = '#affichage-panneau input[data-affichage], [data-affichage-formulaire] input[data-affichage]';
  const synchroniser = () => {
    const p = lire();
    document.querySelectorAll(COMMANDES).forEach((i) => {
      const nom = i.dataset.affichage;
      i.checked = i.type === 'radio' ? i.value === p[nom] : (p[nom] === true) !== i.hasAttribute('data-affichage-inverse');
    });
  };
  document.addEventListener('change', (e) => {
    const i = e.target instanceof HTMLInputElement && e.target.matches(COMMANDES) ? e.target : null;
    if (i) changer(i.dataset.affichage, i.type === 'radio' ? i.value : i.checked !== i.hasAttribute('data-affichage-inverse'));
  });
  // Formulaire de Réglages : chaque choix s'applique et s'enregistre tout de suite, le bouton d'envoi ne sert plus.
  document.querySelectorAll('[data-affichage-formulaire] [data-affichage-envoyer]').forEach((b) => { b.remove(); });
  synchroniser();

  /* Feuille du panneau, chargée avant de le montrer (sinon il paraît une image sans style). Avec elle, celle des effets
     des réglages (preferences.css, data-feuille-preferences) quand la page ne l'a pas : posée juste après site.css, à son
     rang dans la cascade, prête avant le premier choix fait dans la fenêtre. */
  let feuille = null;
  const poserFeuille = (href, apres) => new Promise((ok, echec) => {
    const lien = document.createElement('link');
    lien.rel = 'stylesheet';
    lien.href = href;
    lien.onload = ok;
    lien.onerror = () => { lien.remove(); echec(); };
    if (apres) apres.after(lien);
    else document.head.append(lien);
  });
  const chargerFeuille = () => {
    const site = document.querySelector('link[rel="stylesheet"][href*="/site.css"]');
    feuille = feuille || Promise.all([
      poserFeuille(bouton.dataset.feuille),
      bouton.dataset.feuillePreferences ? poserFeuille(bouton.dataset.feuillePreferences, site) : null,
    ]).catch(() => { feuille = null; });
    return feuille;
  };

  /* ------------------------------------------------------------ ouvrir et fermer (fenêtre modale : Échap natif, croix,
     clic sur le fond ; l'événement close rend le focus au bouton) */
  const basculer = (ouvert) => {
    const ouvrir = typeof ouvert === 'boolean' ? ouvert : !(panneau && panneau.open);
    if (!ouvrir) {
      if (panneau && panneau.open) panneau.close();
      return Promise.resolve();
    }
    bouton.setAttribute('aria-busy', 'true');
    return chargerFeuille().then(() => {
      bouton.removeAttribute('aria-busy');
      panneau = panneau || construire();
      synchroniser();
      if (!panneau.open) panneau.showModal();
      bouton.setAttribute('aria-expanded', 'true');
    });
  };
  bouton.addEventListener('click', () => { if (bouton.getAttribute('aria-busy') !== 'true') basculer(); });
  // Échap : la fenêtre se ferme seule (dialog natif) ; arrêté ici (capture) pour ne fermer rien d'autre derrière, menu du
  // compte compris (rule lecons-securite).
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && panneau && panneau.open) e.stopPropagation();
  }, true);

  // Thème changé ailleurs (Réglages) ; autre onglet de ce navigateur.
  document.addEventListener('kinzo:theme', synchroniser);
  window.addEventListener('storage', (e) => {
    if (e.key !== CLE || racine.getAttribute('data-preferences') === 'compte') return;
    try {
      const g = JSON.parse(e.newValue || 'null');
      if (g && typeof g === 'object') { poser(g); synchroniser(); }
    } catch (err) { /* valeur illisible : rien ne change */ }
  });

  window.Affichage = {
    basculer,
    enregistrer,
    lire,
    // Pour une animation pilotée en JavaScript : appareil ou réglage de Kinzo (matchMedia les réunit déjà, theme.js).
    mouvementReduit: () => Boolean(media && media.matches) || racine.hasAttribute('data-pref-mouvement'),
  };
})();
