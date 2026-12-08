/* SPDX-License-Identifier: GPL-3.0-or-later */
/* Page de recherche (/recherche/) : résultats mis à jour sans recharger quand on tape (délai court, 2 lettres au moins
   ou champ vide pour la découverte, requête précédente annulée), quand on change de type, de genre, de tri ou de page.
   Données : /recherche/resultats.json, mêmes paramètres que l'adresse, qui suit (retour arrière compris).
   Résultats construits en clonant le modèle de la page (template[data-modele-resultat]) : textes par textContent,
   liens et images vérifiés (chemins locaux), jamais de HTML reçu. Sans JavaScript : la page marche par l'adresse. */
(() => {
  'use strict';
  const page = document.querySelector('[data-recherche-page]');
  if (!page || page.dataset.rechercheInit !== undefined) return;
  page.dataset.rechercheInit = '';
  const form = page.querySelector('form[data-recherche-filtres]');
  const champ = form.querySelector('input[name="q"]');
  const typeCache = form.querySelector('[data-recherche-type]');
  const genre = form.querySelector('select[name="genre"]');
  const tri = form.querySelector('select[name="tri"]');
  const zone = page.querySelector('[data-recherche-resultats]');
  const titre = zone.querySelector('[data-r-titre]');
  const statut = zone.querySelector('[data-r-statut]');
  const liste = zone.querySelector('[data-r-liste]');
  const pages = zone.querySelector('[data-r-pages]');
  const precedente = zone.querySelector('[data-r-precedente]');
  const suivante = zone.querySelector('[data-r-suivante]');
  const videZones = [...zone.querySelectorAll('[data-r-vide]')];
  const sansFiltre = zone.querySelector('[data-r-sans-filtre]');
  const liensGenre = [...zone.querySelectorAll('a[data-genre]')];
  const modele = page.querySelector('template[data-modele-resultat]');
  const liensType = [...page.querySelectorAll('a[data-type]')];
  const TYPES = { film: 'Film', serie: 'Série', anime: 'Anime' };
  form.querySelector('[data-recherche-appliquer]').hidden = true;

  let etat = lire(new URL(location.href));
  let requete = null;
  let delai = 0;

  function lire(url) {
    const p = url.searchParams;
    const n = parseInt(p.get('page') || '1', 10);
    return { q: (p.get('q') || '').trim(), type: p.get('type') || 'tout', genre: p.get('genre') || '', tri: p.get('tri') || 'pertinence', page: n > 0 && n <= 50 ? n : 1 };
  }
  function adresse(e, base) {
    const p = new URLSearchParams();
    if (e.q) p.set('q', e.q);
    if (e.type !== 'tout') p.set('type', e.type);
    if (e.genre) p.set('genre', e.genre);
    if (e.tri !== 'pertinence') p.set('tri', e.tri);
    if (e.page > 1) p.set('page', String(e.page));
    const s = p.toString();
    return base + (s ? '?' + s : '');
  }
  const cle = () => [...crypto.getRandomValues(new Uint8Array(16))].map((o) => o.toString(16).padStart(2, '0')).join('');
  const local = (lien) => typeof lien === 'string' && /^\/(film|serie|anime)\/\d+\/$/.test(lien);

  function phrase(d, e) {
    const n = d.resultats.length;
    if (n === 0) return e.q ? 'Rien trouvé. Vérifie l\'orthographe, tape un seul mot du titre ou essaie son titre original.' : 'Rien à proposer avec ces filtres. Change de type ou de genre.';
    if (e.q) return d.pages > 1 ? 'Page ' + d.page + ' sur ' + d.pages : (n > 1 ? n + ' titres trouvés' : '1 titre trouvé');
    const base = e.tri === 'note' ? 'Les mieux notés' : (e.tri === 'annee' ? 'Les plus récents' : 'Les plus populaires du moment');
    return base + (d.pages > 1 ? ', page ' + d.page + ' sur ' + d.pages : '');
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
    q('annee').textContent = r.annee ? ' ' + r.annee : '';
    const etatTitre = q('etat');
    etatTitre.textContent = r.etat || '';
    etatTitre.dataset.suiviLibelle = r.media + ':' + r.id;
    const boite = q('affiche');
    boite.className = 'affiche affiche--' + (TYPES[r.type] ? r.type : 'film') + ' resultat__affiche';
    const img = boite.querySelector('img');
    if (r.affiche && typeof r.affiche.src === 'string' && r.affiche.src.startsWith('/images/')) {
      img.src = r.affiche.src;
      img.srcset = r.affiche.srcset || '';
      img.sizes = '(min-width: 48rem) 9rem, 6.5rem';
      img.hidden = false;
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

  // Sans résultat : lien qui enlève type et genre (s'il y en a), genres vers la découverte du même type.
  function montrerVide(vide, e) {
    videZones.forEach((z) => { z.hidden = !vide; });
    if (sansFiltre) {
      sansFiltre.hidden = !(vide && e.q && (e.type !== 'tout' || e.genre));
      sansFiltre.querySelector('a').href = adresse({ q: e.q, type: 'tout', genre: '', tri: 'pertinence', page: 1 }, '/recherche/');
    }
    liensGenre.forEach((a) => {
      a.href = adresse({ q: '', type: e.type, genre: a.dataset.genre, tri: 'pertinence', page: 1 }, '/recherche/');
      a.parentElement.hidden = !e.q && a.dataset.genre === e.genre;
    });
  }

  function afficher(d, e) {
    const retour = adresse(e, '/recherche/');
    const vide = d.resultats.length === 0;
    titre.textContent = e.q ? (vide ? 'Rien trouvé pour « ' : 'Résultats pour « ') + e.q + ' »' : (vide ? 'À découvrir : rien avec ces filtres' : 'À découvrir');
    statut.textContent = phrase(d, e);
    statut.classList.remove('etat-oeuvres');
    montrerVide(vide, e);
    liste.replaceChildren(...d.resultats.map((r) => element(r, retour)));
    liste.hidden = d.resultats.length === 0;
    pages.hidden = !(d.pages > 1);
    precedente.hidden = !(e.page > 1);
    suivante.hidden = !(e.page < Math.min(d.pages, 50));
    precedente.href = adresse(Object.assign({}, e, { page: e.page - 1 }), '/recherche/');
    suivante.href = adresse(Object.assign({}, e, { page: e.page + 1 }), '/recherche/');
  }

  function formulaire(e) {
    if (champ.value.trim() !== e.q && document.activeElement !== champ) champ.value = e.q;
    genre.value = e.genre;
    // Sans texte, « Pertinence » est la popularité : l'option « Popularité » n'existe qu'avec un texte tapé.
    const pop = [...tri.options].find((o) => o.value === 'popularite');
    if (e.q && !pop) tri.add(new Option('Popularité', 'popularite'), 1);
    if (!e.q && pop) pop.remove();
    tri.options[0].textContent = e.q ? 'Pertinence' : 'Popularité';
    tri.value = [...tri.options].some((o) => o.value === e.tri) ? e.tri : 'pertinence';
    typeCache.value = e.type === 'tout' ? '' : e.type;
    typeCache.disabled = e.type === 'tout';
    liensType.forEach((a) => {
      const t = a.dataset.type;
      a.href = adresse(Object.assign({}, e, { type: t, page: 1 }), '/recherche/');
      if (t === e.type) a.setAttribute('aria-current', 'page'); else a.removeAttribute('aria-current');
    });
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
      .then((d) => { if (!signal.aborted) afficher({ resultats: Array.isArray(d.resultats) ? d.resultats : [], page: Number(d.page) || 1, pages: Number(d.pages) || 0 }, e); })
      .catch((err) => {
        if (signal.aborted) return;
        statut.textContent = err.message === 'debit' ? 'Beaucoup de recherches d\'un coup : attends une minute avant de recommencer.' : 'La recherche passe par TMDB, qui ne répond pas pour le moment. Réessaie dans une minute.';
        statut.classList.add('etat-oeuvres');
        montrerVide(false, e);
        liste.replaceChildren();
        liste.hidden = true;
        pages.hidden = true;
      })
      .finally(() => { if (!signal.aborted) zone.removeAttribute('aria-busy'); });
  }

  const depuisFormulaire = () => Object.assign({}, etat, { q: champ.value.trim(), genre: genre.value, tri: tri.value, page: 1 });

  champ.addEventListener('input', () => {
    clearTimeout(delai);
    const q = champ.value.trim();
    if (q.length === 1) return;
    delai = setTimeout(() => { if (q !== etat.q) charger(depuisFormulaire(), 'remplacer'); }, 300);
  });
  form.addEventListener('submit', (ev) => {
    ev.preventDefault();
    clearTimeout(delai);
    charger(depuisFormulaire(), 'ajouter');
  });
  genre.addEventListener('change', () => charger(depuisFormulaire(), 'ajouter'));
  tri.addEventListener('change', () => charger(depuisFormulaire(), 'ajouter'));
  page.addEventListener('click', (ev) => {
    const a = ev.target.closest && ev.target.closest('a[data-type], a[data-r-precedente], a[data-r-suivante]');
    if (!a || ev.button !== 0 || ev.metaKey || ev.ctrlKey || ev.shiftKey || ev.altKey) return;
    ev.preventDefault();
    charger(lire(new URL(a.href, location.href)), 'ajouter');
    if (a.hasAttribute('data-r-precedente') || a.hasAttribute('data-r-suivante')) titre.scrollIntoView({ block: 'start' });
  });
  window.addEventListener('popstate', () => charger(lire(new URL(location.href)), null));
})();
