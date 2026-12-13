/* SPDX-License-Identifier: GPL-3.0-or-later */
/* Page de recherche (/recherche/) : résultats mis à jour sans recharger quand on tape (délai court, 2 lettres au moins
   ou champ vide pour la découverte, requête précédente annulée), quand on change de type, de genre, d'années, de tri,
   d'initiale ou de page. Données et textes : /recherche/resultats.json, mêmes paramètres que l'adresse, qui suit (retour
   arrière compris). Genre, sortie, tri et initiale : menus de vrais liens (partials/menu-deroulant) ; un choix applique
   la recherche, referme le menu et rend le focus à son bouton, qui montre la nouvelle valeur ; le menu se ferme aussi
   quand la tabulation en sort (Échap et clic à côté : site.js). Type Anime : la liste Genre devient Catégorie (choix
   marqués par data-listes, ceux de l'autre liste masqués, genre remis à « Tous » s'il n'y existe pas). Une année tapée ne crée qu'une entrée d'historique (les
   chiffres suivants la remplacent). Affichage (cartes, affiches, liste ; titres par ligne) : appliqué sans recharger, écrit
   dans l'adresse et gardé dans le navigateur (préférence légère). Résultats construits en clonant le modèle de la page
   (template[data-modele-resultat]) : textes par textContent, liens et images vérifiés (chemins locaux), jamais de HTML
   reçu. Sans JavaScript : la page marche par l'adresse (liens, « Appliquer »). */
(() => {
  'use strict';
  const page = document.querySelector('[data-recherche-page]');
  if (!page || page.dataset.rechercheInit !== undefined) return;
  page.dataset.rechercheInit = '';
  const form = page.querySelector('form[data-recherche-filtres]');
  const champ = form.querySelector('input[name="q"]');
  const caches = {};
  ['type', 'genre', 'tri', 'lettre', 'vue', 'par'].forEach((n) => { caches[n] = form.querySelector('[data-recherche-' + n + ']'); });
  const annees = { de: form.querySelector('input[name="de"]'), a: form.querySelector('input[name="a"]') };
  // Menus des filtres (details[data-filtre]) et leurs choix (data-valeur ; Sortie : data-de, data-a).
  const choix = form.querySelector('.recherche__choix');
  const menus = {};
  form.querySelectorAll('details[data-filtre]').forEach((d) => { menus[d.dataset.filtre] = d; });
  const liensMenu = (nom) => [...menus[nom].querySelectorAll('a[data-valeur]')];
  const valeurs = (nom) => liensMenu(nom).map((a) => a.dataset.valeur).filter(Boolean);
  // « Sortie » : choix tout faits (années De et À données par le serveur), « Période précise » (champs De et À) ou toutes.
  const champSortie = form.querySelector('[data-recherche-sortie]');
  const SORTIES = liensMenu('sortie').filter((o) => o.dataset.de || o.dataset.a)
    .map((o) => ({ cle: o.dataset.valeur, de: o.dataset.de ? Number(o.dataset.de) : null, a: o.dataset.a ? Number(o.dataset.a) : null }));
  const sortieDe = (de, a) => (de === null && a === null ? '' : (SORTIES.find((s) => s.de === de && s.a === a) || { cle: 'precis' }).cle);
  // Choix du menu Sortie : « Période précise » demandée (e.precis), sinon celui que disent les années.
  const cleSortie = (e) => (e.precis ? 'precis' : sortieDe(e.de, e.a));
  const zone = page.querySelector('[data-recherche-resultats]');
  const titre = zone.querySelector('[data-r-titre]');
  const statut = zone.querySelector('[data-r-statut]');
  const aide = zone.querySelector('[data-r-aide]');
  const liste = zone.querySelector('[data-r-liste]');
  const pages = zone.querySelector('[data-r-pages]');
  const numeros = zone.querySelector('[data-r-numeros]');
  const precedente = zone.querySelector('[data-r-precedente]');
  const suivante = zone.querySelector('[data-r-suivante]');
  const groupePar = zone.querySelector('[data-r-par]');
  const videZones = [...zone.querySelectorAll('[data-r-vide]')];
  const sansFiltre = zone.querySelector('[data-r-sans-filtre]');
  const liensGenre = [...zone.querySelectorAll('a[data-genre]')];
  const modele = page.querySelector('template[data-modele-resultat]');
  const liensType = [...page.querySelectorAll('a[data-type]')];
  const liensVue = [...zone.querySelectorAll('a[data-vue]')];
  const liensPar = [...zone.querySelectorAll('a[data-par]')];
  const TYPES = { film: 'Film', serie: 'Série', anime: 'Anime' };
  const VUES = ['cartes', 'affiches', 'liste'];
  const TRIS = ['pertinence', 'popularite', 'note', 'annee', 'az', 'za'];
  const LETTRES = valeurs('lettre');
  // Genre (Tout, Films, Séries) ou Catégorie (Anime) : un seul menu, chaque choix marqué par ses listes (data-listes).
  const listeDe = (type) => (type === 'anime' ? 'anime' : 'genre');
  const dansListe = (el, type) => (el.dataset.listes || '').split(' ').includes(listeDe(type));
  const genresDe = (type) => liensMenu('genre').filter((a) => a.dataset.valeur && dansListe(a, type)).map((a) => a.dataset.valeur);
  const MOTS_GENRE = {
    genre: { nom: 'Genre', noms: 'Genres', vide: 'd\'un genre', nav: 'Découvrir par genre' },
    anime: { nom: 'Catégorie', noms: 'Catégories', vide: 'd\'une catégorie', nav: 'Découvrir par catégorie' },
  };
  const champGenre = form.querySelector('.recherche__champ--genre');
  const anneeMin = Number(annees.de.min);
  const anneeMax = Number(annees.de.max);
  // Tailles affichées des affiches et titres par ligne par défaut, donnés par le serveur (une seule source).
  let affichage = { tailles: {}, par: { cartes: 2, affiches: 5, liste: 2 } };
  try { affichage = Object.assign(affichage, JSON.parse(liste.dataset.affichage || '{}')); } catch (e) { /* valeurs par défaut */ }
  const CLE_PREFS = 'kinzo-recherche-affichage';
  form.querySelector('[data-recherche-appliquer]').hidden = true;

  function prefs() {
    try {
      const p = JSON.parse(localStorage.getItem(CLE_PREFS) || '{}');
      return { vue: VUES.includes(p.vue) ? p.vue : null, par: p.par && typeof p.par === 'object' ? p.par : {} };
    } catch (e) { return { vue: null, par: {} }; }
  }
  function garder(p) {
    try { localStorage.setItem(CLE_PREFS, JSON.stringify(p)); } catch (e) { /* stockage refusé : choix valable jusqu'au départ */ }
  }
  const parValide = (n) => [2, 3, 4, 5].includes(n);
  const anneeLue = (v) => (/^[0-9]{4}$/.test(String(v)) && +v >= anneeMin && +v <= anneeMax ? +v : null);
  const triDefaut = (q) => (q ? 'pertinence' : 'popularite');

  // État lu dans une adresse, validé comme le serveur ; affichage : adresse, sinon préférence gardée, sinon défaut.
  function lire(url) {
    const p = url.searchParams;
    const q = (p.get('q') || '').trim();
    const n = parseInt(p.get('page') || '1', 10);
    let de = anneeLue(p.get('de'));
    let a = anneeLue(p.get('a'));
    if (de !== null && a !== null && de > a) [de, a] = [a, de];
    // Adresse d'un formulaire envoyé sans JavaScript : le choix tout fait l'emporte, comme au serveur.
    const demande = p.get('sortie');
    const fait = demande === '' ? { de: null, a: null } : SORTIES.find((s) => s.cle === demande);
    if (demande !== null && demande !== 'precis' && fait) ({ de, a } = fait);
    const t = p.get('tri');
    const pr = prefs();
    const vue = VUES.includes(p.get('vue')) ? p.get('vue') : (pr.vue || 'cartes');
    const parAdresse = parseInt(p.get('par') || '', 10);
    const parGarde = parseInt(pr.par[vue], 10);
    const type = ['film', 'serie', 'anime'].includes(p.get('type')) ? p.get('type') : 'tout';
    return {
      q,
      type,
      genre: genresDe(type).includes(p.get('genre')) ? p.get('genre') : '',
      tri: TRIS.includes(t) && (t !== 'pertinence' || q) ? t : triDefaut(q),
      de, a,
      precis: demande === 'precis' || sortieDe(de, a) === 'precis',
      lettre: LETTRES.includes(p.get('lettre')) ? p.get('lettre') : '',
      page: n > 0 ? Math.min(n, 500) : 1,
      vue,
      par: parValide(parAdresse) ? parAdresse : (parValide(parGarde) ? parGarde : affichage.par[vue]),
    };
  }
  // Adresse d'un état, paramètres dans l'ordre du serveur, valeurs par défaut omises.
  function adresse(e, base) {
    const p = new URLSearchParams();
    if (e.q) p.set('q', e.q);
    if (e.type !== 'tout') p.set('type', e.type);
    if (e.genre) p.set('genre', e.genre);
    if (e.tri !== triDefaut(e.q)) p.set('tri', e.tri);
    if (e.de !== null) p.set('de', String(e.de));
    if (e.a !== null) p.set('a', String(e.a));
    if (e.precis && sortieDe(e.de, e.a) !== 'precis') p.set('sortie', 'precis');
    if (e.lettre) p.set('lettre', e.lettre);
    if (e.page > 1) p.set('page', String(e.page));
    if (base === '/recherche/') {
      if (e.vue !== 'cartes') p.set('vue', e.vue);
      if (e.vue !== 'liste' && e.par !== affichage.par[e.vue]) p.set('par', String(e.par));
    }
    const s = p.toString();
    return base + (s ? '?' + s : '');
  }
  const avec = (e, change) => Object.assign({}, e, change);
  const cle = () => [...crypto.getRandomValues(new Uint8Array(16))].map((o) => o.toString(16).padStart(2, '0')).join('');
  const local = (lien) => typeof lien === 'string' && /^\/(film|serie|anime)\/\d+\/$/.test(lien);

  let etat = lire(new URL(location.href));
  let requete = null;
  let delai = 0;
  // Champ dont les choix successifs remplacent l'entrée d'historique (clavier dans une liste) jusqu'à ce qu'il perde le focus.
  let session = null;

  // Affiches : un seul résultat est mis en avant (affiches-1, recherche.css :only-child).
  const taille = (e) => affichage.tailles[e.vue === 'affiches' ? 'affiches-' + (liste.children.length === 1 ? 1 : e.par) : e.vue] || '';
  function tailles(racine, e) {
    const t = taille(e);
    if (!t) return;
    racine.querySelectorAll('img[srcset]').forEach((i) => { i.sizes = t; });
    racine.querySelectorAll('template').forEach((m) => tailles(m.content, e));
  }

  function element(r, retour) {
    const li = modele.content.firstElementChild.cloneNode(true);
    const q = (nom) => li.querySelector('[data-r="' + nom + '"]');
    q('lien').href = local(r.lien) ? r.lien : '/recherche/';
    // Langue d'un titre en écriture non latine (donnée par le serveur, code de langue vérifié ici aussi).
    const langue = (l) => (typeof l === 'string' && /^[a-z]{2,3}$/.test(l) ? l : '');
    li.querySelectorAll('[data-r="titre"]').forEach((t) => {
      t.textContent = r.titre || '';
      if (langue(r.langueTitre)) t.lang = langue(r.langueTitre);
    });
    if (r.original) {
      q('original').textContent = r.original;
      if (langue(r.langueOriginal)) q('original').lang = langue(r.langueOriginal);
    } else {
      q('original').remove();
    }
    const pastille = q('type');
    pastille.textContent = TYPES[r.type] || r.typeLibelle || '';
    pastille.className = 'pastille' + (r.type !== 'film' && TYPES[r.type] ? ' pastille--' + r.type : '');
    const badge = q('badge');
    badge.textContent = pastille.textContent;
    badge.className = pastille.className + ' resultat__badge';
    // Film d'animation japonaise : seconde étiquette « Anime » (sur la carte et sur l'affiche) ; sinon retirée du modèle.
    ['type-anime', 'badge-anime'].forEach((n) => { if (r.filmAnime === true) q(n).hidden = false; else q(n).remove(); });
    q('annee').textContent = r.annee ? ' ' + r.annee : '';
    // Type et année dans les noms des boutons (App\Oeuvres\Format::titrePrecis) : deux titres homonymes restent distincts.
    const precision = ' (' + (TYPES[r.type] || 'Film').toLowerCase() + (r.annee ? ', ' + r.annee : '') + ')';
    li.querySelectorAll('[data-r="precision"]').forEach((p) => { p.textContent = precision; });
    const etatTitre = q('etat');
    etatTitre.textContent = r.etat || '';
    etatTitre.dataset.suiviLibelle = r.media + ':' + r.id;
    const boite = q('affiche');
    boite.className = 'affiche affiche--' + (TYPES[r.type] ? r.type : 'film') + ' resultat__affiche';
    const img = boite.querySelector('img');
    if (r.affiche && typeof r.affiche.src === 'string' && r.affiche.src.startsWith('/images/')) {
      img.src = r.affiche.src;
      img.srcset = r.affiche.srcset || '';
      img.sizes = taille(etat);
      img.hidden = false;
      boite.querySelector('.resultat__repli').remove();
    } else if (img) {
      img.remove();
    }
    const actions = q('actions');
    const vu = actions && (actions.querySelector('.resultat__vu') || q('vu'));
    const toutVu = actions && (actions.querySelector('.resultat__tout-vu') || q('tout-vu'));
    const ajout = actions && (actions.querySelector('.resultat__ajout') || q('ajout'));
    const dans = actions && actions.querySelector('[data-suivi-dans-liste]');
    const membre = page.hasAttribute('data-membre');
    if (vu && r.media === 'serie') vu.remove();
    // Film déjà vu : « Revu », comme sur sa fiche (chaque visionnage compte).
    else if (q('vu-libelle') && r.statut === 'vu') q('vu-libelle').textContent = 'Revu';
    // « Tout vu » : série ou anime pas fini (r.toutVu pour un membre), toute série pour un visiteur.
    if (toutVu && (r.media === 'film' || (membre && !r.toutVu))) toutVu.remove();
    else if (toutVu) toutVu.dataset.suiviConfirmer = 'Tout cocher ' + r.titre + ' ?';
    if (ajout && membre && !r.ajout) ajout.remove();
    // Visiteur : liens de création de compte qui gardent le geste, titre et phrase repris par la fenêtre du compte.
    if (!membre && r.gestes) {
      [[vu, r.gestes.vu], [toutVu, r.gestes.vu], [ajout, r.gestes.ajout]].forEach(([a, g]) => {
        if (!a || a.tagName !== 'A' || !g || typeof g.href !== 'string' || !/^\/[^/\\]/.test(g.href)) return;
        a.href = g.href;
        if (g.titre) { a.dataset.gesteTitre = g.titre; a.dataset.gesteAnnonce = g.annonce || ''; }
      });
    }
    // « Dans Ma liste » : onglet du statut du titre ; caché avant l'ajout (suivi.js le montre).
    if (dans) {
      dans.dataset.suiviDansListe = r.media + ':' + r.id;
      dans.id = 'dans-liste-' + r.media + '-' + r.id;
      dans.href = '/liste/?statut=' + (r.statut && /^[a-z_]+$/.test(r.statut) ? r.statut : 'a_voir');
      dans.hidden = !!r.ajout;
    }
    // Formulaires du membre : titre visé, clé d'idempotence neuve par formulaire, retour sur la page affichée.
    actions && actions.querySelectorAll('form').forEach((f) => {
      const champs = { media: r.media, id: String(r.id), cle: cle(), retour };
      Object.keys(champs).forEach((n) => { const c = f.querySelector('input[name="' + n + '"]'); if (c) c.value = champs[n]; });
    });
    if (actions && !actions.firstElementChild) actions.remove();
    return li;
  }

  // Sans résultat : lien qui enlève tous les filtres (s'il y en a), genres vers la découverte du même type.
  function montrerVide(vide, e) {
    videZones.forEach((z) => { z.hidden = !vide; });
    if (sansFiltre) {
      sansFiltre.hidden = !(vide && e.q && (e.type !== 'tout' || e.genre || e.de !== null || e.a !== null || e.lettre));
      sansFiltre.querySelector('a').href = adresse(avec(e, { type: 'tout', genre: '', tri: triDefaut(e.q), de: null, a: null, precis: false, lettre: '', page: 1 }), '/recherche/');
    }
    liensGenre.forEach((a) => {
      a.href = adresse(avec(e, { q: '', genre: a.dataset.genre, tri: 'popularite', de: null, a: null, precis: false, lettre: '', page: 1 }), '/recherche/');
      a.parentElement.hidden = (!e.q && a.dataset.genre === e.genre) || !dansListe(a, e.type);
    });
  }

  // Pages : bloc de 5 numéros qui contient la page courante, précédente et suivante.
  function paginer(e, total) {
    const derniere = Math.min(total, 500);
    pages.hidden = !(derniere > 1);
    precedente.hidden = !(e.page > 1);
    suivante.hidden = !(e.page < derniere);
    precedente.href = adresse(avec(e, { page: Math.max(1, Math.min(e.page - 1, derniere)) }), '/recherche/');
    suivante.href = adresse(avec(e, { page: Math.min(e.page + 1, Math.max(1, derniere)) }), '/recherche/');
    const debut = Math.floor((Math.min(e.page, Math.max(1, derniere)) - 1) / 5) * 5 + 1;
    const items = [];
    for (let k = debut; k <= Math.min(debut + 4, derniere); k++) {
      const li = document.createElement('li');
      const a = document.createElement('a');
      a.href = adresse(avec(e, { page: k }), '/recherche/');
      a.dataset.page = String(k);
      if (k === e.page) a.setAttribute('aria-current', 'page');
      const sr = document.createElement('span');
      sr.className = 'sr';
      sr.textContent = 'Page ';
      a.append(sr, String(k));
      li.append(a);
      items.push(li);
    }
    numeros.replaceChildren(...items);
  }

  function afficher(d, e) {
    const retour = adresse(e, '/recherche/');
    const vide = d.resultats.length === 0;
    titre.textContent = d.titre || 'Recherche';
    statut.textContent = d.statut || '';
    statut.classList.remove('etat-oeuvres');
    aide.textContent = d.aide || '';
    aide.hidden = !d.aide;
    montrerVide(vide, e);
    liste.replaceChildren(...d.resultats.map((r) => element(r, retour)));
    tailles(liste, e);
    liste.hidden = vide;
    paginer(e, d.pages);
  }

  // Affichage : classes de la grille, choix marqués, taille des affiches, champs cachés du formulaire.
  function appliquerVue(e) {
    liste.classList.remove(...VUES.map((v) => 'resultats--' + v), 'resultats--par-2', 'resultats--par-3', 'resultats--par-4', 'resultats--par-5');
    liste.classList.add('resultats--' + e.vue, 'resultats--par-' + e.par);
    liensVue.forEach((a) => { if (a.dataset.vue === e.vue) a.setAttribute('aria-current', 'true'); else a.removeAttribute('aria-current'); });
    liensPar.forEach((a) => { if (Number(a.dataset.par) === e.par) a.setAttribute('aria-current', 'true'); else a.removeAttribute('aria-current'); });
    groupePar.hidden = e.vue === 'liste';
    tailles(liste, e);
    tailles(modele.content, e);
    const champs = { vue: e.vue !== 'cartes' ? e.vue : '', par: e.vue !== 'liste' && e.par !== affichage.par[e.vue] ? String(e.par) : '' };
    Object.keys(champs).forEach((n) => { caches[n].value = champs[n]; caches[n].disabled = !champs[n]; });
  }

  // État après le choix d'un lien de menu : ce seul filtre changé, page remise à 1.
  function selon(e, nom, a) {
    const v = a.dataset.valeur;
    if (nom === 'sortie') {
      if (v === 'precis') return avec(e, { precis: true, page: 1 });
      const s = SORTIES.find((x) => x.cle === v) || { de: null, a: null };
      return avec(e, { de: s.de, a: s.a, precis: false, page: 1 });
    }
    return avec(e, { [nom]: v, page: 1 });
  }

  // Formulaire et liens à l'image de l'état (jamais le champ en cours de saisie).
  function formulaire(e) {
    if (champ.value.trim() !== e.q && document.activeElement !== champ) champ.value = e.q;
    ['de', 'a'].forEach((n) => { if (document.activeElement !== annees[n]) annees[n].value = e[n] === null ? '' : String(e[n]); });
    // Menus : liens qui gardent les autres filtres, choix courant marqué et écrit dans le bouton ; « Pertinence » seulement
    // avec un texte tapé.
    const courants = { genre: e.genre, sortie: cleSortie(e), tri: e.tri, lettre: e.lettre };
    // Genre ou Catégorie selon le type : nom de la liste (visible, lu par les lecteurs d'écran), choix de cette liste seuls.
    const mots = MOTS_GENRE[listeDe(e.type)];
    champGenre.querySelector('.recherche__nom').textContent = mots.nom;
    menus.genre.querySelector('summary .sr').textContent = mots.nom + ' : ';
    menus.genre.querySelector('nav').setAttribute('aria-label', mots.noms);
    const motVide = zone.querySelector('[data-r-mot-genre]');
    if (motVide) motVide.textContent = mots.vide;
    zone.querySelector('[data-r-genres]').setAttribute('aria-label', mots.nav);
    Object.keys(menus).forEach((nom) => {
      let valeur = '';
      liensMenu(nom).forEach((a) => {
        if (nom === 'tri' && a.dataset.valeur === 'pertinence') a.hidden = !e.q;
        if (nom === 'genre') a.hidden = !dansListe(a, e.type);
        a.href = adresse(selon(e, nom, a), '/recherche/');
        const courant = a.dataset.valeur === courants[nom];
        if (courant) { a.setAttribute('aria-current', 'page'); valeur = a.textContent.trim(); } else a.removeAttribute('aria-current');
      });
      menus[nom].querySelector('[data-menu-valeur]').textContent = valeur;
    });
    // « Période précise » : champs De et À montrés (recherche.css), envoyée avec eux par le formulaire.
    choix.toggleAttribute('data-precis', courants.sortie === 'precis');
    champSortie.disabled = courants.sortie !== 'precis';
    const cachees = { type: e.type === 'tout' ? '' : e.type, genre: e.genre, tri: e.tri !== triDefaut(e.q) ? e.tri : '', lettre: e.lettre };
    Object.keys(cachees).forEach((n) => { caches[n].value = cachees[n]; caches[n].disabled = !cachees[n]; });
    liensType.forEach((a) => {
      const t = a.dataset.type;
      // Genre gardé s'il existe dans la liste du type visé, sinon remis à « Tous ».
      a.href = adresse(avec(e, { type: t, genre: genresDe(t).includes(e.genre) ? e.genre : '', page: 1 }), '/recherche/');
      if (t === e.type) a.setAttribute('aria-current', 'page'); else a.removeAttribute('aria-current');
    });
    liensVue.forEach((a) => { a.href = adresse(avec(e, { vue: a.dataset.vue, par: affichage.par[a.dataset.vue] }), '/recherche/'); });
    liensPar.forEach((a) => { a.href = adresse(avec(e, { par: Number(a.dataset.par) }), '/recherche/'); });
    appliquerVue(e);
    document.title = (e.q ? 'Recherche : ' + e.q : 'Recherche') + ' · Kinzo';
  }

  function charger(e, historique) {
    if (requete) requete.abort();
    requete = new AbortController();
    const signal = requete.signal;
    etat = e;
    formulaire(e);
    if (historique === 'ajouter') history.pushState(null, '', adresse(e, '/recherche/'));
    else if (historique === 'remplacer') history.replaceState(null, '', adresse(e, '/recherche/'));
    zone.setAttribute('aria-busy', 'true');
    fetch(adresse(e, '/recherche/resultats.json'), { headers: { Accept: 'application/json' }, credentials: 'same-origin', signal })
      .then((r) => {
        if (r.status === 429) throw new Error('debit');
        if (!r.ok) throw new Error('serveur');
        return r.json();
      })
      .then((d) => {
        if (signal.aborted) return;
        afficher({ resultats: Array.isArray(d.resultats) ? d.resultats : [], page: Number(d.page) || 1, pages: Number(d.pages) || 0, titre: String(d.titre || ''), statut: String(d.statut || ''), aide: String(d.aide || '') }, e);
      })
      .catch((err) => {
        if (signal.aborted) return;
        // Mêmes textes que la page rendue par le serveur (OeuvresController::textesRecherche).
        titre.textContent = err.message === 'debit' ? 'Recherche en pause' : 'Recherche indisponible pour le moment';
        statut.textContent = err.message === 'debit' ? 'Beaucoup de recherches d\'un coup : attends une minute avant de recommencer.' : 'La recherche passe par TMDB, qui ne répond pas pour le moment. Réessaie dans une minute.';
        statut.classList.add('etat-oeuvres');
        aide.hidden = true;
        montrerVide(false, e);
        liste.replaceChildren();
        liste.hidden = true;
        pages.hidden = true;
      })
      .finally(() => { if (!signal.aborted) zone.removeAttribute('aria-busy'); });
  }

  // État tiré du formulaire : texte et années (les menus tiennent l'état) ; tri par défaut suivi quand on passe de la
  // découverte à un texte (et retour).
  function depuisFormulaire() {
    const q = champ.value.trim();
    let t = etat.tri;
    if (t === triDefaut(etat.q) && !!q !== !!etat.q) t = triDefaut(q);
    if (t === 'pertinence' && !q) t = 'popularite';
    let de = anneeLue(annees.de.value);
    let a = anneeLue(annees.a.value);
    if (de !== null && a !== null && de > a) [de, a] = [a, de];
    return avec(etat, { q, tri: t, de, a, page: 1 });
  }
  function choisir(el, attente) {
    clearTimeout(delai);
    delai = setTimeout(() => {
      const mode = session === el ? 'remplacer' : 'ajouter';
      session = el;
      charger(depuisFormulaire(), mode);
    }, attente);
  }

  champ.addEventListener('input', () => {
    clearTimeout(delai);
    const q = champ.value.trim();
    if (q.length === 1) return;
    delai = setTimeout(() => { if (q !== etat.q) charger(depuisFormulaire(), 'remplacer'); }, 300);
  });
  form.addEventListener('submit', (ev) => {
    ev.preventDefault();
    clearTimeout(delai);
    session = null;
    charger(depuisFormulaire(), 'ajouter');
  });
  // Années : quatre chiffres ou champ vidé ; une année hors bornes attend d'être corrigée.
  Object.values(annees).forEach((c) => {
    c.addEventListener('input', () => {
      const v = c.value.trim();
      if (v === '' || anneeLue(v) !== null) choisir(c, 600);
    });
  });
  // Initiales : panneau élargi à 18 rem (six lettres par rangée, sans défilement) quand le formulaire a la place, calé
  // sous le bouton sans sortir du formulaire ; sans JavaScript, à la largeur du bouton (recherche.css).
  function placer(menu) {
    const liste = menu.querySelector('.menu-deroulant-liste');
    liste.style.removeProperty('--largeur');
    liste.style.removeProperty('--decalage');
    if (!menu.open || !menu.classList.contains('menu-deroulant--grille')) return;
    const rem = parseFloat(getComputedStyle(document.documentElement).fontSize) || 16;
    const zone = form.getBoundingClientRect();
    const bouton = menu.getBoundingClientRect();
    const largeur = Math.min(18 * rem, zone.width);
    if (largeur <= bouton.width) return;
    const decalage = bouton.left + largeur > zone.right ? Math.max(zone.left - bouton.left, bouton.width - largeur) : 0;
    liste.style.setProperty('--largeur', largeur + 'px');
    liste.style.setProperty('--decalage', decalage + 'px');
  }
  // Menu ouvert : choix courant amené dans le panneau (comme une liste native), puis panneau amené dans l'écran s'il
  // dépasse en bas (il s'ouvre toujours sous le bouton). L'événement toggle ne remonte pas : capture.
  form.addEventListener('toggle', (ev) => {
    const menu = ev.target;
    if (!(menu instanceof HTMLDetailsElement) || !menu.matches('details[data-filtre]')) return;
    placer(menu);
    if (!menu.open) return;
    const liste = menu.querySelector('.menu-deroulant-liste');
    const courant = liste.querySelector('a[aria-current]');
    if (courant) liste.scrollTop = Math.max(0, courant.offsetTop - (liste.clientHeight - courant.offsetHeight) / 2);
    liste.scrollIntoView({ block: 'nearest' });
  }, true);
  window.addEventListener('resize', () => Object.values(menus).forEach(placer));
  // Menu appuyé au pointeur : Safari ne donne pas le focus à un lien cliqué mais à main (tabindex -1) dès l'appui ; le
  // menu fermé à ce moment, le clic tombait à côté et le choix ne s'appliquait pas. Une touche efface la marque.
  let appui = null;
  document.addEventListener('pointerdown', (ev) => { appui = ev.target.closest ? ev.target.closest('details[data-filtre]') : null; }, true);
  document.addEventListener('keydown', () => { appui = null; }, true);
  form.addEventListener('focusout', (ev) => {
    if (ev.target === session) session = null;
    // Tabulation au-delà du dernier choix : le menu, posé par-dessus les résultats, se referme (brique menu-deroulant).
    const menu = ev.target.closest && ev.target.closest('details[data-filtre][open]');
    if (menu && menu !== appui && ev.relatedTarget && !menu.contains(ev.relatedTarget)) menu.open = false;
  });

  page.addEventListener('click', (ev) => {
    const a = ev.target.closest && ev.target.closest('a[data-type], a[data-page], a[data-r-precedente], a[data-r-suivante], a[data-vue], a[data-par], a[data-genre], [data-r-sans-filtre] a, details[data-filtre] a[data-valeur]');
    if (!a || ev.button !== 0 || ev.metaKey || ev.ctrlKey || ev.shiftKey || ev.altKey) return;
    ev.preventDefault();
    session = null;
    // Choix d'un menu : appliqué au texte tapé et aux années du moment ; « Période précise » montre De et À sans relancer.
    const menu = a.closest('details[data-filtre]');
    if (menu) {
      clearTimeout(delai);
      menu.open = false;
      const e = selon(depuisFormulaire(), menu.dataset.filtre, a);
      if (menu.dataset.filtre === 'sortie' && a.dataset.valeur === 'precis') {
        etat = e;
        formulaire(e);
        history.replaceState(null, '', adresse(e, '/recherche/'));
        annees.de.focus();
        return;
      }
      charger(e, 'ajouter');
      menu.querySelector('summary').focus();
      return;
    }
    // Affichage : rien à relire, la grille change sur place ; le choix est gardé pour les prochaines recherches.
    if (a.dataset.vue || a.dataset.par) {
      const p = prefs();
      const e = a.dataset.vue ? avec(etat, { vue: a.dataset.vue, par: parValide(parseInt(p.par[a.dataset.vue], 10)) ? parseInt(p.par[a.dataset.vue], 10) : affichage.par[a.dataset.vue] }) : avec(etat, { par: Number(a.dataset.par) });
      if (a.dataset.par) p.par[e.vue] = e.par;
      p.vue = e.vue;
      garder(p);
      etat = e;
      formulaire(e);
      history.replaceState(null, '', adresse(e, '/recherche/'));
      return;
    }
    charger(lire(new URL(a.href, location.href)), 'ajouter');
    if (a.closest('[data-r-pages]')) titre.scrollIntoView({ block: 'start' });
  });
  window.addEventListener('popstate', () => charger(lire(new URL(location.href)), null));
  // Page rendue par le serveur (ou rendue du cache après un retour) : formulaire et affichage remis à l'image de
  // l'adresse ; un navigateur qui restaure les champs d'un formulaire (Firefox) ne montre jamais d'autre choix que la page.
  const depart = adresse(etat, '/recherche/');
  formulaire(etat);
  if (depart !== location.pathname + location.search) history.replaceState(null, '', depart);
  window.addEventListener('pageshow', (ev) => { if (ev.persisted) { etat = lire(new URL(location.href)); formulaire(etat); } });
})();
