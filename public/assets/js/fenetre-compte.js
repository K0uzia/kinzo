/* SPDX-License-Identifier: GPL-3.0-or-later */
/* Fenêtre du compte (visiteur) : tout lien vers la connexion, la création de compte ou le mot de passe oublié ouvre la
   fenêtre (dialog natif, showModal) sur la bonne vue, et ses formulaires partent sans quitter la fenêtre.
   Sorti de site.js : chargé par le gabarit seulement quand la fenêtre existe (un compte connecté ne le télécharge pas).
   Fermeture au fond, Tab qui boucle et croix : site.js (commun aux fenêtres). Sans JavaScript : liens vers les vraies pages. */
(() => {
  'use strict';
  const fc = document.querySelector('[data-compte-fenetre]');
  if (!fc || fc.dataset.compteInit !== undefined || typeof fc.showModal !== 'function') return;
  fc.dataset.compteInit = '';
  const modifie = (e) => e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey;
  let origine = null;
  // Retour du focus au lien qui a ouvert la fenêtre (natif dans les navigateurs récents, assuré ici pour les autres).
  fc.addEventListener('close', () => {
    if (origine && origine.isConnected) origine.focus();
    origine = null;
  });
  const vues = [...fc.querySelectorAll('[data-compte-vue]')];
  const parPage = new Map(vues.map((v) => [v.dataset.page, v]));
  // Liens vers la connexion, la création de compte ou le mot de passe oublié : ils ouvrent la fenêtre (aria-haspopup).
  document.querySelectorAll('a[href]').forEach((a) => {
    try {
      const u = new URL(a.href, location.href);
      if (u.origin === location.origin && parPage.has(u.pathname) && !fc.contains(a)) a.setAttribute('aria-haspopup', 'dialog');
    } catch (err) { /* adresse illisible : lien laissé tel quel */ }
  });
  const montrer = (vue, focaliser) => {
    vues.forEach((v) => { v.hidden = v !== vue; });
    fc.setAttribute('aria-labelledby', vue.getAttribute('aria-labelledby'));
    if (focaliser) {
      const premier = vue.querySelector('input:not([type="hidden"]):not([tabindex="-1"])');
      if (premier) premier.focus();
    }
  };
  // Tout lien vers la connexion, la création de compte ou le mot de passe oublié : la fenêtre, sur la bonne vue.
  document.addEventListener('click', (e) => {
    const lien = e.target.closest && e.target.closest('a[href]');
    if (!lien || modifie(e)) return;
    let adresse;
    try { adresse = new URL(lien.href, location.href); } catch (err) { return; }
    if (adresse.origin !== location.origin || !parPage.has(adresse.pathname)) return;
    e.preventDefault();
    if (!fc.open) { origine = lien; fc.showModal(); }
    poserGeste(adresse, lien);
    montrer(parPage.get(adresse.pathname), true);
  });
  // Geste demandé sur une fiche (?geste= du lien, App\Suivi\GesteAttente) : champ caché de la création de compte, titre
  // et phrase rendus par le serveur sur le lien (data-geste-titre, data-geste-annonce) ; un autre lien les efface.
  const inscription = fc.querySelector('[data-compte-vue="inscription"]');
  const poserGeste = (adresse, lien) => {
    if (!inscription || adresse.pathname !== inscription.dataset.page) return;
    const champ = inscription.querySelector('input[name="geste"]');
    const titre = inscription.querySelector('[data-compte-titre]');
    const annonce = inscription.querySelector('[data-compte-annonce]');
    const geste = adresse.searchParams.get('geste') || '';
    const avecGeste = geste !== '' && !!lien.dataset.gesteTitre;
    if (champ) champ.value = avecGeste ? geste : '';
    if (titre) titre.textContent = avecGeste ? lien.dataset.gesteTitre : titre.dataset.compteTitre;
    if (annonce) { annonce.textContent = avecGeste ? (lien.dataset.gesteAnnonce || '') : ''; annonce.hidden = !avecGeste || !annonce.textContent; }
  };

  // Envoi sans quitter la fenêtre : le formulaire part comme sans JavaScript (même adresse, mêmes champs) et suit la
  // redirection du serveur. Arrivée ailleurs que sur la page du formulaire (connexion réussie) : on y va. Retour sur
  // la page du formulaire (refus, « Regarde tes e-mails ») : ses messages et ses champs en erreur sont repris dans la
  // fenêtre. Réponse inattendue ou réseau coupé : envoi normal, la vraie page s'affiche.
  const nouveauMessage = (texte, erreur, id) => {
    const p = document.createElement('p');
    p.className = 'message mbr-message' + (erreur ? ' message--erreur' : '');
    p.setAttribute('role', erreur ? 'alert' : 'status');
    if (id) p.id = id;
    p.textContent = texte;
    return p;
  };
  const reprendre = (vue, form, doc) => {
    const carte = doc.querySelector('main .mbr-carte');
    const intro = vue.querySelector('.fenetre__intro');
    // Envoi accepté (inscription, mot de passe oublié) : la phrase de la page remplace le formulaire.
    if (carte && carte.getAttribute('role') === 'status') {
      const zone = document.createElement('div');
      zone.setAttribute('role', 'status');
      zone.tabIndex = -1;
      carte.querySelectorAll('.mbr-carte__titre, .mbr-carte__intro, .mbr-etapes li').forEach((el) => {
        const p = document.createElement('p');
        p.className = 'fenetre__intro';
        if (el.classList.contains('mbr-carte__titre')) p.append(Object.assign(document.createElement('strong'), { textContent: el.textContent.trim() }));
        else p.textContent = el.textContent.trim();
        zone.append(p);
      });
      if (intro) intro.remove();
      // Phrase du geste : la page du serveur la redit (« Regarde tes e-mails »), elle n'est pas doublée.
      vue.querySelectorAll('[data-compte-annonce]').forEach((el) => { el.hidden = true; });
      form.replaceWith(zone);
      zone.focus();
      return;
    }
    const idMsg = vue.dataset.compteVue + '-message';
    vue.querySelectorAll('.mbr-message, .champ-erreur').forEach((el) => el.remove());
    form.querySelectorAll('[aria-invalid]').forEach((el) => el.removeAttribute('aria-invalid'));
    form.querySelectorAll('[aria-describedby]').forEach((el) => {
      const reste = el.getAttribute('aria-describedby').split(' ').filter((i) => i && i !== idMsg && !i.endsWith('-erreur')).join(' ');
      if (reste) el.setAttribute('aria-describedby', reste); else el.removeAttribute('aria-describedby');
    });
    const messages = carte ? [...carte.querySelectorAll('.mbr-message')] : [];
    let premierMsg = null;
    messages.forEach((m) => {
      const erreur = m.classList.contains('message--erreur');
      const p = nouveauMessage(m.textContent.trim(), erreur, erreur && !premierMsg ? idMsg : '');
      if (erreur && !premierMsg) premierMsg = p;
      form.before(p);
    });
    let premierChamp = null;
    (carte ? [...carte.querySelectorAll('input[name][aria-invalid="true"]')] : []).forEach((source) => {
      const champ = form.querySelector('[name="' + CSS.escape(source.name) + '"]');
      if (!champ) return;
      champ.setAttribute('aria-invalid', 'true');
      const decrit = (champ.getAttribute('aria-describedby') || '').split(' ').filter(Boolean);
      const erreurSource = source.id ? carte.querySelector('#' + CSS.escape(source.id + '-erreur')) : null;
      if (erreurSource) {
        // Phrase d'erreur du champ : nœud de la page du site, rendu par le serveur sans script, copié avec son icône.
        const copie = document.importNode(erreurSource, true);
        copie.id = champ.id + '-erreur';
        // Même place que sur la page : juste avant le champ (ou son enveloppe, pour le mot de passe).
        const bloc = champ.closest('.champ') || champ.parentElement;
        let avant = champ;
        while (avant.parentElement && avant.parentElement !== bloc) avant = avant.parentElement;
        bloc.insertBefore(copie, avant);
        decrit.push(copie.id);
      } else if (premierMsg) {
        decrit.push(idMsg);
      }
      champ.setAttribute('aria-describedby', [...new Set(decrit)].join(' '));
      if (!premierChamp) premierChamp = champ;
    });
    form.querySelectorAll('input[type="password"]').forEach((c) => { c.value = ''; c.dispatchEvent(new Event('input', { bubbles: true })); });
    if (premierChamp) premierChamp.focus();
    else if (premierMsg) { premierMsg.tabIndex = -1; premierMsg.focus(); }
  };
  fc.addEventListener('submit', (e) => {
    const form = e.target;
    const vue = form.closest('[data-compte-vue]');
    if (!vue || !window.fetch || !window.DOMParser || form.dataset.envoi === 'normal') return;
    e.preventDefault();
    if (form.getAttribute('aria-busy') === 'true') return;
    const bouton = form.querySelector('[type="submit"]');
    form.setAttribute('aria-busy', 'true');
    if (bouton) bouton.disabled = true;
    const normal = () => { form.dataset.envoi = 'normal'; if (bouton) bouton.disabled = false; form.requestSubmit ? form.requestSubmit() : form.submit(); };
    fetch(form.action, { method: 'POST', body: new FormData(form), credentials: 'same-origin', redirect: 'follow', headers: { Accept: 'text/html' } })
      .then((r) => {
        const arrivee = new URL(r.url, location.href);
        if (!r.ok || arrivee.origin !== location.origin) { normal(); return null; }
        if (arrivee.pathname !== vue.dataset.page) { location.assign(arrivee.href); return null; }
        return r.text();
      })
      .then((html) => {
        if (html === null) return;
        // Exception à la règle sur l'analyse de HTML (web-code) : page du même site, rendue par le serveur, analysée
        // sans exécuter de script ; seuls des textes et la phrase d'erreur d'un champ en sont repris.
        reprendre(vue, form, new DOMParser().parseFromString(html, 'text/html'));
        form.removeAttribute('aria-busy');
        if (bouton) bouton.disabled = false;
      })
      .catch(normal);
  });
})();
