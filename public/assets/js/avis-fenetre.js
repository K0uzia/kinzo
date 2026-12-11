/* SPDX-License-Identifier: GPL-3.0-or-later */
/* Formulaires de contexte en fenêtre (décision du 2026-12-08, amélioration progressive ; templates/partials/fenetre-formulaire.php).
   Un volet replié [data-fenetre-titre] (avis : écrire, modifier, supprimer, signaler ; liste perso et défi : créer,
   modifier, supprimer, signaler, ajouter des titres ; fiche : ajouter à une liste perso) s'ouvre dans la fenêtre, par
   son résumé ou par un lien [data-fenetre-volet="<id du volet>"] : son contenu y est déplacé (mêmes nœuds), le focus va
   au premier champ, et il revient dans le volet à la fermeture (croix, fond, Échap), le focus au bouton qui l'a ouvert.
   Envoi : le formulaire part comme sans JavaScript et suit la redirection. Refus (champ en erreur, message d'erreur) :
   formulaire et message rendus par le serveur repris dans la fenêtre, sans changer de page. Réussite : fenêtre fermée,
   zones de la page relues (zones.js), la confirmation reçoit le focus ; arrivée sur une autre page (liste créée ou
   supprimée) : on y va. Volet [data-fenetre-reste] (ajouter des titres) : la fenêtre reste ouverte, la recherche (GET)
   et chaque ajout s'y relisent, la page derrière est mise à jour. Sans fenêtre native ou sans fetch : volets dépliés
   dans la page, envoi classique.
   Module chargé par site.js à la première ouverture (import dynamique, poids de la page) : ouvrirVolet() ouvre ce
   premier volet, l'écouteur de clic ci-dessous prend les suivants. */
export const ouvrirVolet = (() => {
  'use strict';
  const fen = document.querySelector('[data-avis-fenetre]');
  if (!fen || fen.dataset.init !== undefined || typeof fen.showModal !== 'function' || !window.fetch || !window.DOMParser || !window.CSS || !CSS.escape) return null;
  fen.dataset.init = '';
  const titre = fen.querySelector('.fenetre__titre');
  const contenu = fen.querySelector('[data-avis-fenetre-contenu]');
  const annonce = fen.querySelector('[data-avis-fenetre-annonce]');
  const IGNORES = ['_csrf', 'retour'];
  let volet = null;
  let origine = null;

  const rendre = () => {
    if (volet) { volet.append(...contenu.childNodes); volet.open = false; }
    volet = null;
  };
  // Fondu de sortie : le contenu repart tout de suite dans son volet (zones.js et l'envoi l'y retrouvent), une copie
  // inerte, sans identifiants, tient la fenêtre pendant le fondu et part à sa fin (transitionend, repli par minuteur) ;
  // sans fondu (mouvement réduit, transition nulle), aucune copie.
  const copieSortie = () => {
    const duree = parseFloat(getComputedStyle(fen).transitionDuration) || 0;
    if (!(duree > 0) || !contenu.firstChild) return null;
    const copie = document.createElement('div');
    copie.inert = true;
    copie.setAttribute('aria-hidden', 'true');
    copie.style.display = 'contents';
    copie.append(...[...contenu.childNodes].map((n) => n.cloneNode(true)));
    copie.querySelectorAll('[id]').forEach((el) => el.removeAttribute('id'));
    let minuteur = 0;
    const fin = (e) => {
      if (e && (e.target !== fen || e.propertyName !== 'opacity')) return;
      clearTimeout(minuteur);
      fen.removeEventListener('transitionend', fin);
      copie.remove();
    };
    fen.addEventListener('transitionend', fin);
    minuteur = setTimeout(fin, duree * 1000 + 150);
    return copie;
  };
  fen.addEventListener('close', () => {
    // Déclencheur remplacé pendant que la fenêtre était ouverte (zone relue) : le résumé du volet relu le remplace.
    const repli = volet && volet.isConnected ? volet.querySelector(':scope > summary') : null;
    const copie = copieSortie();
    rendre();
    if (copie) contenu.append(copie);
    const cible = origine && origine.isConnected ? origine : repli;
    if (cible) cible.focus();
    origine = null;
  });
  const annoncer = (texte) => {
    if (!annonce) return;
    annonce.textContent = '';
    setTimeout(() => { annonce.textContent = texte; }, 50);
  };

  const ouvrir = (v, declencheur) => {
    volet = v;
    origine = declencheur;
    titre.textContent = v.dataset.fenetreTitre;
    const resume = v.querySelector(':scope > summary');
    // Copie d'un fondu de sortie pas encore fini : remplacée par le vrai contenu.
    contenu.replaceChildren(...[...v.childNodes].filter((n) => n !== resume));
    fen.showModal();
    // Premier champ visible : un champ masqué (identifiant pour le gestionnaire de mots de passe, input hidden) ne
    // prend pas le focus, qui tomberait sinon sur « Fermer ».
    const premier = [...contenu.querySelectorAll('textarea, input:not([type="hidden"]), select')]
      .find((c) => !c.disabled && c.getClientRects().length > 0);
    if (premier) premier.focus();
  };
  // Volet replié, ou lien qui le nomme : la fenêtre au lieu du dépliement (un volet déjà ouvert, après une erreur sans
  // JavaScript, reste dans la page).
  document.addEventListener('click', (e) => {
    if (!(e.target instanceof Element) || fen.open) return;
    const resume = e.target.closest('details[data-fenetre-titre]:not([open]) > summary');
    const lien = resume ? null : e.target.closest('a[data-fenetre-volet]');
    const v = resume ? resume.parentElement : lien && document.getElementById(lien.dataset.fenetreVolet);
    if (!v || !v.matches('details[data-fenetre-titre]:not([open])')) return;
    e.preventDefault();
    ouvrir(v, resume || lien);
  });

  /** Contenu de la fenêtre remplacé par celui d'un volet : relu (autre document, copié) ou de la page (déplacé). */
  const recharger = (source) => {
    const resume = source.querySelector(':scope > summary');
    const noeuds = [...source.childNodes].filter((n) => n !== resume).map((n) => (n.ownerDocument === document ? n : document.importNode(n, true)));
    noeuds.forEach((n) => {
      if (!(n instanceof Element)) return;
      n.querySelectorAll('script, noscript').forEach((el) => el.remove());
      n.querySelectorAll('[autofocus]').forEach((el) => el.removeAttribute('autofocus'));
      n.querySelectorAll('template[data-approche]').forEach((t) => t.replaceWith(t.content.cloneNode(true)));
    });
    contenu.replaceChildren(...noeuds);
  };
  /** Phrase lue après une relecture dans la fenêtre : message du serveur, sinon nombre de résultats. */
  const phrase = () => {
    const m = contenu.querySelector('.message, [role="status"]');
    if (m) return m.textContent.trim();
    const n = contenu.querySelectorAll('li').length;
    return n ? `${n} ${n > 1 ? 'résultats' : 'résultat'}.` : '';
  };

  /** Clé d'un formulaire : adresse et champs cachés stables, pour retrouver son équivalent dans la page relue. */
  const cle = (form) => [form.getAttribute('action'), ...[...form.querySelectorAll('input[type="hidden"]')]
    .filter((c) => !IGNORES.includes(c.name)).map((c) => `${c.name}=${c.value}`)].join('&');

  /** Refus : formulaire rendu par le serveur (saisie, champ en erreur) et messages d'erreur de son bloc. true si refus. */
  const refus = (form, doc) => {
    const neuf = [...doc.querySelectorAll('form')].find((f) => cle(f) === cle(form));
    const bloc = neuf && neuf.closest('.signaler, .avis-moi, [data-fenetre-bloc]');
    const erreurs = bloc ? [...bloc.querySelectorAll('.message--erreur')].filter((m) => !neuf.contains(m)) : [];
    if (!neuf || (!neuf.querySelector('[aria-invalid="true"], .message--erreur') && erreurs.length === 0)) return false;
    contenu.querySelectorAll('[data-avis-fenetre-erreur]').forEach((m) => m.remove());
    // Exception à la règle sur l'analyse de HTML (web-code) : page du même site, rendue par le serveur, analysée sans
    // exécuter de script ; seuls ce formulaire et ses messages d'erreur sont repris.
    const copie = document.importNode(neuf, true);
    copie.querySelectorAll('[autofocus]').forEach((el) => el.removeAttribute('autofocus'));
    form.replaceWith(copie);
    erreurs.forEach((m) => {
      const p = document.importNode(m, true);
      p.removeAttribute('autofocus');
      p.dataset.avisFenetreErreur = '';
      copie.before(p);
    });
    const cible = copie.querySelector('[aria-invalid="true"]') || copie.querySelector('.message--erreur') || contenu.querySelector('[data-avis-fenetre-erreur]');
    if (cible) { if (!cible.matches('input, textarea, select')) cible.tabIndex = -1; cible.focus(); }
    return true;
  };

  // Recherche (GET) d'un volet qui reste ouvert : la page de résultats relue, son volet repris dans la fenêtre.
  const chercher = (form) => {
    const adresse = new URL(form.getAttribute('action') || location.href, location.href);
    adresse.search = new URLSearchParams(new FormData(form)).toString();
    adresse.hash = '';
    const id = volet && volet.id;
    form.setAttribute('aria-busy', 'true');
    fetch(adresse.href, { credentials: 'same-origin', headers: { Accept: 'text/html' } })
      .then((r) => {
        if (!r.ok || new URL(r.url, location.href).pathname !== location.pathname) throw new Error(String(r.status));
        return r.text();
      })
      .then((html) => {
        // Exception à la règle sur l'analyse de HTML (web-code) : page du même site, analysée sans exécuter de script ;
        // seul le volet de la fenêtre est repris. lint-ok : page du même site.
        const neuf = id ? new DOMParser().parseFromString(html, 'text/html').getElementById(id) : null;
        if (!neuf) throw new Error('volet');
        recharger(neuf);
        const champ = contenu.querySelector('input[type="search"]');
        if (champ) champ.focus();
        annoncer(phrase());
      })
      .catch(() => { form.removeAttribute('aria-busy'); form.dataset.envoi = 'normal'; form.submit(); });
  };

  fen.addEventListener('submit', (e) => {
    const form = e.target;
    if (!(form instanceof HTMLFormElement) || form.dataset.envoi === 'normal') return;
    e.preventDefault();
    if (form.getAttribute('aria-busy') === 'true') return;
    if (form.method !== 'post') { chercher(form); return; }
    form.setAttribute('aria-busy', 'true');
    let corps;
    try { corps = new FormData(form, e.submitter || null); } catch (x) { corps = new FormData(form); }
    const normal = () => { form.removeAttribute('aria-busy'); form.dataset.envoi = 'normal'; form.submit(); };
    const reste = volet && volet.id && volet.hasAttribute('data-fenetre-reste') ? volet.id : null;
    fetch(form.action, { method: 'POST', body: corps, credentials: 'same-origin', headers: { Accept: 'text/html' } })
      .then((r) => {
        const arrivee = new URL(r.url, location.href);
        if (!r.ok || arrivee.origin !== location.origin) throw new Error(String(r.status));
        if (arrivee.pathname !== location.pathname) { location.assign(arrivee.href); return null; }
        return r.text();
      })
      .then((html) => {
        if (html === null) return null;
        // Exception à la règle sur l'analyse de HTML (web-code) : page du même site (après la redirection), analysée
        // sans exécuter de script. lint-ok : page du même site.
        const doc = new DOMParser().parseFromString(html, 'text/html');
        form.removeAttribute('aria-busy');
        if (refus(form, doc)) return null;
        if (!window.kinzoZones) { location.assign(location.href); return null; }
        if (reste) {
          // La fenêtre reste ouverte : zones de la page relues derrière elle (défilement gardé), puis le volet relu
          // repris dans la fenêtre ; la phrase du serveur (« Ajouté à la liste ») reçoit le focus.
          const defileurs = [document.scrollingElement, document.querySelector('.defile')].filter(Boolean).map((el) => [el, el.scrollTop]);
          return window.kinzoZones.rafraichir({ form }, doc).then((fait) => {
            defileurs.forEach(([el, y]) => { el.scrollTop = y; });
            const neuf = document.getElementById(reste);
            if (!fait || !neuf) { fen.close(); location.assign(location.href); return; }
            volet = neuf;
            recharger(neuf);
            const message = contenu.querySelector('.message');
            const cible = message || contenu.querySelector('input[type="search"]');
            if (message) message.tabIndex = -1;
            if (cible) cible.focus();
            annoncer(phrase());
          });
        }
        const avant = new Set([...document.querySelectorAll('[data-zone] .message')].map((m) => m.textContent));
        fen.close();
        return window.kinzoZones.rafraichir({ form }, doc).then((fait) => {
          if (!fait) { location.assign(location.href); return; }
          const message = [...document.querySelectorAll('[data-zone] .message')].find((m) => !avant.has(m.textContent));
          if (message) { message.tabIndex = -1; message.focus({ preventScroll: true }); message.scrollIntoView({ block: 'nearest' }); }
        });
      })
      .catch(normal);
  });
  return ouvrir;
})();
