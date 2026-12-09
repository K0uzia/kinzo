// SPDX-License-Identifier: GPL-3.0-or-later
// Son du récap (F19 ; décision du 2026-12-09), module chargé par recap.js au premier clic qui en a besoin (Son, ou
// Commencer quand le son a déjà été mis) : rien de ce fichier ni des sons n'est chargé avant. Le contexte audio naît
// dans ce clic (recap.js), pour que le navigateur le laisse jouer. Musique en boucle sans blanc (tampon décodé, Web
// Audio) et bruitages à la demande ; fichiers CC0 de config/recap.php (sons), cités sur /credits/ et dans NOTICE.
// regler(oui) : joue ou suspend tout ; bruit(nom, volume) : un bruitage, seulement quand le son joue ; pret(nom) :
// promesse tenue quand ce son est décodé (fichier absent : jamais tenue, ce son manque et le reste joue).
export function creer(ctx, sons) {
  const tampons = {};
  const prets = {};
  let joue = false;
  let musique = null;
  const lancer = () => {
    if (musique || !joue || !tampons.ambiance) return;
    musique = ctx.createBufferSource();
    musique.buffer = tampons.ambiance;
    musique.loop = true;
    const g = ctx.createGain();
    g.gain.setValueAtTime(0, ctx.currentTime);
    g.gain.linearRampToValueAtTime(0.55, ctx.currentTime + 1.5);
    musique.connect(g).connect(ctx.destination);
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
    bruit(nom, volume = 0.8) {
      if (!joue || !tampons[nom]) return;
      const s = ctx.createBufferSource();
      s.buffer = tampons[nom];
      const g = ctx.createGain();
      g.gain.value = volume;
      s.connect(g).connect(ctx.destination);
      s.start();
    },
    pret: (nom) => prets[nom] || new Promise(() => null),
  };
}
