/* SPDX-License-Identifier: GPL-3.0-or-later */
/* Administration (/admin/), amélioration progressive : tout marche sans ce script.
   1. Fenêtres de confirmation : un déclencheur [data-confirmer="<id>"] (lien vers la page de confirmation, ou bouton
      montré avec JavaScript seulement) ouvre le dialog.fenetre de cet id, focus sur son premier champ (sinon Annuler) ;
      focus rendu au déclencheur à la fermeture.
      Bouton [data-fenetre-fermer] et clic sur le fond referment la fenêtre (Échap et focus gardé dedans : dialog natif).
   2. Saisie du code en cases (brique composants/saisie-code) : un seul vrai champ, les cases suivent sa valeur, son
      curseur et sa sélection ; collage nettoyé ; envoi automatique une fois le code complet ([data-envoi-auto]).
   3. Avertissement avant la fermeture de la zone d'administration (brique composants/minuteur-session, WCAG 2.2.1) :
      fenêtre « L'administration va se fermer » 2 minutes avant, décompte annoncé sans insister, « Rester » prolonge par
      un envoi léger (jeton CSRF), échéance partagée entre onglets ; à l'échéance, saisie des formulaires
      [data-minuteur-brouillon] gardée et page du code. Le temps restant de la barre du haut ([data-zone-reste]) suit la
      même échéance. DOM modifié par textContent seulement. */
(() => {
  'use strict';

  /* ------------------------------------------------------------ 1. confirmations */
  // Déclencheurs d'une fenêtre de confirmation (sans JavaScript : lien vers la page de confirmation).
  if (typeof HTMLDialogElement === 'function') document.querySelectorAll('[data-confirmer]').forEach((el) => el.setAttribute('aria-haspopup', 'dialog'));
  document.addEventListener('click', (e) => {
    const declencheur = e.target instanceof Element ? e.target.closest('[data-confirmer]') : null;
    if (!declencheur) return;
    const fenetre = document.getElementById(declencheur.dataset.confirmer || '');
    if (!fenetre || typeof fenetre.showModal !== 'function') return;
    e.preventDefault();
    fenetre.addEventListener('close', () => { if (declencheur.isConnected) declencheur.focus(); }, { once: true });
    fenetre.showModal();
    // Premier champ à remplir (pseudo de la suppression d'un compte), sinon Annuler.
    const premier = fenetre.querySelector('input:not([type="hidden"]), [data-fenetre-fermer], button');
    if (premier) premier.focus();
  });
  // Fermeture : bouton Annuler, ou clic sur le fond (hors de la boîte du dialog). La fenêtre du minuteur garde sa réponse.
  document.addEventListener('click', (e) => {
    const t = e.target instanceof Element ? e.target : null;
    if (!t) return;
    const fermer = t.closest('[data-fenetre-fermer]');
    const fenetre = fermer ? fermer.closest('dialog') : (t.matches('dialog[open]:not([data-minuteur-dialogue])') ? t : null);
    if (!fenetre) return;
    if (!fermer) {
      const r = fenetre.getBoundingClientRect();
      if (e.clientX >= r.left && e.clientX <= r.right && e.clientY >= r.top && e.clientY <= r.bottom) return;
    }
    e.preventDefault();
    fenetre.close();
  });

  /* ------------------------------------------------------------ 2. saisie du code */
  const extraireCode = (texte, longueur) => {
    const m = new RegExp(`\\d{${longueur}}`).exec(texte.replace(/[\s.-]/g, ''));
    return m ? m[0] : null;
  };
  document.querySelectorAll('[data-code-cases] input').forEach((input) => {
    if (input.dataset.cases !== undefined) return;
    input.dataset.cases = '';
    const enveloppe = input.closest('[data-code-cases]');
    const cases = [...enveloppe.querySelectorAll('.case-code')];
    const longueur = input.maxLength > 0 ? input.maxLength : cases.length;
    const envoiAuto = enveloppe.hasAttribute('data-envoi-auto');
    let envoye = '';
    enveloppe.dataset.pret = '';
    const rendre = () => {
      const v = input.value;
      const debut = input.selectionStart ?? v.length;
      const fin = input.selectionEnd ?? debut;
      const actif = document.activeElement === input;
      cases.forEach((c, i) => {
        c.textContent = v[i] || '';
        c.classList.toggle('active', actif && debut === fin && i === Math.min(debut, longueur - 1));
        c.classList.toggle('choisie', actif && debut !== fin && i >= debut && i < fin);
        c.classList.toggle('apres', actif && debut === fin && debut >= longueur && i === longueur - 1);
      });
    };
    input.addEventListener('input', () => {
      input.removeAttribute('aria-invalid');
      const propre = input.value.replace(/\D/g, '').slice(0, longueur);
      if (propre !== input.value) {
        input.value = propre;
        input.setSelectionRange(propre.length, propre.length);
      }
      rendre();
      if (propre.length < longueur) envoye = '';
      else if (envoiAuto && propre !== envoye && input.form) {
        envoye = propre;
        input.form.requestSubmit();
      }
    });
    input.addEventListener('paste', (e) => {
      const code = extraireCode((e.clipboardData && e.clipboardData.getData('text')) || '', longueur);
      if (!code) return;
      e.preventDefault();
      input.value = code;
      input.setSelectionRange(longueur, longueur);
      input.dispatchEvent(new Event('input', { bubbles: true }));
    });
    ['focus', 'blur', 'keyup', 'click', 'select'].forEach((t) => input.addEventListener(t, rendre));
    document.addEventListener('selectionchange', () => { if (document.activeElement === input) rendre(); });
    rendre();
  });

  /* ------------------------------------------------------------ 3. minuteur de la zone */
  const racine = document.querySelector('[data-minuteur]');
  if (!racine || racine.dataset.minuteurInit !== undefined) return;
  racine.dataset.minuteurInit = '';
  const $ = (sel) => racine.querySelector(sel);
  const dialogue = $('[data-minuteur-dialogue]');
  const titre = $('[data-minuteur-titre]');
  const texte = $('[data-minuteur-texte]');
  const horloge = $('[data-minuteur-horloge]');
  const annonce = $('[data-minuteur-annonce]');
  const statut = $('[data-minuteur-statut]');
  const erreur = $('[data-minuteur-erreur]');
  const form = $('[data-minuteur-form]');
  const prolonger = $('[data-minuteur-prolonger]');
  const sortir = $('[data-minuteur-sortir]');
  const reconnecter = $('[data-minuteur-reconnecter]');
  if (!dialogue || typeof dialogue.showModal !== 'function') return;

  const urlEtat = racine.dataset.etat || '';
  const urlProlonger = racine.dataset.prolonger || '';
  const urlExpiree = racine.dataset.expiree || '';
  const avertir = Number(racine.dataset.avertir || 120) * 1000;
  const inactivite = Number(racine.dataset.inactivite || 900) * 1000;
  const CLE = 'kinzo-admin-zone';
  const SECRET = /pass|mot_de_passe|motdepasse|secret|token|jeton|csrf|code|iban|carte|card/i;

  let finInactivite = Date.now() + Number(racine.dataset.restant || 0) * 1000;
  let finAbsolue = Date.now() + Number(racine.dataset.absolu || 0) * 1000;
  let minuteurAvertir = null;
  let minuteurFin = null;
  let tic = null;
  let prochaineAnnonce = -1;
  let absolueVue = false;
  let termine = false;

  const fin = () => Math.min(finInactivite, finAbsolue);
  const reste = () => Math.max(0, Math.ceil((fin() - Date.now()) / 1000));
  const duree = (s) => {
    if (s < 60) return `${s} s`;
    const m = Math.floor(s / 60);
    const r = s % 60;
    return r ? `${m} min ${r} s` : `${m} min`;
  };
  const dire = (zone, message) => {
    if (!zone) return;
    zone.textContent = '';
    setTimeout(() => { zone.textContent = message; }, 60);
  };

  const canal = 'BroadcastChannel' in window ? new BroadcastChannel(CLE) : null;
  const diffuser = (message) => {
    const m = { ...message, n: Math.random() };
    if (canal) canal.postMessage(m);
    else try { localStorage.setItem(CLE, JSON.stringify(m)); } catch { /* stockage indisponible */ }
  };
  const recevoir = (m) => {
    if (!m || termine) return;
    if (m.type === 'prolonge') {
      finInactivite = Math.max(finInactivite, Number(m.finInactivite) || 0);
      finAbsolue = Number(m.finAbsolue) || finAbsolue;
      if (dialogue.open && fin() - Date.now() > avertir) fermer();
      planifier();
    } else if (m.type === 'expire') {
      expirer(false);
    }
  };
  if (canal) canal.addEventListener('message', (e) => recevoir(e.data));
  else window.addEventListener('storage', (e) => { if (e.key === CLE && e.newValue) try { recevoir(JSON.parse(e.newValue)); } catch { /* message illisible */ } });

  // Barre du haut : « Zone ouverte encore 13 min », arrondi à la minute supérieure.
  const resteHaut = document.querySelector('[data-zone-reste]');
  function majHaut() {
    if (!resteHaut) return;
    const s = reste();
    const m = Math.max(0, Math.ceil(s / 60));
    resteHaut.textContent = `${m} min`;
    resteHaut.setAttribute('datetime', `PT${m}M`);
  }
  setInterval(majHaut, 15000);

  function planifier() {
    majHaut();
    clearTimeout(minuteurAvertir);
    clearTimeout(minuteurFin);
    if (termine) return;
    const maintenant = Date.now();
    if (!dialogue.open && !(absolueVue && finAbsolue <= finInactivite)) {
      minuteurAvertir = setTimeout(verifierPuisAvertir, Math.max(0, fin() - avertir - maintenant));
    }
    minuteurFin = setTimeout(() => expirer(true), Math.max(0, fin() - maintenant));
  }
  function appliquer(restant, absolu, partager) {
    finInactivite = Date.now() + restant * 1000;
    finAbsolue = Date.now() + absolu * 1000;
    if (partager) diffuser({ type: 'prolonge', finInactivite, finAbsolue });
    planifier();
  }
  // Avant d'avertir, le serveur fait foi (un autre onglet a pu agir dans l'administration).
  async function verifierPuisAvertir() {
    if (urlEtat) {
      try {
        const r = await fetch(urlEtat, { headers: { Accept: 'application/json' }, credentials: 'same-origin', cache: 'no-store' });
        if (!r.ok) throw new Error(String(r.status));
        const d = await r.json();
        if (!d.connecte) { expirer(true); return; }
        finInactivite = Date.now() + d.restant * 1000;
        finAbsolue = Date.now() + d.avant_absolue * 1000;
        if (fin() - Date.now() > avertir + 1000) { planifier(); return; }
      } catch { /* réseau absent : l'échéance locale reste la référence */ }
    }
    ouvrir();
  }

  function afficherEtat(mode) {
    dialogue.dataset.etat = mode;
    erreur.hidden = true;
    if (mode === 'expiree') {
      titre.textContent = 'Administration fermée';
      texte.replaceChildren(document.createTextNode('L’administration s’est fermée. Ta saisie est gardée sur cet appareil : saisis le code pour reprendre là où tu en étais.'));
      horloge.textContent = '0:00';
      prolonger.hidden = true;
      if (sortir) sortir.hidden = true;
      reconnecter.hidden = false;
      return;
    }
    const fort = document.createElement('strong');
    fort.dataset.minuteurReste = '';
    fort.textContent = duree(reste());
    if (mode === 'absolue') {
      titre.textContent = 'L’administration se ferme bientôt';
      texte.replaceChildren('Elle atteint sa durée maximale dans ', fort, ' et ne peut pas être prolongée. Le code sera redemandé ensuite.');
      prolonger.textContent = 'J’ai compris';
    } else {
      titre.textContent = 'L’administration va se fermer';
      texte.replaceChildren('Elle se ferme dans ', fort, '. Sans action de ta part, le code sera redemandé ; ta saisie en cours sera gardée sur cet appareil.');
      prolonger.textContent = 'Rester';
    }
    prolonger.hidden = false;
    if (sortir) sortir.hidden = false;
    reconnecter.hidden = true;
  }
  function ouvrir() {
    if (termine) return;
    afficherEtat(finAbsolue <= finInactivite ? 'absolue' : 'avertissement');
    const r = reste();
    prochaineAnnonce = r > 30 ? Math.floor((r - 1) / 30) * 30 : (r > 10 ? 10 : -1);
    if (!dialogue.open) dialogue.showModal();
    prolonger.focus();
    battre();
    clearInterval(tic);
    tic = setInterval(battre, 1000);
  }
  function battre() {
    const r = reste();
    horloge.textContent = `${Math.floor(r / 60)}:${String(r % 60).padStart(2, '0')}`;
    const fort = texte.querySelector('[data-minuteur-reste]');
    if (fort) fort.textContent = duree(r);
    if (r <= 0) { expirer(true); return; }
    if (prochaineAnnonce > 0 && r <= prochaineAnnonce) {
      dire(annonce, `L’administration se ferme dans ${duree(r)}.`);
      prochaineAnnonce = prochaineAnnonce > 30 ? prochaineAnnonce - 30 : (prochaineAnnonce === 30 ? 10 : -1);
    }
  }
  function fermer() {
    clearInterval(tic);
    tic = null;
    if (dialogue.open) dialogue.close();
    planifier();
  }
  async function demanderProlongation() {
    try {
      const r = await fetch(urlProlonger, { method: 'POST', body: new FormData(form), headers: { Accept: 'application/json' }, credentials: 'same-origin' });
      const d = await r.json().catch(() => ({}));
      if (r.status === 401 || d.expiree) { expirer(true); return false; }
      if (!r.ok || !d.ok) throw new Error(String(r.status));
      appliquer(d.restant, d.avant_absolue, true);
      return true;
    } catch {
      erreur.textContent = 'Impossible de prolonger : connexion perdue. Vérifie le réseau puis réessaie.';
      erreur.hidden = false;
      return false;
    }
  }
  form.addEventListener('submit', async (e) => {
    if (e.submitter && e.submitter === sortir) return;
    e.preventDefault();
    if (dialogue.dataset.etat === 'absolue') { absolueVue = true; fermer(); return; }
    prolonger.disabled = true;
    const ok = await demanderProlongation();
    prolonger.disabled = false;
    if (ok) {
      fermer();
      dire(statut, `Administration prolongée : elle se fermera après ${duree(Math.round(inactivite / 1000))} sans action.`);
    }
  });
  // Échap : la personne est là, c'est une réponse.
  dialogue.addEventListener('cancel', (e) => {
    e.preventDefault();
    if (dialogue.dataset.etat === 'expiree') return;
    form.requestSubmit(prolonger);
  });

  const champsGardables = (f) => [...f.elements].filter((el) => el.name && !el.disabled && !el.name.startsWith('_') && !SECRET.test(el.name)
    && !['password', 'hidden', 'file', 'submit', 'button', 'reset'].includes(el.type));
  function garderBrouillons() {
    document.querySelectorAll('form[data-minuteur-brouillon][id]').forEach((f) => {
      const valeurs = champsGardables(f).map((el) => [el.name, el.type === 'checkbox' || el.type === 'radio' ? (el.checked ? el.value : null) : el.value]);
      if (valeurs.some(([, v]) => v)) {
        try { sessionStorage.setItem(`${CLE}:${location.pathname}:${f.id}`, JSON.stringify(valeurs)); } catch { /* stockage plein ou refusé */ }
      }
    });
  }
  function remettreBrouillons() {
    document.querySelectorAll('form[data-minuteur-brouillon][id]').forEach((f) => {
      const cle = `${CLE}:${location.pathname}:${f.id}`;
      let valeurs = null;
      try { valeurs = JSON.parse(sessionStorage.getItem(cle) || 'null'); sessionStorage.removeItem(cle); } catch { return; }
      if (!Array.isArray(valeurs)) return;
      const champs = champsGardables(f);
      valeurs.forEach(([nom, valeur], i) => {
        const el = champs.filter((c) => c.name === nom)[valeurs.slice(0, i).filter(([n]) => n === nom).length];
        if (!el) return;
        if (el.type === 'checkbox' || el.type === 'radio') el.checked = valeur !== null;
        else el.value = valeur;
      });
      const note = document.createElement('p');
      note.className = 'minuteur-restaure';
      note.setAttribute('role', 'status');
      note.textContent = 'Ta saisie d’avant la fermeture a été remise. Vérifie-la puis enregistre.';
      f.prepend(note);
    });
  }
  function expirer(partager) {
    if (termine) return;
    termine = true;
    clearTimeout(minuteurAvertir);
    clearTimeout(minuteurFin);
    clearInterval(tic);
    garderBrouillons();
    if (partager) diffuser({ type: 'expire' });
    afficherEtat('expiree');
    if (!dialogue.open) dialogue.showModal();
    reconnecter.focus();
    dire(annonce, 'Administration fermée. Redirection vers la page du code.');
    if (urlExpiree) setTimeout(() => window.location.assign(urlExpiree), 1500);
  }
  document.addEventListener('visibilitychange', () => {
    if (document.hidden || termine) return;
    if (fin() - Date.now() <= avertir) verifierPuisAvertir();
    else planifier();
  });

  remettreBrouillons();
  diffuser({ type: 'prolonge', finInactivite, finAbsolue });
  planifier();
})();
