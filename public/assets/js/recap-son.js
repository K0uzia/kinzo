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
