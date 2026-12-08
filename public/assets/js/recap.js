// SPDX-License-Identifier: GPL-3.0-or-later
// Récap annuel (F19) : passe la page en mode story, un écran à la fois, qui défile seul. Chaque écran reste affiché le
// temps de sa durée (data-duree, calculée par le serveur d'après son texte et ses visuels) ; sa barre de progression se
// remplit pendant ce temps. Bouton Pause et Lecture toujours visible (WCAG 2.2.2) ; pause aussi tant que le doigt reste
// posé, que la souris survole l'écran, que le focus clavier est dans le récap ou que l'onglet est caché. Navigation
// manuelle gardée : toucher à gauche ou à droite, flèches du clavier, Début et Fin, boutons Précédent et Suivant, Espace
// pour la pause. Mouvement réduit : ni défilement automatique ni animation, écrans manuels, pas de bouton Pause.
// L'écran courant est annoncé une fois (titre, rang, chiffre, phrase). Les chiffres comptent jusqu'à leur valeur dans
// une copie décorative : le vrai texte reste lisible par les lecteurs d'écran du début à la fin.
// Dernier écran : image PNG (story 1080 x 1920 ou carré 1080 x 1080) dessinée dans un canvas avec les polices et
// l'affiche servies par Kinzo, partagée par l'API Web Share du navigateur (aucun script ni bouton tiers, aucun lien vers
// le récap, réservé aux comptes), sinon téléchargée, avec un texte court à copier.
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
  const lecture = racine.querySelector('[data-recap-lecture]');
  const lectureNom = racine.querySelector('[data-recap-lecture-nom]');
  const dernier = ecrans.length - 1;
  const mouvement = matchMedia('(prefers-reduced-motion: reduce)');
  let auto = !mouvement.matches;
  let joue = auto;
  const raisons = new Set();
  let courant = 0;
  let image = null; // image du dernier écran (plus bas)

  const ton = (el) => ['ambre', 'rouge'].find((t) => el.classList.contains('recap__ecran--' + t)) || 'salle';
  const texte = (el) => (el ? el.textContent.replace(/\s+/g, ' ').trim() : '');

  // Annonce de chaque écran, lue avant que les chiffres ne soient découpés pour compter.
  const annonces = ecrans.map((e, k) => {
    const morceaux = [texte(e.querySelector('h1, h2')) + ', ' + (k + 1) + ' sur ' + ecrans.length];
    if (k !== dernier) morceaux.push(texte(e.querySelector('.recap__grand')), texte(e.querySelector('.recap-niveau__part')), texte(e.querySelector('.recap__phrase')));
    return morceaux.filter(Boolean).join('. ');
  });

  // ------------------------------------------------------------ chiffres qui comptent
  // Le premier texte de l'élément devient une boîte à deux couches : le vrai texte (gardé pour les lecteurs d'écran,
  // effacé à la vue pendant le compte) et une copie décorative qui compte. La boîte garde la largeur du vrai texte.
  const NOMBRE = /\d{1,3}(?:[   ]\d{3})+(?:,\d+)?|\d+(?:,\d+)?/g;
  const compteurs = [];
  racine.querySelectorAll('[data-recap-compte]').forEach((el) => {
    const n = el.firstChild;
    if (!n || n.nodeType !== Node.TEXT_NODE || !/\d/.test(n.data)) return;
    const boite = document.createElement('span');
    const vrai = document.createElement('span');
    const vu = document.createElement('span');
    boite.className = 'recap__compte';
    vrai.className = 'recap__compte-vrai';
    vu.className = 'recap__compte-vu';
    vu.setAttribute('aria-hidden', 'true');
    vrai.textContent = n.data;
    boite.append(vrai, vu);
    n.replaceWith(boite);
    compteurs.push({ boite, vu, modele: n.data });
  });
  const ecrire = (modele, p) => modele.replace(NOMBRE, (m) => {
    const sep = (m.match(/[   ]/) || [''])[0];
    const [ent, dec = ''] = m.replace(/[   ]/g, '').split(',');
    const v = Number(ent + '.' + (dec || '0')) * p;
    const [e2, d2 = ''] = v.toFixed(dec.length).split('.');
    const groupe = sep ? e2.replace(/\B(?=(\d{3})+(?!\d))/g, sep) : e2;
    return dec ? groupe + ',' + d2 : groupe;
  });
  let compteEnCours = 0;
  const finirComptes = () => {
    cancelAnimationFrame(compteEnCours);
    compteurs.forEach((c) => c.boite.classList.remove('recap__compte--en-cours'));
  };
  const compter = (ecran) => {
    finirComptes();
    const actifs = compteurs.filter((c) => ecran.contains(c.boite));
    if (!actifs.length || !auto) return;
    actifs.forEach((c) => { c.vu.textContent = ecrire(c.modele, 0); c.boite.classList.add('recap__compte--en-cours'); });
    const debut = performance.now();
    const pas = (t) => {
      const p = Math.min(1, (t - debut) / 1100);
      const doux = 1 - (1 - p) ** 3;
      actifs.forEach((c) => { c.vu.textContent = ecrire(c.modele, doux); });
      if (p < 1) compteEnCours = requestAnimationFrame(pas);
      else finirComptes();
    };
    compteEnCours = requestAnimationFrame(pas);
  };

  // Cascade : chaque enfant d'un data-recap-cascade arrive un peu après le précédent (700 ms au plus pour le groupe).
  racine.querySelectorAll('[data-recap-cascade]').forEach((g) => {
    const enfants = [...g.children];
    const intervalle = Math.min(90, 700 / Math.max(1, enfants.length));
    enfants.forEach((el, k) => el.style.setProperty('--retard', Math.round(k * intervalle) + 'ms'));
  });

  // ------------------------------------------------------------ lecture automatique
  // Écran plus haut que la scène (texte agrandi, petit écran) : il défile, donc il prend le focus au clavier pour défiler
  // aux flèches haut et bas (WCAG 2.1.1) et reste une fois et demie plus longtemps ; sinon il reste hors de la tabulation.
  const defile = (e) => {
    const oui = e.scrollHeight > e.clientHeight + 1;
    if (oui) e.setAttribute('tabindex', '0');
    else e.removeAttribute('tabindex');
    return oui;
  };
  const duree = (k) => (Number(ecrans[k].dataset.duree) || 7000) * (defile(ecrans[k]) ? 1.5 : 1);
  const appliquer = () => {
    const tourne = auto && joue && raisons.size === 0 && courant < dernier;
    racine.classList.toggle('recap--arret', !tourne);
    lecture.hidden = !auto;
    lecture.dataset.etat = joue ? 'lecture' : 'pause';
    lectureNom.textContent = joue ? 'Mettre en pause' : (courant === dernier ? 'Relancer depuis le début' : 'Reprendre la lecture');
  };
  const demarrerBarre = (cible) => {
    barres.forEach((b, k) => {
      b.classList.remove('recap__barre--courante');
      b.classList.toggle('recap__barre--faite', k < cible || (k === cible && (!auto || cible === dernier)));
    });
    if (!auto || cible === dernier) return;
    const remplie = barres[cible].firstElementChild;
    remplie.style.setProperty('--duree', Math.round(duree(cible)) + 'ms');
    void remplie.offsetWidth; // nouvelle animation, même si la barre était déjà la courante
    barres[cible].classList.add('recap__barre--courante');
  };

  const aller = (i, { annoncer = true } = {}) => {
    const cible = Math.max(0, Math.min(dernier, i));
    if (annoncer && cible === courant) return;
    racine.classList.toggle('recap--arriere', cible < courant);
    if (annoncer && auto) racine.classList.add('recap--anime');
    courant = cible;
    ecrans.forEach((e, k) => { e.hidden = k !== cible; });
    scene.dataset.ton = ton(ecrans[cible]);
    racine.dataset.ton = scene.dataset.ton;
    if (cible === dernier) joue = false;
    demarrerBarre(cible);
    appliquer();
    prec.disabled = cible === 0;
    suiv.disabled = cible === dernier;
    if (annoncer) {
      annonce.textContent = annonces[cible];
      compter(ecrans[cible]);
      // Adresse : seulement après un geste ou un défilement (un fragment posé au chargement ferait défiler la page).
      try { history.replaceState(history.state, '', cible === 0 ? location.pathname + location.search : '#' + ecrans[cible].id); } catch { /* adresse inchangée */ }
    }
    if (cible === dernier) preparerImage();
    // Le bouton devenu inactif ne garde pas le focus : il passe à l'autre.
    if (document.activeElement && document.activeElement.disabled) (cible === 0 ? suiv : prec).focus();
  };
  const basculer = () => {
    if (!auto) return;
    if (!joue && courant === dernier) { joue = true; aller(0); return; }
    joue = !joue;
    // Lecture demandée : la souris posée sur l'écran (pour cliquer ce bouton) ne la retient pas, jusqu'à sa sortie.
    if (joue) raisons.delete('survol');
    appliquer();
    annonce.textContent = joue ? 'Lecture.' : 'En pause.';
  };

  racine.classList.add('recap--story');
  racine.querySelector('[data-recap-haut]').hidden = false;
  prec.hidden = false;
  suiv.hidden = false;
  racine.querySelectorAll('[data-recap-debut]').forEach((el) => { el.hidden = false; });
  racine.querySelectorAll('[data-recap-sans-js]').forEach((el) => { el.hidden = true; });
  const aides = () => racine.querySelectorAll('[data-recap-aide]').forEach((el) => { el.hidden = el.dataset.recapAide !== (auto ? 'auto' : 'manuel'); });
  aides();
  if (document.hidden) raisons.add('cache');
  const depart = ecrans.findIndex((e) => '#' + e.id === location.hash);
  aller(depart > 0 ? depart : 0, { annoncer: false });

  barres.forEach((b, k) => b.firstElementChild.addEventListener('animationend', () => {
    if (k === courant && auto && joue) aller(courant + 1);
  }));
  mouvement.addEventListener('change', () => {
    auto = !mouvement.matches;
    joue = auto && courant < dernier;
    if (!auto) { racine.classList.remove('recap--anime'); finirComptes(); }
    aides();
    demarrerBarre(courant);
    appliquer();
  });
  const pause = (raison, oui) => {
    if (oui) raisons.add(raison);
    else raisons.delete(raison);
    appliquer();
  };
  document.addEventListener('visibilitychange', () => pause('cache', document.hidden));
  scene.addEventListener('pointerenter', (ev) => { if (ev.pointerType === 'mouse') pause('survol', true); });
  scene.addEventListener('pointerleave', (ev) => { if (ev.pointerType === 'mouse') pause('survol', false); });
  // Focus clavier dans le récap (écran qui défile, lien, bouton) : pause, pour que rien ne disparaisse sous le focus.
  // Le bouton Pause lui-même n'arrête rien : il dit ce qu'il fait.
  racine.addEventListener('focusin', (ev) => pause('focus', ev.target !== lecture && ev.target.matches(':focus-visible')));
  racine.addEventListener('focusout', (ev) => { if (!racine.contains(ev.relatedTarget)) pause('focus', false); });

  // Doigt posé (ou bouton de souris tenu) : pause ; relâché après un appui long, le toucher ne change pas d'écran.
  const interactif = 'a, button, input, label, fieldset, [data-recap-actions]';
  let appui = 0;
  let appuiLong = false;
  scene.addEventListener('pointerdown', (ev) => {
    if (ev.button > 0 || ev.target.closest(interactif)) return;
    appui = performance.now();
    appuiLong = false;
    pause('tenu', true);
  });
  const relacher = () => {
    if (!raisons.has('tenu')) return;
    appuiLong = performance.now() - appui > 350;
    pause('tenu', false);
  };
  scene.addEventListener('pointerup', relacher);
  scene.addEventListener('pointercancel', relacher);
  scene.addEventListener('pointerleave', relacher);
  scene.addEventListener('contextmenu', (ev) => { if (raisons.has('tenu') || appuiLong) ev.preventDefault(); });

  addEventListener('resize', () => defile(ecrans[courant]));
  lecture.addEventListener('click', basculer);
  prec.addEventListener('click', () => aller(courant - 1));
  suiv.addEventListener('click', () => aller(courant + 1));
  scene.addEventListener('click', (ev) => {
    const lien = ev.target.closest(interactif);
    if (lien) {
      if (lien.matches('[data-recap-debut]')) { ev.preventDefault(); joue = auto; aller(0); suiv.focus(); }
      return;
    }
    if (appuiLong) { appuiLong = false; return; }
    const r = scene.getBoundingClientRect();
    aller(ev.clientX - r.left < r.width / 2 ? courant - 1 : courant + 1);
  });
  document.addEventListener('keydown', (ev) => {
    if (ev.defaultPrevented || ev.altKey || ev.ctrlKey || ev.metaKey) return;
    const actif = document.activeElement;
    // Le clavier sert au récap quand le focus est dans le récap ou sur un conteneur du récap (page, contenu principal
    // après un toucher), pas dans un champ, un menu ou une fenêtre (celle du partage comprise).
    const autour = !actif || actif.contains(racine);
    if (!autour && (!racine.contains(actif) || actif.matches('input, select, textarea') || actif.closest('dialog'))) return;
    const pas = { ArrowRight: 1, ArrowLeft: -1 }[ev.key];
    if (pas) { ev.preventDefault(); aller(courant + pas); return; }
    if (ev.key === 'Home') { ev.preventDefault(); aller(0); }
    if (ev.key === 'End') { ev.preventDefault(); aller(dernier); }
    if (ev.key === ' ' && autour && auto) { ev.preventDefault(); basculer(); }
  });

  // ------------------------------------------------------------ image à partager ou à télécharger
  function preparerImage() { if (image) image.preparer().catch(() => null); }
  const fin = ecrans[dernier];
  const fenetre = racine.querySelector('[data-recap-partage]');
  const ouvrir = fin.querySelector('[data-recap-ouvrir]');
  image = (() => {
    if (!fenetre || typeof fenetre.showModal !== 'function' || !('toBlob' in HTMLCanvasElement.prototype)) return null;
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
    ouvrir.hidden = false;
    // Un seul bouton principal : Partager quand le navigateur sait partager un fichier, sinon Télécharger (avec le
    // texte à copier pour accompagner l'image).
    if (peutPartager) {
      bPartager.hidden = false;
      bImage.className = 'bouton-secondaire';
    } else bCopier.hidden = !peutCopier;

    const format = () => (choix.querySelector('input:checked') || {}).value === 'carre' ? 'carre' : 'story';
    const nomFichier = (f) => 'kinzo-recap-' + racine.dataset.annee + (f === 'carre' ? '-carre' : '') + '.png';
    // Texte court qui accompagne l'image : aucun lien vers le récap (il demande un compte), l'adresse du site seule.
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
    const charger = (src) => new Promise((ok) => {
      if (!src) { ok(null); return; }
      const img = new Image();
      img.onload = () => ok(img);
      img.onerror = () => ok(null);
      img.src = src;
    });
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
      carre: { h: 1080, logo: [96, 64, 60], marque: [44, 112], entete: [92, 214], pseudo: [34, 266], affiche: [96, 312, 320, 480], cx: 456, col: 528, valeur: 84, lignes: [392, 522, 652], podium: 0, billet: [836, 184], site: [26, 1054] },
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
      // Le temps, en très grand, sur un billet perforé ; les jours sur le talon (cotes du billet story, à l'échelle).
      const [by, bh] = m.billet;
      const k = bh / 360;
      ctx.fillStyle = surface;
      arrondi(ctx, 96, by, 888, bh, 28);
      ctx.fill();
      ctx.fillStyle = fond;
      ctx.beginPath(); ctx.arc(96, by + bh / 2, 28 * Math.max(k, 0.7), 0, Math.PI * 2); ctx.arc(984, by + bh / 2, 28 * Math.max(k, 0.7), 0, Math.PI * 2); ctx.fill();
      ctx.strokeStyle = encre;
      ctx.globalAlpha = 0.3;
      ctx.setLineDash([14, 12]);
      ctx.lineWidth = 3;
      ctx.beginPath(); ctx.moveTo(700, by + 40 * k); ctx.lineTo(700, by + bh - 40 * k); ctx.stroke();
      ctx.setLineDash([]);
      ctx.globalAlpha = 1;
      ctx.fillStyle = ambre;
      ajuster(ctx, d.heures, 700, Math.round(190 * k), titres, 500);
      ctx.fillText(d.heures, 150, by + 220 * k);
      ctx.fillStyle = encre;
      ctx.font = `400 ${Math.round(40 * Math.max(k, 0.8))}px ${corps}`;
      ctx.fillText("devant l'écran", 150, by + 290 * k);
      ctx.textAlign = 'center';
      ctx.font = `400 ${Math.round(34 * Math.max(k, 0.8))}px ${corps}`;
      ctx.fillText('soit', 842, by + 140 * k);
      ctx.fillStyle = ambre;
      const [nb, ...unite] = String(d.jours).split(/[\s ]+/);
      ajuster(ctx, nb, 700, Math.round(110 * k), titres, 230);
      ctx.fillText(nb, 842, by + 245 * k);
      ctx.fillStyle = encre;
      ctx.font = `400 ${Math.round(34 * Math.max(k, 0.8))}px ${corps}`;
      ctx.fillText(unite.join(' '), 842, by + 300 * k);
      ctx.textAlign = 'left';
      ctx.globalAlpha = 0.7;
      ctx.font = `400 ${m.site[0]}px ${corps}`;
      if (d.site) ctx.fillText(d.site, 96, m.site[1]);
      ctx.globalAlpha = 1;
      return new Promise((ok, ko) => c.toBlob((b) => (b ? ok(b) : ko(new Error('canvas'))), 'image/png'));
    };
    // Images préparées d'avance (arrivée sur le dernier écran, changement de format) : le partage part dans le geste
    // de l'utilisateur, sans attente que certains navigateurs refuseraient.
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
    ouvrir.addEventListener('click', () => {
      dire('');
      fenetre.showModal();
      montrer();
    });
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
    return { preparer };
  })();
  if (courant === dernier) preparerImage();
})();
