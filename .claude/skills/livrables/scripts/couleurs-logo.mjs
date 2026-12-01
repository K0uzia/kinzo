// SPDX-License-Identifier: GPL-3.0-or-later
// Pipette du logo : couleurs dominantes d'un logo en image, et charte proposée dans docs/source/fournis/charte/couleurs.json.
//   node couleurs-logo.mjs <image>            affiche les couleurs et leur part
//   node couleurs-logo.mjs <image> --ecrire   écrit couleurs.json (principale, secondaire, accent par part décroissante), à relire
// La charte écrite prime sur les couleurs relevées par l'audit (lib/direction.mjs). Un fichier existant n'est jamais écrasé.
import { existsSync, mkdirSync, writeFileSync } from 'node:fs';
import path from 'node:path';
import { couleursImage } from '../lib/couleurs-image.mjs';
import { contraste } from '../lib/couleurs.mjs';
import { lancerNavigateur } from '../lib/document.mjs';

const [fichier, option] = process.argv.slice(2);
if (!fichier || !existsSync(fichier)) {
  console.error('Usage : node couleurs-logo.mjs <logo.png|jpg|webp> [--ecrire]');
  process.exit(2);
}
const navigateur = await lancerNavigateur();
const couleurs = await couleursImage(navigateur, fichier);
await navigateur.close();
if (!couleurs.length) {
  console.error(`Aucune couleur de marque trouvée dans ${fichier} (logo en noir et blanc ou format non lu).`);
  process.exit(1);
}
for (const c of couleurs) console.log(`${c.hex}  ${Math.round(c.part * 100)} %  contraste sur blanc ${contraste(c.hex, '#ffffff').toFixed(2)}:1`);

if (option === '--ecrire') {
  const cible = path.join(process.cwd(), 'docs/source/fournis/charte/couleurs.json');
  if (existsSync(cible)) {
    console.error(`${path.relative(process.cwd(), cible)} existe déjà : rien n'est écrasé.`);
    process.exit(1);
  }
  const [principale, secondaire, accent] = couleurs.map((c) => c.hex);
  mkdirSync(path.dirname(cible), { recursive: true });
  writeFileSync(cible, JSON.stringify({ source: `relevé dans ${path.basename(fichier)}`, principale, secondaire: secondaire ?? null, accent: accent ?? secondaire ?? principale, releve: couleurs }, null, 2) + '\n');
  console.log(`Écrit : ${path.relative(process.cwd(), cible)} (rôles à relire : principale, secondaire, accent).`);
}
