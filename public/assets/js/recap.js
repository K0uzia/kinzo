// SPDX-License-Identifier: GPL-3.0-or-later
// Récap annuel (F19) : passe la page en mode story, un écran à la fois. Le bouton Commencer ouvre le récap en plein
// écran (le reste de la page devient inerte ; Échap ou la croix en sortent) et lance la lecture automatique : chaque
// écran reste affiché le temps de sa durée (data-duree, calculée par le serveur d'après son texte et ses visuels, plus le
// temps de sa mise en scène) ; sa barre de progression et l'anneau autour de Pause se remplissent pendant ce temps.
// Bouton Son, coupé au départ (plus bas, « son »). Bouton Pause et Lecture toujours
// visible pendant la lecture (WCAG 2.2.2) ; pause aussi tant que le doigt reste posé, que le focus clavier est dans le
// récap ou que l'onglet est caché ; une pause termine les entrées en cours (tout devient lisible) et fige l'ambiance.
// Navigation manuelle gardée : toucher à gauche ou à droite, flèches du clavier, Début et Fin, boutons Précédent et
// Suivant, Espace pour la pause. Mise en scène (recap.css) : rideau, volet, iris ou montée entre deux écrans, titre en
// amorce au centre puis à sa place, chiffre qui jaillit et compte, phrase mot à mot, ambiance lente pendant la lecture,
// parallaxe à la souris dans l'écran, teinte des halos tirée de l'image de l'écran ; Commencer lance d'abord le décompte
// de l'amorce de pellicule (3, 2, 1), qu'un geste passe, et demande le plein écran du navigateur quand il le permet.
// Mouvement réduit : ni défilement automatique ni animation, écrans manuels, pas de bouton Pause.
// L'écran courant est annoncé une fois (titre, rang, chiffre, phrase). Les chiffres comptent jusqu'à leur valeur dans
// une copie décorative, les noms arrivent lettre à lettre dans une copie décorative : le vrai texte reste lisible par
// les lecteurs d'écran du début à la fin.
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
  const commencer = racine.querySelector('[data-recap-commencer]');
  const departBloc = racine.querySelector('[data-recap-depart]');
  const quitter = racine.querySelector('[data-recap-quitter]');
  const boutonSon = racine.querySelector('[data-recap-son]');
  const minuteur = racine.querySelector('[data-recap-minuteur]');
  const rideau = scene.querySelector('.recap__rideau');
  const projecteur = scene.querySelector('[data-recap-projecteur]');
  const compteur = racine.querySelector('[data-recap-compteur]');
  const dernier = ecrans.length - 1;
  const mouvement = matchMedia('(prefers-reduced-motion: reduce)');
  let auto = !mouvement.matches;
  let joue = false; // la lecture automatique part du bouton Commencer
  let immersif = false;
  const raisons = new Set();
  let courant = 0;
  let image = null; // image du dernier écran (plus bas)
  // Temps de la mise en scène avant que le texte soit lisible (amorce du titre, recap.css --t3) : ajouté à la durée.
  const AMORCE = 1800;

  const texte = (el) => (el ? el.textContent.replace(/\s+/g, ' ').trim() : '');

  // Annonce de chaque écran, lue avant que les chiffres ne soient découpés pour compter.
  const annonces = ecrans.map((e, k) => {
    const morceaux = [texte(e.querySelector('h1, h2')) + ', ' + (k + 1) + ' sur ' + ecrans.length];
    if (k !== dernier) morceaux.push(texte(e.querySelector('.recap__grand')), texte(e.querySelector('.recap-niveau__part')), texte(e.querySelector('.recap__phrase')));
    return morceaux.filter(Boolean).join('. ');
  });

  // ------------------------------------------------------------ mots et lettres
  // Titre et phrase : chaque mot dans sa boîte (les espaces restent du texte, les espaces insécables restent dans leur
  // mot : rien ne se coupe ailleurs qu'avant). Nom en grand : une copie décorative lettre à lettre, le vrai texte en sr.
  const enMots = (el) => {
    let i = 0;
    const marche = (n) => {
      [...n.childNodes].forEach((c) => {
        if (c.nodeType === Node.ELEMENT_NODE) { marche(c); return; }
        if (c.nodeType !== Node.TEXT_NODE || !c.data.trim()) return;
        const frag = document.createDocumentFragment();
        c.data.split(/([ \t\n]+)/).forEach((m) => {
          if (!m) return;
          if (/^[ \t\n]+$/.test(m)) { frag.append(m); return; }
          const s = document.createElement('span');
          s.className = 'recap__mot';
          s.style.setProperty('--i', String(Math.min(i++, 24)));
          s.textContent = m;
          frag.append(s);
        });
        c.replaceWith(frag);
      });
    };
    marche(el);
  };
  scene.querySelectorAll('.recap__sur, .recap__phrase').forEach(enMots);
  scene.querySelectorAll('.recap__grand--long').forEach((el) => {
    const t = el.textContent;
    const vrai = document.createElement('span');
    const vu = document.createElement('span');
    vrai.className = 'sr';
    vrai.textContent = t;
    vu.setAttribute('aria-hidden', 'true');
    let i = 0;
    // Coupure permise après un trait d'union (« Science- / fiction »), jamais au milieu d'un mot.
    t.split(/(\s+)|(?<=-)/).forEach((m) => {
      if (!m) return;
      if (/^\s+$/.test(m)) { vu.append(' '); return; }
      const mot = document.createElement('span');
      mot.className = 'recap__mots';
      [...m].forEach((ch) => {
        const l = document.createElement('span');
        l.className = 'recap__lettre';
        l.style.setProperty('--i', String(Math.min(i++, 30)));
        l.textContent = ch;
        mot.append(l);
      });
      vu.append(mot);
    });
    el.replaceChildren(vrai, vu);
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
  // Le compte part quand le chiffre jaillit (délai --t2 de l'écran) et dure 1,3 s.
  const compter = (ecran, delai) => {
    finirComptes();
    const actifs = compteurs.filter((c) => ecran.contains(c.boite));
    if (!actifs.length || !auto) return;
    actifs.forEach((c) => { c.vu.textContent = ecrire(c.modele, 0); c.boite.classList.add('recap__compte--en-cours'); });
    const debut = performance.now() + delai;
    const pas = (t) => {
      const p = Math.max(0, Math.min(1, (t - debut) / 1300));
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

  // ------------------------------------------------------------ son
  // Coupé au départ (décision du 2026-12-09) : rien ne se charge ni ne joue avant un clic, sur Son ou sur Commencer quand
  // le son a déjà été mis (choix gardé dans le navigateur) ; recap-son.js et les sons arrivent alors. La musique joue
  // pendant la lecture en plein écran et suit Pause, l'onglet caché et la sortie ; les bruitages (rideau, projecteur,
  // billet) suivent la mise en scène, jamais en mouvement réduit (rien d'automatique).
  const CLE_SON = 'kinzo-recap-son';
  let sonVoulu = false;
  try { sonVoulu = localStorage.getItem(CLE_SON) === '1'; } catch { /* stockage refusé : son coupé */ }
  let audioCtx = null;
  let son = null;
  const audible = () => sonVoulu && immersif && !document.hidden && (!auto || joue || courant === dernier);
  const regler = () => {
    boutonSon.setAttribute('aria-pressed', String(sonVoulu));
    if (son) son.regler(audible());
    else if (audioCtx && !audible()) audioCtx.suspend().catch(() => null);
  };
  const bruit = (nom, volume) => { if (son && auto && audible()) son.bruit(nom, volume); };
  const chargerSon = () => {
    const Ctx = window.AudioContext || window.webkitAudioContext;
    if (audioCtx || !Ctx) return;
    audioCtx = new Ctx(); // né dans le clic : le navigateur le laisse jouer
    const c = audioCtx;
    import(boutonSon.dataset.sonModule).then((m) => {
      if (c !== audioCtx) return;
      son = m.creer(c, JSON.parse(boutonSon.dataset.sons || '{}'));
      regler();
      son.pret('projecteur').then(() => { if (scene.classList.contains('recap--decompte')) bruit('projecteur', 0.9); });
    }).catch(() => null);
  };

  // ------------------------------------------------------------ lecture automatique
  // Écran plus haut que la scène (texte agrandi, petit écran) : il défile, donc il prend le focus au clavier pour défiler
  // aux flèches haut et bas (WCAG 2.1.1) et reste une fois et demie plus longtemps ; sinon il reste hors de la tabulation.
  // Mesuré à l'arrivée de l'écran, avant ses entrées (une affiche qui vole en place dépasse un instant le cadre : ce
  // n'est pas un écran qui défile) ; recap__ecran--defile lui rend sa barre de défilement, les autres n'en ont pas.
  const defile = (e) => {
    const oui = e.scrollHeight > e.clientHeight + 1;
    if (oui) e.setAttribute('tabindex', '0');
    else e.removeAttribute('tabindex');
    e.classList.toggle('recap__ecran--defile', oui);
    return oui;
  };
  // Durée d'un écran : son temps de lecture (serveur), plus sa mise en scène quand elle joue.
  const duree = (k) => ((Number(ecrans[k].dataset.duree) || 7000) + (racine.classList.contains('recap--anime') ? AMORCE : 0)) * (ecrans[k].classList.contains('recap__ecran--defile') ? 1.5 : 1);
  const appliquer = () => {
    const tourne = auto && joue && immersif && raisons.size === 0 && courant < dernier;
    racine.classList.toggle('recap--arret', !tourne);
    racine.classList.toggle('recap--lecture', tourne);
    lecture.hidden = !auto;
    lecture.dataset.etat = joue ? 'lecture' : 'pause';
    lectureNom.textContent = joue ? 'Mettre en pause' : courant === dernier ? 'Relancer depuis le début' : immersif ? 'Reprendre la lecture' : 'Lancer la lecture en plein écran';
    departBloc.hidden = immersif || courant !== 0;
    // Écran de départ dans la page : Commencer seul, sans Précédent ni Suivant à côté.
    prec.hidden = !immersif && courant === 0;
    suiv.hidden = prec.hidden;
    compteur.hidden = prec.hidden;
    regler();
  };
  // Pause : les entrées en cours (recap-e-*) se terminent, le compte aussi ; tout l'écran devient lisible.
  const terminerEntrees = () => {
    if (typeof scene.getAnimations === 'function') {
      scene.getAnimations({ subtree: true }).forEach((a) => { if (String(a.animationName || '').startsWith('recap-e-')) a.finish(); });
    }
    finirComptes();
  };
  const demarrerBarre = (cible) => {
    barres.forEach((b, k) => {
      b.classList.remove('recap__barre--courante');
      b.classList.toggle('recap__barre--faite', k < cible || (k === cible && (!auto || cible === dernier)));
    });
    minuteur.classList.remove('recap__minuteur--court');
    if (!auto || cible === dernier) return;
    const remplie = barres[cible].firstElementChild;
    remplie.style.setProperty('--duree', Math.round(duree(cible)) + 'ms');
    minuteur.style.setProperty('--duree', Math.round(duree(cible)) + 'ms');
    void remplie.offsetWidth; // nouvelle animation, même si la barre était déjà la courante
    barres[cible].classList.add('recap__barre--courante');
    minuteur.classList.add('recap__minuteur--court');
  };

  // Mise en scène de l'écran qui arrive : son entrée (rideau au départ et un écran sur quatre, sinon volet et iris en
  // alternance, volet inverse en arrière ; iris parti du point touché), son amorce (titre mesuré pour partir du centre de
  // la scène, en grand) et sa durée pour l'ambiance. La classe recap__ecran--joue relance toutes ses animations.
  const jouer = (e, k, arriere, point) => {
    const sur = k > 0 && k < dernier ? e.querySelector(':scope > .recap__sur') : null;
    e.scrollTop = 0;
    e.dataset.entree = k === 0 ? 'rideau' : arriere ? 'retour' : ['rideau', 'volet', 'iris', 'monte'][k % 4];
    const rs = scene.getBoundingClientRect();
    e.style.setProperty('--ix', point ? Math.round(100 * (point.x - rs.left) / rs.width) + '%' : '50%');
    e.style.setProperty('--iy', point ? Math.round(100 * (point.y - rs.top) / rs.height) + '%' : '50%');
    e.style.setProperty('--duree', Math.round(duree(k)) + 'ms');
    if (sur) {
      const r = sur.getBoundingClientRect();
      sur.style.setProperty('--ax', Math.round(rs.left + rs.width / 2 - (r.left + r.width / 2)) + 'px');
      sur.style.setProperty('--ay', Math.round(rs.top + rs.height * 0.42 - (r.top + r.height / 2)) + 'px');
      sur.style.setProperty('--as', Math.max(1, Math.min(2.6, (rs.width * 0.78) / Math.max(1, r.width))).toFixed(2));
    }
    e.classList.toggle('recap__ecran--amorce', !!sur);
    void e.offsetWidth; // nouvelles animations, même pour l'écran déjà joué
    e.classList.add('recap__ecran--joue');
    if (e.dataset.entree === 'rideau') {
      rideau.classList.remove('recap__rideau--joue');
      void rideau.offsetWidth;
      rideau.classList.add('recap__rideau--joue');
      bruit('rideau', 0.7);
    }
    if (k === dernier) bruit('billet');
    // Projecteur : son balayage repart à chaque écran (deux animations identiques en alternance : le faisceau reste
    // affiché, il n'est jamais redessiné) ; il s'éteint sur la carte de fin.
    projecteur.style.setProperty('--duree', Math.round(duree(k)) + 'ms');
    const pair = projecteur.classList.contains('recap__projecteur--a');
    projecteur.classList.toggle('recap__projecteur--a', !pair);
    projecteur.classList.toggle('recap__projecteur--b', pair);
    projecteur.classList.toggle('recap__projecteur--eteint', k === dernier);
    return sur ? 1300 : 250; // départ du chiffre (--t2 de recap.css)
  };
  // Scène large (recap.css, grand écran) : paysage et au moins 48 rem, comme la requête de conteneur.
  const large = () => {
    const rem = parseFloat(getComputedStyle(document.documentElement).fontSize) || 16;
    return scene.clientWidth >= 48 * rem && scene.clientWidth >= scene.clientHeight;
  };
  // Grand chiffre à la largeur de sa colonne (90 %, un tiers de la hauteur au plus sur téléphone, 42 % sur grand écran ;
  // il grossit ensuite de 8 % pendant la lecture) : la taille du CSS est un minimum. Pas les noms, ni les chiffres posés
  // dans un anneau ou un macaron ; à côté d'une phrase (mur des films), seulement sur grand écran, où ils s'empilent.
  const elargir = (e) => {
    const grand = large();
    const g = e.querySelector(':scope > .recap__grand:not(.recap__grand--long)' + (grand ? ', :scope > .recap-legende > .recap__grand' : ''));
    e.querySelectorAll('.recap-legende > .recap__grand').forEach((x) => { if (x !== g) x.style.removeProperty('font-size'); });
    if (!g) return;
    g.style.removeProperty('font-size');
    const dispo = g.clientWidth;
    const r = document.createRange();
    r.selectNodeContents(g);
    const l = r.getBoundingClientRect().width;
    const taille = parseFloat(getComputedStyle(g).fontSize);
    if (!l || !dispo) return;
    const cible = Math.min(taille * (dispo * 0.9) / l, e.clientHeight * (grand && !e.querySelector('.recap-billets') ? 0.42 : 0.3));
    if (cible > taille * 1.05) g.style.fontSize = Math.floor(cible) + 'px'; // mesuré sur la mise en page du moment (zoom compris)
  };
  // Images de l'écran suivant chargées pendant que l'écran courant se lit : elles sont là quand il entre.
  const precharger = (k) => {
    if (k > dernier) return;
    ecrans[k].querySelectorAll('img[loading="lazy"]').forEach((img) => { img.loading = 'eager'; });
  };
  // Teinte de l'écran tirée de son image (moyenne des couleurs vives sur une réduction à 24 px, ramenée à une couleur
  // franche) : elle colore les halos (--e-teinte), jamais le fond sous le texte. Image illisible : la teinte de la charte reste.
  // La réduction passe par createImageBitmap (décodage hors du fil principal) : dessiner l'image entière dans le canvas
  // la décoderait sur le fil principal (une demi-seconde mesurée sur un téléphone moyen simulé, à chaque écran).
  const teinter = async (img) => {
    const ecran = img.closest('[data-ecran]');
    if (!ecran || !img.naturalWidth || typeof createImageBitmap !== 'function') return;
    try {
      const petite = await createImageBitmap(img, { resizeWidth: 24, resizeHeight: 14, resizeQuality: 'low' });
      const c = document.createElement('canvas');
      c.width = 24;
      c.height = 14;
      const ctx = c.getContext('2d', { willReadFrequently: true });
      ctx.drawImage(petite, 0, 0);
      petite.close();
      const px = ctx.getImageData(0, 0, 24, 14).data;
      let r = 0; let v = 0; let b = 0; let poids = 0;
      for (let i = 0; i < px.length; i += 4) {
        const max = Math.max(px[i], px[i + 1], px[i + 2]);
        const p = (max - Math.min(px[i], px[i + 1], px[i + 2])) * max + 1;
        r += px[i] * p; v += px[i + 1] * p; b += px[i + 2] * p; poids += p;
      }
      r /= poids * 255; v /= poids * 255; b /= poids * 255;
      const max = Math.max(r, v, b);
      const min = Math.min(r, v, b);
      if (max - min < 0.04) return;
      let h = max === r ? (v - b) / (max - min) : max === v ? 2 + (b - r) / (max - min) : 4 + (r - v) / (max - min);
      h = Math.round(((h * 60) + 360) % 360);
      ecran.style.setProperty('--e-teinte', `hsl(${h} 80% 56%)`);
    } catch { /* image d'une autre origine ou canvas refusé : teinte de la charte */ }
  };
  scene.querySelectorAll('img[data-recap-teinte]').forEach((img) => {
    if (img.complete) teinter(img);
    else img.addEventListener('load', () => teinter(img), { once: true });
  });
  // L'écran qui part reste dessous le temps de l'entrée du suivant (il recule), inerte, puis se cache.
  let sortant = null;
  let finSortie = 0;
  const lacher = () => {
    clearTimeout(finSortie);
    if (!sortant) return;
    sortant.classList.remove('recap__ecran--sort');
    sortant.inert = false;
    if (sortant !== ecrans[courant]) sortant.hidden = true;
    sortant = null;
  };
  const aller = (i, { annoncer = true, force = false, point = null } = {}) => {
    const cible = Math.max(0, Math.min(dernier, i));
    if (annoncer && cible === courant && !force) return;
    const anime = annoncer && auto;
    if (anime) racine.classList.add('recap--anime');
    lacher();
    const avant = ecrans[courant];
    const arriere = cible < courant;
    courant = cible;
    ecrans.forEach((e, k) => {
      e.hidden = k !== cible;
      e.classList.remove('recap__ecran--joue', 'recap__ecran--amorce');
    });
    const e = ecrans[cible];
    elargir(e);
    defile(e);
    precharger(cible + 1);
    if (anime && avant !== e) {
      sortant = avant;
      avant.hidden = false;
      avant.inert = true;
      avant.classList.add('recap__ecran--sort');
      finSortie = setTimeout(lacher, 800);
    }
    if (cible === dernier) joue = false;
    const t2 = anime ? jouer(e, cible, arriere, point) : 0;
    demarrerBarre(cible);
    appliquer();
    compteur.textContent = (cible + 1) + ' / ' + ecrans.length;
    prec.disabled = cible === 0;
    suiv.disabled = cible === dernier;
    if (annoncer) {
      annonce.textContent = annonces[cible];
      if (anime) compter(e, t2);
      // Adresse : seulement après un geste ou un défilement (un fragment posé au chargement ferait défiler la page).
      try { history.replaceState(history.state, '', cible === 0 ? location.pathname + location.search : '#' + e.id); } catch { /* adresse inchangée */ }
    }
    if (cible === dernier) preparerImage();
    // Le bouton devenu inactif ne garde pas le focus : il passe à l'autre.
    if (document.activeElement && document.activeElement.disabled) (cible === 0 ? suiv : prec).focus();
  };

  // ------------------------------------------------------------ plein écran
  // Le récap couvre la fenêtre ; tout le reste de la page devient inerte (ni focus, ni lecteur d'écran).
  let inertes = [];
  const entrer = () => {
    if (immersif) return;
    immersif = true;
    if (sonVoulu) chargerSon();
    for (let n = racine; n.parentElement && n !== document.body; n = n.parentElement) {
      [...n.parentElement.children].forEach((s) => {
        // Cachée en plus d'inerte : la page sous le récap n'est plus dessinée à chaque image (mesuré à 1920 px : 26
        // images par seconde quand elle l'est encore, 59 sinon).
        if (s !== n && !s.inert && !s.matches('script, style, link')) { s.inert = true; s.setAttribute('data-recap-cache', ''); inertes.push(s); }
      });
    }
    document.documentElement.classList.add('recap-immersif');
    racine.classList.add('recap--immersif');
    quitter.hidden = false;
    departBloc.hidden = true;
    // Plein écran du navigateur quand il le permet (barres du téléphone cachées ; seule la scène reste à dessiner :
    // mesuré à 1920 px, 57 images par seconde au lieu de 26) ; sinon le récap couvre la fenêtre.
    if (racine.requestFullscreen && !document.fullscreenElement) racine.requestFullscreen({ navigationUI: 'hide' }).catch(() => null);
  };
  // Le navigateur quitte son plein écran lui-même sur Échap (la touche n'arrive pas à la page) : le récap le quitte aussi,
  // sauf si Échap fermait la fenêtre de partage (elle se ferme, le récap reste en plein cadre, comme sans plein écran).
  let plein = false;
  let fenetreFermee = 0;
  document.addEventListener('fullscreenchange', () => {
    if (document.fullscreenElement === racine) { plein = true; return; }
    if (!plein) return;
    plein = false;
    // Décision un instant plus tard : selon le navigateur, la fenêtre se ferme avant ou après la sortie du plein écran.
    setTimeout(() => { if (immersif && !document.querySelector('dialog[open]') && performance.now() - fenetreFermee > 600) sortir(); }, 250);
  });
  const sortir = () => {
    if (!immersif) return;
    immersif = false;
    arreterDecompte();
    if (plein && document.exitFullscreen) { plein = false; document.exitFullscreen().catch(() => null); }
    inertes.forEach((s) => { s.inert = false; s.removeAttribute('data-recap-cache'); });
    inertes = [];
    document.documentElement.classList.remove('recap-immersif');
    racine.classList.remove('recap--immersif');
    quitter.hidden = true;
    joue = false;
    terminerEntrees();
    appliquer();
    racine.scrollIntoView({ block: 'nearest' });
    (courant === 0 ? commencer : auto ? lecture : suiv).focus();
  };
  // Commencer (ou Lecture hors du plein écran) : plein écran, lecture automatique depuis l'écran $k, rideau au départ.
  // Depuis Commencer, l'amorce de pellicule compte d'abord 3, 2, 1 (2,4 s, recap.css) ; un toucher, un clic ou une
  // touche la passe ; Échap ou la croix l'arrêtent avec le plein écran.
  let finDecompte = 0;
  const arreterDecompte = () => {
    clearTimeout(finDecompte);
    const actif = scene.classList.contains('recap--decompte');
    scene.classList.remove('recap--decompte');
    return actif;
  };
  const passerDecompte = () => {
    if (!arreterDecompte()) return false;
    aller(0, { force: true });
    return true;
  };
  const demarrer = (k, decompte = false) => {
    entrer();
    joue = auto;
    if (auto && decompte && k === 0) {
      scene.classList.add('recap--decompte');
      finDecompte = setTimeout(passerDecompte, 2400);
      appliquer();
      bruit('projecteur', 0.9);
    } else aller(k, { force: true });
    (auto ? lecture : suiv).focus({ preventScroll: true });
  };
  const basculer = () => {
    if (!auto) return;
    if (!joue && (courant === dernier || !immersif)) { demarrer(courant === dernier ? 0 : courant); return; }
    joue = !joue;
    if (!joue) terminerEntrees();
    appliquer();
    annonce.textContent = joue ? 'Lecture.' : 'En pause.';
  };

  racine.classList.add('recap--story');
  racine.querySelector('[data-recap-haut]').hidden = false;
  boutonSon.hidden = false;
  prec.hidden = false;
  suiv.hidden = false;
  racine.querySelectorAll('[data-recap-debut]').forEach((el) => { el.hidden = false; });
  racine.querySelectorAll('[data-recap-sans-js]').forEach((el) => { el.hidden = true; });
  const aides = () => racine.querySelectorAll('[data-recap-aide]').forEach((el) => { el.hidden = el.dataset.recapAide !== (auto ? 'auto' : 'manuel'); });
  aides();
  if (document.hidden) raisons.add('cache');
  const depart = ecrans.findIndex((e) => '#' + e.id === location.hash);
  aller(depart > 0 ? depart : 0, { annoncer: false });

  barres.forEach((b, k) => b.firstElementChild.addEventListener('animationend', (ev) => {
    if (ev.target === b.firstElementChild && k === courant && auto && joue && immersif) aller(courant + 1);
  }));
  mouvement.addEventListener('change', () => {
    auto = !mouvement.matches;
    joue = auto && immersif && courant < dernier;
    if (!auto) { lacher(); racine.classList.remove('recap--anime'); finirComptes(); }
    aides();
    demarrerBarre(courant);
    appliquer();
  });
  const pause = (raison, oui) => {
    if (oui && !raisons.has(raison)) terminerEntrees();
    if (oui) raisons.add(raison);
    else raisons.delete(raison);
    appliquer();
  };
  document.addEventListener('visibilitychange', () => pause('cache', document.hidden));
  // Focus clavier dans le récap (écran qui défile, lien, bouton) : pause, pour que rien ne disparaisse sous le focus.
  // Les boutons Son, Pause et Quitter n'arrêtent rien : ils disent ce qu'ils font.
  racine.addEventListener('focusin', (ev) => pause('focus', ev.target !== lecture && ev.target !== quitter && ev.target !== boutonSon && ev.target.matches(':focus-visible')));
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

  // Parallaxe dans l'écran, à la souris seulement (une image par rafraîchissement) : --px et --py de -1 à 1.
  let parallaxe = 0;
  scene.addEventListener('pointermove', (ev) => {
    if (ev.pointerType !== 'mouse' || !auto || parallaxe) return;
    const x = ev.clientX;
    const y = ev.clientY;
    parallaxe = requestAnimationFrame(() => {
      parallaxe = 0;
      const r = scene.getBoundingClientRect();
      scene.style.setProperty('--px', (2 * (x - r.left) / r.width - 1).toFixed(3));
      scene.style.setProperty('--py', (2 * (y - r.top) / r.height - 1).toFixed(3));
    });
  });
  scene.addEventListener('pointerleave', () => { scene.style.setProperty('--px', '0'); scene.style.setProperty('--py', '0'); });
  addEventListener('resize', () => { elargir(ecrans[courant]); defile(ecrans[courant]); });
  // Image absente (fiche sans image servie) : cachée plutôt qu'une icône d'image cassée ; son cadre reste.
  scene.querySelectorAll('img').forEach((img) => {
    const cacher = () => { img.style.visibility = 'hidden'; };
    if (img.complete && img.naturalWidth === 0 && img.currentSrc) cacher();
    else img.addEventListener('error', cacher);
    // Image décodée dès son arrivée (img.decode) : avec decoding="async", Chromium peignait d'abord un cadre vide et ne
    // repeignait pas l'image une fois décodée tant que rien ne bougeait (écran en pause ou entrées finies) ; mesuré : 3
    // affiches blanches sur 6 au mur des films en pause, aucune une fois l'image décodée avant d'être peinte.
    const decoder = () => { if (img.naturalWidth && img.decode) img.decode().catch(() => null); };
    if (img.complete) decoder();
    else img.addEventListener('load', decoder, { once: true });
  });
  lecture.addEventListener('click', basculer);
  quitter.addEventListener('click', sortir);
  boutonSon.addEventListener('click', () => {
    sonVoulu = !sonVoulu;
    try { localStorage.setItem(CLE_SON, sonVoulu ? '1' : '0'); } catch { /* choix gardé pour cette page seulement */ }
    if (sonVoulu) chargerSon();
    regler();
    annonce.textContent = sonVoulu ? (immersif ? 'Son mis.' : 'Son mis : il joue pendant la lecture.') : 'Son coupé.';
  });
  // Page quittée (lien, retour, fermeture) : plus aucun son, contexte audio rendu.
  addEventListener('pagehide', () => { if (audioCtx) { audioCtx.close().catch(() => null); audioCtx = null; son = null; } });
  commencer.addEventListener('click', () => demarrer(0, true));
  prec.addEventListener('click', () => { if (!passerDecompte()) aller(courant - 1); });
  suiv.addEventListener('click', () => { if (!passerDecompte()) aller(courant + 1); });
  scene.addEventListener('click', (ev) => {
    const lien = ev.target.closest(interactif);
    if (!lien && passerDecompte()) return;
    if (lien) {
      if (lien.matches('[data-recap-debut]')) { ev.preventDefault(); demarrer(0); }
      return;
    }
    if (appuiLong) { appuiLong = false; return; }
    const r = scene.getBoundingClientRect();
    aller(ev.clientX - r.left < r.width / 2 ? courant - 1 : courant + 1, { point: { x: ev.clientX, y: ev.clientY } });
  });
  document.addEventListener('keydown', (ev) => {
    if (ev.defaultPrevented || ev.altKey || ev.ctrlKey || ev.metaKey) return;
    if (ev.key === 'Escape' && immersif && !document.querySelector('dialog[open]')) { ev.preventDefault(); sortir(); return; }
    if (!['Tab', 'Shift', ' ', 'Enter'].includes(ev.key) && passerDecompte()) { ev.preventDefault(); return; }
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
  if (fenetre) fenetre.addEventListener('close', () => { fenetreFermee = performance.now(); });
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
      // La fenêtre s'ouvre hors du plein écran du navigateur (le récap reste en plein cadre) : sinon Firefox garde la
      // première pression sur Échap pour sortir de son plein écran, et la fenêtre ne se ferme pas.
      if (plein && document.exitFullscreen) { plein = false; document.exitFullscreen().catch(() => null); }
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
