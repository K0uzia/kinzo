// SPDX-License-Identifier: GPL-3.0-or-later
// Récap annuel (F19) : passe la page en mode story, un écran à la fois. Toucher la moitié gauche de l'écran : précédent ;
// la moitié droite : suivant ; flèches gauche et droite du clavier, Début et Fin ; boutons Précédent et Suivant.
// Aucun défilement automatique (rien à mettre en pause, WCAG 2.2.2). L'écran courant est annoncé (« 3 sur 12 ») et
// gardé dans l'adresse (#ecran-…). Dernier écran : image PNG 1080 x 1920 dessinée dans un canvas avec les polices et
// l'affiche servies par Kinzo (même origine : le canvas reste lisible), téléchargée sans rien envoyer à personne.
// Sans JavaScript : les écrans restent les uns sous les autres (recap.css).
(() => {
  const racine = document.querySelector('[data-recap]:not([data-recap-pret])');
  if (!racine) return;
  racine.setAttribute('data-recap-pret', '');
  const scene = racine.querySelector('[data-recap-scene]');
  const ecrans = [...scene.querySelectorAll('[data-ecran]')];
  const barres = [...scene.querySelectorAll('.recap__barre')];
  const prec = racine.querySelector('[data-recap-prec]');
  const suiv = racine.querySelector('[data-recap-suiv]');
  const annonce = racine.querySelector('[data-recap-annonce]');
  let courant = 0;

  const ton = (el) => ['ambre', 'rouge'].find((t) => el.classList.contains('recap__ecran--' + t)) || 'salle';

  // Écran plus haut que la scène (texte agrandi, petit écran) : il défile, donc il prend le focus au clavier pour défiler
  // aux flèches haut et bas (WCAG 2.1.1) ; sinon il reste hors de l'ordre de tabulation.
  const defile = (e) => {
    if (e.scrollHeight > e.clientHeight + 1) e.setAttribute('tabindex', '0');
    else e.removeAttribute('tabindex');
  };
  const aller = (i, { annoncer = true } = {}) => {
    const cible = Math.max(0, Math.min(ecrans.length - 1, i));
    if (annoncer && cible === courant) return;
    racine.classList.toggle('recap--arriere', cible < courant);
    if (annoncer) racine.classList.add('recap--anime');
    courant = cible;
    ecrans.forEach((e, k) => { e.hidden = k !== cible; });
    barres.forEach((b, k) => b.classList.toggle('recap__barre--faite', k <= cible));
    scene.dataset.ton = ton(ecrans[cible]);
    racine.dataset.ton = scene.dataset.ton;
    defile(ecrans[cible]);
    prec.disabled = cible === 0;
    suiv.disabled = cible === ecrans.length - 1;
    const titre = ecrans[cible].querySelector('h1, h2');
    if (annoncer) annonce.textContent = (titre ? titre.textContent.trim() + ', ' : '') + (cible + 1) + ' sur ' + ecrans.length;
    // Adresse : seulement après un geste (un fragment posé au chargement ferait défiler la page vers l'écran).
    if (annoncer) try { history.replaceState(history.state, '', cible === 0 ? location.pathname + location.search : '#' + ecrans[cible].id); } catch { /* adresse inchangée */ }
    // Le bouton devenu inactif ne garde pas le focus : il passe à l'autre.
    if (document.activeElement && document.activeElement.disabled) (cible === 0 ? suiv : prec).focus();
  };

  racine.classList.add('recap--story');
  scene.querySelector('[data-recap-progres]').hidden = false;
  prec.hidden = false;
  suiv.hidden = false;
  racine.querySelectorAll('[data-recap-aide], [data-recap-debut]').forEach((el) => { el.hidden = false; });
  racine.querySelectorAll('[data-recap-sans-js]').forEach((el) => { el.hidden = true; });
  const depart = ecrans.findIndex((e) => '#' + e.id === location.hash);
  aller(depart > 0 ? depart : 0, { annoncer: false });

  addEventListener('resize', () => defile(ecrans[courant]));
  prec.addEventListener('click', () => aller(courant - 1));
  suiv.addEventListener('click', () => aller(courant + 1));
  scene.addEventListener('click', (ev) => {
    const lien = ev.target.closest('a, button');
    if (lien) {
      if (lien.matches('[data-recap-debut]')) { ev.preventDefault(); aller(0); suiv.focus(); }
      return;
    }
    const r = scene.getBoundingClientRect();
    aller(ev.clientX - r.left < r.width / 2 ? courant - 1 : courant + 1);
  });
  document.addEventListener('keydown', (ev) => {
    if (ev.defaultPrevented || ev.altKey || ev.ctrlKey || ev.metaKey) return;
    const actif = document.activeElement;
    // Le clavier sert au récap quand le focus est dans la page du récap, pas dans un champ, un menu ou une fenêtre.
    if (actif && actif !== document.body && !racine.contains(actif)) return;
    const pas = { ArrowRight: 1, ArrowLeft: -1 }[ev.key];
    if (pas) { ev.preventDefault(); aller(courant + pas); return; }
    if (ev.key === 'Home') { ev.preventDefault(); aller(0); }
    if (ev.key === 'End') { ev.preventDefault(); aller(ecrans.length - 1); }
  });

  // ------------------------------------------------------------ image à télécharger
  const fin = scene.querySelector('[data-recap-fin]');
  const bouton = fin && fin.querySelector('[data-recap-image]');
  if (!bouton || !('toBlob' in HTMLCanvasElement.prototype)) return;
  bouton.hidden = false;

  const couleur = (nom) => getComputedStyle(fin).getPropertyValue(nom).trim();
  const image = (src) => new Promise((ok) => {
    if (!src) { ok(null); return; }
    const img = new Image();
    img.onload = () => ok(img);
    img.onerror = () => ok(null);
    img.src = src;
  });
  // Texte sur une largeur donnée : taille réduite jusqu'à ce qu'il tienne.
  const ajuster = (ctx, texte, graisse, taille, famille, largeur) => {
    let t = taille;
    do { ctx.font = `${graisse} ${t}px ${famille}`; t -= 4; } while (ctx.measureText(texte).width > largeur && t > 24);
  };
  const arrondi = (ctx, x, y, l, h, r) => { ctx.beginPath(); ctx.roundRect(x, y, l, h, r); };

  const dessiner = async () => {
    const d = fin.dataset;
    const titres = '"Oswald", sans-serif';
    const texte = '"Source Sans 3", sans-serif';
    await Promise.all(['700 100px Oswald', '400 40px "Source Sans 3"', '700 40px "Source Sans 3"'].map((f) => document.fonts.load(f).catch(() => null)));
    const [affiche, logo] = await Promise.all([image(d.affiche), image('/assets/kinzo-mark.svg')]);
    let podium = [];
    try { podium = JSON.parse(d.podium || '[]'); } catch { /* sans podium */ }
    const fond = couleur('--r-fond');
    const encre = couleur('--r-texte');
    const ambre = couleur('--r-accent');
    const surface = couleur('--r-surface');
    const c = document.createElement('canvas');
    c.width = 1080;
    c.height = 1920;
    const ctx = c.getContext('2d');
    ctx.fillStyle = fond;
    ctx.fillRect(0, 0, 1080, 1920);
    // Pellicule : une colonne de perforations sur chaque bord.
    ctx.globalAlpha = 0.28;
    ctx.fillStyle = encre;
    for (let y = 18; y < 1920; y += 56) { arrondi(ctx, 16, y, 22, 32, 7); ctx.fill(); arrondi(ctx, 1042, y, 22, 32, 7); ctx.fill(); }
    ctx.globalAlpha = 1;
    ctx.textBaseline = 'alphabetic';
    if (logo) ctx.drawImage(logo, 96, 92, 72, 72);
    ctx.fillStyle = ambre;
    ctx.font = `700 52px ${titres}`;
    ctx.fillText('KINZO', logo ? 186 : 96, 150);
    ctx.fillStyle = encre;
    ajuster(ctx, d.entete, 700, 120, titres, 888);
    ctx.fillText(d.entete, 96, 300);
    ctx.font = `400 44px ${texte}`;
    ctx.fillStyle = encre;
    ctx.globalAlpha = 0.8;
    ctx.fillText(d.pseudo, 96, 370);
    ctx.globalAlpha = 1;
    // Affiche du titre le plus regardé, sinon un cadre aux couleurs de Kinzo.
    const ax = 96; const ay = 440; const al = 520; const ah = 780;
    ctx.save();
    arrondi(ctx, ax, ay, al, ah, 24);
    ctx.clip();
    if (affiche) ctx.drawImage(affiche, ax, ay, al, ah);
    else { ctx.fillStyle = surface; ctx.fillRect(ax, ay, al, ah); }
    ctx.restore();
    // Chiffres et podium à droite de l'affiche.
    const cx = 660;
    const ligne = (valeur, libelle, y) => {
      ctx.fillStyle = ambre;
      ajuster(ctx, valeur, 700, 96, titres, 324);
      ctx.fillText(valeur, cx, y);
      ctx.fillStyle = encre;
      ctx.font = `400 34px ${texte}`;
      ctx.fillText(libelle, cx, y + 48);
    };
    ligne(d.films, Number(d.films) > 1 ? 'films' : 'film', 540);
    ligne(d.episodes, Number(d.episodes) > 1 ? 'épisodes' : 'épisode', 720);
    if (d.genre) ligne(d.genre, 'genre n° 1', 900);
    if (podium.length) {
      ctx.fillStyle = ambre;
      ctx.font = `700 34px ${texte}`;
      ctx.fillText('Les plus regardés', cx, 1050);
      podium.slice(0, 3).forEach((t, i) => {
        ctx.fillStyle = ambre;
        ctx.font = `700 40px ${titres}`;
        ctx.fillText(String(i + 1), cx, 1110 + i * 56);
        ctx.fillStyle = encre;
        ajuster(ctx, t, 600, 34, texte, 290);
        ctx.fillText(t, cx + 36, 1110 + i * 56);
      });
    }
    // Le temps, en très grand, sur un billet perforé ; les jours sur le talon.
    const by = 1320;
    ctx.fillStyle = surface;
    arrondi(ctx, 96, by, 888, 360, 28);
    ctx.fill();
    ctx.fillStyle = fond;
    ctx.beginPath(); ctx.arc(96, by + 180, 28, 0, Math.PI * 2); ctx.arc(984, by + 180, 28, 0, Math.PI * 2); ctx.fill();
    ctx.strokeStyle = encre;
    ctx.globalAlpha = 0.3;
    ctx.setLineDash([14, 12]);
    ctx.lineWidth = 3;
    ctx.beginPath(); ctx.moveTo(700, by + 40); ctx.lineTo(700, by + 320); ctx.stroke();
    ctx.setLineDash([]);
    ctx.globalAlpha = 1;
    ctx.fillStyle = ambre;
    ajuster(ctx, d.heures, 700, 190, titres, 500);
    ctx.fillText(d.heures, 150, by + 220);
    ctx.fillStyle = encre;
    ctx.font = `400 40px ${texte}`;
    ctx.fillText("devant l'écran", 150, by + 285);
    ctx.textAlign = 'center';
    ctx.font = `400 34px ${texte}`;
    ctx.fillText('soit', 842, by + 140);
    ctx.fillStyle = ambre;
    const [nb, ...unite] = String(d.jours).split(/[\s ]+/);
    ajuster(ctx, nb, 700, 110, titres, 230);
    ctx.fillText(nb, 842, by + 245);
    ctx.fillStyle = encre;
    ctx.font = `400 34px ${texte}`;
    ctx.fillText(unite.join(' '), 842, by + 295);
    ctx.textAlign = 'left';
    ctx.fillStyle = encre;
    ctx.globalAlpha = 0.7;
    ctx.font = `400 32px ${texte}`;
    ctx.fillText('kinzo.kouzia.com', 96, 1840);
    ctx.globalAlpha = 1;
    return new Promise((ok) => c.toBlob(ok, 'image/png'));
  };

  bouton.addEventListener('click', async (ev) => {
    ev.stopPropagation();
    if (bouton.hasAttribute('data-recap-occupe')) return;
    bouton.setAttribute('data-recap-occupe', '');
    const libelle = bouton.textContent;
    bouton.textContent = 'Image en préparation…';
    try {
      const blob = await dessiner();
      if (!blob) throw new Error('canvas');
      const url = URL.createObjectURL(blob);
      const a = document.createElement('a');
      a.href = url;
      a.download = 'kinzo-recap-' + racine.dataset.annee + '.png';
      document.body.append(a);
      a.click();
      a.remove();
      setTimeout(() => URL.revokeObjectURL(url), 10000);
      annonce.textContent = 'Image téléchargée.';
    } catch {
      annonce.textContent = 'L\'image n\'a pas pu être préparée. Une capture d\'écran fera l\'affaire.';
    } finally {
      bouton.textContent = libelle;
      bouton.removeAttribute('data-recap-occupe');
    }
  });
})();
