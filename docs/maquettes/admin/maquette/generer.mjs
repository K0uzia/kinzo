// SPDX-License-Identifier: GPL-3.0-or-later
// Génère les pages HTML de la maquette de l'administration en back-office (node generer.mjs, dans ce dossier).
// Les pages produites ne se modifient pas à la main : changer ce script, puis le relancer.
// Chiffres : relevés le 2026-12-12 sur une copie de data/dev.sqlite (requêtes dans ../README.md, « Refonte en
// back-office ») ; e-mails, journal et journal PHP : exemples à l'échelle de la base (aucune donnée réelle, pseudos inventés).
import { writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const ICI = dirname(fileURLToPath(import.meta.url));
const RACINE = '../../../../'; // du dossier de la maquette à la racine du dépôt
const NB = ' '; // espace fine insécable (milliers)

const ICONES = {
  accueil: 'M4 15a8 8 0 1 1 16 0M12 15l4-5M4 19h16',
  systeme: 'M4 4h16v6H4zM4 14h16v6H4zM8 7h.01M8 17h.01',
  emails: 'M3 6h18v12H3zM3 7l9 6 9-6',
  journal: 'M9 6h11M9 12h11M9 18h11M4.5 6h.01M4.5 12h.01M4.5 18h.01',
  membres: 'M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM2.5 21a6.5 6.5 0 0 1 13 0M16 3.5a4 4 0 0 1 0 7.5M18 14.5a6.5 6.5 0 0 1 3.5 6.5',
  signalements: 'M5 21V4h11l-1.5 4L16 12H5',
  securite: 'M12 3 4 6v6c0 5 3.5 8 8 9 4.5-1 8-4 8-9V6zM9 12l2 2 4-4',
  site: 'M19 12H5M11 6l-6 6 6 6',
  sortir: 'M15 4h4v16h-4M10 8l-4 4 4 4M6 12h10',
  replier: 'M3 4h18v16H3zM9 4v16M16 10l-2 2 2 2',
  menu: 'M4 7h16M4 12h16M4 17h16',
  fermer: 'M6 6l12 12M18 6 6 18',
  chevron: 'm9 6 6 6-6 6',
  loupe: 'M11 18a7 7 0 1 0 0-14 7 7 0 0 0 0 14zM20 20l-4-4',
  horloge: 'M12 7v5l3 2M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18z',
  ok: 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM8 12l3 3 5-6',
  attention: 'M10.3 4.3a2 2 0 0 1 3.4 0l7.5 13A2 2 0 0 1 19.5 20h-15a2 2 0 0 1-1.7-2.7zM12 9.5v4M12 16.5v.01',
  erreur: 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM12 8v5M12 16h.01',
  neutre: 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM8 12h8',
  hausse: 'm3 17 6-6 4 4 8-8M15 7h6v6',
  baisse: 'm3 7 6 6 4-4 8 8M15 17h6v-6',
  stable: 'M4 12h16M16 8l4 4-4 4',
  base: 'M4 6c0-1.7 3.6-3 8-3s8 1.3 8 3-3.6 3-8 3-8-1.3-8-3zM4 6v12c0 1.7 3.6 3 8 3s8-1.3 8-3V6M4 12c0 1.7 3.6 3 8 3s8-1.3 8-3',
  tache: 'M4 12a8 8 0 0 1 14-5.3M20 4v4h-4M20 12a8 8 0 0 1-14 5.3M4 20v-4h4',
  film: 'M4 4h16v16H4zM8 4v16M16 4v16M4 8h4M4 12h4M4 16h4M16 8h4M16 12h4M16 16h4',
  cloche: 'M6 16v-5a6 6 0 1 1 12 0v5l2 2H4zM10 21h4',
  import: 'M12 4v11M7 10l5 5 5-5M5 20h14',
  globe: 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM3 12h18M12 3c2.5 3 2.5 15 0 18M12 3c-2.5 3-2.5 15 0 18',
  coche: 'm5 12 5 5 9-10',
  personne: 'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM4 21a8 8 0 0 1 16 0',
  cle: 'M14.5 9.5a4 4 0 1 0-1.7 3.3L20 20M16 16l2-2M18 18l2-2',
  envoi: 'M4 12 20 4l-4 16-4-7zM12 13l8-9',
  corbeille: 'M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3',
  points: 'M5 12h.01M12 12h.01M19 12h.01',
  masquer: 'M3 3l18 18M10.6 6.1A9.8 9.8 0 0 1 12 6c5 0 9 6 9 6a17 17 0 0 1-2.6 3.2M6.6 6.6C4.3 8.1 3 12 3 12s4 6 9 6a9.3 9.3 0 0 0 4.4-1.1',
  oeil: 'M3 12s4-6 9-6 9 6 9 6-4 6-9 6-9-6-9-6zM12 14.5a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5z',
  retour: 'm15 6-6 6 6 6',
  calendrier: 'M4 6h16v15H4zM4 10h16M8 3v5M16 3v5',
  relancer: 'M4 12a8 8 0 0 1 14-5.3M20 4v4h-4',
  serveur: 'M5 4h14v16H5zM9 8h6M9 12h6M9 16h2',
};
const ico = (nom, cls = 'adm-ico') => `<svg class="${cls}" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="${ICONES[nom]}"/></svg>`;
const e = (s) => String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
const nb = (n) => String(n).replace(/\B(?=(\d{3})+(?!\d))/g, NB);

const STATUTS = {
  ok: { classe: 'succes', texte: 'OK', icone: 'ok' },
  attention: { classe: 'attention', texte: 'Attention', icone: 'attention' },
  erreur: { classe: 'erreur', texte: 'Erreur', icone: 'erreur' },
  neutre: { classe: 'neutre', texte: 'Non vérifié', icone: 'neutre' },
  attente: { classe: 'info', texte: 'En attente', icone: 'horloge' },
  abandonne: { classe: 'erreur', texte: 'Abandonné', icone: 'erreur' },
  reussi: { classe: 'succes', texte: 'Réussi', icone: 'ok' },
  echec: { classe: 'erreur', texte: 'Échec', icone: 'erreur' },
};
const pastille = (statut, texte) => {
  const s = STATUTS[statut];
  return `<span class="pastille pastille--${s.classe}">${ico(s.icone)}${e(texte ?? s.texte)}</span>`;
};

// Navigation : rubriques de la barre latérale (compteur : nombre et texte lu).
const NAV = [
  { groupe: null, entrees: [{ cle: 'tableau', texte: 'Tableau de bord', href: 'index.html', icone: 'accueil' }] },
  { groupe: 'Surveillance', entrees: [
    { cle: 'systeme', texte: 'Système', href: 'systeme.html', icone: 'systeme', compteur: [1, '1 erreur'] },
    { cle: 'emails', texte: 'E-mails', href: 'e-mails.html', icone: 'emails', compteur: [2, '2 abandonnés'] },
    { cle: 'journal', texte: 'Journal', href: 'journal.html', icone: 'journal' },
  ] },
  { groupe: 'Communauté', entrees: [
    { cle: 'membres', texte: 'Membres', href: 'membres.html', icone: 'membres' },
    { cle: 'signalements', texte: 'Signalements', href: 'signalements.html', icone: 'signalements', compteur: [6, '6 à décider'] },
  ] },
  { groupe: 'Accès', entrees: [{ cle: 'securite', texte: 'Sécurité', href: 'securite.html', icone: 'securite' }] },
];
const BAS = ['tableau', 'systeme', 'membres', 'signalements'];
const BAS_TEXTE = { tableau: 'Tableau', systeme: 'Système', membres: 'Membres', signalements: 'Signalés' };
const entree = (cle) => NAV.flatMap((g) => g.entrees).find((x) => x.cle === cle);
const compteur = (c) => (c ? `<span class="adm-compteur" aria-hidden="true">${c[0]}</span><span class="adm-masque">, ${e(c[1])}</span>` : '');

function coquille({ fichier, titre, courant, fiche = false, fil, contenu }) {
  const aria = fiche ? 'true' : 'page';
  const nav = NAV.map((g, i) => `
      <div class="adm-nav__groupe">${g.groupe ? `
        <p class="adm-nav__titre" id="nav-g${i}">${e(g.groupe)}</p>` : ''}
        <ul${g.groupe ? ` aria-labelledby="nav-g${i}"` : ''}>${g.entrees.map((x) => `
          <li><a class="adm-nav__lien" href="${x.href}"${x.cle === courant ? ` aria-current="${aria}"` : ''}>${ico(x.icone)}<span class="adm-nav__texte">${e(x.texte)}</span>${compteur(x.compteur)}</a></li>`).join('')}
        </ul>
      </div>`).join('');
  const filHtml = fil.map((f, i) => (i < fil.length - 1
    ? `<li><a href="${f[1]}">${e(f[0])}</a>${ico('chevron', 'adm-ico adm-fil__sep')}</li>`
    : `<li><span aria-current="page">${e(f[0])}</span></li>`)).join('');
  const bas = BAS.map((cle) => {
    const x = entree(cle);
    return `
          <li><a class="adm-onglet-bas" href="${x.href}"${cle === courant ? ` aria-current="${aria}"` : ''}><span class="adm-onglet-bas__icone">${ico(x.icone)}</span><span class="adm-onglet-bas__texte">${e(BAS_TEXTE[cle])}</span>${compteur(x.compteur)}</a></li>`;
  }).join('');
  const html = `<!doctype html>
<html lang="fr" data-theme="dark">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>${e(titre)} · Administration · Kinzo</title>
<link rel="icon" href="${RACINE}public/assets/kinzo-mark.svg" type="image/svg+xml">
<link rel="stylesheet" href="${RACINE}public/assets/css/charte.css">
<link rel="stylesheet" href="css/boite-bouton.css">
<link rel="stylesheet" href="css/boite-pastille-statut.css">
<link rel="stylesheet" href="css/boite-admin-coquille.css">
<link rel="stylesheet" href="css/boite-admin-accueil.css">
<link rel="stylesheet" href="css/boite-admin-fiche.css">
<link rel="stylesheet" href="css/boite-admin-journal.css">
<link rel="stylesheet" href="css/boite-admin-moderation.css">
<link rel="stylesheet" href="css/kinzo-admin.css">
<script src="js/admin-coquille.js" defer></script>
</head>
<body class="adm-corps">
<div class="adm adm-coquille" data-adm-coquille>
  <a class="adm-evitement" href="#contenu">Aller au contenu</a>
  <aside class="adm-barre" id="barre" data-adm-barre aria-label="Navigation de l'administration">
    <div class="adm-barre__tete">
      <a class="adm-marque" href="index.html"><span class="adm-marque__logo"><img src="${RACINE}public/assets/kinzo-mark.svg" width="32" height="32" alt=""></span><span class="adm-marque__texte"><span class="adm-marque__nom">Kinzo</span><span class="adm-marque__sous">Administration</span></span></a>
      <button class="adm-icone-btn adm-barre__fermer" type="button" data-adm-fermer-tiroir>${ico('fermer')}<span class="adm-masque">Fermer le menu</span></button>
    </div>
    <nav class="adm-nav" aria-label="Rubriques">${nav}
    </nav>
    <div class="adm-barre__pied">
      <a class="adm-nav__lien" href="/">${ico('site')}<span class="adm-nav__texte">Retour au site</span></a>
      <button class="adm-nav__lien adm-replier" type="button" aria-pressed="false" data-adm-replier>${ico('replier')}<span class="adm-nav__texte">Réduire le menu</span></button>
    </div>
  </aside>
  <div class="adm-voile" data-adm-voile></div>
  <div class="adm-colonne" data-adm-colonne>
    <header class="adm-haut">
      <a class="adm-marque adm-haut__marque" href="index.html"><span class="adm-marque__logo"><img src="${RACINE}public/assets/kinzo-mark.svg" width="32" height="32" alt=""></span><span class="adm-marque__texte"><span class="adm-marque__nom">Kinzo</span><span class="adm-marque__sous">Administration</span></span></a>
      <nav class="adm-fil" aria-label="Fil d'Ariane">
        <ol>${filHtml}</ol>
      </nav>
      <div class="adm-haut__outils">
        <form class="adm-recherche" role="search" action="membres.html" method="get">
          <label class="adm-masque" for="recherche-haut">Chercher un membre (pseudo ou adresse exacte)</label>
          ${ico('loupe')}
          <input class="adm-saisie" id="recherche-haut" type="search" name="q" placeholder="Un membre" autocomplete="off" data-adm-recherche aria-keyshortcuts="/">
          <kbd class="adm-touche" aria-hidden="true">/</kbd>
        </form>
        <a class="adm-icone-btn adm-recherche-lien" href="membres.html">${ico('loupe')}<span class="adm-masque">Chercher un membre</span></a>
        <a class="btn btn--neutre btn--petit kza-retour-site" href="/">${ico('site')}Retour au site</a>
        <p class="kza-minuteur">${ico('horloge')}<span><span class="kza-minuteur__long">Zone ouverte encore </span><strong><time datetime="PT13M">13 min</time></strong></span></p>
        <form class="kza-sortir" method="post" action="#"><button class="btn btn--neutre btn--petit" type="submit">${ico('sortir')}<span class="kza-sortir__texte">Sortir</span></button></form>
      </div>
    </header>
    <main class="adm-contenu" id="contenu" tabindex="-1">
      <div class="adm-page">${contenu}
      </div>
    </main>
    <nav class="adm-onglets-bas" aria-label="Raccourcis">
        <ul>${bas}
          <li><button class="adm-onglet-bas" type="button" aria-expanded="false" aria-controls="barre" data-adm-ouvrir-tiroir hidden><span class="adm-onglet-bas__icone">${ico('menu')}</span><span class="adm-onglet-bas__texte">Menu</span></button></li>
        </ul>
    </nav>
  </div>
</div>
</body>
</html>
`;
  writeFileSync(join(ICI, fichier), html.replace(/[ \t]+$/gm, ''));
}

const entete = (titre, sousTitre, actions = '') => `
        <header class="adm-entete-page">
          <div class="adm-entete-page__textes">
            <h1 class="adm-entete-page__titre">${e(titre)}</h1>
            <p class="adm-entete-page__sous-titre">${sousTitre}</p>
          </div>${actions ? `
          <div class="adm-entete-page__actions">${actions}</div>` : ''}
        </header>`;

// Indicateurs : bandeau de la coquille (dl), évolution écrite.
function bandeau(id, titre, indicateurs, classe = '') {
  return `
        <section class="adm-carte adm-bandeau${classe ? ` ${classe}` : ''}" aria-labelledby="${id}">
          <h2 class="adm-masque" id="${id}">${e(titre)}</h2>
          <dl class="adm-indicateurs">${indicateurs.map((i) => `
            <div class="adm-indicateur">
              <dt>${e(i.libelle)}</dt>
              <dd class="adm-indicateur__valeur">${i.valeur}</dd>${i.sous ? `
              <dd class="adm-indicateur__sous">${i.sous}</dd>` : ''}${i.evolution ? `
              <dd class="adm-indicateur__evolution adm-indicateur__evolution--${i.evolution[0]}">${ico(i.evolution[1])}<span>${i.evolution[2]}</span></dd>` : ''}
            </div>`).join('')}
          </dl>
        </section>`;
}

// Données relevées sur la copie de la base (fenêtre de 30 jours finissant le 2026-12-12).
const JOURS = Array.from({ length: 30 }, (_, i) => new Date(Date.UTC(2026, 10, 13 + i)));
const iso = (d) => d.toISOString().slice(0, 10);
const MOIS = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
const court = (d) => `${d.getUTCDate()} ${MOIS[d.getUTCMonth()]}`;
const INSCRIPTIONS = { '2026-11-29': 1, '2026-12-04': 5, '2026-12-05': 3, '2026-12-08': 1 };
const ACTIFS = { '2026-11-13': 1, '2026-11-14': 3, '2026-11-15': 5, '2026-11-16': 2, '2026-11-18': 3, '2026-11-20': 4, '2026-11-22': 2, '2026-11-24': 3, '2026-11-25': 1, '2026-11-26': 3, '2026-11-27': 1, '2026-11-28': 2, '2026-11-29': 1, '2026-11-30': 3, '2026-12-01': 4, '2026-12-02': 5, '2026-12-03': 3, '2026-12-04': 5, '2026-12-05': 5, '2026-12-06': 4, '2026-12-07': 1, '2026-12-08': 5, '2026-12-09': 1 };
const COCHES = { '2026-11-13': 1, '2026-11-14': 3, '2026-11-15': 5, '2026-11-16': 2, '2026-11-18': 4, '2026-11-20': 6, '2026-11-22': 2, '2026-11-24': 3, '2026-11-25': 1, '2026-11-26': 25, '2026-11-27': 2, '2026-11-28': 3, '2026-11-29': 1, '2026-11-30': 4, '2026-12-01': 8, '2026-12-02': 9, '2026-12-03': 5, '2026-12-04': 22, '2026-12-05': 121, '2026-12-06': 26, '2026-12-07': 1, '2026-12-08': 28, '2026-12-09': 5 };
const serie = (m) => JOURS.map((d) => m[iso(d)] ?? 0);
const somme = (t) => t.reduce((a, b) => a + b, 0);

// Graphique en barres (une ou deux séries côte à côte), SVG étiré à la largeur, texte en HTML, tableau de données.
function graphique({ id, titre, desc, series, max, total, note }) {
  const n = JOURS.length;
  const W = n * 10;
  const ticks = [max, (max * 2) / 3, max / 3, 0];
  const lignes = ticks.map((t) => `<line class="${t === 0 ? 'kza-graph__base' : 'kza-graph__grille'}" x1="0" x2="${W}" y1="${100 - (t / max) * 100}" y2="${100 - (t / max) * 100}"/>`).join('');
  const largeur = series.length === 1 ? 6.4 : 3.6;
  const barres = series.map((s, k) => s.valeurs.map((v, i) => {
    if (!v) return '';
    const h = (v / max) * 100;
    const x = series.length === 1 ? i * 10 + 1.8 : i * 10 + 1.2 + k * (largeur + 0.4);
    return `<rect class="kza-graph__barre${k ? ' kza-graph__barre--2' : ''}" x="${x.toFixed(1)}" y="${(100 - h).toFixed(2)}" width="${largeur}" height="${h.toFixed(2)}" rx="0.6"/>`;
  }).join('')).join('');
  const reperes = new Set([0, 7, 14, 21, n - 1]);
  const axeX = JOURS.map((d, i) => `<span>${reperes.has(i) ? court(d) : ''}</span>`).join('');
  const table = `<table>
                <caption>${e(titre)}, par jour</caption>
                <thead><tr><th scope="col">Jour</th>${series.map((s) => `<th scope="col">${e(s.nom)}</th>`).join('')}</tr></thead>
                <tbody>${JOURS.map((d, i) => `
                  <tr><th scope="row"><time datetime="${iso(d)}">${court(d)}</time></th>${series.map((s) => `<td>${s.valeurs[i]}</td>`).join('')}</tr>`).join('')}
                </tbody>
              </table>`;
  return `
          <section class="adm-carte" aria-labelledby="${id}">
            <div class="adm-carte__entete">
              <div>
                <h2 class="adm-carte__titre" id="${id}">${e(titre)}</h2>
                <p class="adm-meta">${desc}</p>
              </div>
            </div>
            <figure class="kza-graph">
              <figcaption class="kza-graph__legende">${series.length > 1 ? series.map((s, k) => `<span class="kza-graph__cle${k ? ' kza-graph__cle--2' : ''}">${e(s.nom)}</span>`).join('') : ''}<span class="kza-graph__total">${total}</span></figcaption>
              <div class="kza-graph__zone kza-graph__zone--${n}" aria-hidden="true">
                <div class="kza-graph__axe-y">${ticks.map((t) => `<span>${nb(Math.round(t))}</span>`).join('')}</div>
                <div class="kza-graph__trace"><svg viewBox="0 0 ${W} 100" preserveAspectRatio="none" focusable="false">${lignes}${barres}</svg></div>
                <div class="kza-graph__axe-x">${axeX}</div>
              </div>${note ? `
              <p class="kza-graph__note">${note}</p>` : ''}
              <details class="kza-donnees">
                <summary>${ico('chevron')}Voir les données</summary>
                <div class="kza-donnees__cadre" tabindex="0" role="region" aria-label="${e(titre)}, données">
              ${table}
                </div>
              </details>
            </figure>
          </section>`;
}

// Tuile d'état d'un service (tableau de bord) : toute la tuile mène à sa page.
const tuile = (t) => `
            <li class="kza-tuile kza-tuile--${t.statut}">
              <div class="kza-tuile__tete"><span class="kza-tuile__icone">${ico(t.icone)}</span>${pastille(t.statut, t.etat)}</div>
              <h3 class="kza-tuile__nom"><a href="${t.href}">${e(t.nom)}</a></h3>
              <p class="kza-tuile__valeur">${t.valeur}</p>
              <p class="kza-tuile__phrase">${t.phrase}</p>
            </li>`;

// ============ Tableau de bord ============
const ins = serie(INSCRIPTIONS);
const act = serie(ACTIFS);
const coc = serie(COCHES);
coquille({
  fichier: 'index.html',
  titre: 'Tableau de bord',
  courant: 'tableau',
  fil: [['Administration', 'index.html'], ['Tableau de bord']],
  contenu: `${entete('Tableau de bord', '<time datetime="2026-12-12T17:52">Vendredi 12 décembre, 17 h 52</time>. 4 choses demandent ton attention, dont 1 erreur.', `
            <a class="btn btn--neutre btn--petit" href="journal.html">${ico('journal')}Tout le journal</a>`)}
        <section class="adm-carte" aria-labelledby="a-traiter">
          <div class="adm-carte__entete"><h2 class="adm-carte__titre" id="a-traiter">À traiter <span class="adm-meta">4, la plus grave d'abord</span></h2></div>
          <ul class="kza-alertes">
            <li>${pastille('erreur')}<p class="kza-alertes__texte"><strong>Sauvegarde jamais vérifiée depuis 9 jours</strong> (seuil : 8). La dernière sauvegarde date de cette nuit à 3 h 02.</p><a class="btn btn--petit" href="systeme.html#sauvegardes">Voir les sauvegardes</a></li>
            <li>${pastille('attention')}<p class="kza-alertes__texte"><strong>6 signalements à décider</strong>, le plus ancien depuis le 1er décembre (11 jours).</p><a class="btn btn--neutre btn--petit" href="signalements.html">Décider</a></li>
            <li>${pastille('attention')}<p class="kza-alertes__texte"><strong>2 e-mails abandonnés</strong> après 5 essais. L'un peut être relancé.</p><a class="btn btn--neutre btn--petit" href="e-mails.html">Voir les e-mails</a></li>
            <li>${pastille('attention')}<p class="kza-alertes__texte"><strong>Notifications coupées</strong> : clés d'envoi absentes des variables du site.</p><a class="btn btn--neutre btn--petit" href="systeme.html#notifications">Voir</a></li>
          </ul>
        </section>${bandeau('indicateurs', 'Indicateurs', [
    { libelle: 'Membres', valeur: '16', sous: '14 confirmés, 2 en attente', evolution: ['hausse', 'hausse', '<strong>+1</strong> cette semaine'] },
    { libelle: 'Actifs sur 7 jours', valeur: '12', sous: '75 % des comptes', evolution: ['neutre', 'stable', 'connectés au moins une fois'] },
    { libelle: 'Inscriptions, 7 jours', valeur: '1', sous: 'dernière le 8 décembre', evolution: ['neutre', 'baisse', '<strong>1</strong> contre 9 la semaine d\'avant'] },
    { libelle: 'Coches, 7 jours', valeur: '181', sous: 'dont 0 aujourd\'hui', evolution: ['hausse', 'hausse', '<strong>+129</strong> contre 52 la semaine d\'avant'] },
    { libelle: 'E-mails envoyés, 7 jours', valeur: '14', sous: '3 aujourd\'hui', evolution: ['attention', 'attention', '<strong>2</strong> abandonnés'] },
    { libelle: 'Signalements', valeur: '6', sous: 'à décider', evolution: ['attention', 'horloge', 'le plus ancien depuis <strong>11 jours</strong>'] },
  ], 'kza-bandeau-6')}
        <div class="kza-grille kza-grille--2">${graphique({
    id: 'graph-membres',
    titre: 'Inscriptions et membres actifs',
    desc: '30 derniers jours, du 13 novembre au 12 décembre',
    series: [{ nom: 'Membres actifs', valeurs: act }, { nom: 'Inscriptions', valeurs: ins }],
    max: 6,
    total: `<strong>${somme(ins)}</strong> inscriptions sur 30 jours`,
    note: 'Membre actif : au moins une coche datée ce jour-là.',
  })}${graphique({
    id: 'graph-coches',
    titre: 'Visionnages cochés',
    desc: '30 derniers jours, du 13 novembre au 12 décembre',
    series: [{ nom: 'Coches', valeurs: coc }],
    max: 150,
    total: `<strong>${somme(coc)}</strong> coches, pic de <strong>121</strong> le 5 décembre`,
    note: 'Coches datées seulement : les visionnages importés sans date ne comptent pas.',
  })}
        </div>
        <section class="kza-section" aria-labelledby="services">
          <div class="kza-section__entete"><h2 class="kza-section__titre" id="services">État des services</h2><a class="adm-lien" href="systeme.html">Tout le système</a></div>
          <ul class="kza-tuiles">${[
    { nom: 'Tâche planifiée', href: 'systeme.html#tache', icone: 'tache', statut: 'ok', valeur: 'Il y a 6 min', phrase: '18 tâches sur 18 réussies, en 4,2 s.' },
    { nom: 'Sauvegardes', href: 'systeme.html#sauvegardes', icone: 'base', statut: 'erreur', valeur: 'Vérifiée il y a 9 jours', phrase: 'Seuil : 8 jours. Dernière sauvegarde cette nuit à 3 h 02.' },
    { nom: 'Données de TMDB', href: 'systeme.html#tmdb', icone: 'film', statut: 'ok', valeur: `${nb(5472)} fiches`, phrase: 'Plus ancienne : 14 jours. Aucune au-delà de 180 jours.' },
    { nom: 'E-mails', href: 'e-mails.html', icone: 'emails', statut: 'attention', valeur: '2 abandonnés', phrase: 'SMTP réel, 3 envoyés aujourd\'hui, 1 en attente.' },
    { nom: 'Notifications', href: 'systeme.html#notifications', icone: 'cloche', statut: 'attention', valeur: 'Coupées', phrase: 'Clés d\'envoi absentes, aucun appareil abonné.' },
  ].map(tuile).join('')}
          </ul>
        </section>
        <section class="adm-carte" aria-labelledby="activite">
          <div class="adm-carte__entete"><h2 class="adm-carte__titre" id="activite">Activité récente</h2><a class="adm-lien" href="journal.html">Tout le journal</a></div>
          <ul class="adm-lignes adm-accueil__activite">${[
    ['securite', 'Entrée dans l\'administration', 'aujourd\'hui à 17 h 39', '2026-12-12T17:39', 'reussi'],
    ['masquer', 'Contenu masqué : <a class="adm-lien" href="signalements.html">liste 12</a>, raison envoyée à l\'auteur', 'hier à 21 h 14', '2026-12-11T21:14', 'reussi'],
    ['cle', 'Lien de mot de passe envoyé au <a class="adm-lien" href="membre.html">compte 9</a> (nuit_blanche)', 'hier à 18 h 03', '2026-12-11T18:03', 'reussi'],
    ['relancer', 'E-mail relancé : message 412, confirmation d\'inscription', 'mercredi à 9 h 20', '2026-12-10T09:20', 'reussi'],
    ['erreur', 'Code refusé à l\'entrée de l\'administration', 'mardi à 22 h 40', '2026-12-09T22:40', 'echec'],
  ].map(([i, t, quand, dt, r]) => `
            <li>
              <span class="adm-accueil__puce" aria-hidden="true">${ico(i)}</span>
              <div class="adm-lignes__principal"><p class="adm-accueil__fait">${t}</p><time class="adm-meta" datetime="${dt}">${e(quand)}</time></div>
              ${r === 'echec' ? pastille('echec') : '<span class="adm-masque">Réussi</span>'}
            </li>`).join('')}
          </ul>
        </section>`,
});

// ============ Système ============
const TACHES = [
  ['sauvegarde de la base', 'faite à 3 h 02, 1,9 Mo chiffrés', '0,8 s'],
  ['calendrier et récap', 'récap déjà parti lundi', '0,1 s'],
  ['notifications de nouveaux épisodes', 'clés absentes, rien envoyé', '0,0 s'],
  ['comptes sans connexion', '0 averti, 0 supprimé', '0,0 s'],
  ['résumé des alertes', 'déjà envoyé aujourd\'hui', '0,0 s'],
  ['e-mails différés', '0 envoyé', '0,1 s'],
  ['e-mails abandonnés et journal', '0 e-mail ou compteur effacé', '0,0 s'],
  ['comptes et liens membres', '0 purgé', '0,0 s'],
  ['limites de débit', '12 traces purgées', '0,0 s'],
  ['fiches TMDB rafraîchies', '0 relue', '0,0 s'],
  ['fiches TMDB trop anciennes', '0 supprimée', '0,0 s'],
  ['actions du suivi', '3 purgées', '0,0 s'],
  ['correspondances des anime', 'table à jour (lue il y a 2 jours)', '0,1 s'],
  ['imports d\'historique', 'aucun en cours', '0,0 s'],
  ['listes par genre', '15 listes à jour', '2,6 s'],
  ['signalements traités', '0 ligne purgée', '0,0 s'],
  ['tendances TMDB', '40 affiches prêtes', '0,4 s'],
  ['journal PHP', '1,2 Mo, rien à couper', '0,0 s'],
];
const PHP = [
  ['17:41', 'avertissement', 'TMDB', 'Image TMDB indisponible : Connexion à TMDB impossible : SSL connect error'],
  ['17:41', 'avertissement', 'TMDB', 'Image TMDB indisponible : Connexion à TMDB impossible : SSL connect error'],
  ['16:05', 'message', 'Notifications', 'Notifications : clés VAPID absentes ou mal formées ; notifications coupées.'],
  ['15:12', 'erreur', 'PHP', 'PHP Warning: Undefined array key -1 in templates/partials/ariane.php on line 13'],
  ['14:58', 'message', 'TMDB', 'Fiche TMDB : délai dépassé pour la fiche 1396, fiche servie depuis la base.'],
  ['13:30', 'message', 'Correspondances anime', 'Table AnimeAPI : téléchargement reporté (lue il y a 2 jours).'],
  ['11:47', 'message', 'TMDB', 'Recherche TMDB : délai dépassé pour la recherche ••• (texte masqué).'],
  ['09:02', 'erreur', 'PHP', 'PHP Fatal error: Uncaught TypeError dans app/Import/Import.php, ligne 214 (import ••••••••)'],
  ['03:02', 'message', 'Sauvegarde', 'Sauvegarde quotidienne faite (1,9 Mo).'],
  ['00:15', 'message', 'Listes par genre', 'Listes par genre : 15 listes relues, aucune vide.'],
];
const NIVEAUX = { erreur: ['erreur', 'Erreur'], avertissement: ['attention', 'Avertissement'], message: ['neutre', 'Message'] };
const tuileSys = (t) => `
            <li class="kza-tuile kza-tuile--${t.statut}${t.large ? ' kza-tuile--large' : ''}" id="${t.id}">
              <div class="kza-tuile__tete"><span class="kza-tuile__icone">${ico(t.icone)}</span>${pastille(t.statut, t.etat)}</div>
              <h2 class="kza-tuile__nom">${e(t.nom)}</h2>
              <p class="kza-tuile__valeur">${t.valeur}</p>
              <p class="kza-tuile__phrase">${t.phrase}</p>
              <details class="adm-depliant"${t.ouvert ? ' open' : ''}>
                <summary>${ico('chevron')}Détails<span class="adm-masque"> : ${e(t.nom)}</span></summary>
                <dl class="adm-definitions">${t.details.map(([k, v]) => `<dt>${e(k)}</dt><dd>${v}</dd>`).join('')}</dl>${t.action ?? ''}
              </details>
            </li>`;
coquille({
  fichier: 'systeme.html',
  titre: 'Système',
  courant: 'systeme',
  fil: [['Administration', 'index.html'], ['Système']],
  contenu: `${entete('Système', 'Tâche planifiée passée il y a 6 min, 18 tâches réussies. 1 erreur, 2 points d\'attention.')}
        <ul class="kza-tuiles kza-tuiles--systeme" aria-label="État de chaque domaine">${[
    { id: 'tache', nom: 'Tâche planifiée', icone: 'tache', statut: 'ok', valeur: 'Il y a 6 min', phrase: 'Toutes les 15 min. 18 tâches sur 18 réussies.', details: [['Dernier passage', '<time datetime="2026-12-12T17:45">aujourd\'hui à 17 h 45</time>'], ['Durée', '4,2 s'], ['Verrou', 'libre'], ['Échec récent', 'aucun sur 7 jours']] },
    { id: 'sauvegardes', nom: 'Sauvegardes', icone: 'base', statut: 'erreur', valeur: 'Vérifiée il y a 9 jours', phrase: 'Seuil : 8 jours. Lance la vérification sur le serveur.', ouvert: true, large: true, details: [['Dernière', 'cette nuit à 3 h 02, 1,9 Mo'], ['Vérifiée', 'le 3 décembre, réussie'], ['Gardées', '30 (30 jours)'], ['Chiffrement', 'actif'], ['Commande', '<code class="adm-mono">php scripts/sauvegarde.php verifier</code>'], ['Copie hors du serveur', 'sauvegarde planifiée de Proxmox']] },
    { id: 'tmdb', nom: 'Données de TMDB', icone: 'film', statut: 'ok', valeur: `${nb(5472)} fiches`, phrase: 'Plus ancienne : 14 jours. Aucune au-delà de 180 jours.', details: [['À rafraîchir', '0 (plus de 150 jours)'], ['Au-delà de 180 jours', '0'], ['Tendances', 'lues aujourd\'hui à 6 h 00'], ['Correspondances anime', 'lues il y a 2 jours']] },
    { id: 'imports', nom: 'Imports', icone: 'import', statut: 'ok', valeur: '0 en cours', phrase: 'Aucun import bloqué, aucun arrêté cette semaine.', details: [['En cours', '0'], ['Bloqués', '0'], ['Arrêtés, 7 jours', '0']] },
    { id: 'notifications', nom: 'Notifications', icone: 'cloche', statut: 'attention', etat: 'Coupées', valeur: 'Clés absentes', phrase: 'Sans clés d\'envoi, aucune notification ne part.', details: [['Clés d\'envoi', 'absentes (jamais montrées ici)'], ['Appareils abonnés', '0'], ['En échec', '0'], ['À faire', 'créer les clés avec <code class="adm-mono">make vapid</code>, les saisir dans le hub']] },
    { id: 'serveur', nom: 'Serveur', icone: 'serveur', statut: 'ok', valeur: 'PHP 8.3', phrase: 'Migrations : 28 appliquées, aucune en attente.', details: [['Base de données', '7,2 Mo'], ['Images servies', '127 Mo'], ['Place libre', 'non lue (quota du site)']] },
    { id: 'messagerie', nom: 'Messagerie de kouzia.com', icone: 'globe', statut: 'neutre', large: true, valeur: 'SPF, DKIM, DMARC', phrase: 'Lus dans le DNS en lecture seule. Pas encore vérifiés.', details: [['SPF', 'non vérifié'], ['DKIM', 'non vérifié'], ['DMARC', 'non vérifié']], action: `<form method="post" action="#"><button class="btn btn--neutre btn--petit" type="submit">${ico('globe')}Vérifier le DNS</button></form>` },
  ].map(tuileSys).join('')}
        </ul>
        <section class="adm-carte" aria-labelledby="taches-titre">
          <div class="adm-carte__entete"><h2 class="adm-carte__titre" id="taches-titre">Tâches du dernier passage <span class="adm-meta">18, dans l'ordre</span></h2><span class="adm-meta"><time datetime="2026-12-12T17:45">17 h 45</time>, 4,2 s</span></div>
          <div class="adm-tableau-cadre">
            <table class="adm-tableau adm-tableau--empile kza-tableau">
              <caption class="adm-masque">Tâches du dernier passage de la tâche planifiée, avec leur résultat</caption>
              <thead><tr><th scope="col">Tâche</th><th scope="col">Résultat</th><th scope="col">Compte rendu</th><th scope="col" class="adm-num">Durée</th></tr></thead>
              <tbody>${TACHES.map(([t, c, d]) => `
                <tr><th scope="row">${e(t.charAt(0).toUpperCase() + t.slice(1))}</th><td data-label="Résultat">${pastille('reussi')}</td><td data-label="Compte rendu">${e(c)}</td><td data-label="Durée" class="adm-num">${d}</td></tr>`).join('')}
              </tbody>
            </table>
          </div>
        </section>
        <section class="adm-carte" aria-labelledby="php-titre" id="journal-php">
          <div class="adm-carte__entete"><h2 class="adm-carte__titre" id="php-titre">Journal PHP</h2><span class="adm-meta">Gardé 6 mois. Adresses, IP et jetons masqués.</span></div>
          <form class="adm-filtres" method="get" action="systeme.html#journal-php">
            <div class="adm-champ"><label class="adm-champ__libelle" for="php-niveau">Niveau</label>
              <select class="adm-saisie" id="php-niveau" name="niveau"><option value="">Tous les niveaux</option><option value="erreur">Erreurs</option><option value="avertissement">Avertissements</option><option value="message">Messages</option></select></div>
            <div class="adm-champ"><label class="adm-champ__libelle" for="php-source">Source</label>
              <select class="adm-saisie" id="php-source" name="source"><option value="">Toutes les sources</option><option>PHP</option><option>TMDB</option><option>Notifications</option><option>Correspondances anime</option><option>Listes par genre</option><option>Sauvegarde</option></select></div>
            <div class="adm-champ adm-champ--recherche"><label class="adm-champ__libelle" for="php-q">Texte</label><input class="adm-saisie" id="php-q" name="q" type="search" placeholder="Mot du message"></div>
            <button class="btn btn--neutre" type="submit">${ico('loupe')}Filtrer</button>
            <p class="adm-filtres__compte" role="status">${PHP.length} entrées sur 24 heures</p>
          </form>
          <div class="adm-tableau-cadre">
            <table class="adm-tableau adm-tableau--empile kza-tableau">
              <caption class="adm-masque">Dernières entrées du journal PHP, les plus récentes d'abord</caption>
              <thead><tr><th scope="col">Heure</th><th scope="col">Niveau</th><th scope="col">Source</th><th scope="col">Message</th></tr></thead>
              <tbody>
                <tr><th scope="colgroup" colspan="4">Aujourd'hui</th></tr>${PHP.map(([h, n, s, m]) => `
                <tr><td class="kza-date"><time datetime="2026-12-12T${h}">${h.replace(':', ' h ')}</time></td><td data-label="Niveau">${pastille(NIVEAUX[n][0], NIVEAUX[n][1])}</td><td data-label="Source">${e(s)}</td><td data-label="Message" class="kza-message">${e(m)}</td></tr>`).join('')}
              </tbody>
            </table>
          </div>
          <nav class="adm-pages" aria-label="Pages du journal PHP"><p class="adm-pages__etat">1 à 10 sur 10</p></nav>
        </section>`,
});

// ============ E-mails ============
const FILE = [
  { sorte: 'Récap de la semaine', a: 'm•••@o•••.fr', etat: 'attente', quand: 'lundi 15 déc. à 8 h 00', dt: '2026-12-15T08:00', essais: '0', cause: '', actions: ['retirer'] },
  { sorte: 'Confirmation d\'inscription', a: 'p•••@g•••.com', etat: 'abandonne', quand: 'hier à 23 h 10', dt: '2026-12-11T23:10', essais: '5', cause: 'Boîte pleine (452 4.2.2) pour p•••@g•••.com', actions: ['relancer', 'retirer'] },
  { sorte: 'Lien de nouveau mot de passe', a: 'c•••@l•••.net', etat: 'abandonne', quand: 'mercredi à 7 h 42', dt: '2026-12-10T07:42', essais: '5', cause: 'Délai dépassé vers le serveur du destinataire. Lien périmé : le membre doit redemander un e-mail.', actions: ['retirer'] },
];
const actionsMail = (m) => m.actions.map((a) => (a === 'relancer'
  ? `<form method="post" action="#"><button class="btn btn--neutre btn--petit" type="submit">${ico('relancer')}Relancer<span class="adm-masque"> : ${e(m.sorte)}</span></button></form>`
  : `<form method="post" action="#"><button class="btn btn--neutre btn--petit" type="submit">${ico('corbeille')}Retirer<span class="adm-masque"> : ${e(m.sorte)}</span></button></form>`)).join('');
coquille({
  fichier: 'e-mails.html',
  titre: 'E-mails',
  courant: 'emails',
  fil: [['Administration', 'index.html'], ['E-mails']],
  contenu: `${entete('E-mails', 'Les e-mails partent par le serveur de la messagerie de kouzia.com. 2 abandonnés à regarder.', `
            <form method="post" action="#"><button class="btn btn--neutre btn--petit" type="submit">${ico('globe')}Tester la connexion</button></form>
            <form method="post" action="#"><button class="btn btn--neutre btn--petit" type="submit">${ico('envoi')}M'envoyer un essai</button></form>`)}${bandeau('envois', 'Envois', [
    { libelle: 'Mode d\'envoi', valeur: 'SMTP', sous: 'port 465, testé mardi', evolution: ['hausse', 'ok', '<strong>réel</strong> : les e-mails partent'] },
    { libelle: 'Envoyés aujourd\'hui', valeur: '3', sous: '14 sur 7 jours' },
    { libelle: 'En attente', valeur: '1', sous: 'prochain lundi à 8 h 00' },
    { libelle: 'Abandonnés', valeur: '2', sous: 'effacés 30 jours après', evolution: ['attention', 'attention', '<strong>1</strong> peut être relancé'] },
  ])}
        <section class="adm-carte" aria-labelledby="file-titre">
          <div class="adm-carte__entete"><h2 class="adm-carte__titre" id="file-titre">File d'envoi</h2><span class="adm-meta">Plafond : 3 sur 50 cette heure-ci</span></div>
          <nav class="adm-onglets kza-onglets-carte" aria-label="États des e-mails">
            <ul>
              <li><a href="e-mails.html" aria-current="page">Tout<span class="adm-compteur adm-compteur--neutre" aria-hidden="true">3</span><span class="adm-masque">, 3 e-mails</span></a></li>
              <li><a href="e-mails.html?etat=attente">En attente<span class="adm-compteur adm-compteur--neutre" aria-hidden="true">1</span><span class="adm-masque">, 1 e-mail</span></a></li>
              <li><a href="e-mails.html?etat=abandonnes">Abandonnés<span class="adm-compteur" aria-hidden="true">2</span><span class="adm-masque">, 2 e-mails</span></a></li>
            </ul>
          </nav>
          <div class="adm-tableau-cadre">
            <table class="adm-tableau adm-tableau--empile kza-tableau">
              <caption class="adm-masque">File d'envoi des e-mails : en attente puis abandonnés, les plus récents d'abord</caption>
              <thead><tr><th scope="col">Sorte et cause</th><th scope="col">Destinataire</th><th scope="col">État</th><th scope="col" class="adm-num">Essais</th><th scope="col" class="adm-col-actions"><span class="adm-masque">Actions</span></th></tr></thead>
              <tbody>${FILE.map((m) => `
                <tr><th scope="row">${e(m.sorte)}${m.cause ? `<span class="kza-cause">${e(m.cause)}</span>` : ''}</th><td data-label="Destinataire"><span class="adm-mono">${e(m.a)}</span></td><td data-label="État">${pastille(m.etat)}<span class="adm-meta"><time datetime="${m.dt}">${m.etat === 'attente' ? 'prévu ' : ''}${e(m.quand)}</time></span></td><td data-label="Essais" class="adm-num">${m.essais}</td><td class="adm-col-actions"><div class="adm-rangee">${actionsMail(m)}</div></td></tr>`).join('')}
              </tbody>
            </table>
          </div>
          <div class="adm-carte__pied"><p class="adm-meta">Le corps d'un e-mail n'est jamais montré (il contient des liens personnels). Un e-mail envoyé quitte la file : seuls les compteurs restent.</p></div>
        </section>
        <section class="adm-carte" aria-labelledby="reglage-titre">
          <div class="adm-carte__entete"><h2 class="adm-carte__titre" id="reglage-titre">Réglage de l'envoi</h2><span class="adm-meta">Lu dans les variables du site, jamais modifiable ici</span></div>
          <div class="adm-carte__corps">
            <dl class="adm-definitions">
              <dt>Serveur</dt><dd>messagerie de kouzia.com, port 465 (SSL)</dd>
              <dt>Expéditeur</dt><dd>kinzo@kouzia.com</dd>
              <dt>Identifiant</dt><dd><span class="adm-mono">ki•••@kouzia.com</span></dd>
              <dt>Mot de passe</dt><dd>présent (jamais affiché)</dd>
              <dt>Plafond</dt><dd>50 par heure, réglable</dd>
              <dt>Dernier test</dt><dd><time datetime="2026-12-09T10:12">mardi à 10 h 12</time>, réussi</dd>
            </dl>
          </div>
        </section>`,
});

// ============ Journal ============
const JOURNAL = [
  ['Aujourd\'hui', '2026-12-12', [
    ['17:39', 'Entrée dans l\'administration', 'aucun', 'reussi', '203.0.113.*'],
    ['09:05', 'Résumé des alertes envoyé', 'message 431', 'reussi', 'tâche planifiée'],
  ]],
  ['Hier', '2026-12-11', [
    ['21:14', 'Contenu masqué', 'liste 12', 'reussi', '203.0.113.*'],
    ['21:10', 'Contenu gardé', 'défi 4', 'reussi', '203.0.113.*'],
    ['18:03', 'Lien de mot de passe envoyé', 'compte 9 (nuit_blanche)', 'reussi', '203.0.113.*'],
    ['18:01', 'Compte cherché par adresse', 'aucun', 'echec', '203.0.113.*', 'aucun compte pour cette adresse'],
    ['17:58', 'Entrée dans l\'administration', 'aucun', 'reussi', '203.0.113.*'],
  ]],
  ['Mercredi 10 décembre', '2026-12-10', [
    ['09:20', 'E-mail relancé', 'message 412', 'reussi', '198.51.100.*'],
    ['09:18', 'Entrée dans l\'administration', 'aucun', 'reussi', '198.51.100.*'],
  ]],
  ['Mardi 9 décembre', '2026-12-09', [
    ['22:41', 'Entrée dans l\'administration', 'aucun', 'reussi', '198.51.100.*'],
    ['22:40', 'Code refusé', 'aucun', 'echec', '198.51.100.*', 'code faux'],
    ['10:12', 'Connexion d\'envoi testée', 'aucun', 'reussi', '198.51.100.*'],
    ['10:09', 'Plafond d\'envoi changé', '50 par heure', 'reussi', '198.51.100.*'],
  ]],
];
coquille({
  fichier: 'journal.html',
  titre: 'Journal',
  courant: 'journal',
  fil: [['Administration', 'index.html'], ['Journal']],
  contenu: `${entete('Journal', 'Chaque action de l\'administration, gardée un an. Rien ne s\'y modifie ni ne s\'y efface avant.')}
        <section class="adm-carte ajr" aria-labelledby="journal-titre">
          <h2 class="adm-masque" id="journal-titre">Actions</h2>
          <form class="ajr-filtres" method="get" action="journal.html">
            <div class="ajr-filtres__champs">
              <div class="adm-champ"><label class="adm-champ__libelle" for="j-sujet">Sujet</label><select class="adm-saisie" id="j-sujet" name="sujet"><option value="">Tout</option><option>Accès</option><option>E-mails</option><option>Membres</option><option>Modération</option></select></div>
              <div class="adm-champ"><label class="adm-champ__libelle" for="j-resultat">Résultat</label><select class="adm-saisie" id="j-resultat" name="resultat"><option value="">Tous</option><option value="reussi">Réussi</option><option value="echec">Échec</option></select></div>
              <div class="adm-champ"><label class="adm-champ__libelle" for="j-periode">Période</label><select class="adm-saisie" id="j-periode" name="periode"><option value="7" selected>7 jours</option><option value="30">30 jours</option><option value="tout">Tout</option></select></div>
              <div class="adm-champ"><label class="adm-champ__libelle" for="j-objet">Objet</label><input class="adm-saisie" id="j-objet" name="objet" type="search" placeholder="compte 9, message 412"></div>
            </div>
            <div class="ajr-filtres__actions"><button class="btn btn--neutre" type="submit">${ico('loupe')}Filtrer</button></div>
          </form>
          <div class="ajr-resume adm-carte__pied"><p class="adm-meta" role="status"><strong>${somme(JOURNAL.map((j) => j[2].length))} actions</strong> sur 7 jours, dont 2 échecs</p></div>
          <div class="adm-tableau-cadre">
            <table class="adm-tableau adm-tableau--empile kza-tableau">
              <caption class="adm-masque">Actions de l'administration sur 7 jours, les plus récentes d'abord, groupées par jour</caption>
              <thead><tr><th scope="col">Heure</th><th scope="col">Action</th><th scope="col">Objet</th><th scope="col">Résultat</th><th scope="col">Par</th></tr></thead>${JOURNAL.map(([jour, date, lignes]) => `
              <tbody>
                <tr><th scope="colgroup" colspan="5"><time datetime="${date}">${e(jour)}</time></th></tr>${lignes.map(([h, a, o, r, ip, cause]) => `
                <tr><td class="kza-date"><time datetime="${date}T${h}">${h.replace(':', ' h ')}</time></td><th scope="row">${e(a)}</th><td data-label="Objet">${o === 'aucun' ? '<span class="adm-meta">aucun</span>' : (o.startsWith('compte 9') ? `<a class="adm-lien" href="membre.html">${e(o)}</a>` : e(o))}</td><td data-label="Résultat">${pastille(r)}${cause ? `<span class="adm-meta">${e(cause)}</span>` : ''}</td><td data-label="Par"><span class="adm-mono">${e(ip)}</span></td></tr>`).join('')}
              </tbody>`).join('')}
            </table>
          </div>
          <nav class="adm-pages" aria-label="Pages du journal"><p class="adm-pages__etat">Page 1 sur 1, 50 actions par page</p></nav>
        </section>`,
});

// ============ Signalements ============
const SIGNALEMENTS = [
  { id: 12, sorte: 'Liste', titre: 'Les films qui m\'ont fait pleurer', auteur: 'pellicule_douce', depuis: 'membre depuis avril, 4 listes publiques', extrait: 'Une liste de 18 films. Description : « À regarder avec des mouchoirs, et sans certaines personnes que je nommerai pas… »', motifs: 'haine, harcèlement ou menace (1)', quand: 'le 1er déc. à 9 h 12', dt: '2026-12-01T09:12', nouveau: false },
  { id: 14, sorte: 'Liste', titre: 'Soirée chez Max', auteur: 'projo_42', depuis: 'membre depuis le 4 décembre', extrait: 'Description : « Rendez-vous samedi, appelle-moi au 06 ●● ●● ●● ●● pour l\'adresse. »', motifs: 'données personnelles d\'autrui (1)', quand: 'le 2 déc. à 22 h 47', dt: '2026-12-02T22:47', nouveau: true },
  { id: 15, sorte: 'Liste', titre: 'Mes séries du dimanche', auteur: 'fauteuil_rouge', depuis: 'membre depuis mai, 2 listes publiques', extrait: 'Une liste de 9 séries, sans description.', motifs: 'autre raison (1) : « titre trompeur »', quand: 'le 3 déc. à 14 h 05', dt: '2026-12-03T14:05', nouveau: false },
  { id: 17, sorte: 'Liste', titre: 'Streaming pas cher ici', auteur: 'clap_de_fin', depuis: 'membre depuis le 5 décembre', extrait: 'Description : « Tous les films en ligne sur promo-films.exemple, code KINZO50. »', motifs: 'publicité ou spam (1)', quand: 'le 5 déc. à 8 h 30', dt: '2026-12-05T08:30', nouveau: true },
  { id: 4, sorte: 'Défi', titre: 'Un film d\'horreur par jour', auteur: 'marmotte_cine', depuis: 'membre depuis mars, 1 défi public', extrait: 'Défi de 31 jours, 3 participants.', motifs: 'autre raison (1) : « trop long »', quand: 'le 6 déc. à 19 h 58', dt: '2026-12-06T19:58', nouveau: false },
  { id: 6, sorte: 'Défi', titre: 'Marathon interdit', auteur: 'nuit_blanche', depuis: 'membre depuis février, 2 défis publics', extrait: 'Description : « Les scènes les plus gores, notées de 1 à 10. »', motifs: 'contenu sexuel ou choquant (1)', quand: 'le 7 déc. à 23 h 16', dt: '2026-12-07T23:16', nouveau: false },
];
coquille({
  fichier: 'signalements.html',
  titre: 'Signalements',
  courant: 'signalements',
  fil: [['Administration', 'index.html'], ['Signalements']],
  contenu: `
        <div class="admmod">${entete('Signalements', 'Contenus publics signalés par les membres, les plus anciens d\'abord. Chaque décision est envoyée à l\'auteur avec sa raison.', `
            <a class="btn btn--neutre btn--petit" href="journal.html?sujet=moderation">${ico('journal')}Décisions passées</a>`)}
        <nav class="adm-onglets" aria-label="États des signalements">
          <ul>
            <li><a href="signalements.html" aria-current="page">À décider<span class="adm-compteur" aria-hidden="true">6</span><span class="adm-masque">, 6 contenus</span></a></li>
            <li><a href="signalements.html?etat=masques">Masqués<span class="adm-compteur adm-compteur--neutre" aria-hidden="true">2</span><span class="adm-masque">, 2 contenus</span></a></li>
            <li><a href="signalements.html?etat=gardes">Gardés<span class="adm-compteur adm-compteur--neutre" aria-hidden="true">1</span><span class="adm-masque">, 1 contenu</span></a></li>
          </ul>
        </nav>
        <form class="admmod-filtres" method="get" action="signalements.html">
          <div class="adm-champ"><label class="adm-champ__libelle" for="s-type">Type</label><select class="adm-saisie" id="s-type" name="type"><option value="">Tous les types</option><option>Listes</option><option>Défis</option><option>Avis</option></select></div>
          <div class="adm-champ"><label class="adm-champ__libelle" for="s-motif">Motif</label><select class="adm-saisie" id="s-motif" name="motif"><option value="">Tous les motifs</option><option>Contenu illégal</option><option>Haine, harcèlement ou menace</option><option>Contenu sexuel ou choquant</option><option>Publicité ou spam</option><option>Données personnelles d'autrui</option><option>Autre raison</option></select></div>
          <button class="btn btn--neutre" type="submit">${ico('loupe')}Filtrer</button>
        </form>
        <ol class="admmod-file" aria-label="Contenus signalés à décider">${SIGNALEMENTS.map((s) => `
          <li class="admmod-item admmod-item--signale" id="s${s.sorte}${s.id}" aria-labelledby="s${s.sorte}${s.id}-titre">
            <div class="admmod-item__corps">
              <div class="admmod-item__tete">
                <span class="adm-avatar kza-avatar" aria-hidden="true">${e(s.auteur.slice(0, 2).toUpperCase())}</span>
                <p class="admmod-item__auteur"><a class="adm-lien" href="membre.html">${e(s.auteur)}</a> ${s.nouveau ? pastille('attention', 'Nouveau compte') : `<span class="adm-meta">${e(s.depuis)}</span>`}</p>
                <p class="admmod-item__quoi"><span class="pastille pastille--neutre">${e(s.sorte)} ${s.id}</span><time class="adm-meta" datetime="${s.dt}">signalé ${e(s.quand)}</time></p>
              </div>
              <h2 class="admmod-item__titre" id="s${s.sorte}${s.id}-titre">${e(s.titre)}</h2>
              <p class="admmod-item__extrait">${e(s.extrait)}</p>
              <div class="admmod-signal">${ico('signalements')}<p><strong>1 signalement</strong> : ${e(s.motifs)}.</p></div>
            </div>
            <div class="admmod-item__actions" role="group" aria-label="Décision pour « ${e(s.titre)} »">
              <form method="post" action="#"><button class="btn btn--neutre btn--petit" type="submit">${ico('masquer')}Masquer<span class="adm-masque"> « ${e(s.titre)} »</span></button></form>
              <form method="post" action="#"><button class="btn btn--neutre btn--petit" type="submit">${ico('coche')}Garder<span class="adm-masque"> « ${e(s.titre)} »</span></button></form>
              <a class="btn btn--discret btn--petit" href="#">${ico('oeil')}Voir<span class="adm-masque"> « ${e(s.titre)} » sur le site</span></a>
            </div>
          </li>`).join('')}
        </ol>
        </div>`,
});

// ============ Membres ============
coquille({
  fichier: 'membres.html',
  titre: 'Membres',
  courant: 'membres',
  fil: [['Administration', 'index.html'], ['Membres']],
  contenu: `${entete('Membres', 'Pour aider un membre qui te l\'a demandé. Aucune liste de comptes : on cherche un pseudo ou une adresse exacte.')}
        <section class="adm-carte" aria-labelledby="chercher">
          <h2 class="adm-masque" id="chercher">Chercher un compte</h2>
          <form class="kza-recherche" method="get" action="membres.html" role="search">
            <div class="adm-champ"><label class="adm-champ__libelle" for="m-q">Pseudo ou adresse e-mail exacte</label><span class="adm-champ__aide" id="m-q-aide">Une adresse ne trouve que l'adresse entière, jamais un morceau.</span><input class="adm-saisie" id="m-q" name="q" type="search" value="nuit_blanche" autocomplete="off" aria-describedby="m-q-aide"></div>
            <button class="btn" type="submit">${ico('loupe')}Chercher</button>
          </form>
          <ul class="adm-lignes" aria-label="Résultat">
            <li><span class="adm-avatar kza-avatar" aria-hidden="true">NB</span><a class="adm-lignes__principal" href="membre.html"><span class="adm-lignes__titre">nuit_blanche</span><span class="adm-meta">compte 9, inscrit en février 2026, dernière connexion en décembre</span></a>${pastille('ok', 'Confirmé')}</li>
          </ul>
          <div class="adm-carte__pied"><p class="adm-meta" role="status">1 compte trouvé.</p></div>
        </section>${bandeau('comptes', 'Comptes', [
    { libelle: 'Comptes confirmés', valeur: '14', sous: 'sur 16 comptes' },
    { libelle: 'En attente de confirmation', valeur: '2', sous: 'supprimés à 7 jours' },
    { libelle: 'Actifs sur 7 jours', valeur: '12', sous: '14 sur 30 jours' },
    { libelle: 'Inscriptions, 7 jours', valeur: '1', evolution: ['neutre', 'baisse', '<strong>1</strong> contre 9 la semaine d\'avant'] },
    { libelle: 'Avertis pour inactivité', valeur: '0', sous: 'compte sans connexion depuis 3 ans' },
    { libelle: 'À supprimer ce mois', valeur: '0', sous: 'après l\'avertissement' },
  ], 'kza-bandeau-6')}
        <p class="kza-hors-carte">Jamais montré ici : le journal, les notes, les avis privés, les amis et le Wrapped d'un membre ; une adresse en entier.</p>`,
});

// ============ Fiche d'un membre ============
coquille({
  fichier: 'membre.html',
  titre: 'nuit_blanche',
  courant: 'membres',
  fiche: true,
  fil: [['Administration', 'index.html'], ['Membres', 'membres.html'], ['nuit_blanche']],
  contenu: `
        <article class="adm-fiche adm-fiche--compacte" aria-labelledby="fiche-titre">
          <header class="adm-fiche__entete">
            <a class="adm-retour" href="membres.html">${ico('retour')}Membres</a>
            <div class="adm-fiche__tete">
              <div class="adm-fiche__identite adm-fiche__avec-avatar">
                <span class="adm-avatar kza-avatar adm-fiche__avatar" aria-hidden="true">NB</span>
                <div>
                  <div class="adm-fiche__titre-ligne">
                    <h1 class="adm-fiche__titre" id="fiche-titre">nuit_blanche</h1>
                    ${pastille('ok', 'Confirmé')}
                  </div>
                  <ul class="adm-fiche__meta">
                    <li><span class="adm-masque">Numéro : </span><span class="adm-fiche__ref adm-mono">compte 9</span></li>
                    <li>${ico('calendrier')}<span>Inscrit en février 2026</span></li>
                    <li>${ico('horloge')}<span>Dernière connexion en décembre 2026</span></li>
                  </ul>
                </div>
              </div>
              <div class="adm-fiche__actions">
                <form class="adm-fiche__form" method="post" action="#"><button class="btn btn--neutre" type="submit">${ico('cle')}<span class="adm-fiche__libelle-replie">Envoyer un lien de mot de passe</span></button></form>
                <details class="adm-menu adm-fiche__plus" data-adm-menu>
                  <summary class="btn btn--neutre btn--icone">${ico('points')}<span class="adm-masque">Plus d'actions</span></summary>
                  <div class="adm-menu__panneau">
                    <a class="adm-menu__item" href="journal.html?objet=compte+9">${ico('journal')}Voir dans le journal</a>
                    <hr class="adm-menu__separateur">
                    <a class="adm-menu__item adm-menu__item--danger" href="#suppression">${ico('corbeille')}Supprimer ce compte</a>
                  </div>
                </details>
              </div>
            </div>
          </header>
          <div class="adm-fiche__corps">
            <div class="adm-fiche__principal">
              <section class="adm-carte" aria-labelledby="f-compte">
                <div class="adm-carte__entete"><h2 class="adm-carte__titre" id="f-compte">Compte</h2></div>
                <dl class="adm-carte__corps adm-fiche__definitions">
                  <div><dt>Adresse</dt><dd><span class="adm-mono">n•••@o•••.fr</span></dd></div>
                  <div><dt>Confirmé</dt><dd>oui, en février 2026</dd></div>
                  <div><dt>Dernière connexion</dt><dd>décembre 2026 (au mois près)</dd></div>
                  <div><dt>Bloqué</dt><dd>non</dd></div>
                  <div><dt>Averti pour inactivité</dt><dd>non</dd></div>
                  <div><dt>Administrateur</dt><dd>non</dd></div>
                </dl>
              </section>
              <section class="adm-carte" aria-labelledby="f-historique">
                <div class="adm-carte__entete"><h2 class="adm-carte__titre" id="f-historique">Actions de l'administration sur ce compte</h2><a class="adm-lien" href="journal.html?objet=compte+9">Tout le journal</a></div>
                <div class="adm-carte__corps">
                  <ol class="adm-frise">
                    <li class="adm-frise__evt adm-frise__evt--statut">
                      <span class="adm-frise__repere" aria-hidden="true"><span class="adm-frise__marque">${ico('cle')}</span><span class="adm-frise__fil"></span></span>
                      <div class="adm-frise__contenu"><p class="adm-frise__action">Lien de mot de passe envoyé, à la demande du membre par e-mail</p><p class="adm-meta"><time datetime="2026-12-11T18:03">hier à 18 h 03</time></p></div>
                    </li>
                    <li class="adm-frise__evt adm-frise__evt--alerte">
                      <span class="adm-frise__repere" aria-hidden="true"><span class="adm-frise__marque">${ico('erreur')}</span><span class="adm-frise__fil"></span></span>
                      <div class="adm-frise__contenu"><p class="adm-frise__action">Compte cherché par une adresse qui n'était pas la sienne <span class="adm-masque">(échec)</span></p><p class="adm-meta"><time datetime="2026-12-11T18:01">hier à 18 h 01</time></p></div>
                    </li>
                  </ol>
                </div>
              </section>
            </div>
            <aside class="adm-fiche__cote" aria-label="Rappels et suppression">
              <section class="adm-carte" aria-labelledby="f-jamais">
                <div class="adm-carte__entete"><h2 class="adm-carte__titre" id="f-jamais">Jamais visible ici</h2></div>
                <div class="adm-carte__corps"><p class="adm-meta">Journal, notes, avis privés, amis, Wrapped du membre ; son adresse en entier. On ne se connecte jamais à sa place.</p></div>
              </section>
              <section class="adm-carte adm-carte--danger" aria-labelledby="suppression" id="suppression-carte">
                <div class="adm-carte__entete"><h2 class="adm-carte__titre" id="suppression">Supprimer ce compte</h2></div>
                <div class="adm-carte__corps adm-pile">
                  <p class="adm-meta">Seulement à la demande écrite du membre. Même effacement que depuis ses réglages : historique compris, rien ne se récupère.</p>
                  <a class="btn btn--danger btn--secondaire btn--petit" href="#">${ico('corbeille')}Supprimer, demande en main</a>
                </div>
              </section>
            </aside>
          </div>
        </article>`,
});

// ============ Sécurité ============
coquille({
  fichier: 'securite.html',
  titre: 'Sécurité',
  courant: 'securite',
  fil: [['Administration', 'index.html'], ['Sécurité']],
  contenu: `${entete('Sécurité', 'Second facteur actif. Zone fermée après 15 min sans action, 1 heure au plus.')}${bandeau('acces', 'Accès', [
    { libelle: 'Second facteur', valeur: 'Actif', sous: 'depuis le 11 décembre' },
    { libelle: 'Codes de secours', valeur: '9 <small>sur 10</small>', sous: 'un code ne sert qu\'une fois' },
    { libelle: 'Codes refusés, 7 jours', valeur: '1', sous: 'mardi à 22 h 40' },
    { libelle: 'Entrées, 7 jours', valeur: '5', sous: 'dernière aujourd\'hui à 17 h 39' },
  ])}
        <div class="kza-grille kza-grille--large-etroite">
          <section class="adm-carte" aria-labelledby="entrees">
            <div class="adm-carte__entete"><h2 class="adm-carte__titre" id="entrees">Dernières entrées</h2><a class="adm-lien" href="journal.html?sujet=acces">Journal des accès</a></div>
            <div class="adm-tableau-cadre">
              <table class="adm-tableau adm-tableau--empile kza-tableau">
                <caption class="adm-masque">Cinq dernières entrées dans l'administration</caption>
                <thead><tr><th scope="col">Quand</th><th scope="col">Résultat</th><th scope="col">Adresse IP</th></tr></thead>
                <tbody>${[
    ['aujourd\'hui à 17 h 39', '2026-12-12T17:39', 'reussi', '203.0.113.*'],
    ['hier à 17 h 58', '2026-12-11T17:58', 'reussi', '203.0.113.*'],
    ['mercredi à 9 h 18', '2026-12-10T09:18', 'reussi', '198.51.100.*'],
    ['mardi à 22 h 41', '2026-12-09T22:41', 'reussi', '198.51.100.*'],
    ['mardi à 22 h 40', '2026-12-09T22:40', 'echec', '198.51.100.*'],
  ].map(([q, dt, r, ip]) => `
                  <tr><th scope="row"><time datetime="${dt}">${e(q)}</time></th><td data-label="Résultat">${pastille(r)}</td><td data-label="Adresse IP"><span class="adm-mono">${ip}</span></td></tr>`).join('')}
                </tbody>
              </table>
            </div>
          </section>
          <section class="adm-carte" aria-labelledby="secours">
            <div class="adm-carte__entete"><h2 class="adm-carte__titre" id="secours">Codes de secours</h2></div>
            <div class="adm-carte__corps adm-pile">
              <p class="adm-meta">9 codes restants. En créer de nouveaux rend les anciens inutilisables.</p>
              <form method="post" action="#"><button class="btn btn--neutre btn--petit" type="submit">${ico('cle')}Créer de nouveaux codes</button></form>
              <p class="adm-meta">Téléphone perdu sans code de secours : sur le serveur, <code class="adm-mono">php scripts/admin.php &lt;pseudo&gt; --nouveau-code</code>.</p>
            </div>
          </section>
        </div>`,
});

console.log('Pages écrites :', ['index', 'systeme', 'e-mails', 'journal', 'signalements', 'membres', 'membre', 'securite'].map((p) => `${p}.html`).join(', '));
