/* SPDX-License-Identifier: GPL-3.0-or-later */
/* Formulaires d'avis en fenêtre (décision du 2026-12-08, amélioration progressive ; templates/avis/fenetre.php).
   Un volet replié [data-fenetre-titre] (écrire, modifier ou supprimer son avis, signaler un avis public) s'ouvre dans la
   fenêtre : son contenu y est déplacé (mêmes nœuds), le focus va au premier champ, et il revient dans le volet à la
   fermeture (croix, fond, Échap), le focus au bouton qui l'a ouvert. Envoi : le formulaire part comme sans JavaScript
   et suit la redirection. Refus (champ en erreur, message d'erreur) : formulaire et message rendus par le serveur
   repris dans la fenêtre, sans changer de page. Réussite : fenêtre fermée, zones de la page relues (zones.js), la
   confirmation reçoit le focus. Sans fenêtre native ou sans fetch : volets dépliés dans la page, envoi classique. */
(() => {
  'use strict';
  const fen = document.querySelector('[data-avis-fenetre]');
  if (!fen || fen.dataset.init !== undefined || typeof fen.showModal !== 'function' || !window.fetch || !window.DOMParser || !window.CSS || !CSS.escape) return;
  fen.dataset.init = '';
  const titre = fen.querySelector('.fenetre__titre');
  const contenu = fen.querySelector('[data-avis-fenetre-contenu]');
  const IGNORES = ['_csrf', 'retour'];
  let volet = null;
  let origine = null;

  const rendre = () => {
    if (volet) volet.append(...contenu.childNodes);
    volet = null;
  };
  fen.addEventListener('close', () => {
    rendre();
    if (origine && origine.isConnected) origine.focus();
    origine = null;
  });

  // Volet replié : la fenêtre au lieu du dépliement (un volet déjà ouvert, après une erreur sans JavaScript, reste dans la page).
  document.addEventListener('click', (e) => {
    const resume = e.target instanceof Element && e.target.closest('details[data-fenetre-titre]:not([open]) > summary');
    if (!resume || fen.open) return;
    e.preventDefault();
    volet = resume.parentElement;
    origine = resume;
    titre.textContent = volet.dataset.fenetreTitre;
    contenu.append(...[...volet.childNodes].filter((n) => n !== resume));
    fen.showModal();
    const premier = contenu.querySelector('textarea, input:not([type="hidden"]), select');
    if (premier) premier.focus();
  });

  /** Clé d'un formulaire : adresse et champs cachés stables, pour retrouver son équivalent dans la page relue. */
  const cle = (form) => [form.getAttribute('action'), ...[...form.querySelectorAll('input[type="hidden"]')]
    .filter((c) => !IGNORES.includes(c.name)).map((c) => `${c.name}=${c.value}`)].join('&');

  /** Refus : formulaire rendu par le serveur (saisie, champ en erreur) et messages d'erreur de son bloc. true si refus. */
  const refus = (form, doc) => {
    const neuf = [...doc.querySelectorAll('form')].find((f) => cle(f) === cle(form));
    const bloc = neuf && neuf.closest('.signaler, .avis-moi');
    const erreurs = bloc ? [...bloc.querySelectorAll('.message--erreur')].filter((m) => !neuf.contains(m)) : [];
    if (!neuf || (!neuf.querySelector('[aria-invalid="true"]') && erreurs.length === 0)) return false;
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
    const cible = copie.querySelector('[aria-invalid="true"]') || contenu.querySelector('[data-avis-fenetre-erreur]');
    if (cible) { if (!cible.matches('input, textarea, select')) cible.tabIndex = -1; cible.focus(); }
    return true;
  };

  fen.addEventListener('submit', (e) => {
    const form = e.target;
    if (!(form instanceof HTMLFormElement) || form.dataset.envoi === 'normal') return;
    e.preventDefault();
    if (form.getAttribute('aria-busy') === 'true') return;
    form.setAttribute('aria-busy', 'true');
    let corps;
    try { corps = new FormData(form, e.submitter || null); } catch (x) { corps = new FormData(form); }
    const normal = () => { form.removeAttribute('aria-busy'); form.dataset.envoi = 'normal'; form.submit(); };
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
        const avant = new Set([...document.querySelectorAll('[data-zone] .message')].map((m) => m.textContent));
        fen.close();
        if (!window.kinzoZones) { location.assign(location.href); return null; }
        return window.kinzoZones.rafraichir({ form }, doc).then((fait) => {
          if (!fait) { location.assign(location.href); return; }
          const message = [...document.querySelectorAll('[data-zone] .message')].find((m) => !avant.has(m.textContent));
          if (message) { message.tabIndex = -1; message.focus({ preventScroll: true }); message.scrollIntoView({ block: 'nearest' }); }
        });
      })
      .catch(normal);
  });
})();
