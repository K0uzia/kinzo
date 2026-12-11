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
// (recap-partage.js, chargé au premier geste de partage, jamais pendant la lecture).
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
  // Boîte de la scène, relue seulement quand elle a pu changer (taille, plein écran, défilement de la page) : ni le
  // passage d'un écran ni la souris ne forcent une mise en page pour la lire.
  let boite = null;
  const cadre = () => boite || (boite = scene.getBoundingClientRect());
  if (typeof ResizeObserver === 'function') new ResizeObserver(() => { boite = null; rem = 0; }).observe(scene);
  addEventListener('scroll', () => { boite = null; }, { passive: true });
  // Relance des animations d'un élément sans relire la mise en page : la première fois la classe suffit ; ensuite elle
  // reste posée et ses animations repartent de zéro (Web Animations, sans play() : la pause du CSS garde la main).
  const rejouer = (el, classe) => {
    if (!el.classList.contains(classe)) { el.classList.add(classe); return; }
    el.getAnimations({ subtree: true }).forEach((a) => { a.currentTime = 0; });
  };
  // Moments forts : écran => ce qui éclate (le grand chiffre, le titre en tête du classement, le billet de fin).
  const FETES = { 'ecran-heures': '.recap__grand', 'ecran-episodes': '.recap-classement li', 'ecran-fin': '.recap-fin__ticket' };
  let fete = 0;
  // Éclat ambre et confettis de pellicule partis de l'élément du moment fort (createElement, transform et opacity seuls) ;
  // retirés à la fin de leur course.
  const feter = (e) => {
    const cible = e.querySelector(FETES[e.id]);
    if (!cible) return;
    const rs = cadre();
    const rc = cible.getBoundingClientRect();
    const nuee = document.createElement('span');
    nuee.className = 'recap-confettis';
    nuee.setAttribute('aria-hidden', 'true');
    nuee.style.setProperty('--cx', Math.round(rc.left + rc.width / 2 - rs.left) + 'px');
    nuee.style.setProperty('--cy', Math.round(rc.top + rc.height / 2 - rs.top) + 'px');
    const eclat = document.createElement('span');
    eclat.className = 'recap-eclat';
    nuee.append(eclat);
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
      nuee.append(c);
    }
    scene.append(nuee);
    bruit('confettis', 0.16, 0, 0.95 + 0.1 * Math.random());
    setTimeout(() => nuee.remove(), 1600);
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
  // Temps de la mise en scène avant que le texte soit lisible (amorce du titre, recap.css --t3) : ajouté à la durée.
  const AMORCE = 700; // amorce du titre (recap.css, recap-e-amorce), rythme d'un réel (retour du 2026-12-10)

  const texte = (el) => (el ? el.textContent.replace(/\s+/g, ' ').trim() : '');
  // Texte d'un bouton ou du compteur changé sur place, et seulement s'il change : textContent recrée le nœud de texte et
  // remettait toute la scène en page au passage d'un écran (25 ms mesurées, processeur ralenti 4 fois).
  const poser = (el, t) => {
    if (el.textContent === t) return;
    if (el.childNodes.length === 1 && el.firstChild.nodeType === Node.TEXT_NODE) el.firstChild.data = t;
    else el.textContent = t;
  };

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
    // La copie garde un seul nœud de texte dont on change la valeur : remplacer le texte (textContent) recrée le nœud et
    // remet en page tout l'écran à chaque image (0,38 ms contre 0,02 ms mesurés, sans ralentissement).
    const chiffres = document.createTextNode('');
    vu.append(chiffres);
    boite.append(vrai, vu);
    n.replaceWith(boite);
    compteurs.push({ boite, vu, chiffres, modele: n.data });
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
    actifs.forEach((c) => { c.chiffres.data = ecrire(c.modele, 0); c.boite.classList.add('recap__compte--en-cours'); });
    const debut = performance.now() + delai;
    // Au compteur, le total monte avec les billets et se pose quand le dernier est tombé (sonnette et clignotement).
    const billet = ecran.querySelector('.recap-billet:last-child');
    const fin = billet ? instant(billet, 'recap-e-tombe', 0.7) : null;
    const duree = fin ? Math.max(650, 1000 * fin - delai + 80) : 650;
    const pas = (t) => {
      const p = Math.max(0, Math.min(1, (t - debut) / duree));
      const doux = 1 - (1 - p) ** 3;
      actifs.forEach((c) => {
        const v = ecrire(c.modele, doux);
        if (c.chiffres.data !== v) c.chiffres.data = v;
      });
      if (p < 1) compteEnCours = requestAnimationFrame(pas);
      else {
        finirComptes();
        if (ecran.id === 'ecran-heures' && courant === ecrans.indexOf(ecran)) { bruit('sonnette', 0.2); feter(ecran); }
        // Le chiffre claque : il dépasse un instant, avec une lueur ambre, puis revient (recap.css, recap__compte--impact).
        actifs.forEach((c) => rejouer(c.boite, 'recap__compte--impact'));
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
  // pendant la lecture en plein écran et suit Pause, l'onglet caché et la sortie. Bruitages : le projecteur qui démarre
  // pendant l'amorce, puis ceux de la mise en scène (REPERES, plus bas) ; jamais en mouvement réduit (aucune animation).
  // Ambiance de vieux film, rien de « jeu vidéo » (2026-12-10), rien aux passages d'écran sauf le rideau et le flash.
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
  // Bruitages calés sur la mise en scène (revus le 2026-12-11, retour de l'humain : « des sfx logiques avec ce qu'ils
  // animent ») : chaque son dit ce que fait l'image, à l'instant où elle le fait. Instants lus sur les animations (Web
  // Animations) : en secondes depuis maintenant, à la part « part » de l'animation (la première trouvée de « noms »).
  const instant = (el, noms, part) => {
    const a = el.getAnimations().find((x) => [].concat(noms).includes(x.animationName));
    if (!a) return null;
    const t = a.effect.getTiming();
    const maintenant = document.timeline.currentTime;
    return ((a.startTime ?? maintenant) + t.delay + part * t.duration - maintenant) / 1000;
  };
  // Un repère : éléments de l'écran (sel), animation et part où le son tombe, son (ou variantes jouées tour à tour),
  // volume (relevé au mixage : sous la musique, gain 0,5), vitesse de lecture (plus vite : plus aigu) selon le rang k sur
  // n et l'élément ; « un » : un élément sur un, « max » : au plus tant d'éléments, « ecart » : secondes ajoutées par rang
  // (éléments qui arrivent ensemble), « sauf » : écran qui contient ce sélecteur exclu. Volume et vitesse varient un peu
  // à chaque coup (± 8 % et ± 3 %) : jamais deux coups identiques.
  const REPERES = [
    // Compteur : chaque billet qui tombe éclate comme une bulle de savon (pop pop pop), de plus en plus aigu.
    { sel: '.recap-billet', anim: 'recap-e-tombe', part: 0.7, son: ['bulle-1', 'bulle-2', 'bulle-3', 'bulle-4'], vol: 0.22, vit: (k, n) => 0.92 + 0.38 * k / Math.max(1, n - 1) },
    // Le grand chiffre qui jaillit : un plop rond, plus grave ; un seul par écran (deux chiffres ensemble dans les cases).
    { sel: '.recap__grand:not(.recap__grand--long), .recap-niveau__part', anim: ['recap-e-jaillit', 'recap-e-pose'], part: 0.3, son: 'plop', vol: 0.2, vit: () => 0.78, max: 1 },
    // Affiches qui se posent (mur, bande, éventail, podium, pile, fiche, billet de fin) : une carte posée sur la table.
    { sel: '.recap-mur > .affiche', anim: 'recap-e-vole', part: 0.75, son: ['carte-1', 'carte-2'], vol: 0.2, vit: (k) => 0.95 + 0.05 * (k % 3) },
    { sel: '.recap-bande > .affiche', anim: 'recap-e-arrive', part: 0.6, son: ['carte-2', 'carte-1'], vol: 0.18, vit: (k) => 1.05 + 0.05 * k },
    { sel: '.recap-eventail > .affiche', anim: 'recap-e-deplie', part: 0.45, son: ['carte-1', 'carte-2'], vol: 0.2, vit: (k) => 1.1 + 0.06 * k },
    { sel: '.recap-podium__place', anim: 'recap-e-arrive', part: 0.6, son: ['carte-1', 'carte-2'], vol: 0.2, vit: (k) => 0.9 + 0.08 * k },
    { sel: '.recap-note__affiche, .recap-fin__affiche', anim: 'recap-e-pivote', part: 0.85, son: 'carte-1', vol: 0.22, vit: () => 0.9 },
    { sel: '.recap-pile > .affiche', anim: 'recap-e-tombe', part: 0.7, son: ['carte-1', 'carte-2'], vol: 0.2, vit: (k) => 0.8 + 0.06 * k, ecart: 0.045 },
    // Notes du podium (et note seule) : un coup de tampon encreur.
    { sel: '.recap-podium__note, .recap-note .recap__grand', anim: 'recap-e-tampon', part: 0.55, son: 'tampon', vol: 0.3, vit: (k) => 1.04 - 0.04 * k },
    // Classement : chaque barre glisse comme une feuille sur la table ; mois : chaque barre monte d'un coup de bois, plus
    // aigu quand elle est plus haute, et la valeur du mois record s'allume (interrupteur).
    { sel: '.recap-classement__part', anim: 'recap-e-allonge', part: 0, son: 'glisse', vol: 0.18, vit: (k) => 1.25 - 0.08 * k },
    { sel: '.recap-mois__barre', anim: 'recap-e-pousse', part: 0.25, son: 'bois', vol: 0.17, vit: (k, n, el) => 0.75 + 0.6 * (parseFloat(el.getAttribute('height')) || 0) / 100 },
    { sel: '.recap-mois__valeur', anim: 'recap-e-allume', part: 0, son: 'interrupteur', vol: 0.3, vit: () => 1.1 },
    // Plus gros binge : l'horloge tourne, on la remonte.
    { sel: '.recap-anneau svg', anim: 'recap-e-tourne', part: 0, son: 'remontoir', vol: 0.25, vit: () => 1 },
    // La salle du pays se remplit : un murmure de public.
    { sel: '.recap-salle__gradins', anim: ['recap-e-gradins', 'recap-e-gradins-large'], part: 0, son: 'murmure', vol: 0.15, vit: () => 1 },
    // Loge de l'acteur : les ampoules du miroir s'allument (interrupteur) quand il arrive.
    { sel: '.recap-portrait', anim: 'recap-e-arrive', part: 0.5, son: 'interrupteur', vol: 0.42, vit: () => 0.95 },
    // Nom en grand, lettre à lettre : une touche de machine à écrire toutes les trois lettres (pas sous les barres des mois).
    { sel: '.recap__grand--long .recap__lettre', anim: 'recap-e-lettre', part: 0, son: 'frappe', vol: 0.28, vit: (k) => 0.92 + 0.06 * (k % 4), un: 3, max: 5, sauf: '.recap-mois' },
    // Équivalences : les livres posés sur l'étagère, le globe qui tourne.
    { sel: '.recap-livres', anim: 'recap-e-arrive', part: 0.7, son: 'livre', vol: 0.25, vit: () => 1 },
    { sel: '.recap-globe', anim: 'recap-e-globe', part: 0, son: 'glisse', vol: 0.14, vit: () => 0.75 },
    // Âme sœur : les deux fauteuils glissent l'un vers l'autre.
    { sel: '.recap-duo__membre', anim: ['recap-e-gauche', 'recap-e-droite'], part: 0, son: 'glisse', vol: 0.16, vit: (k) => 0.95 + 0.15 * k },
    // Cimetière : chaque tombe se lève (pierre qui frotte).
    { sel: '.recap-tombe', anim: 'recap-e-leve', part: 0, son: 'pierre', vol: 0.16, vit: (k) => 0.88 + 0.1 * k },
    // Billet de fin : le talon qu'on déchire.
    { sel: '.recap-fin__billet', anim: 'recap-e-arrive', part: 0.35, son: 'dechirure', vol: 0.16, vit: () => 1 },
  ];
  // Éléments qui sonnent dans un écran, relevés une fois (à sa préparation, 1,5 s avant son entrée, sinon à son
  // premier passage) : rien n'est cherché dans la page au passage.
  const sonores = new Map();
  const relever = (e) => {
    if (!sonores.has(e)) {
      sonores.set(e, {
        reperes: REPERES.filter((r) => !r.sauf || !e.querySelector(r.sauf))
          .map((r) => ({ r, els: [...e.querySelectorAll(r.sel)] }))
          .filter((x) => x.els.length),
        tombe: e.querySelector('.recap-tombe'),
      });
    }
    return sonores.get(e);
  };
  // Instants lus après l'image du passage (getAnimations relit alors un style déjà calculé, au lieu d'en forcer le
  // calcul pendant le passage) ; chaque bruitage reste calé sur son animation, qui démarre plus tard (délais, cascades).
  let aBruiter = 0;
  const bruiter = (e) => {
    cancelAnimationFrame(aBruiter);
    if (!son) return;
    son.taire();
    // Entrées qui sont des gestes de salle : le rideau qui s'ouvre (il bouge à 18 % de son animation), le flash de
    // pellicule (déclic d'obturateur, à l'instant même). Les autres passages d'écran restent muets.
    if (e.dataset.entree === 'flash') bruit('declic', 0.4, 0);
    const { reperes, tombe } = relever(e);
    aBruiter = requestAnimationFrame(() => {
      if (ecrans[courant] !== e) return;
      if (e.dataset.entree === 'rideau') {
        const t = instant(rideau.firstElementChild, 'recap-e-rideau-g', 0.15);
        if (t !== null) bruit('rideau', 0.25, t, 0.85);
      }
      reperes.forEach(({ r, els }) => {
        let joues = 0;
        els.forEach((el, k) => {
          if ((r.un && k % r.un) || (r.max && joues >= r.max)) return;
          const t = instant(el, r.anim, r.part);
          if (t === null) return;
          const nom = Array.isArray(r.son) ? r.son[k % r.son.length] : r.son;
          bruit(nom, r.vol * (0.92 + 0.16 * Math.random()), t + (r.ecart || 0) * k, r.vit(k, els.length, el) * (0.97 + 0.06 * Math.random()));
          joues += 1;
        });
      });
      // Cimetière : le vent se lève avec les tombes, la cloche sonne au loin, bas (retour du 2026-12-11 : trop forte).
      const t = tombe ? instant(tombe, 'recap-e-leve', 0) : null;
      if (t !== null) {
        bruit('vent', 0.26, t);
        bruit('glas', 0.12, t + 0.4);
      }
    });
  };
  const chargerSon = () => {
    const Ctx = window.AudioContext || window.webkitAudioContext;
    if (audioCtx || !Ctx) return;
    audioCtx = new Ctx(); // né dans le clic : le navigateur le laisse jouer
    const c = audioCtx;
    import(boutonSon.dataset.sonModule).then((m) => {
      if (c !== audioCtx) return;
      // Noms seuls (fichiers /assets/son/{nom}.mp3, recap.php), sinon nom et fichier en JSON.
      const s = boutonSon.dataset.sons || '';
      son = m.creer(c, s.startsWith('{') ? JSON.parse(s) : Object.fromEntries(s.split(' ').filter(Boolean).map((n) => [n, '/assets/son/' + n + '.mp3'])));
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
      bruit('projecteur', 0.6);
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
    poser(lectureNom, joue ? 'Mettre en pause' : courant === dernier ? 'Relancer depuis le début' : immersif ? 'Reprendre la lecture' : 'Lancer la lecture en plein écran');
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
  // Barre de l'écran et minuteur : leur animation repart de zéro, même si la barre était déjà la courante (rejouer).
  const demarrerBarre = (cible) => {
    const court = auto && cible !== dernier;
    barres.forEach((b, k) => {
      if (k !== cible || !court) b.classList.remove('recap__barre--courante');
      b.classList.toggle('recap__barre--faite', k < cible || (k === cible && !court));
    });
    if (!court) { minuteur.classList.remove('recap__minuteur--court', 'recap__minuteur--court-2'); return; }
    const d = Math.round(duree(cible)) + 'ms';
    barres[cible].firstElementChild.style.setProperty('--duree', d);
    minuteur.style.setProperty('--duree', d);
    rejouer(barres[cible], 'recap__barre--courante');
    // Minuteur, le même élément d'un écran à l'autre : deux classes aux animations de noms différents, en alternance
    // (une nouvelle animation part sans relire le style).
    const a = !minuteur.classList.contains('recap__minuteur--court');
    minuteur.classList.toggle('recap__minuteur--court', a);
    minuteur.classList.toggle('recap__minuteur--court-2', !a);
  };

  // Mise en scène de l'écran qui arrive : son entrée (rideau au départ et un écran sur quatre, sinon volet et iris en
  // alternance, volet inverse en arrière ; iris parti du point touché), son amorce (titre mesuré pour partir du centre de
  // la scène, en grand) et sa durée pour l'ambiance. La classe recap__ecran--joue relance toutes ses animations.
  // Lectures d'abord (mesure), écritures ensuite : une seule mise en page, déjà faite d'avance quand l'écran a été
  // préparé (preparer, plus bas). L'écran resté affiché (rejoué tel quel) relit la sienne pour relancer ses animations.
  const mesurer = (e, k) => {
    const sur = k > 0 && k < dernier ? e.querySelector(':scope > .recap__sur') : null;
    return { sur, r: sur ? sur.getBoundingClientRect() : null, rs: cadre() };
  };
  const jouer = (e, k, arriere, point, { sur, r, rs }, affiche) => {
    // Remis en haut seulement s'il défile (écrire scrollTop force une mise en page) : un écran qui ne défile pas y est déjà.
    if (e.classList.contains('recap__ecran--defile')) e.scrollTop = 0;
    e.dataset.entree = k === 0 ? 'rideau' : arriere ? 'retour' : ['flash', 'volet', 'zoom', 'iris', 'coulisse', 'monte'][k % 6];
    e.style.setProperty('--ix', point ? Math.round(100 * (point.x - rs.left) / rs.width) + '%' : '50%');
    e.style.setProperty('--iy', point ? Math.round(100 * (point.y - rs.top) / rs.height) + '%' : '50%');
    e.style.setProperty('--duree', Math.round(duree(k)) + 'ms');
    if (sur) {
      sur.style.setProperty('--ax', Math.round(rs.left + rs.width / 2 - (r.left + r.width / 2)) + 'px');
      sur.style.setProperty('--ay', Math.round(rs.top + rs.height * 0.42 - (r.top + r.height / 2)) + 'px');
      sur.style.setProperty('--as', Math.max(1, Math.min(2.6, (rs.width * 0.78) / Math.max(1, r.width))).toFixed(2));
    }
    e.classList.toggle('recap__ecran--amorce', !!sur);
    if (affiche) void e.offsetWidth; // écran déjà à l'écran : nouvelles animations (un écran qui apparaît les relance seul)
    e.classList.add('recap__ecran--joue');
    if (e.dataset.entree === 'rideau') rejouer(rideau, 'recap__rideau--joue');
    // Coupe franche et flash de pellicule (une fois par écran, moins de trois éclairs par seconde : WCAG 2.3.1).
    if (e.dataset.entree === 'flash') rejouer(flash, 'recap__flash--joue');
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
  // Taille du texte de base (rem), relue quand la scène change de taille (zoom compris).
  let rem = 0;
  const unRem = () => rem || (rem = parseFloat(getComputedStyle(document.documentElement).fontSize) || 16);
  // Scène large (recap.css, grand écran) : paysage et au moins 48 rem, comme la requête de conteneur.
  const large = () => {
    const { width, height } = cadre();
    return width >= 48 * unRem() && width >= height;
  };
  // Grand chiffre à la largeur de sa colonne (90 %, un tiers de la hauteur au plus sur téléphone, 42 % sur grand écran ;
  // il grossit ensuite de 8 % pendant la lecture) : la taille du CSS est un minimum. Pas les noms, ni les chiffres posés
  // dans un anneau ou un macaron ; à côté d'une phrase (mur des films), seulement sur grand écran, où ils s'empilent.
  // Mesurée une fois par écran pour la taille de scène, de texte et l'état des polices du moment (le plus souvent à la
  // préparation de l'écran, avant son passage), puis reposée sans relire la mise en page.
  const tailles = new Map();
  const cleDe = (e) => {
    const { width, height } = cadre();
    return ecrans.indexOf(e) + ':' + Math.round(width) + 'x' + Math.round(height) + ':' + unRem() + ':' + (document.fonts ? document.fonts.status : '');
  };
  const elargir = (e) => {
    const cle = cleDe(e);
    const connue = tailles.get(cle);
    if (connue) {
      connue.forEach(([el, t]) => { if (el.style.fontSize !== t) el.style.fontSize = t; });
      return;
    }
    const poses = [];
    tailles.set(cle, poses);
    // Largeur hors transformation : mesuré pendant qu'il jaillit (scale 0,55) ou grossit, le texte aurait été agrandi
    // d'autant (« 202 » puis « 6 », constaté à 2560 px à l'entrée du plein écran).
    const echelle = (el) => (el.offsetWidth ? el.getBoundingClientRect().width / el.offsetWidth : 1) || 1;
    // Nom en grand (genre, acteur, mois) : réduit seulement si son mot le plus long, grossi de 8 % pendant la lecture,
    // dépasse sa colonne (texte agrandi sur un écran étroit) ; jamais coupé.
    e.querySelectorAll('.recap__grand--long').forEach((n) => {
      n.style.removeProperty('font-size');
      const dispo = n.clientWidth;
      const ech = echelle(n);
      let mot = 0;
      n.querySelectorAll('.recap__mots').forEach((m) => { mot = Math.max(mot, m.getBoundingClientRect().width / ech); });
      if (dispo && mot * 1.08 > dispo) n.style.fontSize = Math.floor(parseFloat(getComputedStyle(n).fontSize) * dispo / (mot * 1.08)) + 'px';
      poses.push([n, n.style.fontSize]);
    });
    const grand = large();
    const g = e.querySelector(':scope > .recap__grand:not(.recap__grand--long)' + (grand ? ', :scope > .recap-legende > .recap__grand' : ''));
    e.querySelectorAll('.recap-legende > .recap__grand').forEach((x) => { if (x !== g) x.style.removeProperty('font-size'); });
    if (!g) return;
    g.style.removeProperty('font-size');
    poses.push([g, '']);
    const dispo = g.clientWidth;
    const r = document.createRange();
    r.selectNodeContents(g);
    const l = r.getBoundingClientRect().width / echelle(g);
    const taille = parseFloat(getComputedStyle(g).fontSize);
    if (!l || !dispo) return;
    // Sous les deux fauteuils de l'âme sœur, moins haut : avatars, chiffre et phrase tiennent dans l'écran (1366 x 650).
    const part = e.querySelector('.recap-duo') ? (grand ? 0.2 : 0.22) : grand && !e.querySelector('.recap-billets') ? 0.42 : 0.3;
    const cible = Math.min(taille * (dispo * 0.9) / l, e.clientHeight * part);
    // Plus grand quand la place le permet ; plus petit quand le chiffre déborde (texte agrandi, écran étroit ou bas).
    if (cible > taille * 1.05 || l > dispo) {
      g.style.fontSize = Math.floor(cible) + 'px'; // mesuré sur la mise en page du moment (zoom compris)
      poses[poses.length - 1][1] = g.style.fontSize;
    }
  };
  // Écran suivant préparé pendant la lecture du courant (1,5 s après son entrée) : affiché mais invisible
  // (recap__ecran--pret : ni dessiné, ni lu, ni atteint au clavier ou au pointeur), sa mise en page et la taille de son
  // grand chiffre sont faites hors du passage ; à son entrée, il ne reste qu'à lancer ses animations.
  // Ses mesures (défilement, place du titre par rapport à la scène) sont gardées pour son entrée.
  let apres = 0;
  const preparations = new Map();
  const preparer = (k) => {
    const e = ecrans[k];
    if (!e || !e.hidden || !racine.classList.contains('recap--anime')) return;
    e.classList.add('recap__ecran--pret');
    e.hidden = false;
    // En trois temps, chacun dans sa propre image : le navigateur met l'écran en page dans son rendu, puis la taille du
    // grand chiffre est relue sur cette mise en page déjà faite, puis les mesures de l'entrée ; jamais une longue tâche
    // au milieu de l'écran courant. Préparation abandonnée si l'écran a changé d'état entre-temps (passage, sortie).
    const pret = () => e.classList.contains('recap__ecran--pret') && !e.hidden;
    const ensuite = (f) => requestAnimationFrame(() => setTimeout(() => { if (pret()) f(); }, 0));
    ensuite(() => {
      elargir(e);
      if (son) relever(e); // éléments qui sonnent, relevés hors du passage
      ensuite(() => {
        const { sur, r, rs } = mesurer(e, k);
        preparations.set(e, {
          cle: cleDe(e),
          defile: e.scrollHeight > e.clientHeight + 1,
          sur: sur ? { x: r.left - rs.left, y: r.top - rs.top, width: r.width, height: r.height } : null,
        });
      });
    });
  };
  // Mesures de l'écran qui entre : celles de sa préparation quand elles valent encore (même scène, écran qui ne défile
  // pas), sinon relues (une mise en page).
  const mesures = (e, k, pret) => {
    const p = pret ? preparations.get(e) : null;
    if (!p || p.defile || p.cle !== cleDe(e)) { defile(e); return mesurer(e, k); }
    e.removeAttribute('tabindex');
    e.classList.remove('recap__ecran--defile');
    const rs = cadre();
    const sur = p.sur ? e.querySelector(':scope > .recap__sur') : null;
    return { sur, r: sur ? { left: rs.left + p.sur.x, top: rs.top + p.sur.y, width: p.sur.width, height: p.sur.height } : null, rs };
  };
  // Écran préparé rendu à son état caché (sortie du plein cadre, mouvement réduit).
  const oublier = () => {
    clearTimeout(apres);
    ecrans.forEach((e, k) => {
      if (!e.classList.contains('recap__ecran--pret')) return;
      e.classList.remove('recap__ecran--pret');
      if (k !== courant && e !== sortant) e.hidden = true;
    });
  };
  // Parallaxe dans l'écran, à la souris seulement : --px et --py de -1 à 1, posées sur les seuls éléments qui bougent de
  // l'écran courant (propriétés non héritées, recap.css). Posées sur la scène, elles faisaient recalculer le style et la
  // mise en page de tout le récap à chaque mouvement (73 ms pour une image, mesuré à 1920 px).
  const MOBILES = ':scope > :is(.recap__decor, .recap__fond) img, :scope > :is(.recap-classement, .recap-anneau, .recap-salle, .recap-eventail, .recap-note, .recap-livres, .recap-duo, .recap-tombes, .recap-pile)';
  const mobiles = new Map();
  let px = '0';
  let py = '0';
  const parallaxe = (e) => {
    if (!mobiles.has(e)) mobiles.set(e, [...e.querySelectorAll(MOBILES)]);
    mobiles.get(e).forEach((m) => {
      if ((m.style.getPropertyValue('--px') || '0') !== px) m.style.setProperty('--px', px);
      if ((m.style.getPropertyValue('--py') || '0') !== py) m.style.setProperty('--py', py);
    });
  };
  // Images de l'écran suivant chargées pendant que l'écran courant se lit : elles sont là quand il entre.
  const precharger = (k) => {
    if (k > dernier) return;
    ecrans[k].querySelectorAll('img[loading="lazy"]').forEach((img) => { img.loading = 'eager'; });
  };
  // Teinte de l'écran tirée de son image (moyenne des couleurs vives sur une réduction à 24 px, ramenée à une couleur
  // franche) : elle colore les halos (--e-teinte), jamais le fond sous le texte. Image illisible : la teinte de la charte reste.
  // La réduction passe par createImageBitmap sur le fichier (relu dans le cache du navigateur) : décodé hors du fil
  // principal. Depuis l'élément img, Chromium le décodait sur le fil principal (15 ms par image mesurées à 1920 px,
  // 60 ms processeur ralenti 4 fois) ; dessiner l'image entière dans le canvas aussi (une demi-seconde sur un téléphone
  // moyen simulé, à chaque écran).
  const teinter = async (img) => {
    const ecran = img.closest('[data-ecran]');
    if (!ecran || !img.naturalWidth || typeof createImageBitmap !== 'function') return;
    try {
      const fichier = await (await fetch(img.currentSrc || img.src)).blob();
      const petite = await createImageBitmap(fichier, { resizeWidth: 24, resizeHeight: 14, resizeQuality: 'low' });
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
    if (sortant !== ecrans[courant]) {
      sortant.hidden = true;
      sortant.classList.remove('recap__ecran--joue', 'recap__ecran--amorce');
    }
    sortant = null;
  };
  const aller = (i, { annoncer = true, force = false, point = null } = {}) => {
    const cible = Math.max(0, Math.min(dernier, i));
    if (annoncer && cible === courant && !force) return;
    const anime = annoncer && auto;
    if (anime) racine.classList.add('recap--anime');
    // Écran déjà à l'écran (rejoué, ou qui part encore) : ses animations sont relancées par une relecture (jouer).
    const visible = !ecrans[cible].hidden && !ecrans[cible].classList.contains('recap__ecran--pret');
    lacher();
    const avant = ecrans[courant];
    const arriere = cible < courant;
    const pret = ecrans[cible].classList.contains('recap__ecran--pret');
    // L'écran qui part reste affiché (il recule sous le suivant, plus bas) : jamais caché puis remontré dans le passage.
    const garde = anime && avant !== ecrans[cible] ? avant : null;
    courant = cible;
    // Il garde ses animations finies (son contenu ne change pas, rien à recalculer dessous) ; seule son entrée cède la
    // place à sa sortie.
    ecrans.forEach((e, k) => {
      // Attribut posé seulement s'il change : le reposer à l'identique fait recalculer le style de chaque écran caché.
      const cache = k !== cible && e !== garde;
      if (e.hidden !== cache) e.hidden = cache;
      if (e === garde) delete e.dataset.entree;
      else e.classList.remove('recap__ecran--joue', 'recap__ecran--amorce', 'recap__ecran--pret');
    });
    const e = ecrans[cible];
    elargir(e);
    const mesure = mesures(e, cible, pret);
    parallaxe(e);
    precharger(cible + 1);
    clearTimeout(apres);
    apres = setTimeout(() => preparer(cible + 1), 1500);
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
    const t2 = anime ? jouer(e, cible, arriere, point, mesure, visible) : 0;
    if (!anime && son) son.taire();
    demarrerBarre(cible);
    appliquer();
    poser(compteur, (cible + 1) + ' / ' + ecrans.length);
    prec.disabled = cible === 0;
    suiv.disabled = cible === dernier;
    if (annoncer) {
      annonce.textContent = annonces[cible];
      if (anime) {
        compter(e, t2);
        // Bruitages : le déclic du flash tout de suite, les autres programmés à l'image suivante (bruiter), une fois le
        // style du passage calculé.
        bruiter(e);
      }
      // Adresse : seulement après un geste ou un défilement (un fragment posé au chargement ferait défiler la page). Posée
      // après l'image suivante : Chromium remet la page en forme pour la poser (jusqu'à 70 ms d'un passage d'écran
      // mesurées, processeur ralenti 4 fois) ; une fois l'écran dessiné, il n'y a plus rien à refaire.
      const adresse = cible === 0 ? location.pathname + location.search : '#' + e.id;
      requestAnimationFrame(() => setTimeout(() => {
        if (courant === cible) try { history.replaceState(history.state, '', adresse); } catch { /* adresse inchangée */ }
      }, 0));
    }
    // Le bouton devenu inactif ne garde pas le focus : il passe à l'autre.
    if (document.activeElement && document.activeElement.disabled) (cible === 0 ? suiv : prec).focus();
  };

  // ------------------------------------------------------------ plein écran
  // Le récap couvre la fenêtre ; tout le reste de la page devient inerte (ni focus, ni lecteur d'écran).
  let inertes = [];
  const entrer = () => {
    if (immersif) return;
    immersif = true;
    boite = null;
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
    boite = null;
    oublier();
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
    if (!auto) { lacher(); oublier(); racine.classList.remove('recap--anime'); finirComptes(); }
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

  // Parallaxe (plus haut) : une écriture par rafraîchissement au plus, sur la boîte de la scène déjà connue.
  let mouvementSouris = 0;
  scene.addEventListener('pointermove', (ev) => {
    if (ev.pointerType !== 'mouse' || !auto || mouvementSouris) return;
    const x = ev.clientX;
    const y = ev.clientY;
    mouvementSouris = requestAnimationFrame(() => {
      mouvementSouris = 0;
      const r = cadre();
      px = (2 * (x - r.left) / r.width - 1).toFixed(3);
      py = (2 * (y - r.top) / r.height - 1).toFixed(3);
      parallaxe(ecrans[courant]);
    });
  });
  scene.addEventListener('pointerleave', () => { px = '0'; py = '0'; parallaxe(ecrans[courant]); });
  addEventListener('resize', () => { boite = null; rem = 0; elargir(ecrans[courant]); defile(ecrans[courant]); });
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
  // Dessin de l'image et fenêtre du partage : module recap-partage.js (data-partage-module), demandé au premier clic
  // sur « Partager l'image » (l'image se dessine à l'ouverture de la fenêtre, avant le clic sur Partager) ou au premier
  // envoi d'un formulaire du lien secret, rejoué une fois le module là ; jamais avec la page ni pendant la lecture
  // (12 Ko et le dessin d'une image de 1080 x 1920 épargnés à qui ne partage pas).
  const fin = ecrans[dernier];
  const fenetre = racine.querySelector('[data-recap-partage]');
  if (fenetre) fenetre.addEventListener('close', () => { fenetreFermee = performance.now(); });
  const ouvrir = fin.querySelector('[data-recap-ouvrir]');
  if (fenetre && typeof fenetre.showModal === 'function' && 'toBlob' in HTMLCanvasElement.prototype) {
    let partage = null;
    const quitterPlein = () => { if (plein && document.exitFullscreen) { plein = false; document.exitFullscreen().catch(() => null); } };
    // Feuille de la fenêtre (recap-partage.css) avec le module : la fenêtre ne s'ouvre qu'une fois mise en forme.
    const feuille = () => new Promise((ok) => {
      const l = document.createElement('link');
      l.rel = 'stylesheet';
      l.href = fenetre.dataset.partageFeuille;
      l.onload = ok;
      l.onerror = ok;
      document.head.append(l);
    });
    const chargerPartage = () => partage || (partage = Promise.all([import(fenetre.dataset.partageModule), feuille()])
      .then(([m]) => m.partage({ racine, fin, fenetre, quitterPlein }), (x) => { partage = null; throw x; }));
    ouvrir.hidden = false;
    ouvrir.addEventListener('click', () => { chargerPartage().then((p) => p.ouvrir(), () => null); });
    // Lien secret : le premier envoi attend le module, qui le reprend (module absent : envoi ordinaire, comme sans
    // JavaScript) ; ensuite, ses propres écouteurs passent avant celui-ci (data-recap-lien-pret).
    const lien = fin.querySelector('[data-recap-lien]');
    // Lien tout juste créé sans JavaScript (adresse affichée) : son bouton revient, il partage cette adresse.
    if (lien) lien.querySelector('[data-recap-lien-creer]').hidden = false;
    if (lien) lien.addEventListener('submit', (ev) => {
      if (lien.hasAttribute('data-recap-lien-pret')) return;
      ev.preventDefault();
      const form = ev.target;
      chargerPartage().then(() => form.requestSubmit(), () => form.submit());
    });
  }
})();
