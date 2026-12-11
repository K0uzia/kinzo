/* SPDX-License-Identifier: GPL-3.0-or-later */
/* Récap annuel, partage du dernier écran (recap.js) : image PNG (story 1080 x 1920 ou carré 1080 x 1080) dessinée dans
   un canvas avec les polices et les couleurs du site, partagée (API Web Share) ou téléchargée, avec un texte court à
   copier ; lien secret du récap (lien(), plus bas). Module demandé par recap.js au premier clic sur « Partager
   l'image » ou au premier envoi d'un formulaire du lien secret, jamais avec la page (data-partage-module). */

/** Fenêtre du partage : { preparer, ouvrir }. quitterPlein() : le récap sort du plein écran du navigateur (recap.js). */
export function partage({ racine, fin, fenetre, quitterPlein }) {
  const bPartager = fenetre.querySelector('[data-recap-partager]');
  const bImage = fenetre.querySelector('[data-recap-image]');
  const bCopier = fenetre.querySelector('[data-recap-copier]');
  const choix = fenetre.querySelector('.recap-format');
  const statut = fenetre.querySelector('[data-recap-statut]');
  const apercu = fenetre.querySelector('[data-recap-apercu]');
  const cadre = fenetre.querySelector('[data-recap-apercu-cadre]');
  const d = fin.dataset;
  let peutPartager = false;
  try { peutPartager = typeof File === 'function' && !!navigator.canShare && navigator.canShare({ files: [new File([new Uint8Array(8)], 'essai.png', { type: 'image/png' })] }); } catch { peutPartager = false; }
  const peutCopier = !!(navigator.clipboard && navigator.clipboard.writeText);
  // Un seul bouton principal : Partager quand le navigateur sait partager un fichier, sinon Télécharger (avec le
  // texte à copier pour accompagner l'image).
  if (peutPartager) {
    bPartager.hidden = false;
    bImage.className = 'bouton-secondaire';
  } else bCopier.hidden = !peutCopier;

  const format = () => (choix.querySelector('input:checked') || {}).value === 'carre' ? 'carre' : 'story';
  const nomFichier = (f) => 'kinzo-wrapped-' + racine.dataset.annee + (f === 'carre' ? '-carre' : '') + '.png';
  // Texte court qui accompagne l'image : l'adresse du site seule (le lien secret du récap se partage à part).
  const texteCourt = () => {
    const parts = [d.heures + " devant l'écran"];
    const films = Number(d.films);
    const eps = Number(d.episodes);
    if (films) parts.push(films + (films > 1 ? ' films' : ' film'));
    if (eps) parts.push(eps + (eps > 1 ? ' épisodes' : ' épisode'));
    const liste = parts.length > 1 ? parts.slice(0, -1).join(', ') + ' et ' + parts[parts.length - 1] : parts[0];
    return d.entete + ' sur Kinzo : ' + liste + '.' + (d.site ? ' ' + d.site : '');
  };

  const couleur = (nom) => getComputedStyle(fin).getPropertyValue(nom).trim();
  // Image décodée hors du fil principal (decode) avant d'être dessinée : sinon drawImage la décode sur lui, pendant
  // l'écran final.
  const charger = (src) => {
    if (!src) return Promise.resolve(null);
    const img = new Image();
    img.src = src;
    return img.decode().then(() => img, () => (img.complete && img.naturalWidth ? img : null));
  };
  // Texte sur une largeur donnée : taille réduite jusqu'à ce qu'il tienne.
  const ajuster = (ctx, t, graisse, taille, famille, largeur) => {
    let s = taille;
    do { ctx.font = `${graisse} ${s}px ${famille}`; s -= 4; } while (ctx.measureText(t).width > largeur && s > 24);
  };
  // Texte trop long même à la plus petite taille : coupé avec des points de suspension (jamais sur les perforations).
  const couper = (ctx, t, largeur) => {
    if (ctx.measureText(t).width <= largeur) return t;
    let s = t;
    while (s.length > 1 && ctx.measureText(s + '…').width > largeur) s = s.slice(0, -1);
    return s.trimEnd() + '…';
  };
  const arrondi = (ctx, x, y, l, h, r) => { ctx.beginPath(); ctx.roundRect(x, y, l, h, r); };

  // Mise en page des deux formats : même ordre (marque, titre, affiche et chiffres, billet, adresse), à l'échelle.
  const MISE = {
    story: { h: 1920, logo: [96, 92, 72], marque: [52, 150], entete: [120, 300], pseudo: [44, 370], affiche: [96, 440, 520, 780], cx: 660, col: 324, valeur: 96, lignes: [540, 720, 900], podium: 1050, billet: [1320, 360], site: [32, 1840] },
    carre: { h: 1080, logo: [96, 64, 60], marque: [44, 112], entete: [92, 214], pseudo: [34, 266], affiche: [96, 312, 320, 480], cx: 456, col: 528, valeur: 72, lignes: [380, 510, 640], podium: 0, billet: [836, 184], site: [26, 1054] },
  };
  const dessiner = async (f) => {
    const m = MISE[f];
    const titres = '"Oswald", sans-serif';
    const corps = '"Source Sans 3", sans-serif';
    await Promise.all(['700 100px Oswald', '400 40px "Source Sans 3"', '700 40px "Source Sans 3"'].map((x) => document.fonts.load(x).catch(() => null)));
    const [affiche, logo] = await Promise.all([charger(d.affiche), charger('/assets/kinzo-mark.svg')]);
    let podium = [];
    try { podium = JSON.parse(d.podium || '[]'); } catch { /* sans podium */ }
    const fond = couleur('--r-fond');
    const encre = couleur('--r-texte');
    const ambre = couleur('--r-accent');
    const surface = couleur('--r-surface');
    const sombre = couleur('--color-marque-texte');
    const c = document.createElement('canvas');
    c.width = 1080;
    c.height = m.h;
    const ctx = c.getContext('2d');
    ctx.fillStyle = fond;
    ctx.fillRect(0, 0, 1080, m.h);
    // Pellicule : une colonne de perforations sur chaque bord.
    ctx.globalAlpha = 0.28;
    ctx.fillStyle = encre;
    for (let y = 18; y < m.h; y += 56) { arrondi(ctx, 16, y, 22, 32, 7); ctx.fill(); arrondi(ctx, 1042, y, 22, 32, 7); ctx.fill(); }
    ctx.globalAlpha = 1;
    ctx.textBaseline = 'alphabetic';
    const [lx, ly, lt] = m.logo;
    if (logo) ctx.drawImage(logo, lx, ly, lt, lt);
    ctx.fillStyle = ambre;
    ctx.font = `700 ${m.marque[0]}px ${titres}`;
    ctx.fillText('KINZO', logo ? lx + lt + 18 : lx, m.marque[1]);
    ctx.fillStyle = encre;
    ajuster(ctx, d.entete, 700, m.entete[0], titres, 888);
    ctx.fillText(couper(ctx, d.entete, 888), 96, m.entete[1]);
    ctx.font = `400 ${m.pseudo[0]}px ${corps}`;
    ctx.globalAlpha = 0.8;
    ctx.fillText(d.pseudo, 96, m.pseudo[1]);
    ctx.globalAlpha = 1;
    // Affiche du titre le plus regardé, sinon un cadre aux couleurs de Kinzo.
    const [ax, ay, al, ah] = m.affiche;
    ctx.save();
    arrondi(ctx, ax, ay, al, ah, 24);
    ctx.clip();
    if (affiche) ctx.drawImage(affiche, ax, ay, al, ah);
    else { ctx.fillStyle = surface; ctx.fillRect(ax, ay, al, ah); }
    ctx.restore();
    // Chiffres (et podium, en story) à droite de l'affiche.
    const ligne = (valeur, libelle, y) => {
      ctx.fillStyle = ambre;
      ajuster(ctx, valeur, 700, m.valeur, titres, m.col);
      ctx.fillText(couper(ctx, valeur, m.col), m.cx, y);
      ctx.fillStyle = encre;
      ctx.font = `400 34px ${corps}`;
      ctx.fillText(libelle, m.cx, y + 46);
    };
    ligne(d.films, Number(d.films) > 1 ? 'films' : 'film', m.lignes[0]);
    ligne(d.episodes, Number(d.episodes) > 1 ? 'épisodes' : 'épisode', m.lignes[1]);
    if (d.genre) ligne(d.genre, 'genre n° 1', m.lignes[2]);
    if (m.podium && podium.length) {
      ctx.fillStyle = ambre;
      ctx.font = `700 34px ${corps}`;
      ctx.fillText('Les plus regardés', m.cx, m.podium);
      podium.slice(0, 3).forEach((t, i) => {
        ctx.fillStyle = ambre;
        ctx.font = `700 40px ${titres}`;
        ctx.fillText(String(i + 1), m.cx, m.podium + 60 + i * 56);
        ctx.fillStyle = encre;
        ajuster(ctx, t, 600, 34, corps, 288 * 1.25);
        ctx.fillText(couper(ctx, t, 288), m.cx + 36, m.podium + 60 + i * 56);
      });
    }
    // Le billet, comme celui de l'écran de fin : le temps en très grand sur le corps sombre, à gauche ; le talon ambre
    // détachable à droite (encoches et pointillés), « soit », les jours sur une ligne, puis un code-barres entier ; des
    // écarts réguliers entre les lignes (cotes du billet story, à l'échelle).
    const [by, bh] = m.billet;
    const k = bh / 360;
    const tx = 700;
    const tc = 842;
    ctx.fillStyle = surface;
    arrondi(ctx, 96, by, 888, bh, 28);
    ctx.fill();
    ctx.save();
    arrondi(ctx, 96, by, 888, bh, 28);
    ctx.clip();
    ctx.fillStyle = ambre;
    ctx.fillRect(tx, by, 984 - tx, bh);
    ctx.restore();
    ctx.fillStyle = fond;
    const r = 24 * Math.max(k, 0.7);
    ctx.beginPath(); ctx.arc(tx, by, r, 0, Math.PI * 2); ctx.arc(tx, by + bh, r, 0, Math.PI * 2); ctx.fill();
    ctx.strokeStyle = fond;
    ctx.setLineDash([14, 12]);
    ctx.lineWidth = 4;
    ctx.beginPath(); ctx.moveTo(tx, by + r + 10); ctx.lineTo(tx, by + bh - r - 10); ctx.stroke();
    ctx.setLineDash([]);
    ctx.fillStyle = ambre;
    ajuster(ctx, d.heures, 700, Math.round(190 * k), titres, tx - 150 - 48);
    ctx.fillText(d.heures, 150, by + 215 * k);
    ctx.fillStyle = encre;
    ctx.font = `400 ${Math.round(40 * Math.max(k, 0.8))}px ${corps}`;
    ctx.fillText("devant l'écran", 150, by + 285 * k);
    // Talon : encre sombre sur l'ambre (contraste de la charte, 9,3:1).
    ctx.fillStyle = sombre;
    ctx.textAlign = 'center';
    const petit = Math.round(32 * Math.max(k, 0.8));
    ctx.font = `400 ${petit}px ${corps}`;
    ctx.fillText('soit', tc, by + 92 * k);
    const [nb, ...unite] = String(d.jours).split(/[\s ]+/);
    ajuster(ctx, nb, 700, Math.round(96 * k), titres, 150);
    const lnb = ctx.measureText(nb).width;
    const grand = ctx.font;
    ctx.font = `400 ${petit}px ${corps}`;
    const lun = ctx.measureText(' ' + unite.join(' ')).width;
    const x0 = tc - (lnb + lun) / 2;
    ctx.textAlign = 'left';
    ctx.font = grand;
    ctx.fillText(nb, x0, by + 190 * k);
    ctx.font = `400 ${petit}px ${corps}`;
    ctx.fillText(' ' + unite.join(' '), x0 + lnb, by + 190 * k);
    // Code-barres : barres entières, motif fixe, centré sous les jours.
    const motif = [2, 1, 1, 3, 1, 2, 3, 1, 1, 2, 1, 1, 2, 3, 1, 2, 1, 1, 3, 2, 1];
    const unites = motif.reduce((t, v, i) => t + v + (i % 2 ? 1 : 0), 0);
    const u = Math.floor(180 / unites);
    let bx = Math.round(tc - (unites * u) / 2);
    const bh2 = Math.round(80 * k);
    const by2 = Math.round(by + bh - 40 * k - bh2);
    motif.forEach((v, i) => { if (i % 2 === 0) ctx.fillRect(bx, by2, v * u, bh2); bx += (v + (i % 2 ? 1 : 0)) * u; });
    ctx.textAlign = 'left';
    ctx.fillStyle = encre;
    ctx.globalAlpha = 0.7;
    ctx.font = `400 ${m.site[0]}px ${corps}`;
    if (d.site) ctx.fillText(d.site, 96, m.site[1]);
    ctx.globalAlpha = 1;
    return new Promise((ok, ko) => c.toBlob((b) => (b ? ok(b) : ko(new Error('canvas'))), 'image/png'));
  };
  // Images préparées d'avance (ouverture de la fenêtre, changement de format) : le partage part dans le geste de
  // l'utilisateur, sans attente que certains navigateurs refuseraient.
  const pretes = new Map();
  const preparer = (f = format()) => {
    if (!pretes.has(f)) pretes.set(f, dessiner(f).catch((err) => { pretes.delete(f); throw err; }));
    return pretes.get(f);
  };
  const dire = (t) => { statut.textContent = t; };
  const occupe = async (bouton, travail) => {
    if (bouton.hasAttribute('data-recap-occupe')) return;
    bouton.setAttribute('data-recap-occupe', '');
    bouton.setAttribute('aria-disabled', 'true');
    try { await travail(); } finally {
      bouton.removeAttribute('data-recap-occupe');
      bouton.removeAttribute('aria-disabled');
    }
  };
  const telecharger = async () => {
    const f = format();
    const blob = await preparer(f);
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = nomFichier(f);
    document.body.append(a);
    a.click();
    a.remove();
    setTimeout(() => URL.revokeObjectURL(url), 10000);
  };

  // Aperçu : l'image même qui sera partagée ou téléchargée, à la taille de la fenêtre.
  let urlApercu = '';
  const montrer = async () => {
    const f = format();
    cadre.dataset.format = f;
    try {
      const blob = await preparer(f);
      if (format() !== f) return;
      if (urlApercu) URL.revokeObjectURL(urlApercu);
      urlApercu = URL.createObjectURL(blob);
      apercu.src = urlApercu;
      apercu.alt = 'Aperçu de l\'image, format ' + (f === 'carre' ? 'carré' : 'story');
      apercu.hidden = false;
    } catch {
      apercu.hidden = true;
      dire('L\'image n\'a pas pu être préparée. Une capture d\'écran fera l\'affaire.');
    }
  };
  const ouvrir = () => {
    dire('');
    // La fenêtre s'ouvre hors du plein écran du navigateur (le récap reste en plein cadre) : sinon Firefox garde la
    // première pression sur Échap pour sortir de son plein écran, et la fenêtre ne se ferme pas.
    quitterPlein();
    fenetre.showModal();
    montrer();
  };
  choix.addEventListener('change', () => { dire(''); montrer(); });
  bPartager.addEventListener('click', () => occupe(bPartager, async () => {
    dire('');
    try {
      const f = format();
      const blob = await preparer(f);
      await navigator.share({ files: [new File([blob], nomFichier(f), { type: 'image/png' })], title: d.entete, text: texteCourt() });
      dire('Image partagée.');
    } catch (err) {
      if (err && err.name === 'AbortError') return;
      dire(err && err.name === 'NotAllowedError'
        ? 'Ton navigateur a refusé le partage : appuie encore une fois, ou télécharge l\'image.'
        : 'Le partage n\'a pas marché : télécharge l\'image, puis publie-la depuis ta galerie.');
    }
  }));
  bImage.addEventListener('click', () => occupe(bImage, async () => {
    dire('Image en préparation…');
    try {
      await telecharger();
      dire(peutCopier && !peutPartager ? 'Image téléchargée. Copie le texte pour l\'accompagner.' : 'Image téléchargée.');
    } catch {
      dire('L\'image n\'a pas pu être préparée. Une capture d\'écran fera l\'affaire.');
    }
  }));
  bCopier.addEventListener('click', () => occupe(bCopier, async () => {
    try {
      await navigator.clipboard.writeText(texteCourt());
      dire('Texte copié : colle-le sous ton image.');
    } catch {
      dire('Le texte n\'a pas pu être copié : ' + texteCourt());
    }
  }));
  lien(fin.querySelector('[data-recap-lien]'), racine.dataset.annee, occupe);
  return { preparer, ouvrir };
}

/* Lien secret du récap (templates/recap/lien.php) : créé ou coupé sans recharger (réponse JSON), puis partagé par le
   navigateur (navigator.share) ou copié ; la confirmation reste sur le bouton jusqu'à l'action suivante, jamais dans une
   bulle. recap.js demande ce module au premier envoi et le lui rejoue ; sans JavaScript, les deux formulaires
   s'envoient tels quels. */
function lien(bloc, annee, occupe) {
  if (!bloc || bloc.hasAttribute('data-recap-lien-pret')) return;
  bloc.setAttribute('data-recap-lien-pret', '');
  const creer = bloc.querySelector('[data-recap-lien-creer]');
  const couper = bloc.querySelector('[data-recap-lien-couper]');
  const bouton = bloc.querySelector('[data-recap-lien-bouton]');
  const montre = bloc.querySelector('[data-recap-lien-montre]');
  const champ = bloc.querySelector('[data-recap-lien-adresse]');
  const etat = bloc.querySelector('[data-recap-lien-etat]');
  const phrase = bloc.querySelector('[data-recap-lien-phrase]');
  const statut = bloc.querySelector('[data-recap-lien-statut]');
  let url = champ.value;
  // Lien tout juste créé sans JavaScript : son adresse est connue, le bouton la partage.
  creer.hidden = false;
  // L'adresse ne s'affiche que si ni le partage ni la copie n'ont marché (transmettre) : l'écran de fin reste court.
  const montrer = (u) => {
    url = u;
    champ.value = u;
    if (!u) montre.hidden = true;
    etat.hidden = !u;
    phrase.textContent = u ? bloc.dataset.phraseNouveau : '';
    bouton.textContent = 'Partager le lien';
  };
  const envoyer = async (form) => {
    const r = await fetch(form.action, { method: 'POST', body: new FormData(form), headers: { Accept: 'application/json' }, credentials: 'same-origin' });
    const j = await r.json().catch(() => null);
    if (!r.ok || !j || !j.ok) throw new Error('refus');
    return j;
  };
  const dire = (t) => { statut.textContent = t; };
  // Partage du navigateur, sinon presse-papiers, sinon l'adresse sélectionnée dans son champ.
  const transmettre = async () => {
    if (navigator.share) {
      try {
        await navigator.share({ url, title: 'Mon Wrapped ' + annee + ' sur Kinzo' });
        bouton.textContent = 'Lien partagé';
        dire('');
        return;
      } catch (err) {
        if (err && err.name === 'AbortError') return;
      }
    }
    try {
      await navigator.clipboard.writeText(url);
      bouton.textContent = 'Lien copié';
      // « Lien copié » en texte masqué : la phrase seule, lue sans le bouton, ne dirait pas ce qu'il faut coller.
      const fait = document.createElement('span');
      fait.className = 'sr';
      fait.textContent = 'Lien copié. ';
      statut.replaceChildren(fait, 'Colle-le où tu veux.');
    } catch {
      montre.hidden = false;
      champ.focus();
      champ.select();
      dire('Copie le lien ci-dessus pour le partager.');
    }
  };
  creer.addEventListener('submit', (ev) => {
    ev.preventDefault();
    occupe(bouton, async () => {
      dire('');
      if (!url) {
        try { montrer((await envoyer(creer)).url); } catch {
          dire('Le lien n\'a pas pu être créé. Réessaie dans un instant.');
          return;
        }
      }
      await transmettre();
    });
  });
  couper.addEventListener('submit', (ev) => {
    ev.preventDefault();
    occupe(couper.querySelector('button'), async () => {
      try {
        const j = await envoyer(couper);
        montrer('');
        dire(j.message);
        bouton.focus();
      } catch {
        dire('Le lien n\'a pas pu être coupé. Réessaie dans un instant.');
      }
    });
  });
}
