// SPDX-License-Identifier: GPL-3.0-or-later
// Son du récap (F19 ; décision du 2026-12-09), module chargé par recap.js au premier clic qui en a besoin (Son, ou
// Commencer quand le son a déjà été mis) : rien de ce fichier ni des sons n'est chargé avant. Le contexte audio naît
// dans ce clic (recap.js), pour que le navigateur le laisse jouer. Musique en boucle (tampon décodé, Web Audio) et
// bruitages à la demande (une vingtaine, chacun de quelques Ko : chargés et décodés ensemble au premier clic) ; fichiers
// CC0 et CC BY de config/recap.php (sons), cités sur /credits/ et dans NOTICE.
// regler(oui) : joue ou suspend tout ; bruit(nom, volume, dans, vitesse) : un bruitage, seulement quand le son joue, dans
// « dans » secondes (horloge du contexte audio, précise à l'échantillon), lu à « vitesse » (plus vite : plus aigu) ;
// taire() : les bruitages en cours ou à venir s'arrêtent (écran quitté, pause), sauf le projecteur de l'amorce ; pret(nom) :
// promesse tenue quand ce son est décodé (fichier absent : jamais tenue, ce son manque et le reste joue).
// eteindre(secondes) : la musique s'éteint en fondu puis s'arrête (fin du Wrapped, sortie du plein cadre) et ne repart
// plus d'elle-même ; reprendre() : elle peut repartir du début (lecture relancée depuis le premier écran).
export function creer(ctx, sons) {
  const tampons = {};
  const prets = {};
  let joue = false;
  let finie = false;
  let musique = null;
  let gain = null;
  const enCours = new Map();
  const lancer = () => {
    if (musique || finie || !joue || !tampons.musique) return;
    musique = ctx.createBufferSource();
    musique.buffer = tampons.musique;
    musique.loop = true;
    gain = ctx.createGain();
    gain.gain.setValueAtTime(0, ctx.currentTime);
    gain.gain.linearRampToValueAtTime(0.5, ctx.currentTime + 1.5);
    musique.connect(gain).connect(ctx.destination);
    musique.start();
  };
  Object.entries(sons).forEach(([nom, url]) => {
    prets[nom] = fetch(url)
      .then((r) => (r.ok ? r.arrayBuffer() : Promise.reject(new Error(url))))
      .then((b) => ctx.decodeAudioData(b))
      .then((t) => { tampons[nom] = t; lancer(); });
    prets[nom].catch(() => null);
  });
  return {
    regler(oui) {
      joue = oui;
      if (oui) {
        if (ctx.state !== 'running') ctx.resume().catch(() => null);
        lancer();
      } else if (ctx.state === 'running') ctx.suspend().catch(() => null);
    },
    eteindre(secondes = 1.5) {
      finie = true;
      if (!musique) return;
      const s = musique;
      const g = gain.gain;
      const t = ctx.currentTime;
      g.cancelScheduledValues(t);
      g.setValueAtTime(g.value, t);
      g.linearRampToValueAtTime(0, t + secondes);
      s.stop(t + secondes + 0.05);
      musique = null;
      gain = null;
    },
    reprendre() {
      finie = false;
      lancer();
    },
    bruit(nom, volume = 0.6, dans = 0, vitesse = 1) {
      if (!joue || !tampons[nom]) return;
      const s = ctx.createBufferSource();
      s.buffer = tampons[nom];
      s.playbackRate.value = vitesse;
      const g = ctx.createGain();
      g.gain.value = volume;
      s.connect(g).connect(ctx.destination);
      s.start(ctx.currentTime + Math.max(0, dans));
      enCours.set(s, nom);
      s.addEventListener('ended', () => enCours.delete(s));
    },
    taire() {
      enCours.forEach((nom, s) => {
        if (nom === 'projecteur') return;
        try { s.stop(); } catch { /* déjà arrêté */ }
        enCours.delete(s);
      });
    },
    pret: (nom) => prets[nom] || new Promise(() => null),
  };
}

// Un repère : éléments de l'écran (sel), animation et part où le son tombe, son (ou variantes jouées tour à tour),
// volume (relevé au mixage : sous la musique, gain 0,5), vitesse de lecture (plus vite : plus aigu) selon le rang k sur
// n et l'élément ; « un » : un élément sur un, « max » : au plus tant d'éléments, « ecart » : secondes ajoutées par rang
// (éléments qui arrivent ensemble), « sauf » : écran qui contient ce sélecteur exclu. Volume et vitesse varient un peu
// à chaque coup (± 8 % et ± 3 %) : jamais deux coups identiques.
export const REPERES = [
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
