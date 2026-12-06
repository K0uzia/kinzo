/* SPDX-License-Identifier: GPL-3.0-or-later */
/* Suivi sans rechargement (amélioration progressive, brique composants/envoi-sans-rechargement adaptée) :
   chaque form[data-suivi] reste un vrai POST ; avec JavaScript il part par fetch (Accept: application/json).
   - Coche d'un épisode ou d'un film : la page se met à jour (textes seulement, jamais de HTML) ; la phrase
     « S01 É03 coché. » et « Annuler » se posent juste après le bouton utilisé, sans délai, jusqu'à l'action suivante
     (aucune bulle flottante). Le focus reste sur le bouton ; la phrase est lue par la région polie [data-suivi-annonce].
   - Autres actions (saison, série, statut, note) : la page se recharge, le serveur pose « Annuler » au même endroit.
   - « Tu l'as revu ? » et « Tout cocher… ? » : fenêtre dialog native ; Non par défaut, focus rendu au bouton.
   - Réponse illisible (coupure, page d'erreur) : envoi classique du même formulaire, même clé (aucun double effet).
   Délégation sur le document, un seul écouteur ; un second clic pendant l'envoi est ignoré. */
(() => {
  'use strict';
  if (!window.fetch || !window.FormData || !window.CSS || !CSS.escape) return;
  if (document.documentElement.dataset.suiviPret) return;
  document.documentElement.dataset.suiviPret = '1';

  const nouvelleCle = () => {
    const octets = new Uint8Array(16);
    crypto.getRandomValues(octets);
    return Array.from(octets, (o) => o.toString(16).padStart(2, '0')).join('');
  };
  const tous = (selecteur) => document.querySelectorAll(selecteur);
  const attribut = (nom, valeur) => `[${nom}="${CSS.escape(valeur)}"]`;

  function texte(oeuvre, champ, valeur) {
    if (valeur === undefined || valeur === null) return;
    tous(`[data-suivi-champ="${champ}"]${attribut('data-suivi-oeuvre', oeuvre)}`).forEach((el) => { el.textContent = String(valeur); });
  }

  /** Page mise à jour après une coche, depuis l'état renvoyé par le serveur. */
  function appliquer(etat) {
    const oeuvre = etat.oeuvre;
    if (typeof etat.libelle === 'string') tous(attribut('data-suivi-libelle', oeuvre)).forEach((el) => { el.textContent = etat.libelle; });
    if (typeof etat.vus === 'number') {
      texte(oeuvre, 'vus', etat.vus);
      texte(oeuvre, 'total', etat.total);
      texte(oeuvre, 'reste', etat.reste);
      tous(attribut('data-suivi-barre', oeuvre)).forEach((r) => r.setAttribute('width', String(etat.part)));
    }
    const liste = document.querySelector(attribut('data-suivi-episodes', oeuvre));
    if (liste && etat.coche) {
      const li = liste.querySelector(attribut('data-episode', etat.coche));
      if (li) {
        li.classList.add('episode--vu');
        li.classList.remove('episode--suivant');
        const caseVu = li.querySelector('.case');
        if (caseVu) {
          caseVu.classList.add('case--faite');
          caseVu.setAttribute('aria-label', `Épisode ${etat.coche.split(':')[1]} vu. Le marquer revu`);
        }
        const cache = li.querySelector('details.episode__cache');
        if (cache) cache.open = true;
      }
    }
    const s = etat.suivant;
    if (!s) return;
    texte(oeuvre, 'code', s.code);
    texte(oeuvre, 'titre', s.titre);
    texte(oeuvre, 'duree', s.duree);
    texte(oeuvre, 'nom', s.nom);
    tous('form[data-suivi-suivant]').forEach((f) => {
      if (!f.elements.id || `serie:${f.elements.id.value}` !== oeuvre) return;
      f.elements.saison.value = String(s.saison);
      f.elements.episode.value = String(s.episode);
    });
    if (liste) {
      const prochain = liste.querySelector(attribut('data-episode', s.cle));
      if (prochain) prochain.classList.add('episode--suivant');
    }
  }

  /** Phrase lue par les lecteurs d'écran (région polie, texte masqué) : vidée puis remplie pour être relue. */
  function annoncer(message) {
    const region = document.querySelector('[data-suivi-annonce]');
    if (!region) return;
    region.textContent = '';
    window.setTimeout(() => { region.textContent = message; }, 50);
  }

  /** Retire la phrase du geste précédent (action suivante sur la page). */
  function oublierGestes() {
    tous('[data-geste]').forEach((el) => el.remove());
  }

  /** Phrase du geste et « Annuler » posés juste après le formulaire utilisé : vrai formulaire POST (rechargement). */
  function poserGeste(form, message, annuler, jetonCsrf) {
    oublierGestes();
    const bloc = document.createElement(annuler ? 'form' : 'p');
    bloc.className = annuler ? 'geste' : 'geste geste--erreur';
    bloc.dataset.geste = '';
    const phrase = document.createElement('span');
    phrase.className = 'geste__texte';
    phrase.id = 'geste-texte';
    phrase.textContent = message;
    bloc.append(phrase);
    if (annuler) {
      bloc.method = 'post';
      bloc.action = annuler.url;
      const caches = { _csrf: jetonCsrf, token: annuler.token, back: annuler.back, cible: annuler.cible || '' };
      Object.keys(caches).forEach((nom) => {
        const champ = document.createElement('input');
        champ.type = 'hidden';
        champ.name = nom;
        champ.value = caches[nom];
        bloc.append(champ);
      });
      const bouton = document.createElement('button');
      bouton.type = 'submit';
      bouton.className = 'geste__annuler';
      bouton.setAttribute('aria-describedby', 'geste-texte');
      bouton.textContent = 'Annuler';
      bloc.append(' ', bouton);
    }
    form.after(bloc);
    annoncer(message);
  }

  /** Question en fenêtre native ; résout true sur « Oui ». Sans dialog : null (le serveur posera la question). */
  function demander(question, detail, oui) {
    if (typeof HTMLDialogElement !== 'function') return Promise.resolve(null);
    const declencheur = document.activeElement;
    return new Promise((resoudre) => {
      const fenetre = document.createElement('dialog');
      fenetre.className = 'suivi-dialogue';
      const id = `suivi-q-${Date.now()}`;
      fenetre.setAttribute('aria-labelledby', id);
      const titre = document.createElement('h2');
      titre.id = id;
      titre.textContent = question;
      fenetre.append(titre);
      if (detail) {
        const p = document.createElement('p');
        p.textContent = detail;
        fenetre.append(p);
      }
      const actions = document.createElement('form');
      actions.method = 'dialog';
      actions.className = 'suivi-dialogue__actions';
      const non = document.createElement('button');
      non.className = 'bouton-secondaire';
      non.value = 'non';
      non.textContent = 'Non, annuler';
      non.autofocus = true;
      const btnOui = document.createElement('button');
      btnOui.className = 'bouton';
      btnOui.value = 'oui';
      btnOui.textContent = oui;
      actions.append(non, btnOui);
      fenetre.append(actions);
      // Tab boucle entre les deux boutons, comme dans les fenêtres de recherche et du compte (site.js).
      fenetre.addEventListener('keydown', (e) => {
        if (e.key !== 'Tab') return;
        const [premier, dernier] = e.shiftKey ? [btnOui, non] : [non, btnOui];
        if (document.activeElement === dernier) { e.preventDefault(); premier.focus(); }
      });
      fenetre.addEventListener('close', () => {
        resoudre(fenetre.returnValue === 'oui');
        fenetre.remove();
        if (declencheur && declencheur.isConnected) declencheur.focus();
      });
      document.body.append(fenetre);
      fenetre.showModal();
    });
  }

  async function envoyer(form, revu) {
    if (form.dataset.suiviEnvoi) return;
    form.dataset.suiviEnvoi = '1';
    form.setAttribute('aria-busy', 'true');
    form.elements.cle.value = nouvelleCle();
    const donnees = new FormData(form);
    if (revu) donnees.set('revu', '1');
    let reponse = null;
    try {
      const r = await fetch(form.action, { method: 'POST', body: donnees, headers: { Accept: 'application/json' }, credentials: 'same-origin' });
      reponse = (r.headers.get('Content-Type') || '').includes('application/json') ? await r.json() : null;
    } catch (erreur) {
      reponse = null;
    }
    delete form.dataset.suiviEnvoi;
    form.removeAttribute('aria-busy');
    if (!reponse) {
      // Repli : envoi classique, même clé ; si le premier envoi est passé, le serveur ne refait rien.
      if (revu) {
        const champ = document.createElement('input');
        champ.type = 'hidden';
        champ.name = 'revu';
        champ.value = '1';
        form.append(champ);
      }
      form.submit();
      return;
    }
    if (reponse.confirmer) {
      const ok = await demander(reponse.confirmer.question, reponse.confirmer.texte, reponse.confirmer.bouton);
      if (ok === null) { form.submit(); return; }
      if (ok) envoyer(form, true);
      return;
    }
    if (!reponse.ok) {
      poserGeste(form, reponse.message || 'Ça n\'a pas marché. Recharge la page.', null, '');
      return;
    }
    if (reponse.recharger || !reponse.etat) {
      window.location.reload();
      return;
    }
    appliquer(reponse.etat);
    poserGeste(form, reponse.message, reponse.annuler, form.elements._csrf ? form.elements._csrf.value : '');
  }

  document.addEventListener('submit', async (e) => {
    const form = e.target instanceof HTMLFormElement && e.target.matches('form[data-suivi]') ? e.target : null;
    if (!form) return;
    e.preventDefault();
    if (form.dataset.suiviEnvoi) return;
    oublierGestes();
    const question = form.dataset.suiviConfirmer;
    if (question) {
      const ok = await demander(question, 'Tous les épisodes pas encore cochés le seront. Tu pourras annuler.', 'Oui, tout cocher');
      if (ok === false) return;
    }
    envoyer(form, false);
  });
})();
