/* SPDX-License-Identifier: GPL-3.0-or-later */
/* Zones d'une page relues après une action sans rechargement (docs/maquettes/fiches.md, « Mise à jour après une
   action »). Une zone ([data-zone], nom unique dans la page) dépend de l'état du membre ; après l'action, la page est
   relue au serveur (même adresse, GET) et chaque zone est remplacée par la sienne. Gardés : hauteur à l'écran de
   l'élément utilisé, survol et retour du geste du bouton utilisé (reportés sur son équivalent), focus (élément
   équivalent, sinon la phrase du geste, posée à la place du formulaire disparu), volets ouverts, saisie en cours, images
   déjà chargées. Zone data-zone-json : tenue à jour par le JSON d'une coche (suivi.js), relue seulement s'il ne suffit
   pas.
   Les formulaires POST d'une zone sans data-suivi (avis, top) et « Annuler » partent aussi sans rechargement : la page
   rendue après la redirection fournit les zones ; un formulaire [data-zone-seule] (cœur) n'y reprend que lui-même.
   Échec ou autre page : envoi classique. Aucun script de la page relue
   n'est exécuté, aucun innerHTML. */
(() => {
  'use strict';
  if (!window.fetch || !window.DOMParser || !window.CSS || !CSS.escape || document.documentElement.dataset.zonesPret) return;
  document.documentElement.dataset.zonesPret = '1';

  const ZONE = '[data-zone]';
  const hautes = (racine) => [...racine.querySelectorAll(ZONE)].filter((z) => !z.parentElement.closest(ZONE));
  // etat, aime : valeur qui bascule à chaque envoi (cœur, « J'aime » d'un avis) ; le bouton relu reste l'équivalent.
  const IGNORES = ['_csrf', 'cle', 'retour', 'le', 'back', 'token', 'etat', 'aime'];
  let tour = 0;

  /** Clé d'un formulaire : adresse et champs cachés stables ; l'épisode suivant garde sa place quand l'épisode change. */
  function cleForm(form) {
    const suivant = form.hasAttribute('data-suivi-suivant');
    return [form.getAttribute('action'), ...[...form.querySelectorAll('input[type="hidden"]')]
      .filter((c) => !IGNORES.includes(c.name) && !(suivant && (c.name === 'saison' || c.name === 'episode')))
      .map((c) => `${c.name}=${c.value}`)].join('&');
  }

  /** Repère d'un élément, pour retrouver son équivalent dans la zone relue. */
  function repere(el) {
    if (!el || el === document.body) return null;
    if (el.id) return { id: el.id };
    const form = el.form || el.closest('form');
    return form ? { form: cleForm(form), nom: el.name || '', valeur: el.name ? el.value : '' } : null;
  }

  /** Équivalent d'un repère dans la page (racine : document), ou dans une zone relue pas encore posée. */
  function retrouver(r, racine = document) {
    if (!r) return null;
    if (r.id) return racine.querySelector(`#${CSS.escape(r.id)}`);
    const form = [...racine.querySelectorAll('form')].find((f) => cleForm(f) === r.form);
    if (!form) return null;
    return (r.nom && form.querySelector(`[name="${CSS.escape(r.nom)}"][value="${CSS.escape(r.valeur)}"]`)) || form.querySelector('[type="submit"]');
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
   * Hauteur à l'écran d'un élément dans la mise en page, sans ses propres transformations (appui, rebond : scale centré ;
   * survol : translation) : le bouton relu, qui ne les a pas encore, se compare à l'ancien sans écart de quelques pixels.
   */
  function hautDe(el) {
    const r = el.getBoundingClientRect();
    const s = getComputedStyle(el);
    const ty = (s.transform && s.transform !== 'none' && window.DOMMatrixReadOnly ? new DOMMatrixReadOnly(s.transform).f : 0)
      + (s.translate && s.translate !== 'none' ? parseFloat(s.translate.split(' ')[1] || '0') || 0 : 0);
    return r.top - ty + (r.height - (el.offsetHeight || r.height)) / 2;
  }

  /** Clé d'un volet ou d'un champ : identifiant, sinon ancêtre repéré (id, épisode) et rang parmi ses semblables. */
  function cleDans(el, zone, selecteur) {
    if (el.id) return el.id;
    const a = el.parentElement.closest('[id], [data-episode], [data-zone]');
    const base = a && zone.contains(a) ? a : zone;
    return `${base.id || base.dataset.episode || ''}|${selecteur}|${[...base.querySelectorAll(selecteur)].indexOf(el)}`;
  }

  /** Copie relue préparée : sans script ni autofocus, avec les images, volets et saisies de l'ancienne zone. */
  function preparer(copie, vieille, envoye) {
    // Zone relue : les entrées des hauts de page n'y rejouent pas, les gestes et les moments forts oui (site.css, gestes.css).
    copie.setAttribute('data-relue', '');
    copie.querySelectorAll('script').forEach((s) => s.remove());
    copie.querySelectorAll('[autofocus]').forEach((el) => el.removeAttribute('autofocus'));
    // Images différées (Affiches::differee) : aucun script ne poserait celles de la copie ; posées ici en chargement
    // paresseux (l'image déjà chargée est reprise juste après). Le noscript, lu comme du HTML par DOMParser, part.
    copie.querySelectorAll('noscript').forEach((el) => el.remove());
    copie.querySelectorAll('template[data-approche]').forEach((t) => {
      const contenu = t.content.cloneNode(true);
      contenu.querySelectorAll('img').forEach((i) => { i.loading = 'lazy'; });
      t.replaceWith(contenu);
    });
    if (!vieille) return;
    const images = new Map([...vieille.querySelectorAll('img[src]')].map((i) => [i.getAttribute('src'), i]));
    copie.querySelectorAll('img[src]').forEach((i) => {
      const ancienne = images.get(i.getAttribute('src'));
      if (!ancienne) return;
      images.delete(i.getAttribute('src'));
      const cadre = i.parentElement.tagName === 'PICTURE' && ancienne.parentElement.tagName === 'PICTURE';
      (cadre ? i.parentElement : i).replaceWith(cadre ? ancienne.parentElement : ancienne);
    });
    const ouverts = new Set([...vieille.querySelectorAll('details[open]')].map((d) => cleDans(d, vieille, `details.${CSS.escape(d.classList[0] || 'x')}`)));
    copie.querySelectorAll('details').forEach((d) => { if (ouverts.has(cleDans(d, copie, `details.${CSS.escape(d.classList[0] || 'x')}`))) d.open = true; });
    vieille.querySelectorAll('textarea, input:not([type="hidden"]), select').forEach((c) => {
      if (envoye && c.form === envoye) return;
      const coche = c.type === 'checkbox' || c.type === 'radio';
      if (coche ? c.checked === c.defaultChecked : (c.tagName === 'SELECT' || c.value === c.defaultValue)) return;
      const cle = c.id || `${(c.closest('fieldset[id]') || {}).id || ''}|${c.name}|${coche ? c.value : ''}`;
      const n = [...copie.querySelectorAll(c.tagName)].find((x) => (x.id || `${(x.closest('fieldset[id]') || {}).id || ''}|${x.name}|${coche ? x.value : ''}`) === cle);
      if (n) { if (coche) n.checked = c.checked; else n.value = c.value; }
    });
  }

  /** Mouvement réduit : préférence de l'appareil, ou réglage d'affichage du site (panneau, data-pref-mouvement). */
  const reduit = () => matchMedia('(prefers-reduced-motion: reduce)').matches || document.documentElement.dataset.prefMouvement === 'reduit';

  /**
   * Case d'une liste qui change de hauteur sans saut (« À cocher » de l'accueil : carte partie qui se referme sur la phrase
   * du geste, carte revenue après « Annuler ») : son haut ne bouge pas, seul ce qui est dessous suit, en douceur
   * (accueil-compte.css, data-case-bouge, moins de 300 ms). depuis : hauteur affichée juste avant. Aucun minuteur sur la
   * phrase : seule la hauteur s'anime. Mouvement réduit : la nouvelle hauteur tout de suite.
   */
  function redimensionner(li, depuis) {
    li.style.minHeight = '';
    const vers = li.getBoundingClientRect().height;
    if (Math.abs(vers - depuis) < 1 || reduit()) return;
    li.style.height = `${depuis}px`;
    li.getBoundingClientRect();
    li.setAttribute('data-case-bouge', '');
    li.style.height = `${vers}px`;
    const fin = (e) => {
      if (e && (e.target !== li || e.propertyName !== 'height')) return;
      li.removeEventListener('transitionend', fin);
      clearTimeout(filet);
      li.removeAttribute('data-case-bouge');
      li.style.height = '';
    };
    // Transition coupée (réglage changé entre-temps) : la hauteur est rendue quand même.
    const filet = setTimeout(fin, 450);
    li.addEventListener('transitionend', fin);
  }

  /**
   * Carte que le titre coché quitte (« À cocher » de l'accueil, appelé par suivi.js dès la réponse) : elle cède sa case à
   * la ligne de la phrase du geste et de « Annuler », haut gardé, puis la case se referme en douceur (redimensionner) ;
   * la relecture reprend cette ligne à la même place (rafraichir), sans autre mouvement. Focus resté sur la carte :
   * « Annuler ». depuis : hauteur de la carte avant la réponse.
   */
  function fermerCase(li, phrase, depuis) {
    const avant = li.getBoundingClientRect();
    const haut = hautDe(li);
    const focus = li.contains(document.activeElement);
    const ligne = document.createElement('li');
    ligne.className = 'geste-ligne';
    ligne.dataset.geste = '';
    ligne.append(phrase);
    li.replaceWith(ligne);
    const r = ligne.getBoundingClientRect();
    const meme = Math.abs(r.left - avant.left) < 1 && Math.abs(r.width - avant.width) < 1;
    if (meme) ligne.style.minHeight = `${depuis}px`;
    const ecart = hautDe(ligne) - haut;
    if (Math.abs(ecart) >= 0.5) {
      const boite = defileur(ligne);
      boite.scrollTo({ top: boite.scrollTop + Math.round(ecart), behavior: 'instant' });
    }
    if (meme) redimensionner(ligne, depuis);
    const annuler = phrase.querySelector('button');
    if (focus && annuler) annuler.focus({ preventScroll: true });
  }

  /** Repère, dans la page actuelle, de l'élément de la page relue (zone, id ou classe unique). */
  function semblable(el) {
    if (el.dataset.zone) return document.querySelector(`[data-zone="${CSS.escape(el.dataset.zone)}"]`);
    if (el.id) return document.getElementById(el.id);
    const s = el.classList[0] && `${el.tagName}.${CSS.escape(el.classList[0])}`;
    const l = s ? document.querySelectorAll(s) : [];
    return l.length === 1 ? l[0] : null;
  }

  /** Sélecteur qui retrouve un bloc de la page après la relecture (zone, id, ou classe seule de son genre), sinon null. */
  function selecteur(el) {
    if (!el || el === document.body) return null;
    if (el.dataset.zone) return `[data-zone="${CSS.escape(el.dataset.zone)}"]`;
    if (el.id) return `#${CSS.escape(el.id)}`;
    const s = el.classList[0] && `${el.tagName}.${CSS.escape(el.classList[0])}`;
    return s && document.querySelectorAll(s).length === 1 ? s : null;
  }

  /** Zone apparue (journal, barre du prochain épisode) : posée à côté d'un voisin connu, sinon laissée. */
  function inserer(neuve, copie) {
    for (let v = neuve.previousElementSibling; v; v = v.previousElementSibling) {
      const ici = semblable(v);
      if (ici) { ici.after(copie); return; }
    }
    for (let v = neuve.nextElementSibling; v; v = v.nextElementSibling) {
      const ici = semblable(v);
      if (ici) { ici.before(copie); return; }
    }
  }

  // Compteurs (« 4 / 5 vus ») repérés d'une zone à l'autre : celui de la zone relue compte depuis la valeur affichée
  // avant (compte en cours compris), depuis 0 s'il apparaît (site.js, kinzoCompte).
  const COMPTE = '[data-compte], [data-suivi-champ="vus"], [data-saison-vus], [data-listes-vus]';
  const cleCompte = (c) => c.dataset.compte || c.dataset.saisonVus || c.dataset.suiviOeuvre || 'liste';

  /**
   * État du bouton utilisé reporté sur son équivalent dans la zone relue (pas encore posée) : un nouveau bouton
   * repartirait à l'échelle 1, sans survol (le navigateur ne le survole qu'au mouvement suivant du pointeur) et sans le
   * retour du geste en cours, puis regrossirait (la case d'un épisode bougeait de 1 à 2 px). Survol : data-survol (mêmes
   * styles que :hover) jusqu'au prochain mouvement du pointeur, ou un défilement qui l'éloigne de la place du bouton
   * utilisé (centre relevé dans etat ; le défilement qui garde le bouton en place le laisse) ; retour du geste :
   * data-geste-fait, ses animations reprises au même instant. Renvoie la suite à jouer une fois la zone posée, ou null.
   */
  function reporter(bouton, etat, copie) {
    const neuf = bouton && etat ? retrouver(repere(bouton), copie) : null;
    if (!neuf || neuf.tagName !== bouton.tagName || (!etat.survol && !etat.jeu.length)) return null;
    if (etat.survol) neuf.setAttribute('data-survol', '');
    if (etat.jeu.length) neuf.setAttribute('data-geste-fait', '');
    return () => {
      neuf.getAnimations({ subtree: true }).forEach((a) => {
        const t = etat.jeu.find(([nom]) => nom === a.animationName);
        if (t && t[1] !== null) a.currentTime = t[1];
      });
      if (etat.jeu.length) setTimeout(() => neuf.removeAttribute('data-geste-fait'), 400);
      if (etat.survol) tenirSurvol(neuf, etat.centre);
    };
  }

  /** data-survol tenu sur el jusqu'au prochain mouvement du pointeur, ou un défilement qui l'éloigne de centre. */
  function tenirSurvol(el, centre) {
    el.setAttribute('data-survol', '');
    const fin = (e) => {
      if (e.type === 'scroll' && el.isConnected) {
        const r = el.getBoundingClientRect();
        if (Math.abs(r.left + r.width / 2 - centre[0]) <= 1 && Math.abs(r.top + r.height / 2 - centre[1]) <= 1) return;
      }
      el.removeAttribute('data-survol');
      ['pointermove', 'scroll'].forEach((t) => document.removeEventListener(t, fin, true));
    };
    ['pointermove', 'scroll'].forEach((t) => document.addEventListener(t, fin, { capture: true, passive: true }));
  }

  /**
   * Remplace les zones ; renvoie les éléments [data-moment] apparus (absents de l'ancienne zone : badge, défi réussi) et
   * les compteurs changés, avec leur valeur d'avant. bouton, etat : bouton utilisé et son état (reporter).
   */
  function echanger(doc, envoye, bouton, etat) {
    const neuves = new Map(hautes(doc).map((z) => [z.dataset.zone, z]));
    const apparus = [];
    const comptes = [];
    const moments = (copie, vieille) => {
      const avant = new Set(vieille ? [...vieille.querySelectorAll('[data-moment]')].map((m) => m.dataset.moment) : []);
      copie.querySelectorAll('[data-moment]').forEach((m) => { if (!avant.has(m.dataset.moment)) apparus.push(m); });
      const valeurs = new Map(vieille ? [...vieille.querySelectorAll(COMPTE)].map((c) => [cleCompte(c), c.getAttribute('data-compte-vu') || c.textContent]) : []);
      copie.querySelectorAll(COMPTE).forEach((c) => {
        const a = valeurs.has(cleCompte(c)) ? valeurs.get(cleCompte(c)) : '0';
        if (a !== c.textContent) comptes.push([c, a]);
      });
    };
    hautes(document).forEach((vieille) => {
      const neuve = neuves.get(vieille.dataset.zone);
      neuves.delete(vieille.dataset.zone);
      if (!neuve) { vieille.remove(); return; }
      const copie = document.importNode(neuve, true);
      preparer(copie, vieille, envoye);
      moments(copie, vieille);
      const suite = bouton && vieille.contains(bouton) ? reporter(bouton, etat, copie) : null;
      vieille.replaceWith(copie);
      if (suite) suite();
    });
    neuves.forEach((neuve) => {
      const copie = document.importNode(neuve, true);
      preparer(copie, null, null);
      moments(copie, null);
      inserer(neuve, copie);
    });
    return { apparus, comptes };
  }

  /**
   * Remplace les zones par celles de doc (ou de la page relue). options : form (formulaire utilisé, même détaché),
   * geste (phrase posée par suivi.js, reposée après l'équivalent du formulaire), haut (hauteur à l'écran du bouton
   * utilisé, mesurée avant l'envoi). Résout la phrase du geste affichée
   * (sinon l'élément qui a le focus), true si une relecture plus récente s'en charge, null en cas d'échec.
   */
  async function rafraichir(options, docRecu) {
    const n = ++tour;
    const form = options.form || null;
    // Safari ne donne pas le focus au bouton cliqué mais à un ancêtre focalisable (main, tabindex="-1") : un ancêtre du
    // formulaire utilisé n'est pas un repère (la page sauterait en haut), le bouton d'envoi le remplace.
    const brut = document.activeElement;
    const actif = brut && form && brut !== form && brut.contains(form) ? document.body : brut;
    const focus = repere(actif && actif !== document.body ? actif : (form && form.querySelector('[type="submit"]')));
    const ancre = actif && actif !== document.body && actif.isConnected ? actif : (form && form.isConnected ? form : null);
    // Hauteur gardée : celle de l'élément qu'on retrouvera dans la page relue. Celle du bouton utilisé (mesurée avant
    // l'envoi) tant qu'il a le focus ; sinon celle de l'élément qui l'a reçu depuis (« Dans Ma liste », suivi.js).
    const ailleurs = actif && actif !== document.body && form && !form.contains(actif);
    const haut = typeof options.haut === 'number' && !ailleurs ? options.haut : (ancre ? hautDe(ancre) : null);
    // Repère de secours, si le bouton n'a plus d'équivalent visible (avis publié : son formulaire passe dans un volet
    // fermé) : le bloc identifié qui porte le formulaire (carte « Ton avis ») garde sa place à l'écran ; formulaire hors
    // des zones (encore dans la fenêtre qui se ferme, avis-fenetre.js) : celui de l'élément qui a repris le focus.
    const base = form && form.isConnected && form.parentElement && form.closest(ZONE) ? form.parentElement : ancre;
    const porteur = base && base.closest ? base.closest(`${ZONE} [id]`) : null;
    const secours = porteur ? { id: porteur.id, haut: hautDe(porteur) } : null;
    // « Annuler » : le bouton du geste défait (formulaire de suivi juste avant la phrase) garde sa place à l'écran, quel que
    // soit l'élément qui reçoit le focus ensuite (la phrase « Annulé. »).
    let defait = null;
    for (let f = form && form.matches('[data-geste]') ? form.previousElementSibling : null; f && !defait; f = f.previousElementSibling) {
      const envoi = f.matches('form[data-suivi]') && !f.hidden ? f.querySelector('[type="submit"]') : null;
      if (envoi && envoi.getClientRects().length) defait = { cle: cleForm(f), haut: hautDe(envoi) };
    }
    // Ligne d'une liste repérée (id, dans une zone) qui porte le formulaire : si elle disparaît (titre coché qui quitte
    // « À cocher » d'un défi), la phrase du geste prend sa place, dans une ligne à elle.
    // Carte déjà refermée sur la phrase (fermerCase) : le formulaire est parti, la ligne de la phrase tient sa place.
    const ligne = form && form.isConnected ? form.closest('li')
      : (options.geste && options.geste.isConnected ? options.geste.closest('li.geste-ligne') : null);
    const place = ligne && ligne.parentElement.id && ligne.closest(ZONE)
      ? { liste: ligne.parentElement.id, rang: [...ligne.parentElement.children].indexOf(ligne), boite: ligne.getBoundingClientRect(), haut: hautDe(ligne), phrase: ligne.matches('.geste-ligne'), el: ligne } : null;
    // Zone du formulaire utilisé : son équivalent relu dans une autre zone, quand la sienne reste (série cochée dans
    // « À cocher » qui monte dans « Reprendre », hors de l'écran), n'est pas sa place : le formulaire compte comme parti,
    // sinon la page le suivrait et sauterait.
    const tenu = form && form.isConnected ? form : ligne;
    const zoneForm = tenu && tenu.closest(ZONE) ? tenu.closest(ZONE).dataset.zone : null;
    const ici = (el) => {
      const z = el && zoneForm ? el.closest(ZONE) : null;
      return z && z.dataset.zone !== zoneForm && document.querySelector(`[data-zone="${CSS.escape(zoneForm)}"]`) ? null : el;
    };
    // Formulaire qui disparaît d'un bloc qui le prévoit (Tout cocher, dernier épisode : panneau « Ton suivi ») : la phrase
    // se pose après son repère [data-phrase-apres], près du geste, plutôt que sous le titre où elle pousserait la page ;
    // repère propre à la portée du formulaire d'abord ([data-phrase-apres="serie"] : ce qui remplace « Tout cocher la série »).
    const bloc = form && form.isConnected && form.closest('[data-phrase-bloc]');
    const portee = bloc && form.elements.portee ? form.elements.portee.value : '';
    // Formulaire qui disparaît sans autre repère (Tout cocher la saison qui fait passer la fiche à la saison suivante) :
    // la phrase se pose dans le bloc qui le portait (zone, id, ou classe seule de son genre dans la page), juste après
    // ce qui occupe son rang, et son bouton (Annuler) prend la place du bouton utilisé à l'écran et le focus.
    const contenant = form && form.isConnected && form.closest(ZONE) ? selecteur(form.parentElement) : null;
    const rang = contenant ? [...form.parentElement.children].indexOf(form) : -1;
    // Bouton utilisé : son survol et son retour de geste passent à son équivalent relu (reporter).
    const utilise = actif && actif !== document.body && actif.matches('button, [type="submit"]') ? actif
      : (form && form.isConnected ? form.querySelector('[type="submit"]') : null);
    let doc = docRecu;
    if (!doc) {
      try {
        const r = await fetch(location.href, { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'text/html' } });
        const arrivee = new URL(r.url, location.href);
        if (!r.ok || arrivee.pathname !== location.pathname) return null;
        // Exception à la règle sur l'analyse de HTML (web-code) : page du même site, rendue par le serveur, analysée
        // sans exécuter de script ; seules ses zones [data-zone] sont reprises (scripts retirés). lint-ok : page du même site.
        doc = new DOMParser().parseFromString(await r.text(), 'text/html');
      } catch (erreur) {
        return null;
      }
    }
    if (n !== tour) return true;
    if (!hautes(doc).length) return null;
    let resultat = null;
    const survol = !!(utilise && utilise.isConnected && utilise.matches(':hover'));
    const poser = async () => {
      const geste = options.geste || null;
      // Hauteur affichée de la case à cet instant (elle peut encore se refermer, fermerCase) : la case relue repart d'elle.
      const hauteurCase = place ? (place.el.isConnected ? place.el.getBoundingClientRect().height : place.boite.height) : 0;
      // État du bouton utilisé, relevé avant que la phrase du geste parte (le retour du geste, site.css, tient à elle) :
      // survol, centre à l'écran (une mise à l'échelle centrée ne le bouge pas), animations en cours (CSS seulement) et
      // leur instant.
      const cadre = utilise && utilise.isConnected ? utilise.getBoundingClientRect() : null;
      const etat = cadre ? {
        survol,
        centre: [cadre.left + cadre.width / 2, cadre.top + cadre.height / 2],
        jeu: utilise.getAnimations({ subtree: true }).filter((a) => a.animationName).map((a) => [a.animationName, a.currentTime]),
      } : null;
      if (geste) geste.remove();
      const dehors = [...doc.querySelectorAll('[data-geste]')].find((g) => !g.closest(ZONE));
      // « Annuler » d'une phrase posée hors des zones (sous le titre de la page) : aucune zone ne la remplace, elle laisse
      // sa place à celle de la page rendue (« Annulé. »), sinon elle part ; jamais gardée telle quelle avec son « Annuler ».
      if (form && form.isConnected && form.matches('[data-geste]') && !form.closest(ZONE)) {
        if (dehors) {
          const neuve = document.importNode(dehors, true);
          neuve.removeAttribute('autofocus');
          neuve.querySelectorAll('[autofocus]').forEach((el) => el.removeAttribute('autofocus'));
          form.replaceWith(neuve);
        } else {
          form.remove();
        }
      }
      const { apparus, comptes } = echanger(doc, form, utilise, etat);
      // Bouton utilisé resté en place (hors des zones relues) : son survol tenu jusqu'au mouvement suivant.
      if (survol && etat && utilise.isConnected) tenirSurvol(utilise, etat.centre);
      if (window.kinzoCompte) comptes.forEach(([c, a]) => window.kinzoCompte(c, a));
      let phrase = geste || document.querySelector('[data-geste]');
      // Phrase du geste reposée (déjà montrée avant la relecture) : sans nouvelle entrée (site.css, data-repose).
      if (geste) geste.setAttribute('data-repose', '');
      if (!phrase && dehors) {
        phrase = document.importNode(dehors, true);
        phrase.removeAttribute('autofocus');
        phrase.querySelectorAll('[autofocus]').forEach((el) => el.removeAttribute('autofocus'));
      }
      let repli = null;
      if (phrase && !phrase.isConnected) {
        const lieu = form && ici(retrouver({ form: cleForm(form) }));
        const liste = !lieu && place ? document.getElementById(place.liste) : null;
        const abri = !lieu && !liste && bloc && ((portee && document.querySelector(`[data-phrase-apres="${CSS.escape(portee)}"]`)) || document.querySelector('[data-phrase-apres]'));
        const porteur = !lieu && !liste && !abri && contenant ? document.querySelector(contenant) : null;
        const h1 = document.querySelector('main h1');
        if (lieu) {
          lieu.form.after(phrase);
        } else if (abri) {
          abri.after(phrase);
        } else if (liste) {
          repli = document.createElement('li');
          repli.className = 'geste-ligne';
          repli.dataset.geste = '';
          repli.append(phrase);
          liste.insertBefore(repli, liste.children[place.rang] || null);
        } else if (porteur && porteur.getClientRects().length) {
          porteur.insertBefore(phrase, porteur.children[rang + 1] || null);
          repli = phrase;
        } else if (h1) {
          h1.after(phrase);
        }
      }
      // Mesures après les observateurs de la page (site.js : positions au repos du haut de fiche reposées sur la zone
      // relue, data-ancre) : mesuré avant eux, le bouton paraîtrait ailleurs et la page sauterait de l'écart.
      await null;
      const erreur = document.querySelector(`${ZONE} [aria-invalid="true"]`);
      // Équivalent caché (volet fermé, display: none) : ni repère ni focus.
      const trouve = retrouver(focus);
      const equivalent = trouve && trouve.getClientRects().length && (ailleurs || ici(trouve)) ? trouve : null;
      let cible = erreur || equivalent;
      if (!cible && phrase && phrase.isConnected) {
        cible = phrase.querySelector('button') || phrase;
        if (cible === phrase) phrase.tabIndex = -1;
      }
      // Place gardée à l'écran : le bouton du geste défait (Annuler), l'élément retrouvé, sinon le bloc de secours ; écart
      // arrondi au pixel (aucun reste d'un demi), ajouté à la position du défilement telle quelle (Firefox la garde en
      // fraction de pixel : l'arrondir déplaçait toute la page d'un demi-pixel).
      const suivis = [...document.forms].filter((f) => !f.hidden && f.matches('form[data-suivi]'));
      const exact = defait && suivis.find((f) => cleForm(f) === defait.cle);
      // « Tout cocher » d'une saison qui a fait passer la fiche à la saison suivante : défait, la saison cochée revient (même
      // formulaire, autre champ saison) et son bouton reprend la place de « Annuler », celle du bouton utilisé.
      const sansSaison = (cle) => cle.replace(/&saison=\d+/, '');
      const autre = !exact && defait && /&portee=saison(&|$)/.test(defait.cle) ? suivis.find((f) => sansSaison(cleForm(f)) === sansSaison(defait.cle)) : null;
      const envoi = (exact || autre) && (exact || autre).querySelector('[type="submit"]');
      const porte = secours && document.getElementById(secours.id);
      // Ligne de la phrase posée dans la case même de la carte partie (même place dans la grille, même largeur) : son haut
      // garde la place à l'écran de la carte, puis la case se referme en douceur sur la phrase et « Annuler » (redimensionner).
      const memeCase = (el) => { const r = el.getBoundingClientRect(); return Math.abs(r.left - place.boite.left) < 1 && Math.abs(r.width - place.boite.width) < 1; };
      const caseGardee = !!(repli && place && repli.matches('li')) && memeCase(repli);
      if (caseGardee) repli.style.minHeight = `${hauteurCase}px`;
      // « Annuler » depuis cette ligne : la carte revenue dans la même case garde son haut et regrandit en douceur.
      const revenue = place && place.phrase && !repli ? (document.getElementById(place.liste) || { children: [] }).children[place.rang] : null;
      const caseRevenue = !!revenue && !revenue.matches('.geste-ligne') && memeCase(revenue);
      const garde = envoi && envoi.getClientRects().length ? [envoi, autre && haut !== null ? haut : defait.haut]
        : caseGardee ? [repli, place.haut]
        : caseRevenue ? [revenue, place.haut]
        : cible && haut !== null && (cible === equivalent || (repli && repli.contains(cible))) ? [cible, haut]
          : (porte && porte.getClientRects().length ? [porte, secours.haut] : null);
      if (garde) {
        const boite = defileur(garde[0]);
        const ecart = hautDe(garde[0]) - garde[1];
        if (Math.abs(ecart) >= 0.5) boite.scrollTo({ top: boite.scrollTop + Math.round(ecart), behavior: 'instant' });
      }
      if (caseGardee) redimensionner(repli, hauteurCase);
      if (caseRevenue) redimensionner(revenue, hauteurCase);
      if (cible) {
        cible.focus({ preventScroll: true });
        // Champ en erreur, ou rien de gardé (phrase posée ailleurs) : amené à l'écran s'il en sort, au plus près.
        if (!garde || cible === erreur) cible.scrollIntoView({ block: 'nearest' });
      }
      resultat = phrase && phrase.isConnected ? phrase : (cible || document.body);
      // Retour du geste (site.css, moins de 300 ms) sur le bouton relu qui remplace celui qu'on vient d'utiliser (cœur,
      // vote, rejoindre…), sauf après une coche que suivi.js a déjà saluée ; puis les moments forts apparus (défi réussi,
      // badge gagné).
      if (!options.geste && equivalent && equivalent === cible && equivalent.matches('button, [type="submit"]')) {
        equivalent.setAttribute('data-geste-fait', '');
        setTimeout(() => equivalent.removeAttribute('data-geste-fait'), 400);
      }
      if (window.kinzoMoment) apparus.forEach((m, i) => setTimeout(() => window.kinzoMoment(m, m.dataset.momentSorte), i * 220));
    };
    // Transition de vue (fondu du socle, 200 ms) quand le navigateur la connaît et que le mouvement n'est pas réduit ;
    // les clics restent reçus par la page pendant le fondu. Elle retire le survol à toute la page : celui du bouton
    // utilisé est tenu par data-survol dès maintenant, puis reporté sur son équivalent relu (reporter).
    if (survol) utilise.setAttribute('data-survol', '');
    if (document.startViewTransition && !matchMedia('(prefers-reduced-motion: reduce)').matches) {
      await document.startViewTransition(poser).updateCallbackDone.catch(() => (resultat === null ? poser() : null));
    } else {
      await poser();
    }
    return resultat;
  }

  /**
   * Bloc hors des zones qui porte les boutons de suivi d'un titre et la phrase du geste : la ligne d'une liste (li,
   * recherche), sinon le parent direct de la phrase (actions d'une diapositive du haut de l'accueil). null dans une zone.
   */
  function blocHorsZone(geste) {
    if (geste.closest(ZONE)) return null;
    const bloc = geste.closest('li') || geste.parentElement;
    return bloc && bloc !== document.body && bloc.querySelector('form[data-suivi]') ? bloc : null;
  }

  /**
   * « Annuler » hors des zones (ligne de la recherche, haut de l'accueil) : le bloc du titre (blocHorsZone) est remis tel
   * que la page rendue après la redirection le donne, sans recharger ; ce que suivi.js avait changé sur place (« Dans Ma
   * liste » montré, « Ajouter » caché) revient avec lui. Le bouton qui revient garde la place à l'écran de celui qu'il
   * remplace. Résout la phrase du serveur (« Annulé. »), sinon ce bouton ; null si le bloc n'est pas retrouvé.
   */
  function remettre(geste, doc) {
    const ligne = blocHorsZone(geste);
    if (!ligne) return null;
    const vieux = [...ligne.querySelectorAll('form[data-suivi]')];
    const cles = new Set(vieux.map(cleForm));
    const enListe = ligne.matches('li');
    const neuve = [...doc.querySelectorAll('form[data-suivi]')].filter((f) => cles.has(cleForm(f)))
      .map((f) => (enListe ? f.closest('li') : f.parentElement)).find((b) => b && !b.closest(ZONE));
    if (!neuve) return null;
    // Élément visible du titre (bouton d'un formulaire, qui peut être en display: contents, ou « Dans Ma liste » posé à
    // la place du formulaire caché), repéré par la clé de son formulaire.
    const bouton = (f) => (f.getClientRects().length ? f : f.querySelector('[type="submit"]'));
    const vu = (el) => !!el && !el.hidden && !el.closest('[hidden]') && el.getClientRects().length > 0;
    const visibleDe = (racine, cle) => {
      const f = [...racine.querySelectorAll('form[data-suivi]')].find((x) => cleForm(x) === cle);
      if (!f) return null;
      const lien = f.previousElementSibling && f.previousElementSibling.matches('[data-suivi-dans-liste]') ? f.previousElementSibling : null;
      return [bouton(f), lien].find(vu) || null;
    };
    const cle = vieux.map(cleForm).find((c) => visibleDe(ligne, c));
    const haut = cle ? hautDe(visibleDe(ligne, cle)) : null;
    const copie = document.importNode(neuve, true);
    preparer(copie, ligne, geste);
    const hauteur = ligne.getBoundingClientRect().height;
    ligne.replaceWith(copie);
    // Actions d'une légende calée en bas (haut de l'accueil) : la phrase « Annulé. », plus basse que celle du geste, ne fait
    // pas redescendre les boutons ; le bloc garde sa hauteur (quelques pixels vides en bas, sur l'image) jusqu'au geste suivant.
    if (!enListe && copie.getBoundingClientRect().height < hauteur) copie.style.minHeight = `${hauteur}px`;
    const place = cle ? visibleDe(copie, cle) : null;
    if (place && haut !== null) {
      const boite = defileur(place);
      const ecart = hautDe(place) - haut;
      if (Math.abs(ecart) >= 0.5) boite.scrollTo({ top: boite.scrollTop + Math.round(ecart), behavior: 'instant' });
    }
    const equivalent = cle ? [...copie.querySelectorAll('form[data-suivi]')].find((f) => !f.hidden && cleForm(f) === cle) : null;
    const phrase = copie.querySelector('[data-geste]');
    const cible = phrase || (equivalent && equivalent.querySelector('[type="submit"]'));
    if (phrase) phrase.tabIndex = -1;
    if (cible) cible.focus({ preventScroll: true });
    return cible || copie;
  }

  /**
   * Formulaire relu seul ([data-zone-seule] : cœur, bouton bascule qui ne change rien d'autre dans la page) : seul son
   * équivalent de la page rendue après l'envoi le remplace, sans transition de vue ni autre zone relue (la fiche ne
   * clignote plus) ; le focus revient au bouton relu (même id). false si l'équivalent manque (zones relues à la place).
   */
  function seul(form, doc, bouton) {
    const cle = cleForm(form);
    const neuf = [...doc.querySelectorAll('form[data-zone-seule]')].find((f) => cleForm(f) === cle);
    if (!neuf) return false;
    const copie = document.importNode(neuf, true);
    preparer(copie, form, form);
    copie.removeAttribute('data-relue');
    form.replaceWith(copie);
    const equivalent = (bouton && bouton.id && document.getElementById(bouton.id)) || copie.querySelector('[type="submit"]');
    if (equivalent) {
      equivalent.focus({ preventScroll: true });
      equivalent.setAttribute('data-geste-fait', '');
      setTimeout(() => equivalent.removeAttribute('data-geste-fait'), 400);
    }
    return true;
  }

  window.kinzoZones = {
    /** true si une zone doit être relue ; suffit : le JSON de l'action a tout mis à jour (zones data-zone-json). */
    aRelire: (suffit) => hautes(document).some((z) => !suffit || !z.hasAttribute('data-zone-json')),
    rafraichir,
    fermerCase,
  };

  // Formulaires POST d'une zone sans data-suivi (avis, réactions, top) et « Annuler » : envoi puis zones de la page
  // rendue après la redirection ; le message du serveur (ou le champ en erreur) reçoit le focus.
  document.addEventListener('submit', (e) => {
    const form = e.target;
    if (!(form instanceof HTMLFormElement) || e.defaultPrevented || form.method !== 'post' || form.dataset.envoi === 'normal'
      || form.hasAttribute('data-suivi') || (form.target && form.target !== '_self') || !(form.closest(ZONE) || form.hasAttribute('data-geste'))) return;
    e.preventDefault();
    if (form.getAttribute('aria-busy') === 'true') return;
    form.setAttribute('aria-busy', 'true');
    let corps;
    try { corps = new FormData(form, e.submitter || null); } catch (x) { corps = new FormData(form); }
    const normal = () => {
      form.removeAttribute('aria-busy');
      form.dataset.envoi = 'normal';
      if (e.submitter && e.submitter.name) {
        const champ = document.createElement('input');
        champ.type = 'hidden';
        champ.name = e.submitter.name;
        champ.value = e.submitter.value;
        form.append(champ);
      }
      form.submit();
    };
    fetch(form.action, { method: 'POST', body: corps, credentials: 'same-origin', headers: { Accept: 'text/html' } })
      .then((r) => {
        const arrivee = new URL(r.url, location.href);
        if (!r.ok || arrivee.origin !== location.origin) throw new Error(String(r.status));
        if (arrivee.pathname !== location.pathname) { location.assign(arrivee.href); return null; }
        return r.text();
      })
      .then((html) => {
        if (html === null) return;
        // Exception à la règle sur l'analyse de HTML (web-code) : page du même site (après la redirection), analysée
        // sans exécuter de script. lint-ok : page du même site.
        const doc = new DOMParser().parseFromString(html, 'text/html');
        form.removeAttribute('aria-busy');
        if (form.hasAttribute('data-zone-seule') && seul(form, doc, e.submitter || null)) return null;
        if (!hautes(document).length || (form.hasAttribute('data-geste') && blocHorsZone(form))) {
          // « Annuler » hors des zones (ligne de la recherche, haut de l'accueil) : le bloc du titre remis en place, sans
          // rechargement ; puis les zones de la page (s'il y en a) relues dans la même page rendue, le bouton remis gardé
          // à sa place à l'écran.
          const remis = remettre(form, doc);
          if (!remis) { location.assign(location.href); return null; }
          const annonce = document.querySelector('[data-suivi-annonce]');
          // Phrase qui a reçu le focus : déjà lue, pas annoncée une seconde fois.
          if (annonce && remis.matches('[data-geste]') && !remis.contains(document.activeElement)) { annonce.textContent = ''; setTimeout(() => { annonce.textContent = remis.textContent.trim(); }, 50); }
          if (!hautes(document).length) return null;
          const haut = hautDe(remis);
          return rafraichir({ haut }, doc).then((fait) => {
            if (!fait) { location.assign(location.href); return; }
            if (!remis.isConnected) return;
            const ecart = hautDe(remis) - haut;
            const boite = defileur(remis);
            if (Math.abs(ecart) >= 0.5) boite.scrollTo({ top: boite.scrollTop + Math.round(ecart), behavior: 'instant' });
            if (document.activeElement !== remis) remis.focus({ preventScroll: true });
          });
        }
        const ancien = new Set([...document.querySelectorAll(`${ZONE} .message`)].map((m) => m.textContent));
        return rafraichir({ form }, doc).then((fait) => {
          if (!fait) { location.assign(location.href); return; }
          const message = [...document.querySelectorAll(`${ZONE} .message`)].find((m) => !ancien.has(m.textContent));
          // Bouton utilisé retrouvé dans la page relue (il a gardé sa place à l'écran et le focus) ou phrase data-sans-focus
          // (vote) : la phrase est annoncée seulement ; le focus qui partirait vers elle ferait défiler la page.
          const actif = document.activeElement;
          const garde = actif && actif !== document.body && actif.matches('button, [type="submit"]') && !actif.closest('[data-geste]');
          if (message && !garde && !message.hasAttribute('data-sans-focus') && !document.querySelector(`${ZONE} [aria-invalid="true"]`)) { message.tabIndex = -1; message.focus({ preventScroll: true }); }
          // Focus perdu (bouton disparu), phrase focalisée hors de l'écran : amenée au plus près.
          if (message && document.activeElement === message) message.scrollIntoView({ block: 'nearest' });
          const annonce = document.querySelector('[data-suivi-annonce]');
          const texte = message || (fait.matches && fait.matches('[data-geste]') ? fait : null);
          // Phrase qui a reçu le focus : déjà lue, pas annoncée une seconde fois.
          if (annonce && texte && !texte.contains(document.activeElement)) { annonce.textContent = ''; setTimeout(() => { annonce.textContent = texte.textContent.trim(); }, 50); }
        });
      })
      .catch(normal);
  });

  // Retour arrière servi par le cache de l'historique (Chromium y garde aussi les pages no-store) : la page date d'avant
  // ce qui a changé ailleurs (titre coché sur sa fiche) ; ses zones sont relues, compteurs et affiches à jour.
  window.addEventListener('pageshow', (e) => { if (e.persisted && hautes(document).length) rafraichir({}); });
})();
