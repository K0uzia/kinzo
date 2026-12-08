/* SPDX-License-Identifier: GPL-3.0-or-later */
/* Panneau « Réglages d'affichage » de l'en-tête (brique composants/panneau-accessibilite, adaptée à Kinzo) : thème, taille
   du texte, contraste renforcé, liens soulignés, espacement du texte, mouvement réduit, police plus lisible.
   Chargé par theme.js au premier clic sur [data-affichage-ouvrir] (ou quand un membre change de thème) ; charge sa
   feuille (data-feuille du bouton) puis dessine le panneau, une seule fois, en DOM construit (aucun innerHTML).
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
    contraste: ['renforce', 'Contraste renforcé', 'Texte secondaire, filets et contours plus marqués.'],
    liens: ['souligne', 'Souligner les liens', 'Chaque lien souligné, pas seulement dans le texte.'],
    espacement: ['large', 'Espacer le texte', 'Plus d’air entre les lignes, les mots et les lettres.'],
    mouvement: ['reduit', 'Réduire les animations', 'Ni mouvement ni effet animé, même si ton appareil ne le demande pas.'],
    police: ['lisible', 'Police plus lisible', 'Police de ton appareil, aux lettres plus ouvertes, titres compris.'],
  };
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
  const envoyer = () => {
    const p = lire();
    const corps = new URLSearchParams({ _csrf: bouton.dataset.jeton, theme: p.theme, texte: p.texte });
    Object.keys(OPTIONS).forEach((nom) => { if (p[nom]) corps.set(nom, '1'); });
    return fetch(bouton.dataset.url, { method: 'POST', body: corps, credentials: 'same-origin', headers: { Accept: 'application/json' } })
      .then((r) => r.json().catch(() => ({})).then((d) => {
        if (!r.ok || !d.ok) throw new Error(d.message || 'refus');
        // Réglages désormais tenus par le compte : posés par le serveur sur chaque appareil.
        racine.setAttribute('data-preferences', 'compte');
      }))
      .catch(() => annoncer('Pas enregistré avec ton compte (connexion perdue ou session expirée) : gardé dans ce navigateur. Recharge la page pour réessayer.'));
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
  const segments = (nom, legende, choix) => el('fieldset', { class: 'affichage__groupe' },
    el('legend', { class: 'affichage__legende' }, legende),
    el('div', { class: 'affichage__segments' }, ...choix.map(([valeur, libelle]) => el('label', { class: 'affichage__segment' },
      el('input', { type: 'radio', name: 'affichage-' + nom, value: valeur, 'data-affichage': nom }),
      el('span', {}, libelle)))));
  const construire = () => {
    const options = el('ul', { class: 'affichage__options' }, ...Object.entries(OPTIONS).map(([nom, [, libelle, aide]]) => el('li', { class: 'affichage__option' },
      el('label', { class: 'affichage__libelle', for: 'affichage-' + nom }, libelle),
      el('input', { class: 'affichage__interrupteur', type: 'checkbox', role: 'switch', id: 'affichage-' + nom, 'data-affichage': nom, 'aria-describedby': 'affichage-' + nom + '-aide' }),
      el('p', { class: 'affichage__aide', id: 'affichage-' + nom + '-aide' }, aide))));
    const p = el('div', { class: 'affichage__panneau', id: 'affichage-panneau', role: 'group', 'aria-labelledby': 'affichage-titre', hidden: true },
      el('p', { class: 'affichage__titre', id: 'affichage-titre' }, 'Réglages d’affichage'),
      el('p', { class: 'affichage__intro' }, membre ? 'Enregistrés avec ton compte, sur tous tes appareils.' : 'Gardés dans ce navigateur, sans cookie.'),
      segments('theme', 'Thème', THEMES),
      segments('texte', 'Taille du texte', TAILLES),
      options,
      el('div', { class: 'affichage__pied' },
        el('button', { class: 'bouton-secondaire', type: 'button', 'data-affichage-reinitialiser': true }, 'Réinitialiser'),
        el('button', { class: 'bouton-secondaire', type: 'button', 'data-affichage-fermer': true }, 'Fermer')),
      el('p', { class: 'sr', role: 'status', 'data-affichage-annonce': true }));
    bouton.after(p);
    bouton.setAttribute('aria-controls', p.id);
    p.addEventListener('click', (e) => {
      const cible = e.target instanceof Element ? e.target : null;
      if (!cible) return;
      if (cible.closest('[data-affichage-fermer]')) { basculer(false); bouton.focus(); return; }
      if (cible.closest('[data-affichage-reinitialiser]')) {
        const depart = { ...lire(), texte: '100' };
        Object.keys(OPTIONS).forEach((nom) => { depart[nom] = false; });
        poser(depart);
        garder(depart);
        synchroniser();
        enregistrer();
        annoncer('Réglages d’affichage remis comme au départ ; le thème ne change pas.');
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
      i.checked = i.type === 'radio' ? i.value === p[nom] : p[nom] === true;
    });
  };
  document.addEventListener('change', (e) => {
    const i = e.target instanceof HTMLInputElement && e.target.matches(COMMANDES) ? e.target : null;
    if (i) changer(i.dataset.affichage, i.type === 'radio' ? i.value : i.checked);
  });
  // Formulaire de Réglages : chaque choix s'applique et s'enregistre tout de suite, le bouton d'envoi ne sert plus.
  document.querySelectorAll('[data-affichage-formulaire] [data-affichage-envoyer]').forEach((b) => { b.remove(); });
  synchroniser();

  /* Feuille du panneau, chargée avant de le montrer (sinon il paraît une image sans style). */
  let feuille = null;
  const chargerFeuille = () => {
    feuille = feuille || new Promise((ok) => {
      const lien = document.createElement('link');
      lien.rel = 'stylesheet';
      lien.href = bouton.dataset.feuille;
      lien.onload = ok;
      lien.onerror = () => { feuille = null; ok(); };
      document.head.append(lien);
    });
    return feuille;
  };

  /* ------------------------------------------------------------ ouvrir et fermer (Échap, clic à côté, focus qui part) */
  const basculer = (ouvert) => {
    const ouvrir = typeof ouvert === 'boolean' ? ouvert : bouton.getAttribute('aria-expanded') !== 'true';
    if (!ouvrir) {
      if (panneau) panneau.hidden = true;
      bouton.setAttribute('aria-expanded', 'false');
      return Promise.resolve();
    }
    bouton.setAttribute('aria-busy', 'true');
    return chargerFeuille().then(() => {
      bouton.removeAttribute('aria-busy');
      panneau = panneau || construire();
      synchroniser();
      panneau.hidden = false;
      bouton.setAttribute('aria-expanded', 'true');
    });
  };
  bouton.addEventListener('click', () => { if (bouton.getAttribute('aria-busy') !== 'true') basculer(); });
  document.addEventListener('click', (e) => {
    if (!panneau || panneau.hidden || !(e.target instanceof Node)) return;
    if (!panneau.contains(e.target) && !bouton.contains(e.target)) basculer(false);
  });
  // Échap : arrêté ici (capture) pour ne fermer que le panneau, jamais une fenêtre ouverte derrière (rule lecons-securite).
  document.addEventListener('keydown', (e) => {
    if (e.key !== 'Escape' || !panneau || panneau.hidden) return;
    e.stopPropagation();
    basculer(false);
    bouton.focus();
  }, true);
  document.addEventListener('focusout', (e) => {
    if (!panneau || panneau.hidden || !e.relatedTarget || !(e.target instanceof Node) || !panneau.contains(e.target)) return;
    if (!panneau.contains(e.relatedTarget) && e.relatedTarget !== bouton) basculer(false);
  });

  // Thème changé ailleurs (bouton de l'en-tête, Réglages) ; autre onglet de ce navigateur.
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
