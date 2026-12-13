/* SPDX-License-Identifier: GPL-3.0-or-later */
/* Fenêtre de recherche de l'en-tête (partials/recherche/fenetre), ouverte par site.js : recherche serveur pendant la
   frappe (brique composants/palette-commandes : 2 caractères, délai court, requête précédente annulée), résultats en
   vrais liens construits par clonage du modèle (textes posés par textContent, jamais de HTML reçu), flèches entre le
   champ et les résultats. Module demandé par site.js au survol, au focus ou à l'appui de la loupe, au plus tard à
   l'ouverture ; texte tapé avant son arrivée : cherché tout de suite. */
let branche = false;

/** Branche la recherche sur la fenêtre (une fois). */
export function brancher(fr) {
  if (branche) return;
  branche = true;
  const champ = fr.querySelector('[data-recherche-champ]');
  const liste = fr.querySelector('[data-recherche-liste]');
  const etat = fr.querySelector('[data-recherche-etat]');
  const tout = fr.querySelector('[data-recherche-tout]');
  const modele = fr.querySelector('template[data-recherche-modele]');
  const MAX = 8;
  let delai = 0;
  let requete = null;
  let derniere = '';

  const dire = (texte) => { etat.textContent = texte; };
  const vider = () => { liste.replaceChildren(); liste.hidden = true; };
  const afficher = (donnees, texte) => {
    const resultats = Array.isArray(donnees.resultats) ? donnees.resultats.slice(0, MAX) : [];
    vider();
    resultats.forEach((r) => {
      const li = modele.content.firstElementChild.cloneNode(true);
      const a = li.querySelector('a');
      // Lien local seulement : jamais une adresse d'un autre site, jamais javascript:.
      a.href = typeof r.lien === 'string' && /^\/(film|serie|anime)\/\d+\/$/.test(r.lien) ? r.lien : '/recherche/';
      const nom = li.querySelector('.fenetre-recherche__titre');
      nom.textContent = r.titre || '';
      if (typeof r.langueTitre === 'string' && /^[a-z]{2,3}$/.test(r.langueTitre)) nom.lang = r.langueTitre;
      // Film d'animation japonaise : étiquettes Film et Anime, comme sur la page de recherche.
      li.querySelector('.fenetre-recherche__meta').textContent = [r.typeLibelle, r.filmAnime === true ? 'Anime' : null, r.annee, r.etat].filter(Boolean).join(' · ');
      const img = li.querySelector('img');
      if (r.affiche && typeof r.affiche.src === 'string' && r.affiche.src.startsWith('/images/')) {
        img.src = r.affiche.src;
        if (r.affiche.srcset) { img.srcset = r.affiche.srcset; img.sizes = '3rem'; }
        img.hidden = false;
      } else {
        img.remove();
      }
      liste.append(li);
    });
    liste.hidden = resultats.length === 0;
    const total = Number(donnees.total) || resultats.length;
    if (resultats.length === 0) dire('Rien trouvé pour « ' + texte + ' ». Vérifie l\'orthographe ou essaie le titre original.');
    else dire(total > resultats.length ? resultats.length + ' titres sur ' + total + '. Flèche bas pour les parcourir, Entrée pour tout voir.' : (resultats.length > 1 ? resultats.length + ' titres. Flèche bas pour les parcourir.' : '1 titre. Flèche bas pour l\'atteindre.'));
  };
  const chercher = () => {
    const texte = champ.value.trim();
    tout.href = texte.length > 0 ? '/recherche/?q=' + encodeURIComponent(texte) : '/recherche/';
    if (texte === derniere) return;
    derniere = texte;
    if (requete) requete.abort();
    if (texte.length < 2) {
      vider();
      dire('Tape au moins 2 lettres.');
      return;
    }
    requete = new AbortController();
    const signal = requete.signal;
    fr.setAttribute('aria-busy', 'true');
    fetch('/recherche/resultats.json?q=' + encodeURIComponent(texte), { headers: { Accept: 'application/json' }, credentials: 'same-origin', signal })
      .then((r) => {
        if (r.status === 429) throw new Error('debit');
        if (!r.ok) throw new Error('serveur');
        return r.json();
      })
      .then((donnees) => { if (!signal.aborted) afficher(donnees, texte); })
      .catch((err) => {
        if (signal.aborted) return;
        vider();
        dire(err.message === 'debit' ? 'Beaucoup de recherches d\'un coup : attends une minute.' : 'La recherche passe par TMDB, qui ne répond pas pour le moment. Réessaie dans une minute.');
        derniere = '';
      })
      .finally(() => { if (!signal.aborted) fr.removeAttribute('aria-busy'); });
  };
  champ.addEventListener('input', () => {
    clearTimeout(delai);
    delai = setTimeout(chercher, 220);
  });
  // Flèches entre le champ et les liens de résultats (Échap : site.js).
  fr.addEventListener('keydown', (e) => {
    if (e.key !== 'ArrowDown' && e.key !== 'ArrowUp') return;
    const liens = [...liste.querySelectorAll('a')];
    if (liste.hidden || liens.length === 0) return;
    const i = liens.indexOf(document.activeElement);
    if (document.activeElement !== champ && i < 0) return;
    e.preventDefault();
    if (e.key === 'ArrowDown') (i < 0 ? liens[0] : liens[Math.min(i + 1, liens.length - 1)]).focus();
    else if (i <= 0) champ.focus();
    else liens[i - 1].focus();
  });
  if (fr.open && champ.value.trim() !== '') delai = setTimeout(chercher, 220);
}
