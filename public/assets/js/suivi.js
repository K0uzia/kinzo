/* SPDX-License-Identifier: GPL-3.0-or-later */
/* Suivi sans rechargement (brique envoi-sans-rechargement) : chaque form[data-suivi] reste un vrai POST, envoyé par
   fetch avec JavaScript. Coche : textes mis à jour tout de suite (jamais de HTML), « Annuler » posé après le bouton
   utilisé, sans délai ; puis, sur une page à zones (zones.js), les blocs qui dépendent du nouvel état sont relus au
   serveur (fiches) ou seulement quand le JSON ne suffit pas (accueil, Ma liste). Autres actions : zones relues, sinon
   rechargement. Réponse illisible : envoi classique, même clé (aucun double effet). */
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
  /** Formulaires de suivi d'une œuvre (« film:27205 », « serie:1399 »), lus dans leurs champs cachés. */
  const formsDe = (selecteur, oeuvre) => [...tous(selecteur)].filter((f) => f.elements.id
    && `${f.elements.media ? f.elements.media.value : 'serie'}:${f.elements.id.value}` === oeuvre);

  function texte(oeuvre, champ, valeur) {
    if (valeur === undefined || valeur === null) return;
    tous(`[data-suivi-champ="${champ}"]${attribut('data-suivi-oeuvre', oeuvre)}`).forEach((el) => {
      const avant = el.textContent;
      el.textContent = String(valeur);
      // Épisodes vus : le compteur compte jusqu'à sa nouvelle valeur (site.js).
      if (champ === 'vus' && window.kinzoCompte) window.kinzoCompte(el, avant);
    });
  }

  /** Page mise à jour après une coche, depuis l'état renvoyé par le serveur ; false si le JSON ne suffit pas.
      relire : la zone sera relue (le titre caché de l'épisode coché n'est pas ouvert en attendant). */
  function appliquer(etat, relire) {
    const oeuvre = etat.oeuvre;
    let complet = true;
    const sem = etat.semaine;
    if (sem) {
      const champs = tous('[data-suivi-semaine]');
      champs.forEach((el) => { if (typeof sem[el.dataset.suiviSemaine] === 'string') el.textContent = sem[el.dataset.suiviSemaine]; });
      if (!champs.length && sem.actif && document.querySelector('[data-zone="semaine"]')) complet = false;
    }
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
        if (!li.classList.contains('episode--vu')) saisonCochee(oeuvre, etat.coche, li);
        li.classList.add('episode--vu');
        li.classList.remove('episode--avenir');
        li.classList.remove('episode--suivant');
        const caseVu = li.querySelector('.case');
        if (caseVu) {
          caseVu.classList.add('case--faite');
          caseVu.setAttribute('aria-label', `Épisode ${etat.coche.split(':')[1]} vu. Le revoir ou le décocher`);
        }
        const cache = li.querySelector('details.episode__cache');
        if (cache && !relire) cache.open = true;
      }
    }
    const s = etat.suivant;
    // Série finie : sa carte et son bouton « Vu » changent de forme, la page doit être relue.
    if (!s) return complet && !formsDe('form[data-suivi-suivant]', oeuvre).length;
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
      liste.querySelectorAll('.episode--suivant').forEach((el) => el.classList.remove('episode--suivant'));
      const prochain = liste.querySelector(attribut('data-episode', s.cle));
      if (prochain) prochain.classList.add('episode--suivant');
    }
    return complet;
  }

  /** « 3 h 05 », « 45 min » (comme App\Oeuvres\Format::duree), espaces insécables. */
  function duree(minutes) {
    if (minutes < 60) return `${minutes} min`;
    const reste = minutes % 60;
    return `${Math.floor(minutes / 60)} h${reste ? ` ${String(reste).padStart(2, '0')}` : ''}`;
  }

  /** Progression de la saison après la coche d'un épisode pas encore vu : un de plus, son temps en moins. */
  function saisonCochee(oeuvre, coche, li) {
    const cle = `${oeuvre}:${coche.split(':')[0]}`;
    let vus = null;
    tous(attribut('data-saison-vus', cle)).forEach((el) => {
      vus = (parseInt(el.textContent, 10) || 0) + 1;
      el.textContent = String(vus);
      if (window.kinzoCompte) window.kinzoCompte(el, vus - 1);
    });
    if (vus === null) return;
    tous(attribut('data-saison-barre', cle)).forEach((r) => {
      const total = parseInt(r.dataset.total, 10) || 0;
      if (total > 0) r.setAttribute('width', String(Math.min(100, Math.round((100 * vus) / total))));
    });
    tous(attribut('data-saison-reste', cle)).forEach((el) => {
      const minutes = Math.max(0, (parseInt(el.dataset.minutes, 10) || 0) - (parseInt(li.dataset.duree, 10) || 0));
      el.dataset.minutes = String(minutes);
      el.textContent = minutes > 0 ? ` · reste ${duree(minutes)}` : '';
    });
  }

  /** Phrase lue par les lecteurs d'écran (région polie, texte masqué) : vidée puis remplie pour être relue. */
  function annoncer(message) {
    const region = document.querySelector('[data-suivi-annonce]');
    if (!region) return;
    region.textContent = '';
    window.setTimeout(() => { region.textContent = message; }, 50);
  }

  /** Hauteur à l'écran d'un bouton dans la mise en page, sans ses propres transformations (appui, rebond, survol). */
  function hautDe(el) {
    const r = el.getBoundingClientRect();
    const s = getComputedStyle(el);
    const ty = (s.transform && s.transform !== 'none' && window.DOMMatrixReadOnly ? new DOMMatrixReadOnly(s.transform).f : 0)
      + (s.translate && s.translate !== 'none' ? parseFloat(s.translate.split(' ')[1] || '0') || 0 : 0);
    return r.top - ty + (r.height - (el.offsetHeight || r.height)) / 2;
  }

  /** Conteneur qui défile autour de l'élément (la page, ou .defile sur téléphone). */
  function defileur(el) {
    for (let p = el.parentElement; p && p !== document.body; p = p.parentElement) {
      const o = getComputedStyle(p).overflowY;
      if ((o === 'auto' || o === 'scroll') && p.scrollHeight > p.clientHeight) return p;
    }
    return document.scrollingElement || document.documentElement;
  }

  /**
   * Phrase posée, « Dans Ma liste » montré : la page défile de l'écart pour que l'élément (bouton utilisé, ou celui qui
   * le remplace) reste à la hauteur mesurée avant l'envoi, même dans un bloc calé en bas (haut de l'accueil).
   */
  function garder(el, haut) {
    if (!el || typeof haut !== 'number' || !el.getClientRects().length) return;
    const ecart = hautDe(el) - haut;
    if (Math.abs(ecart) < 0.5) return;
    const boite = defileur(el);
    boite.scrollTo({ top: boite.scrollTop + Math.round(ecart), behavior: 'instant' });
  }

  /**
   * Haut plein cadre de l'accueil : la légende d'une diapositive est calée en bas de la scène ; la phrase du geste posée
   * dans ses actions la ferait monter, et en haut de page aucun défilement ne peut le rattraper. La scène grandit d'autant
   * vers le bas (min-height, jusqu'au chargement suivant ou à un changement de largeur de l'écran, où la feuille de style
   * reprend la main) : légende et bouton restent en place, ce qui suit descend ; les flèches de la pellicule (bande
   * verticale, centrée) gardent leur place. Phrase posée au-dessus des boutons (téléphone, heros.css : flèches juste
   * dessous) : rien à faire, le bloc calé en bas grandit vers le haut. Renvoie la fonction à appeler une fois la page
   * changée.
   */
  function tenirScene(form) {
    const scene = form.closest('.heros');
    const legende = form.closest('.heros__legende');
    if (!scene || !legende) return () => {};
    const avant = legende.getBoundingClientRect().top;
    return () => {
      const phrase = legende.querySelector('[data-geste]');
      if (phrase && parseInt(getComputedStyle(phrase).order, 10) < 0) return;
      const ecart = avant - legende.getBoundingClientRect().top;
      if (Math.abs(ecart) < 0.5) return;
      scene.style.minHeight = `${scene.getBoundingClientRect().height + ecart}px`;
      const bande = scene.querySelector('.heros__pellicule');
      const centree = !!bande && bande.offsetHeight > bande.offsetWidth;
      if (centree) bande.style.paddingBottom = `${ecart}px`;
      const largeur = window.innerWidth;
      const rendre = () => {
        if (window.innerWidth === largeur) return;
        scene.style.minHeight = '';
        if (centree) bande.style.paddingBottom = '';
        window.removeEventListener('resize', rendre);
      };
      window.addEventListener('resize', rendre);
    };
  }

  /** Retire la phrase du geste précédent (action suivante sur la page). */
  function oublierGestes() {
    tous('[data-geste]').forEach((el) => el.remove());
  }

  /**
   * Phrase du geste et « Annuler » posés juste après le formulaire utilisé : vrai formulaire POST (rechargement).
   * contexte : titre de la série d'un épisode ou d'une saison, lu avant la phrase (texte masqué, App\Suivi\Geste).
   */
  function poserGeste(form, message, annuler, jetonCsrf, noter, contexte) {
    oublierGestes();
    const bloc = document.createElement(annuler ? 'form' : 'p');
    bloc.className = annuler ? 'geste' : 'geste geste--erreur';
    bloc.dataset.geste = '';
    const phrase = document.createElement('span');
    phrase.className = 'geste__texte';
    phrase.id = 'geste-texte';
    if (contexte) {
      const titre = document.createElement('span');
      titre.className = 'sr';
      titre.textContent = contexte + ' : ';
      phrase.append(titre);
    }
    phrase.append(message);
    bloc.append(phrase);
    if (noter) {
      // P10 : « Noter » vers la note de la fiche (App\Suivi\Geste, même lien sans JavaScript).
      const lien = document.createElement('a');
      lien.className = 'geste__lien';
      lien.href = noter.href;
      lien.textContent = noter.texte;
      const detail = document.createElement('span');
      detail.className = 'sr';
      detail.textContent = noter.detail;
      lien.append(detail);
      bloc.append(' ', lien);
    }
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
    annoncer(contexte ? contexte + ' : ' + message : message);
    return bloc;
  }

  /**
   * Question en fenêtre native ; résout true sur « Oui », 'autre' sur le second choix (autre : son libellé, « Pas vu, le
   * décocher » d'un épisode déjà coché), false sinon. Sans dialog : null (le serveur posera la question).
   */
  function demander(question, detail, oui, autre) {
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
      non.textContent = autre ? 'Ne rien changer' : 'Non, annuler';
      non.autofocus = true;
      const btnOui = document.createElement('button');
      btnOui.className = 'bouton';
      btnOui.value = 'oui';
      btnOui.textContent = oui;
      actions.append(non);
      if (autre) {
        const btnAutre = document.createElement('button');
        btnAutre.className = 'bouton-secondaire';
        btnAutre.value = 'autre';
        btnAutre.textContent = autre;
        actions.append(btnAutre);
      }
      actions.append(btnOui);
      fenetre.append(actions);
      // Tab boucle entre le premier et le dernier bouton, comme dans les fenêtres de recherche et du compte (site.js).
      fenetre.addEventListener('keydown', (e) => {
        if (e.key !== 'Tab') return;
        const [premier, dernier] = e.shiftKey ? [btnOui, non] : [non, btnOui];
        if (document.activeElement === dernier) { e.preventDefault(); premier.focus(); }
      });
      fenetre.addEventListener('close', () => {
        resoudre(fenetre.returnValue === 'oui' || (fenetre.returnValue === 'autre' ? 'autre' : false));
        fenetre.remove();
        if (declencheur && declencheur.isConnected) declencheur.focus();
      });
      document.body.append(fenetre);
      fenetre.showModal();
    });
  }

  /**
   * « Vu quand ? » d'une coche en lot (décision du 2026-12-09) dans la fenêtre commune des formulaires
   * (templates/partials/fenetre-formulaire.php) : les choix du formulaire y sont déplacés, puis remis avant l'envoi.
   * Résout true sur « Cocher », false à la fermeture ; null sans fenêtre (envoi avec le choix coché d'avance).
   */
  function demanderQuand(choix, texte) {
    const fen = document.querySelector('[data-avis-fenetre]');
    const contenu = fen && fen.querySelector('[data-avis-fenetre-contenu]');
    if (!fen || !contenu || fen.open || typeof fen.showModal !== 'function') return Promise.resolve(null);
    const titre = fen.querySelector('.fenetre__titre');
    const declencheur = document.activeElement;
    const place = document.createComment('quand');
    choix.before(place);
    const noeuds = [];
    if (texte) {
      const p = document.createElement('p');
      p.className = 'suivi-quand__lot';
      p.textContent = texte;
      noeuds.push(p);
    }
    const actions = document.createElement('div');
    actions.className = 'suivi-dialogue__actions';
    const non = document.createElement('button');
    non.type = 'button';
    non.className = 'bouton-secondaire';
    non.dataset.fenetreFermer = '';
    non.textContent = 'Annuler';
    const oui = document.createElement('button');
    oui.type = 'button';
    oui.className = 'bouton';
    oui.textContent = 'Cocher';
    actions.append(non, oui);
    if (titre) titre.textContent = choix.dataset.fenetreTitre || 'Vu quand ?';
    contenu.replaceChildren(...noeuds, choix, actions);
    return new Promise((resoudre) => {
      let ok = false;
      oui.addEventListener('click', () => { ok = true; fen.close(); });
      fen.addEventListener('close', () => {
        place.replaceWith(choix);
        contenu.replaceChildren();
        resoudre(ok);
        if (declencheur && declencheur.isConnected) declencheur.focus();
      }, { once: true });
      fen.showModal();
      const coche = choix.querySelector('input:checked') || choix.querySelector('input');
      if (coche) coche.focus();
    });
  }

  /** Champ caché qui porte la valeur du bouton utilisé, pour un envoi classique (form.submit() ne l'envoie pas). */
  function porterBouton(form, bouton) {
    if (!bouton || !bouton.name) return;
    const champ = document.createElement('input');
    champ.type = 'hidden';
    champ.name = bouton.name;
    champ.value = bouton.value;
    form.append(champ);
  }

  /** Envoi d'un formulaire de suivi ; vers : autre adresse (/suivi/retirer/ : « Pas vu » de la question « Tu l'as revu ? »). */
  async function envoyer(form, revu, bouton, haut, vers) {
    if (form.dataset.suiviEnvoi) return;
    form.dataset.suiviEnvoi = '1';
    form.setAttribute('aria-busy', 'true');
    form.elements.cle.value = nouvelleCle();
    const donnees = new FormData(form);
    if (bouton && bouton.name) donnees.set(bouton.name, bouton.value);
    if (revu) donnees.set('revu', '1');
    let reponse = null;
    try {
      const r = await fetch(vers || form.action, { method: 'POST', body: donnees, headers: { Accept: 'application/json' }, credentials: 'same-origin' });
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
      porterBouton(form, bouton);
      if (vers) form.action = vers;
      form.submit();
      return;
    }
    if (reponse.confirmer) {
      const ok = await demander(reponse.confirmer.question, reponse.confirmer.texte, reponse.confirmer.bouton, reponse.confirmer.retirer || null);
      if (ok === null) { porterBouton(form, bouton); form.submit(); return; }
      if (ok === 'autre') envoyer(form, false, bouton, haut, '/suivi/retirer/');
      else if (ok) envoyer(form, true, bouton, haut);
      return;
    }
    if (!reponse.ok) {
      const scene = tenirScene(form);
      poserGeste(form, reponse.message || 'Ça n\'a pas marché. Recharge la page.', null, '');
      scene();
      garder(bouton && bouton.isConnected ? bouton : form, haut);
      return;
    }
    const zones = window.kinzoZones;
    if (reponse.recharger || !reponse.etat) {
      // Note, « Je la revois », titre déjà coché : la page relue porte l'état et la phrase du geste (gardée par le serveur).
      const phrase = zones && zones.aRelire(false) ? await zones.rafraichir({ form, haut }) : null;
      if (!phrase) { window.location.reload(); return; }
      if (phrase !== true && phrase.matches('[data-geste]')) annoncer(phrase.textContent.trim().replace(/\s+Annuler$/, ''));
      return;
    }
    // Carte d'une liste que la série quitte après la coche (« À cocher » de l'accueil, data-geste-case : elle monte dans
    // « Reprendre ») : sa case se referme dès la réponse sur la phrase et « Annuler », comme la page relue la gardera
    // (zones.js), au lieu de poser la phrase sous le bouton puis de la déplacer à la relecture. Hauteur prise avant tout
    // changement de la carte.
    const carte = zones && zones.fermerCase ? form.closest('[data-geste-case] > li') : null;
    const hCarte = carte ? carte.getBoundingClientRect().height : 0;
    const scene = tenirScene(form);
    const complet = appliquer(reponse.etat, !!(zones && zones.aRelire(true))) && !reponse.relire;
    // Série finie depuis le panneau « Ton suivi » : le formulaire utilisé va disparaître, la phrase se pose tout de suite
    // sous l'état, là où la page relue la gardera (zones.js), sans saut. « Tout cocher la série » : juste après lui, comme
    // dans la page relue après ce qui prend sa place, à sa hauteur (data-phrase-apres="serie").
    const lieu = (reponse.etat.complet === true && form.closest('[data-phrase-bloc]') && !(form.elements.portee && form.elements.portee.value === 'serie') && document.querySelector('[data-phrase-apres]')) || form;
    const geste = poserGeste(lieu, reponse.message, reponse.annuler, form.elements._csrf ? form.elements._csrf.value : '', reponse.noter, typeof reponse.contexte === 'string' ? reponse.contexte : '');
    // Titre maintenant dans la liste : « Ajouter à Ma liste » (recherche, accueil) cède la place à « Dans Ma liste »,
    // posé caché juste avant (confirmation sur le bouton lui-même, décision du 2026-12-08) ; série finie : « Tout vu »
    // se cache. Le focus passe au lien « Dans Ma liste », sinon à la phrase.
    const e = reponse.etat;
    const absents = e.libelle ? formsDe('form[data-suivi-si-absent]', e.oeuvre) : [];
    const caches = absents.concat(e.suivant === null ? formsDe('form[data-suivi-si-complet]', e.oeuvre) : []);
    const perdu = caches.some((f) => f.contains(document.activeElement));
    let relais = null;
    caches.forEach((f) => { f.hidden = true; });
    absents.forEach((f) => {
      const lien = f.previousElementSibling;
      if (!lien || !lien.matches('[data-suivi-dans-liste]')) return;
      // Onglet de Ma liste : celui du statut renvoyé par le serveur (Vu, ou En cours pour une série vue en partie).
      const statut = typeof e.statut === 'string' && /^[a-z_]+$/.test(e.statut) ? e.statut : (form.elements.statut ? form.elements.statut.value : 'vu');
      lien.href = `/liste/?statut=${statut}`;
      lien.hidden = false;
      // Retour du geste (site.css) sur « Dans Ma liste », qui prend la place du bouton utilisé.
      lien.setAttribute('data-geste-fait', '');
      setTimeout(() => lien.removeAttribute('data-geste-fait'), 400);
      relais = relais || lien;
      // La phrase vient après « Dans Ma liste » quand l'action venait d'un autre bouton du même bloc.
      if (f !== form && f.parentElement === geste.parentElement) f.after(geste);
    });
    // Bouton utilisé, ou « Dans Ma liste » qui prend sa place, gardé à sa hauteur ; puis le focus, sans défilement.
    scene();
    garder(form.hidden ? relais : (bouton && bouton.isConnected ? bouton : form), haut);
    if (carte && carte.isConnected && carte.contains(geste)) zones.fermerCase(carte, geste, hCarte);
    if (perdu) {
      if (!relais) geste.tabIndex = -1;
      (relais || geste).focus({ preventScroll: true });
    }
    // Série vue en entier par cette coche : moment fort, comme un badge, une fois la page relue (jamais pendant la
    // relecture) : une médaille (décor) devant la phrase du geste (« … : vue en entier. ») frappe ; sur la fiche, le
    // faisceau retraverse le haut (oeuvres.css, data-fin) et l'état « Vu » du panneau « Ton suivi » frappe juste après.
    const fin = e.complet === true;
    const saluer = (phrase) => {
      if (!fin || !window.kinzoMoment) return;
      if (phrase.matches('.geste') && !phrase.querySelector('.medaille')) {
        const medaille = document.createElement('span');
        medaille.className = 'medaille geste__medaille';
        phrase.prepend(medaille);
        window.kinzoMoment(phrase, '');
      }
      const haut = document.querySelector('.fiche-heros');
      if (haut) {
        haut.setAttribute('data-fin', '');
        setTimeout(() => haut.removeAttribute('data-fin'), 1800);
      }
      const etat = document.querySelector(`.suivi-panneau ${attribut('data-suivi-libelle', e.oeuvre)}`);
      if (etat) setTimeout(() => window.kinzoMoment(etat, 'etat'), 220);
    };
    if (zones && zones.aRelire(complet)) {
      const phrase = await zones.rafraichir({ form, geste, haut });
      if (phrase === null) { window.location.reload(); return; }
      if (phrase !== true) saluer(phrase.isConnected ? phrase : geste);
    } else {
      saluer(geste);
    }
  }

  // P10 : « Noter » ou « Écrire ton avis » vers cette même page : défilement et focus sur le premier champ (étoile,
  // champ de l'avis) plutôt qu'un simple saut d'ancre. Autre page : le lien suit son cours.
  document.addEventListener('click', (e) => {
    const lien = e.target instanceof Element && !e.defaultPrevented ? e.target.closest('a.geste__lien') : null;
    const cible = lien && lien.pathname === location.pathname && lien.hash ? document.getElementById(lien.hash.slice(1)) : null;
    if (!cible) return;
    const replie = cible.querySelector('details:not([open])');
    if (replie) replie.open = true;
    const champ = cible.querySelector('input:not([type="hidden"]), textarea');
    if (!champ) return;
    e.preventDefault();
    cible.scrollIntoView({ block: 'center', behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
    champ.focus({ preventScroll: true });
  });

  document.addEventListener('submit', async (e) => {
    const form = e.target instanceof HTMLFormElement && e.target.matches('form[data-suivi]') ? e.target : null;
    if (!form) return;
    e.preventDefault();
    if (form.dataset.suiviEnvoi) return;
    const bouton = e.submitter instanceof HTMLButtonElement ? e.submitter : null;
    // Hauteur à l'écran du bouton utilisé, mesurée avant de retirer la phrase du geste précédent (au-dessus, elle ferait
    // remonter le bouton) : gardée tout de suite, puis par la page relue (zones.js).
    const haut = hautDe(bouton || form);
    // Entrée au défilement encore en cours autour du bouton (site.js) : finie tout de suite, garder le remet où il a été vu.
    if (window.kinzoFinirEntree) window.kinzoFinirEntree(bouton || form);
    oublierGestes();
    garder(bouton || form, haut);
    const question = form.dataset.suiviConfirmer;
    const detail = 'Tous les épisodes pas encore cochés le seront. Tu pourras annuler.';
    const choix = form.querySelector('fieldset[data-suivi-quand]');
    // Coche en lot : la fenêtre « Vu quand ? » sert aussi de confirmation ; sans elle, la question d'avant.
    const quand = choix ? await demanderQuand(choix, question ? `${question} ${detail}` : '') : null;
    if (quand === false) return;
    if (quand === null && question) {
      const ok = await demander(question, detail, 'Oui, tout cocher');
      if (ok === false) return;
    }
    envoyer(form, false, bouton, haut);
  });
})();
