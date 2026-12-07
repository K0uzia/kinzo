// SPDX-License-Identifier: GPL-3.0-or-later
// Icônes de l'appli installable (manifeste, écran d'accueil d'iOS, badge des notifications), tirées du logo
// public/assets/kinzo-mark.svg (squircle ambre, perforations et coche). Refaites par : node scripts/icones-appli.mjs
// (Chromium de Playwright, comme les livrables). Sortie : public/assets/img/appli/*.png, à ne pas modifier à la main.
// - icone-192, icone-512 : le logo tel quel, fond transparent (« any »).
// - icone-masquable-192, -512 : fond ambre plein, perforations et coche réduites à 70 % pour tenir dans la zone sûre
//   (cercle de 80 %) que le système découpe (« maskable »).
// - icone-apple-180 : même dessin plein cadre (iOS arrondit lui-même et noircit la transparence).
// - badge-96 : perforations et coche en blanc sur transparent (Android n'en garde que la forme).
import { readFileSync, mkdirSync } from 'node:fs';
import path from 'node:path';
import { lancerNavigateur } from '../.claude/skills/livrables/lib/document.mjs';

const racine = path.resolve(path.dirname(new URL(import.meta.url).pathname.replace(/^\/([A-Za-z]:)/, '$1')), '..');
const logo = readFileSync(path.join(racine, 'public/assets/kinzo-mark.svg'), 'utf8');
const forme = logo.match(/<path d="[^"]+" fill="#F5B03C"><\/path>/)?.[0];
const marques = logo.slice(logo.indexOf('<g fill='), logo.lastIndexOf('</svg>'));
if (!forme || !marques.startsWith('<g')) throw new Error('Logo inattendu : public/assets/kinzo-mark.svg a changé de forme.');
const ambre = '#F5B03C';
const reduit = (contenu, echelle) => `<g transform="translate(48 48) scale(${echelle}) translate(-48 -48)">${contenu}</g>`;
const svg = (contenu) => `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 96 96">${contenu}</svg>`;
const plein = svg(`<rect width="96" height="96" fill="${ambre}"/>${reduit(marques, 0.7)}`);
const blanc = svg(reduit(marques.replace(/#15120F/g, '#FFFFFF'), 0.9));

const sorties = [
  ['icone-192.png', 192, logo],
  ['icone-512.png', 512, logo],
  ['icone-masquable-192.png', 192, plein],
  ['icone-masquable-512.png', 512, plein],
  ['icone-apple-180.png', 180, plein],
  ['badge-96.png', 96, blanc],
];
const dossier = path.join(racine, 'public/assets/img/appli');
mkdirSync(dossier, { recursive: true });
const navigateur = await lancerNavigateur();
try {
  for (const [nom, taille, dessin] of sorties) {
    const page = await navigateur.newPage({ viewport: { width: taille, height: taille }, deviceScaleFactor: 1 });
    const image = dessin.replace(/<svg([^>]*?)(?: width="\d+" height="\d+")?>/, `<svg$1 width="${taille}" height="${taille}">`);
    await page.setContent(`<!doctype html><html><body style="margin:0;background:transparent">${image}</body></html>`);
    await page.locator('svg').screenshot({ path: path.join(dossier, nom), omitBackground: true });
    await page.close();
    console.log(`${nom} : ${taille} x ${taille}`);
  }
} finally {
  await navigateur.close();
}
