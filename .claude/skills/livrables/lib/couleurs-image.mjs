// SPDX-License-Identifier: GPL-3.0-or-later
// Couleurs dominantes d'une image (logo en PNG, JPG, WebP) : pixels opaques comptés dans le navigateur,
// teintes voisines regroupées, gris, quasi-blancs et quasi-noirs écartés. Sert quand le logo n'existe pas en SVG.
import { readFileSync } from 'node:fs';
import path from 'node:path';
import { estChromatique, versOklch } from './couleurs.mjs';

const TYPES = { '.png': 'image/png', '.jpg': 'image/jpeg', '.jpeg': 'image/jpeg', '.webp': 'image/webp', '.gif': 'image/gif' };

/** Renvoie [{ hex, part }] trié par part décroissante (part : fraction des pixels colorés). navigateur : Browser de playwright-core. */
export async function couleursImage(navigateur, fichier, { max = 6 } = {}) {
  const type = TYPES[path.extname(fichier).toLowerCase()];
  if (!type) return [];
  const url = `data:${type};base64,${readFileSync(fichier).toString('base64')}`;
  const page = await navigateur.newPage();
  try {
    const comptes = await page.evaluate(async (src) => {
      const img = new Image();
      img.src = src;
      await img.decode();
      const toile = document.createElement('canvas');
      toile.width = img.naturalWidth;
      toile.height = img.naturalHeight;
      const ctx = toile.getContext('2d');
      ctx.drawImage(img, 0, 0);
      const d = ctx.getImageData(0, 0, toile.width, toile.height).data;
      const n = {};
      for (let i = 0; i < d.length; i += 4) {
        if (d[i + 3] < 250) continue;
        const hex = '#' + [d[i], d[i + 1], d[i + 2]].map((v) => v.toString(16).padStart(2, '0')).join('');
        n[hex] = (n[hex] ?? 0) + 1;
      }
      return n;
    }, url);
    // Regroupement : chaque couleur rejoint le groupe le plus fréquent de teinte et de clarté voisines ;
    // le représentant d'un groupe est sa couleur exacte la plus fréquente (pas une moyenne, qui salirait la teinte).
    const groupes = [];
    for (const [hex, nb] of Object.entries(comptes).sort((a, b) => b[1] - a[1])) {
      if (!estChromatique(hex)) continue;
      const o = versOklch(hex);
      const g = groupes.find((x) => { const dh = Math.abs(x.o.h - o.h) % 360; return Math.min(dh, 360 - dh) < 20 && Math.abs(x.o.l - o.l) < 0.12; });
      if (g) g.nb += nb; else groupes.push({ hex, o, nb });
    }
    const total = groupes.reduce((s, g) => s + g.nb, 0) || 1;
    return groupes.sort((a, b) => b.nb - a.nb).filter((g) => g.nb / total >= 0.02).slice(0, max).map((g) => ({ hex: g.hex, part: Math.round((g.nb / total) * 100) / 100 }));
  } finally {
    await page.close();
  }
}
