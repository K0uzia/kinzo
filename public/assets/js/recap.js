// SPDX-License-Identifier: GPL-3.0-or-later
// Récap annuel (F19) : passe la page en mode story, un écran à la fois. Le bouton Commencer ouvre le récap en plein
// écran (le reste de la page devient inerte ; Échap ou la croix en sortent) et lance la lecture automatique : chaque
// écran reste affiché le temps de sa durée (data-duree, calculée par le serveur d'après son texte et ses visuels, plus le
// temps de sa mise en scène) ; sa barre de progression et l'anneau autour de Pause se remplissent pendant ce temps.
// Bouton Son, coupé au départ (plus bas, « son »). Bouton Pause et Lecture toujours
// visible pendant la lecture (WCAG 2.2.2) ; pause aussi tant que le doigt reste posé, que le focus clavier est dans le
// récap ou que l'onglet est caché ; une pause termine les entrées en cours (tout devient lisible) et fige l'ambiance.
// Navigation manuelle gardée : toucher à gauche ou à droite, flèches du clavier, Début et Fin, boutons Précédent et
// Suivant, Espace pour la pause. Mise en scène (recap.css), au rythme d'un réel : rideau, flash de pellicule, volet,
// zoom, iris, coulisse ou montée entre deux écrans, titre en
// amorce au centre puis à sa place, chiffre qui jaillit et compte, phrase mot à mot, ambiance lente pendant la lecture,
// parallaxe à la souris dans l'écran, teinte des halos tirée de l'image de l'écran ; Commencer lance d'abord le décompte
// de l'amorce de pellicule (3, 2, 1), qu'un geste passe, et demande le plein écran du navigateur quand il le permet.
// Mouvement réduit : ni défilement automatique ni animation, écrans manuels, pas de bouton Pause.
// L'écran courant est annoncé une fois (titre, rang, chiffre, phrase). Les chiffres comptent jusqu'à leur valeur dans
// une copie décorative, les noms arrivent lettre à lettre dans une copie décorative : le vrai texte reste lisible par
// les lecteurs d'écran du début à la fin.
// Dernier écran : image PNG (story 1080 x 1920 ou carré 1080 x 1080) dessinée dans un canvas avec les polices et
// l'affiche servies par Kinzo, partagée par l'API Web Share du navigateur (aucun script ni bouton tiers), sinon
// téléchargée, avec un texte court à copier ; et le lien secret du récap, créé, partagé ou coupé sans recharger
// (recap-partage.js, chargé à la demande).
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
  const flash = scene.querySelector('.recap__flash');
  // Moments forts : écran => ce qui éclate (le grand chiffre, le titre en tête du classement, le billet de fin).
  const FETES = { 'ecran-heures': '.recap__grand', 'ecran-episodes': '.recap-classement li', 'ecran-fin': '.recap-fin__ticket' };
  let fete = 0;
  // Éclat ambre et confettis de pellicule partis de l'élément du moment fort (createElement, transform et opacity seuls) ;
  // retirés à la fin de leur course.
  const feter = (e) => {
    const cible = e.querySelector(FETES[e.id]);
    if (!cible) return;
    const rs = scene.getBoundingClientRect();
    const rc = cible.getBoundingClientRect();
    const boite = document.createElement('span');
    boite.className = 'recap-confettis';
    boite.setAttribute('aria-hidden', 'true');
    boite.style.setProperty('--cx', Math.round(rc.left + rc.width / 2 - rs.left) + 'px');
    boite.style.setProperty('--cy', Math.round(rc.top + rc.height / 2 - rs.top) + 'px');
    const eclat = document.createElement('span');
    eclat.className = 'recap-eclat';
    boite.append(eclat);
    const portee = Math.max(rs.width, rs.height);
    for (let i = 0; i < 24; i++) {
      const c = document.createElement('span');
      const a = (i / 24) * 2 * Math.PI + Math.random() * 0.3;
      const d = portee * (0.22 + Math.random() * 0.3);
      c.className = 'recap-confetti' + (i % 3 === 0 ? ' recap-confetti--rouge' : '');
      c.style.setProperty('--dx', Math.round(Math.cos(a) * d) + 'px');
      c.style.setProperty('--dy', Math.round(Math.sin(a) * d * 0.8) + 'px');
      c.style.setProperty('--r', Math.round(Math.random() * 720 - 360) + 'deg');
      c.style.setProperty('--d', Math.round(900 + Math.random() * 500) + 'ms');
      boite.append(c);
    }
    scene.append(boite);
    setTimeout(() => boite.remove(), 1600);
  };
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
  const AMORCE = 700; // amorce du titre (recap.css, recap-e-amorce), rythme d'un réel (retour du 2026-12-10)

  const texte = (el) => (el ? el.textContent.replace(/\s+/g, ' ').trim() : '');

  // Annonce de chaque écran, lue avant que les chiffres ne soient découpés pour compter.
  const annonces = ecrans.map((e, k) => {
    const morceaux = [texte(e.querySelector('h1, h2')) + ', ' + (k + 1) + ' sur ' + ecrans.length];
    // Dans l'ordre de la page : un écran en cases (deux sujets) a deux titres, deux chiffres et deux phrases.
    if (k !== dernier) morceaux.push(...[...e.querySelectorAll('h3, .recap__grand, .recap-niveau__part, .recap-podium__titre, .recap-podium__note, .recap__phrase')].map(texte));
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
  // Le compte part quand le chiffre jaillit (délai --t2 de l'écran) et dure 0,65 s (au compteur, jusqu'au dernier billet) :
  // fini bien avant la fin de l'écran.
  const compter = (ecran, delai) => {
    finirComptes();
    const actifs = compteurs.filter((c) => ecran.contains(c.boite));
    if (!actifs.length || !auto) return;
    actifs.forEach((c) => { c.vu.textContent = ecrire(c.modele, 0); c.boite.classList.add('recap__compte--en-cours'); });
    const debut = performance.now() + delai;
    // Au compteur, le total monte avec les billets et se pose quand le dernier est tombé (sonnette et clignotement).
    const billet = ecran.querySelector('.recap-billet:last-child');
    const fin = billet ? instant(billet, 'recap-e-tombe', 0.7) : null;
    const duree = fin ? Math.max(650, 1000 * fin - delai + 80) : 650;
    const pas = (t) => {
      const p = Math.max(0, Math.min(1, (t - debut) / duree));
      const doux = 1 - (1 - p) ** 3;
      actifs.forEach((c) => { c.vu.textContent = ecrire(c.modele, doux); });
      if (p < 1) compteEnCours = requestAnimationFrame(pas);
      else {
        finirComptes();
        if (ecran.id === 'ecran-heures' && courant === ecrans.indexOf(ecran)) { bruit('sonnette', 0.5); feter(ecran); }
        // Le chiffre claque : il dépasse un instant, avec une lueur ambre, puis revient (recap.css, recap__compte--impact).
        actifs.forEach((c) => { c.boite.classList.remove('recap__compte--impact'); void c.boite.offsetWidth; c.boite.classList.add('recap__compte--impact'); });
      }
    };
    compteEnCours = requestAnimationFrame(pas);
  };

  // Cascade : chaque enfant d'un data-recap-cascade arrive un peu après le précédent, le groupe en 420 ms (ou la durée
  // donnée par l'attribut : billets, mois, podium, qui ont plus de temps depuis les écrans rallongés), un enfant toutes
  // les 55 ms au plus (un dixième de la durée donnée).
  racine.querySelectorAll('[data-recap-cascade]').forEach((g) => {
    const enfants = [...g.children];
    const total = Number(g.dataset.recapCascade) || 420;
    const intervalle = Math.min(total > 420 ? total / 10 : 55, total / Math.max(1, enfants.length));
    enfants.forEach((el, k) => el.style.setProperty('--retard', Math.round(k * intervalle) + 'ms'));
  });

  // ------------------------------------------------------------ son
  // Coupé au départ (décision du 2026-12-09) : rien ne se charge ni ne joue avant un clic, sur Son ou sur Commencer quand
  // le son a déjà été mis (choix gardé dans le navigateur) ; recap-son.js et les sons arrivent alors. La musique joue
  // pendant la lecture en plein écran et suit Pause, l'onglet caché et la sortie. Un seul bruitage (revu le 2026-12-10 :
  // ambiance de vieux film, rien de « jeu vidéo ») : le projecteur qui démarre pendant l'amorce, jamais en mouvement
  // réduit (pas d'amorce) ; rien aux passages d'écran.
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
  const bruit = (nom, volume, dans, vitesse) => { if (son && auto && audible()) son.bruit(nom, volume, dans, vitesse); };
  // Bruitages calés sur la mise en scène (revus le 2026-12-10 : ambiance de guichet et de vieux film, aucun bip) : chaque
  // billet claque quand il se pose (touche de caisse enregistreuse, un peu plus aiguë à chaque billet : le compte monte),
  // la sonnette du guichet quand le total d'heures s'affiche et clignote (compter) ; au cimetière, le vent et une cloche
  // au loin, la cloche quand les tombes ont fini de se lever. Instants lus sur les animations (Web Animations) : en
  // secondes depuis maintenant, à la part « part » de l'animation d'entrée de l'élément.
  const instant = (el, nom, part) => {
    const a = el.getAnimations().find((x) => x.animationName === nom);
    if (!a) return null;
    const t = a.effect.getTiming();
    const maintenant = document.timeline.currentTime;
    return ((a.startTime ?? maintenant) + t.delay + part * t.duration - maintenant) / 1000;
  };
  const bruiter = (e) => {
    if (!son) return;
    son.taire();
    if (e.id === 'ecran-heures') {
      const billets = [...e.querySelectorAll('.recap-billet')];
      billets.forEach((b, k) => {
        const t = instant(b, 'recap-e-tombe', 0.7);
        if (t !== null) bruit('billet', 0.45, t, 0.9 + 0.4 * k / Math.max(1, billets.length - 1));
      });
    }
    const tombe = e.querySelector('.recap-tombe');
    const t = tombe ? instant(tombe, 'recap-e-leve', 0) : null;
    if (t !== null) {
      bruit('vent', 0.7, t);
      bruit('glas', 0.35, t + 0.4);
    }
  };
  const chargerSon = () => {
    const Ctx = window.AudioContext || window.webkitAudioContext;
    if (audioCtx || !Ctx) return;
    audioCtx = new Ctx(); // né dans le clic : le navigateur le laisse jouer
    const c = audioCtx;
    import(boutonSon.dataset.sonModule).then((m) => {
      if (c !== audioCtx) return;
      son = m.creer(c, JSON.parse(boutonSon.dataset.sons || '{}'));
      if (courant === dernier) son.eteindre(0); // son mis sur l'écran final : la musique ne part pas
      regler();
      projeter();
    }).catch(() => null);
  };
  // Projecteur de l'amorce : joué dès que son fichier est décodé, si l'amorce est encore à l'écran (son mis pendant
  // l'amorce, ou fichier arrivé après Commencer), une seule fois par amorce.
  let projete = false;
  const projeter = () => {
    if (!son || projete || !scene.classList.contains('recap--decompte')) return;
    son.pret('projecteur').then(() => {
      if (projete || !scene.classList.contains('recap--decompte')) return;
      projete = true;
      bruit('projecteur', 0.8);
    });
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
    if (son) son.taire();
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
    e.dataset.entree = k === 0 ? 'rideau' : arriere ? 'retour' : ['flash', 'volet', 'zoom', 'iris', 'coulisse', 'monte'][k % 6];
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
    }
    // Coupe franche et flash de pellicule (une fois par écran, moins de trois éclairs par seconde : WCAG 2.3.1).
    if (e.dataset.entree === 'flash') {
      flash.classList.remove('recap__flash--joue');
      void flash.offsetWidth;
      flash.classList.add('recap__flash--joue');
    }
    // Moments forts (le total d'heures, le titre en tête, la fin) : éclat et confettis de pellicule quand le chiffre a
    // fini de compter.
    // Le compteur fête son total quand il se pose (compter), avec la sonnette.
    if (FETES[e.id] && e.id !== 'ecran-heures') {
      clearTimeout(fete);
      fete = setTimeout(() => { if (courant === k && racine.classList.contains('recap--anime')) feter(e); }, (sur ? 700 : 140) + 700);
    }
    // Projecteur : son balayage repart à chaque écran (deux animations identiques en alternance : le faisceau reste
    // affiché, il n'est jamais redessiné) ; il s'éteint sur la carte de fin.
    projecteur.style.setProperty('--duree', Math.round(duree(k)) + 'ms');
    const pair = projecteur.classList.contains('recap__projecteur--a');
    projecteur.classList.toggle('recap__projecteur--a', !pair);
    projecteur.classList.toggle('recap__projecteur--b', pair);
    projecteur.classList.toggle('recap__projecteur--eteint', k === dernier);
    return sur ? 700 : 140; // départ du chiffre (--t2 de recap.css)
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
    // Largeur du texte hors transformation : mesuré pendant qu'il jaillit (scale 0,55) ou grossit, le chiffre aurait
    // été agrandi d'autant et coupé en deux lignes (« 202 » puis « 6 », constaté à 2560 px à l'entrée du plein écran).
    const echelle = g.offsetWidth ? g.getBoundingClientRect().width / g.offsetWidth : 1;
    const l = r.getBoundingClientRect().width / (echelle || 1);
    const taille = parseFloat(getComputedStyle(g).fontSize);
    if (!l || !dispo) return;
    // Sous les deux fauteuils de l'âme sœur, moins haut : avatars, chiffre et phrase tiennent dans l'écran (1366 x 650).
    const part = e.querySelector('.recap-duo') ? (grand ? 0.2 : 0.22) : grand && !e.querySelector('.recap-billets') ? 0.42 : 0.3;
    const cible = Math.min(taille * (dispo * 0.9) / l, e.clientHeight * part);
    // Plus grand quand la place le permet ; plus petit quand le chiffre déborde (texte agrandi, écran étroit ou bas).
    if (cible > taille * 1.05 || l > dispo) g.style.fontSize = Math.floor(cible) + 'px'; // mesuré sur la mise en page du moment (zoom compris)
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
      finSortie = setTimeout(lacher, 480);
    }
    if (cible === dernier) joue = false;
    // Fin du Wrapped : la musique s'éteint en fondu (1,5 s) et ne repart pas en boucle ; Lecture depuis le début la relance.
    if (cible === dernier && son) son.eteindre(1.5);
    const t2 = anime ? jouer(e, cible, arriere, point) : 0;
    if (anime) bruiter(e);
    else if (son) son.taire();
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
    if (son) son.eteindre(0.4); // sortie du plein cadre (croix, Échap) : la musique s'arrête
    terminerEntrees();
    appliquer();
    racine.scrollIntoView({ block: 'nearest' });
    (courant === 0 ? commencer : auto ? lecture : suiv).focus();
  };
  // Commencer (ou Lecture hors du plein écran) : plein écran, lecture automatique depuis l'écran $k, rideau au départ.
  // Depuis Commencer, l'amorce de pellicule compte d'abord 3, 2, 1 (1,8 s, recap.css) ; un toucher, un clic ou une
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
    if (son && k < dernier) son.reprendre();
    if (auto && decompte && k === 0) {
      scene.classList.add('recap--decompte');
      finDecompte = setTimeout(passerDecompte, 1800);
      projete = false;
      appliquer();
      projeter();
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
  // Dessin de l'image et fenêtre du partage : module recap-partage.js (data-partage-module), demandé à l'arrivée sur le
  // dernier écran ou au premier clic sur « Partager l'image », jamais avec la page.
  function preparerImage() { if (image) image.preparer().catch(() => null); }
  const fin = ecrans[dernier];
  const fenetre = racine.querySelector('[data-recap-partage]');
  if (fenetre) fenetre.addEventListener('close', () => { fenetreFermee = performance.now(); });
  const ouvrir = fin.querySelector('[data-recap-ouvrir]');
  if (fenetre && typeof fenetre.showModal === 'function' && 'toBlob' in HTMLCanvasElement.prototype) {
    let partage = null;
    const quitterPlein = () => { if (plein && document.exitFullscreen) { plein = false; document.exitFullscreen().catch(() => null); } };
    const chargerPartage = () => partage || (partage = import(fenetre.dataset.partageModule)
      .then((m) => m.partage({ racine, fin, fenetre, quitterPlein }), (x) => { partage = null; throw x; }));
    ouvrir.hidden = false;
    image = { preparer: () => chargerPartage().then((p) => p.preparer()) };
    ouvrir.addEventListener('click', () => { chargerPartage().then((p) => p.ouvrir(), () => null); });
  }
  if (courant === dernier) preparerImage();
})();
