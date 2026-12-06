// SPDX-License-Identifier: GPL-3.0-or-later
// Direction artistique (livrable 04) : trois pistes construites depuis le branding relevé à l'audit et le métier
// du client (donnees/directions.json). Chaque piste donne un tokens.css prêt pour le site (noms de la boîte),
// vérifié en contraste, et une planche rendue en clair et en sombre avec les vrais textes du client.
import { existsSync, mkdirSync, readdirSync, readFileSync, writeFileSync } from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { contraste, couleursDeMarque, estChromatique, jeuCouleurs, verifierJeu } from './couleurs.mjs';
import { echapper } from './document.mjs';
import { fontFace, obtenirPolice, pile } from './polices.mjs';
import { boutonsDe, lireMaquette } from './wireframes.mjs';

const ICI = path.dirname(fileURLToPath(import.meta.url));
export const DIRECTIONS = JSON.parse(readFileSync(path.join(ICI, '../donnees/directions.json'), 'utf8')).metiers;
const ratio = (v) => v.toFixed(2).replace('.', ',');

// Polices du système : gardées telles quelles (aucun fichier à servir), jamais téléchargées.
const SYSTEME = { georgia: 'serif', 'times new roman': 'serif', times: 'serif', arial: 'sans', helvetica: 'sans', 'helvetica neue': 'sans', verdana: 'sans', tahoma: 'sans', 'trebuchet ms': 'sans', 'segoe ui': 'sans', 'system-ui': 'sans' };
const GENERIQUES = new Set(['serif', 'sans-serif', 'monospace', 'cursive', 'fantasy', 'system-ui', '-apple-system', 'blinkmacsystemfont', 'ui-sans-serif', 'ui-serif']);

/** Première vraie famille d'une pile CSS relevée (« "Lato", Arial, sans-serif » → Lato). */
function familleRelevee(pileCss) {
  for (const f of (pileCss ?? '').split(',').map((x) => x.trim().replace(/["']/g, ''))) if (f && !GENERIQUES.has(f.toLowerCase())) return f;
  return null;
}

/** Police d'une piste : système (pile seule) ou Google Fonts (fichiers téléchargés). */
async function police(famille, classe, notes, graisses = undefined) {
  const sys = SYSTEME[famille.toLowerCase()];
  if (sys) return { famille, classe: sys, systeme: true, pile: pile(famille, sys), licence: 'police du système, aucun fichier' };
  const p = await obtenirPolice(famille, graisses);
  if (!p) { notes.push(`Police « ${famille} » introuvable sur Google Fonts : à demander au client avec sa licence web.`); return null; }
  return { famille, classe, pile: pile(famille, classe), telechargee: p, licence: p.licence };
}

// Noms des couleurs que produit le générateur : le reste d'une charte (types, statuts) lui est propre.
const NOMS_BOITE = new Set(Object.keys(jeuCouleurs({ primaire: '#6b7280', secondaire: '#6b7280' })));
// Fond, surfaces et filets : repris de la source (couleurs imposées par la piste, sinon charte fournie), calculés à défaut.
const NOMS_FOND = ['--color-bg', '--color-surface', '--color-surface-2', '--color-line', '--color-line-strong', '--color-border'];
const fondDe = (t) => Object.fromEntries(NOMS_FOND.filter((k) => t?.[k]).map((k) => [k, t[k]]));

/**
 * Couleurs imposées par une piste : docs/maquettes/pistes/<n>-<cle>/couleurs.json, { "clair": { "--color-…": "#rrggbb" },
 * "sombre": { … } }. Reprises telles quelles, avant la charte fournie et le calcul ; contrastes contrôlés comme les autres.
 */
function couleursDePiste(fichier, nom, avert) {
  let donnees;
  try { donnees = JSON.parse(readFileSync(fichier, 'utf8')); } catch (e) { avert.push(`${nom} illisible (${String(e.message).split('\n')[0]}) : couleurs de la charte ou calculées.`); return {}; }
  const sortie = {};
  for (const theme of ['clair', 'sombre']) {
    sortie[theme] = {};
    for (const [k, v] of Object.entries(donnees?.[theme] ?? {})) {
      if (/^--color-[a-z0-9-]+$/.test(k) && /^#[0-9a-f]{6}$/i.test(String(v))) sortie[theme][k] = String(v).toLowerCase();
      else avert.push(`${nom} : « ${k}: ${v} » ignoré (token --color-…, valeur #rrggbb).`);
    }
  }
  return sortie;
}

/**
 * Charte complète fournie par le client : docs/source/fournis/charte/<Nom>/tokens.css (blocs par thème data-theme,
 * thème par défaut avec :root, bloc :root commun) et correspondance.json à côté (nom de la boîte : nom de la charte).
 * Renvoie ses couleurs par thème aux noms de la boîte, ses polices, son rayon et son logo ; null sans charte complète.
 */
export function trouverCharteComplete(racine = process.cwd()) {
  const base = path.join(racine, 'docs/source/fournis/charte');
  if (!existsSync(base)) return null;
  for (const nom of readdirSync(base).sort()) {
    const fichierCorr = path.join(base, nom, 'correspondance.json');
    if (!existsSync(fichierCorr)) continue;
    const corr = JSON.parse(readFileSync(fichierCorr, 'utf8'));
    const fichier = path.join(base, nom, corr.fichier ?? 'tokens.css');
    if (!existsSync(fichier)) continue;
    const css = readFileSync(fichier, 'utf8').replace(/\/\*[\s\S]*?\*\//g, '');
    const commun = {};
    const themes = {};
    let parDefaut = null;
    for (const [, sel, decl] of css.matchAll(/([^{}]+)\{([^{}]*)\}/g)) {
      const vars = Object.fromEntries([...decl.matchAll(/(--[\w-]+)\s*:\s*([^;]+);/g)].map(([, k, v]) => [k, v.trim()]));
      const theme = sel.match(/data-theme="([^"]+)"/)?.[1];
      if (theme) { themes[theme] = { ...themes[theme], ...vars }; if (/:root/.test(sel)) parDefaut = theme; } else if (sel.trim() === ':root') Object.assign(commun, vars);
    }
    const resoudre = (vars, v, n = 0) => { const m = v?.match(/^var\((--[\w-]+)\)$/); return m && n < 10 ? resoudre(vars, vars[m[1]], n + 1) : v; };
    const jeu = (nomTheme) => {
      const vars = { ...commun, ...themes[nomTheme] };
      return Object.fromEntries(Object.entries(corr.couleurs).map(([k, src]) => [k, resoudre(vars, vars[src])?.toLowerCase()]).filter(([, v]) => v));
    };
    const clair = jeu(corr.themes.clair);
    const sombre = jeu(corr.themes.sombre);
    const propres = (t) => Object.fromEntries(Object.entries(t).filter(([k]) => !NOMS_BOITE.has(k)));
    const rayon = resoudre(commun, commun[corr.rayon]) ?? '';
    return {
      nom,
      themes: corr.themes,
      defaut: corr.defaut ?? (parDefaut === corr.themes.clair ? 'clair' : 'sombre'),
      clair, sombre, propres: { clair: propres(clair), sombre: propres(sombre) },
      controles: corr.controles ?? [],
      titres: { pile: resoudre(commun, commun[corr.polices?.titres?.variable]), graisses: corr.polices?.titres?.graisses },
      texte: { pile: resoudre(commun, commun[corr.polices?.texte?.variable]), graisses: corr.polices?.texte?.graisses },
      rayon: /px$/.test(rayon) ? parseFloat(rayon) / 16 : parseFloat(rayon) || null,
      tailleTexte: (resoudre(commun, commun['--text-body']) ?? '').match(/(\d+(?:\.\d+)?)px\//)?.[1] ?? null,
      logo: corr.logo ? path.join(base, nom, corr.logo) : null,
    };
  }
  return null;
}

/** Police d'une charte complète : sa pile telle quelle ; fichiers téléchargés si sa première famille n'est pas du système. */
async function policeDeCharte(def, notes) {
  if (!def?.pile) return null;
  const famille = familleRelevee(def.pile);
  if (!famille || SYSTEME[famille.toLowerCase()]) return { famille: 'Police du système', classe: 'sans', systeme: true, pile: def.pile, licence: 'police du système, aucun fichier' };
  const p = await police(famille, 'sans', notes, def.graisses);
  return p && { ...p, pile: def.pile };
}

/** Arrondis secondaires et échelle des tailles, communs à toutes les chartes (pistes et charte neutre). */
export const ECHELLE = `  --radius-pill: 999px;
  /* Échelle des tailles, bornée par les conventions de base (rule web-design) : titre principal 2,75 rem au plus,
     titres de section 2 rem au plus, texte courant 1,0625 rem, introduction 1,25 rem au plus. */
  --step--2: 0.8125rem;
  --step--1: 0.9375rem;
  --step-0: 1.0625rem;
  --step-1: clamp(1.125rem, 1.05rem + 0.3vw, 1.25rem);
  --step-2: clamp(1.5rem, 1.25rem + 1vw, 1.875rem);
  --step-3: clamp(1.875rem, 1.4rem + 2vw, 2.75rem);`;

/**
 * tokens.css d'une piste : polices, thème par défaut dans :root (clair, ou sombre si la charte fournie le fixe), l'autre selon la préférence du système ou data-theme.
 * baseFichiers : adresse du dossier des polices vu par la feuille (livrable, ou /polices une fois posée dans le site).
 */
export function tokensCss(piste, baseFichiers) {
  const lignes = (t) => Object.entries(t).map(([k, v]) => `  ${k}: ${v};`).join('\n');
  const faces = [piste.titres, piste.texte].filter((p) => p?.telechargee).map((p) => fontFace(p.telechargee, baseFichiers));
  // Thème par défaut : clair, sauf charte fournie sombre par défaut ; l'autre suit la préférence du système ou data-theme.
  const sombreParDefaut = piste.defaut === 'sombre';
  const [defaut, autre] = sombreParDefaut ? ['dark', 'light'] : ['light', 'dark'];
  return `/* Piste ${piste.numero} « ${piste.nom} » (livrable 04, direction artistique) : généré, à poser tel quel comme N0.
   Contrastes vérifiés (texte 4,5:1, contrôles 3:1) dans les deux thèmes. Polices : ${[piste.titres, piste.texte].map((p) => `${p.famille} (${p.licence})`).join(', ')}. */
${[...new Set(faces)].join('\n')}

:root {
${lignes(sombreParDefaut ? piste.sombre : piste.clair)}
  --font-titres: ${piste.titres.pile};
  --font-ui: ${piste.texte.pile};
  --radius: ${piste.rayon}rem;
  --radius-small: ${Math.max(0.125, piste.rayon / 2)}rem;
  --radius-grand: ${Math.max(0.25, piste.rayon * 1.5)}rem;
${ECHELLE}
  color-scheme: ${defaut};
}

@media (prefers-color-scheme: ${autre}) {
  :root:not([data-theme="${defaut}"]) {
${lignes(sombreParDefaut ? piste.clair : piste.sombre).replace(/^/gm, '  ')}
    color-scheme: ${autre};
  }
}

:root[data-theme="${autre}"] {
${lignes(sombreParDefaut ? piste.clair : piste.sombre)}
  color-scheme: ${autre};
}
`;
}

/** Planche de démonstration d'une piste, avec les vrais contenus du client. */
function planche(piste, contenu, theme) {
  return `<!DOCTYPE html>
<html lang="fr" data-theme="${theme}">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
<title>Piste ${piste.numero} : ${echapper(piste.nom)}</title>
<link rel="stylesheet" href="tokens.css"><link rel="stylesheet" href="../../../_commun/planche.css"></head>
<body>
<header class="pl-entete">
  ${contenu.logo ? `<img class="pl-logo" src="${echapper(contenu.logo)}" alt="${echapper(contenu.nom)}">` : `<span class="pl-nom">${echapper(contenu.nom)}</span>`}
  <nav aria-label="Menu"><ul>${contenu.menu.map((m) => `<li><a href="#">${echapper(m)}</a></li>`).join('')}</ul></nav>
  <a class="pl-bouton" href="#">${echapper(contenu.action)}</a>
</header>
<section class="pl-heros">
  <h1>${echapper(contenu.titre)}</h1>
  ${contenu.chapo ? `<p>${echapper(contenu.chapo)}</p>` : ''}
  <p class="pl-actions"><a class="pl-bouton" href="#">${echapper(contenu.action)}</a> <a class="pl-bouton pl-bouton-secondaire" href="#">${echapper(contenu.actionSecondaire)}</a></p>
</section>
${contenu.bande ? `<section class="pl-bande"><h2>${echapper(contenu.bande.titre)}</h2><p>${echapper(contenu.bande.texte)}</p></section>` : ''}
<section class="pl-cartes">
  ${contenu.cartes.map((c) => `<article class="pl-carte"><h2>${echapper(c.titre)}</h2><p>${echapper(c.texte)}</p><a href="#">${echapper(`Voir : ${c.titre}`)}</a></article>`).join('')}
</section>
<section class="pl-elements">
  <div><h2>Typographie</h2><p class="pl-specimen-titre">${echapper(piste.titres.famille)}</p><p>${echapper(piste.texte.famille)} pour le texte courant : ${echapper(contenu.chapo || contenu.titre)}</p></div>
  <div><h2>Formulaire</h2><label>Votre e-mail<input type="email" value="" placeholder="nom@exemple.fr"></label><p class="pl-erreur">Message d'erreur relié au champ</p><a class="pl-bouton pl-focus" href="#">Bouton au focus clavier</a></div>
</section>
<section class="pl-nuancier"><h2>Couleurs (${theme === 'light' ? 'clair' : 'sombre'})</h2><ul>
${Object.entries(theme === 'light' ? piste.clair : piste.sombre).filter(([k]) => !/danger|success|warning|info|line|surface-2|strong/.test(k)).map(([k, v]) => `<li><span style="background:${v}"></span><code>${k.replace('--color-', '')}</code> <code>${v}</code></li>`).join('\n')}
</ul></section>
</body>
</html>
`;
}

/**
 * Construit les trois pistes et le corps du livrable. entrees : { inventaire, mode, arborescence, metier, dossier, navigateur, maquetteAccueil }.
 * Renvoie { corps, avertissements, sourcesRendues }.
 */
export async function directionArtistique({ inventaire, mode, arborescence, metier, type, dossier, navigateur, maquetteAccueil, planches = true }) {
  const avert = [];
  const notes = [];
  const dir = DIRECTIONS[metier] ?? DIRECTIONS.defaut;
  if (!DIRECTIONS[metier]) avert.push(`Métier « ${metier || 'non renseigné'} » inconnu : champ « - metier: » du mode d'emploi, parmi ${Object.keys(DIRECTIONS).filter((k) => k !== 'defaut').join(', ')}.`);
  const id = inventaire?.identite ?? { couleurs: [], couleursLogo: [] };
  // Charte du client (couleurs nommées, docs/source/fournis/charte/couleurs.json, posée par make couleurs-logo) : prime sur l'audit.
  const fichierCharte = path.join(process.cwd(), 'docs/source/fournis/charte/couleurs.json');
  const charte = existsSync(fichierCharte) ? JSON.parse(readFileSync(fichierCharte, 'utf8')) : null;
  // Charte complète fournie (tokens.css par thème et correspondance.json) : elle est la piste fidèle telle quelle.
  const cc = trouverCharteComplete();
  const marque = cc
    ? { primaire: cc.sombre['--color-marque'], accent: cc.sombre['--color-marque'], action: null, secondaire: cc.sombre['--color-marque-2'] ?? null, fondActuel: null, source: 'charte' }
    : couleursDeMarque(id, charte);
  if (!cc && !charte && !(id.couleursLogo ?? []).some(estChromatique)) avert.push('Couleurs du logo inconnues et aucune charte fournie : relever le logo (make couleurs-logo FICHIER=…) ou demander la charte, sinon les pistes reprennent les couleurs les plus fréquentes du site, qui peuvent venir d\'un élément technique.');
  if (!marque.primaire) avert.push('Aucune couleur de marque relevée (audit absent ou site sans couleur) : demander la charte au client.');

  // Polices de la piste fidèle : celles du site actuel si elles sont disponibles, sinon celles du métier.
  const releveTitres = familleRelevee(id.polices?.usages?.titres);
  const releveTexte = familleRelevee(id.polices?.usages?.corps);
  const fideleTitres = (cc && await policeDeCharte(cc.titres, notes)) || (releveTitres && await police(releveTitres, SYSTEME[releveTitres.toLowerCase()] ?? 'sans', notes)) || await police(...dir.modernisee.titres, notes);
  const fideleTexte = (cc && await policeDeCharte(cc.texte, notes)) || (releveTexte && await police(releveTexte, SYSTEME[releveTexte.toLowerCase()] ?? 'sans', notes)) || await police(...dir.modernisee.texte, notes);
  const rayon = cc?.rayon ?? dir.rayon;
  // Pistes réinterprétées d'une charte complète : son texte sur la couleur, son fond (surfaces et filets) et ses rôles
  // propres (types, statuts) gardés.
  const reprise = cc ? { texteSurMarque: cc.clair['--color-marque-texte'], texteSurSecondaire: cc.clair['--color-marque-2-texte'], imposes: { clair: { ...fondDe(cc.clair), ...cc.propres.clair }, sombre: { ...fondDe(cc.sombre), ...cc.propres.sombre } } } : {};
  const nomsThemes = cc ? `thèmes ${cc.themes.sombre.charAt(0).toUpperCase() + cc.themes.sombre.slice(1)} (sombre) et ${cc.themes.clair.charAt(0).toUpperCase() + cc.themes.clair.slice(1)} (clair)` : '';

  const pistes = [
    cc
      ? { numero: 1, cle: 'fidele', nom: 'Fidèle', principe: `La charte fournie telle quelle : ${nomsThemes}, thème ${cc.defaut} par défaut, ses couleurs, ses polices et ses arrondis.`, primaire: marque.primaire, accent: marque.accent, secondaire: marque.secondaire, fond: null, titres: fideleTitres, texte: fideleTexte, rayon, style: 'neutre', imposes: { clair: cc.clair, sombre: cc.sombre }, texteSurMarque: cc.clair['--color-marque-texte'], texteSurSecondaire: cc.clair['--color-marque-2-texte'], defaut: cc.defaut }
      : { numero: 1, cle: 'fidele', nom: 'Fidèle', principe: "Les couleurs et les polices du site actuel, gardées et rendues conformes : en-tête dans la couleur de la marque, le client reconnaît son site, qui gagne en lisibilité.", primaire: marque.primaire, accent: marque.action ?? marque.accent, secondaire: marque.secondaire, fond: marque.fondActuel, titres: fideleTitres, texte: fideleTexte, rayon: dir.rayon, style: 'entete-marque' },
    { numero: 2, cle: 'modernisee', nom: 'Modernisée', principe: `Les mêmes teintes, utilisées avec retenue sur un fond clair et neutre, une typographie actuelle adaptée au métier (${dir.libelle.toLowerCase()}) et plus d'espace.`, primaire: marque.primaire, accent: marque.action ?? marque.accent, secondaire: marque.secondaire, fond: null, titres: await police(...dir.modernisee.titres, notes), texte: await police(...dir.modernisee.texte, notes), rayon, style: 'aere', ...reprise, defaut: cc?.defaut },
    { numero: 3, cle: 'contrastee', nom: 'Contrastée', principe: "Un parti pris plus marqué : la couleur de marque en grand dans l'en-tête et le haut de page, une typographie à plus fort caractère, des angles plus nets.", primaire: marque.primaire, accent: marque.action ?? marque.accent, secondaire: marque.secondaire, fond: null, titres: await police(...dir.contrastee.titres, notes), texte: await police(...dir.contrastee.texte, notes), rayon: Math.max(0.125, rayon / 2), style: 'marque-en-grand', ...reprise, defaut: cc?.defaut },
  ].filter((p) => p.titres && p.texte);
  // Piste mixte : composée par l'agent à la demande du client à partir des autres (docs/maquettes/pistes/<n>-<cle>/composition.md,
  // lignes « Tokens : piste <n> » et « Mélange : <n>, <n> »). Elle reprend les tokens de la piste nommée ; sa composition est la sienne.
  const dossierMaquettes = path.join(process.cwd(), 'docs/maquettes/pistes');
  if (type !== 'outil-interne' && existsSync(dossierMaquettes)) {
    for (const d of readdirSync(dossierMaquettes).sort()) {
      const m = d.match(/^(\d+)-([a-z0-9-]+)$/);
      const fichier = path.join(dossierMaquettes, d, 'composition.md');
      if (!m || pistes.some((p) => p.numero === Number(m[1])) || !existsSync(fichier)) continue;
      const texte = readFileSync(fichier, 'utf8');
      const base = pistes.find((p) => p.numero === Number(texte.match(/^Tokens\s*:\s*piste\s*(\d+)/im)?.[1]));
      if (!base) { avert.push(`Piste ${m[1]} : ligne « Tokens : piste <n> » absente ou invalide dans docs/maquettes/pistes/${d}/composition.md.`); continue; }
      const nom = texte.match(/^#\s*Piste\s*\d+\s*:\s*(.+)$/m)?.[1].trim() ?? m[2];
      const melange = (texte.match(/^Mélange\s*:\s*(.+)$/im)?.[1] ?? '').split(/[^0-9]+/).filter(Boolean).map(Number);
      pistes.push({ ...base, numero: Number(m[1]), cle: m[2], nom: nom.charAt(0).toUpperCase() + nom.slice(1), principe: `Composée à partir des directions ${melange.join(', ')}, avec les couleurs et les polices de la direction ${base.numero}.`, melange });
    }
  }
  // Outil interne : le design d'administration de référence est la coquille de la boîte (gabarits/admin-coquille) ;
  // seule une piste, qui en reprend le logo et la couleur d'accent du client.
  if (type === 'outil-interne') {
    pistes.splice(1);
    Object.assign(pistes[0], { cle: 'administration', nom: 'Administration', style: 'neutre', principe: "La coquille d'administration de référence (une seule pour tous les outils), avec le logo et la couleur d'accent du client : l'outil reste familier et lisible, sans charte à inventer." });
  }
  // Couleurs imposées par la piste elle-même (couleurs.json) : priment sur la charte fournie et sur le calcul.
  for (const p of pistes) {
    const nomFichier = `docs/maquettes/pistes/${p.numero}-${p.cle}/couleurs.json`;
    const fichier = path.join(process.cwd(), nomFichier);
    if (!existsSync(fichier)) continue;
    const propres = couleursDePiste(fichier, nomFichier, avert);
    p.imposes = { clair: { ...p.imposes?.clair, ...propres.clair }, sombre: { ...p.imposes?.sombre, ...propres.sombre } };
  }

  // Contenus réels du client pour les planches (accueil du site actuel, arborescence, maquette d'accueil).
  const accueil = inventaire?.pages?.[0];
  // Logo : l'image qui renvoie à l'accueil d'abord (un SVG d'en-tête peut n'être qu'une icône de menu), puis un SVG d'en-tête, puis toute image de logo.
  const logo = (id.logos ?? []).find((l) => l.fichier && /lien vers l'accueil/.test(l.type)) ?? (id.logos ?? []).find((l) => l.fichier && /svg/.test(l.fichier)) ?? (id.logos ?? []).find((l) => l.fichier && !/icone/.test(l.type));
  // Libellés d'action : textes entre « » des zones de la maquette d'accueil (pas de la ligne d'en-tête, qui porte l'intention).
  const boutons = [...new Set(lireMaquette(maquetteAccueil ?? '').zones.flatMap((z) => boutonsDe(z.description)))];
  const contenu = {
    nom: mode?.nom ?? 'Site',
    logo: logo ? `../../../../source/existant/${logo.fichier}` : null,
    // Menu : pages de premier niveau, sans les fiches (adresse variable) ni les pages légales (intention « sans objet »).
    menu: arborescence.length ? arborescence.filter((p) => !/[<{[:]/.test(p.adresse) && !/sans objet/i.test(p.intention ?? '')).map((p) => p.page) : (inventaire?.menu ?? []).map((m) => m.texte),
    action: boutons[0] ?? 'Nous contacter',
    actionSecondaire: boutons[1] ?? (arborescence[1]?.page ? `Voir : ${arborescence[1].page}` : 'En savoir plus'),
    titre: accueil?.h1?.[0] ?? mode?.nom ?? 'Titre principal',
    chapo: accueil?.blocs?.find((b) => b.balise === 'p' && b.texte.length > 30)?.texte ?? '',
    cartes: arborescence.filter((p) => p.adresse !== '/' && !/contact/i.test(p.page)).slice(0, 3).map((p) => ({ titre: p.page, texte: p.intention ? `Pour qui cherche : ${p.intention}` : 'Page du site.' })),
  };
  // Bande à la couleur secondaire : deuxième page de contenu, pour montrer la secondaire en usage et pas seulement dans le nuancier.
  if (marque.secondaire) contenu.bande = { titre: contenu.cartes[1]?.titre ?? contenu.nom, texte: contenu.cartes[1]?.texte ?? contenu.chapo };
  if (!contenu.cartes.length) contenu.cartes = [{ titre: contenu.nom, texte: contenu.chapo || 'Page du site.' }];
  if (cc?.logo && existsSync(cc.logo)) contenu.logo = path.relative(path.join(dossier, 'pistes', 'x'), cc.logo).split(path.sep).join('/');
  else if (!logo) avert.push('Logo du client absent de l\'audit : les planches montrent le nom en texte.');

  let sourcesRendues = '';
  // Sans planches (make appliquer) : seuls les tokens.css des pistes sont écrits.
  const page = planches ? await navigateur.newPage({ viewport: { width: 1280, height: 900 } }) : null;
  let corps = type === 'outil-interne' ? `<h2>Apparence de l'outil</h2>
<p>L'outil reprend la présentation d'administration de référence, avec le logo et la couleur d'accent du client, vérifiés en contraste dans les deux thèmes.</p>` : `<h2>Choisir une direction</h2>
<p>Voici ${['', 'une direction', 'deux directions', 'trois directions', 'quatre directions', 'cinq directions'][pistes.length] ?? `${pistes.length} directions`} possibles pour l'apparence du nouveau site. Toutes reprennent le contenu et l'ordre des pages validés dans les wireframes, mais chacune les compose à sa façon (photos, illustrations, rythme des sections, titres) et respecte les contrastes exigés pour l'accessibilité, en thème clair comme en thème sombre. Le client en choisit une ; elle peut être ajustée (une couleur, une police, une section) avant la validation.</p>
<h2>Point de départ</h2>
<table><tbody>
<tr><th scope="row">Métier</th><td>${echapper(dir.libelle)}</td></tr>
<tr><th scope="row">Ton</th><td>${echapper(dir.ton)}</td></tr>
<tr><th scope="row">${marque.source === 'charte' ? 'Couleur de marque (charte)' : 'Couleur de marque relevée'}</th><td>${marque.primaire ? `<code>${marque.primaire}</code>` : 'aucune'}${marque.accent && marque.accent !== marque.primaire ? `, accent <code>${marque.accent}</code> (contraste sur blanc ${ratio(contraste(marque.accent, '#ffffff'))}:1${contraste(marque.accent, '#ffffff') < 4.5 ? ', insuffisant pour du texte : décliné plus foncé dans les pistes' : ''})` : ''}</td></tr>
${cc ? `<tr><th scope="row">Charte fournie</th><td>${echapper(nomsThemes)}, thème ${cc.defaut} par défaut</td></tr>
<tr><th scope="row">Polices de la charte</th><td>${echapper([fideleTitres?.famille, fideleTexte?.famille].filter(Boolean).join(', '))}${cc.tailleTexte && Number(cc.tailleTexte) < 17 ? ` ; texte courant à ${cc.tailleTexte} px dans la charte, porté à 17 px pour le confort de lecture` : ''}</td></tr>` : `<tr><th scope="row">Polices relevées</th><td>${echapper([...new Set([releveTitres, releveTexte].filter(Boolean))].join(', ') || 'aucune')}</td></tr>`}
<tr><th scope="row">Photos</th><td>${echapper(dir.photos)}</td></tr>
${dir.composition ? `<tr><th scope="row">Composition</th><td>${echapper(dir.composition)}</td></tr>
` : ''}<tr><th scope="row">À éviter</th><td>${echapper(dir.eviter.join(' ; '))}</td></tr>
</tbody></table>
${(id.univers ?? []).length ? `<h2>Univers</h2>
<p>Ce qui fait reconnaître le client, relevé sur son site actuel. La direction fidèle reprend chacun de ces signes ; les deux autres les réinterprètent (même idée, forme renouvelée). Les briques de la boîte à outils sont adaptées à cet univers, jamais montrées telles quelles.</p>
<ul class="vignettes">${id.univers.map((u) => `<li><figure><img src="../../source/existant/${echapper(u.capture)}" alt="Exemple : ${echapper(u.description)}"><figcaption>${echapper(u.description)}</figcaption></figure></li>`).join('')}</ul>` : ''}`;

  for (const p of pistes) {
    const commun = { primaire: p.primaire, accent: p.accent, secondaire: p.secondaire, style: p.style, texteSurMarque: p.texteSurMarque, texteSurSecondaire: p.texteSurSecondaire };
    p.clair = jeuCouleurs({ ...commun, fond: p.fond, sombre: false, imposes: p.imposes?.clair });
    p.sombre = jeuCouleurs({ ...commun, sombre: true, imposes: p.imposes?.sombre });
    // Contrôles propres à la charte (pastilles, statuts) en plus des paires standard.
    const propres = (t) => (cc?.controles ?? []).filter(([a, b]) => t[a] && t[b]).map(([a, b, cible, usage]) => { const r = contraste(t[a], t[b]); return { avant: a, fond: b, cible, usage, ratio: r, ok: r >= cible }; });
    const verif = [...verifierJeu(p.clair), ...propres(p.clair), ...verifierJeu(p.sombre), ...propres(p.sombre)];
    const echecs = verif.filter((v) => !v.ok);
    if (echecs.length) avert.push(`Piste ${p.numero} : ${echecs.length} contraste(s) insuffisant(s) (${echecs.slice(0, 3).map((e) => `${e.avant} sur ${e.fond} ${ratio(e.ratio)}:1`).join(', ')}).`);
    const rep = path.join(dossier, 'pistes', `${p.numero}-${p.cle}`);
    mkdirSync(rep, { recursive: true });
    const css = tokensCss(p, '../../../../source/polices');
    writeFileSync(path.join(rep, 'tokens.css'), css);
    if (planches) for (const theme of ['light', 'dark']) {
      const html = planche(p, contenu, theme);
      writeFileSync(path.join(rep, `planche-${theme === 'light' ? 'clair' : 'sombre'}.html`), html);
      sourcesRendues += css + html;
      await page.goto('file://' + path.join(rep, `planche-${theme === 'light' ? 'clair' : 'sombre'}.html`), { waitUntil: 'load' });
      await page.evaluate(() => document.fonts.ready);
      await page.screenshot({ path: path.join(rep, `${theme === 'light' ? 'clair' : 'sombre'}.png`), fullPage: true });
    }
    const minimum = Math.min(...verif.map((v) => v.ratio / v.cible));
    corps += `<h2>Piste ${p.numero} : ${echapper(p.nom)}</h2>
<p>${echapper(p.principe)}</p>
<table><tbody>
<tr><th scope="row">Couleur de marque</th><td><code>${p.clair['--color-marque']}</code></td></tr>
<tr><th scope="row">Liens</th><td>clair <code>${p.clair['--color-accent']}</code> · sombre <code>${p.sombre['--color-accent']}</code></td></tr>
<tr><th scope="row">Boutons</th><td>${p.clair['--color-bouton'] === p.sombre['--color-bouton'] && p.clair['--color-bouton-texte'] === p.sombre['--color-bouton-texte'] ? `<code>${p.clair['--color-bouton']}</code>, texte <code>${p.clair['--color-bouton-texte']}</code>, dans les deux thèmes` : `clair <code>${p.clair['--color-bouton']}</code> (texte <code>${p.clair['--color-bouton-texte']}</code>) · sombre <code>${p.sombre['--color-bouton']}</code> (texte <code>${p.sombre['--color-bouton-texte']}</code>)`}</td></tr>
<tr><th scope="row">Fond</th><td>clair <code>${p.clair['--color-bg']}</code> · sombre <code>${p.sombre['--color-bg']}</code></td></tr>
<tr><th scope="row">Titres</th><td>${echapper(p.titres.famille)} (${echapper(p.titres.licence)})</td></tr>
<tr><th scope="row">Texte</th><td>${echapper(p.texte.famille)} (${echapper(p.texte.licence)})</td></tr>
<tr><th scope="row">Arrondis</th><td>${String(p.rayon).replace('.', ',')} rem</td></tr>
<tr><th scope="row">Contrastes</th><td>${verif.length} paires contrôlées, ${echecs.length ? `${echecs.length} insuffisante(s)` : 'toutes conformes'} (marge minimale ${Math.round((minimum - 1) * 100)} %)</td></tr>
</tbody></table>
<div class="ecrans ecrans-egaux">
<figure><img src="pistes/${p.numero}-${p.cle}/clair.png" alt="Piste ${p.numero}, thème clair"><figcaption>Thème clair</figcaption></figure>
<figure><img src="pistes/${p.numero}-${p.cle}/sombre.png" alt="Piste ${p.numero}, thème sombre"><figcaption>Thème sombre</figcaption></figure>
</div>`;
  }
  await page?.close();
  for (const n of [...new Set(notes)]) avert.push(n);
  corps += `<h2>Ce que le client valide</h2>
<p>Le numéro de la direction retenue, choisie sur les maquettes de ses propres pages, et les ajustements éventuels (une couleur, une police, une section). C'est la validation 3 : le site est ensuite construit d'après cette maquette, et son apparence ne change plus sans nouvel accord.</p>`;
  return { corps, avertissements: avert, sourcesRendues, pistes: pistes.map((p) => ({ numero: p.numero, nom: p.nom, melange: p.melange ?? [], tokens: path.relative(process.cwd(), path.join(dossier, 'pistes', `${p.numero}-${p.cle}`, 'tokens.css')) })) };
}

