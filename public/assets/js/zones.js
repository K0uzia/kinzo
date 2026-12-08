/* SPDX-License-Identifier: GPL-3.0-or-later */
/* Zones d'une page relues après une action sans rechargement (docs/maquettes/fiches.md, « Mise à jour après une
   action »). Une zone ([data-zone], nom unique dans la page) dépend de l'état du membre ; après l'action, la page est
   relue au serveur (même adresse, GET) et chaque zone est remplacée par la sienne. Gardés : hauteur à l'écran de
   l'élément utilisé, focus (élément équivalent, sinon la phrase du geste), volets ouverts, saisie en cours, images déjà
   chargées. Zone data-zone-json : tenue à jour par le JSON d'une coche (suivi.js), relue seulement s'il ne suffit pas.
   Les formulaires POST d'une zone sans data-suivi (avis, top) et « Annuler » partent aussi sans rechargement : la page
   rendue après la redirection fournit les zones. Échec ou autre page : envoi classique. Aucun script de la page relue
   n'est exécuté, aucun innerHTML. */
(() => {
  'use strict';
  if (!window.fetch || !window.DOMParser || !window.CSS || !CSS.escape || document.documentElement.dataset.zonesPret) return;
  document.documentElement.dataset.zonesPret = '1';

  const ZONE = '[data-zone]';
  const hautes = (racine) => [...racine.querySelectorAll(ZONE)].filter((z) => !z.parentElement.closest(ZONE));
  const IGNORES = ['_csrf', 'cle', 'retour', 'le', 'back', 'token'];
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

  function retrouver(r) {
    if (!r) return null;
    if (r.id) return document.getElementById(r.id);
    const form = [...document.forms].find((f) => cleForm(f) === r.form);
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

  /** Clé d'un volet ou d'un champ : identifiant, sinon ancêtre repéré (id, épisode) et rang parmi ses semblables. */
  function cleDans(el, zone, selecteur) {
    if (el.id) return el.id;
    const a = el.parentElement.closest('[id], [data-episode], [data-zone]');
    const base = a && zone.contains(a) ? a : zone;
    return `${base.id || base.dataset.episode || ''}|${selecteur}|${[...base.querySelectorAll(selecteur)].indexOf(el)}`;
  }

  /** Copie relue préparée : sans script ni autofocus, avec les images, volets et saisies de l'ancienne zone. */
  function preparer(copie, vieille, envoye) {
    // Zone relue : les entrées des hauts de page n'y rejouent pas, les gestes et les moments forts oui (site.css).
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

  /** Repère, dans la page actuelle, de l'élément de la page relue (zone, id ou classe unique). */
  function semblable(el) {
    if (el.dataset.zone) return document.querySelector(`[data-zone="${CSS.escape(el.dataset.zone)}"]`);
    if (el.id) return document.getElementById(el.id);
    const s = el.classList[0] && `${el.tagName}.${CSS.escape(el.classList[0])}`;
    const l = s ? document.querySelectorAll(s) : [];
    return l.length === 1 ? l[0] : null;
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
   * Remplace les zones ; renvoie les éléments [data-moment] apparus (absents de l'ancienne zone : badge, défi réussi) et
   * les compteurs changés, avec leur valeur d'avant.
   */
  function echanger(doc, envoye) {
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
      vieille.replaceWith(copie);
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
    const haut = typeof options.haut === 'number' ? options.haut : (ancre ? ancre.getBoundingClientRect().top : null);
    // Ligne d'une liste repérée (id, dans une zone) qui porte le formulaire : si elle disparaît (titre coché qui quitte
    // « À cocher » d'un défi), la phrase du geste prend sa place, dans une ligne à elle.
    const ligne = form && form.isConnected ? form.closest('li') : null;
    const place = ligne && ligne.parentElement.id && ligne.closest(ZONE)
      ? { liste: ligne.parentElement.id, rang: [...ligne.parentElement.children].indexOf(ligne) } : null;
    // Formulaire qui disparaît d'un bloc qui le prévoit (Tout cocher, dernier épisode : panneau « Ton suivi ») : la phrase
    // se pose après son repère [data-phrase-apres], près du geste, plutôt que sous le titre où elle pousserait la page.
    const bloc = form && form.isConnected && form.closest('[data-phrase-bloc]');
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
    const poser = () => {
      const geste = options.geste || null;
      if (geste) geste.remove();
      const dehors = [...doc.querySelectorAll('[data-geste]')].find((g) => !g.closest(ZONE));
      const { apparus, comptes } = echanger(doc, form);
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
        const lieu = form && retrouver({ form: cleForm(form) });
        const liste = !lieu && place ? document.getElementById(place.liste) : null;
        const abri = !lieu && !liste && bloc && document.querySelector('[data-phrase-apres]');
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
        } else if (h1) {
          h1.after(phrase);
        }
      }
      const erreur = document.querySelector(`${ZONE} [aria-invalid="true"]`);
      const equivalent = retrouver(focus);
      let cible = erreur || equivalent;
      if (!cible && phrase && phrase.isConnected) {
        cible = phrase.querySelector('button') || phrase;
        if (cible === phrase) phrase.tabIndex = -1;
      }
      if (cible) {
        cible.focus({ preventScroll: true });
        if (haut !== null && (cible === equivalent || (repli && repli.contains(cible)))) {
          const boite = defileur(cible);
          const ecart = cible.getBoundingClientRect().top - haut;
          if (ecart) boite.scrollTo({ top: boite.scrollTop + ecart, behavior: 'instant' });
        } else {
          // Autre élément (phrase posée ailleurs) : amené à l'écran s'il en sort, au plus près.
          cible.scrollIntoView({ block: 'nearest' });
        }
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
    // les clics restent reçus par la page pendant le fondu.
    if (document.startViewTransition && !matchMedia('(prefers-reduced-motion: reduce)').matches) {
      await document.startViewTransition(poser).updateCallbackDone.catch(() => { if (resultat === null) poser(); });
    } else {
      poser();
    }
    return resultat;
  }

  window.kinzoZones = {
    /** true si une zone doit être relue ; suffit : le JSON de l'action a tout mis à jour (zones data-zone-json). */
    aRelire: (suffit) => hautes(document).some((z) => !suffit || !z.hasAttribute('data-zone-json')),
    rafraichir,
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
        const ancien = new Set([...document.querySelectorAll(`${ZONE} .message`)].map((m) => m.textContent));
        return rafraichir({ form }, doc).then((fait) => {
          if (!fait) { location.assign(location.href); return; }
          const message = [...document.querySelectorAll(`${ZONE} .message`)].find((m) => !ancien.has(m.textContent));
          // Phrase data-sans-focus (vote) : annoncée seulement, le focus reste sur le bouton utilisé.
          if (message && !message.hasAttribute('data-sans-focus') && !document.querySelector(`${ZONE} [aria-invalid="true"]`)) { message.tabIndex = -1; message.focus({ preventScroll: true }); }
          // Phrase focalisée hors de l'écran (sous les boutons, sur téléphone) : amenée au plus près, sans saut.
          if (message && document.activeElement === message) message.scrollIntoView({ block: 'nearest' });
          const annonce = document.querySelector('[data-suivi-annonce]');
          const texte = message || (fait.matches && fait.matches('[data-geste]') ? fait : null);
          // Phrase qui a reçu le focus : déjà lue, pas annoncée une seconde fois.
          if (annonce && texte && !texte.contains(document.activeElement)) { annonce.textContent = ''; setTimeout(() => { annonce.textContent = texte.textContent.trim(); }, 50); }
        });
      })
      .catch(normal);
  });
})();
