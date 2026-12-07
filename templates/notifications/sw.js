/* SPDX-License-Identifier: GPL-3.0-or-later */
/* Service worker de Kinzo, servi à /sw.js (portée : tout le site) par App\Notifications\Appli::serviceWorker, qui
   pose VERSION, FICHIERS, HORS_LIGNE, ICONE et BADGE au-dessus de ce texte. Trois rôles, rien d'autre :
   1. Hors ligne : une navigation qui échoue faute de réseau reçoit la page « Pas de réseau », gardée à l'installation
      et demandée sans cookie (page de visiteur, aucune donnée de compte). Une réponse du serveur, même une erreur,
      passe telle quelle.
   2. Cache : seulement FICHIERS (cette page et les fichiers qu'elle charge, adresses versionnées) ; jamais une page de
      compte, une réponse POST, private ou no-store. Toute autre requête va au réseau sans passer par ici.
   3. Notifications : le push n'apporte rien ; l'appareil relit sa notification chez Kinzo (no-store), identifié par
      son abonnement (adresse et secret auth, que le service de push ne connaît pas), puis l'affiche. Clic : la fiche
      de la série ou le calendrier.
   Le site marche de la même façon sans service worker. Les navigations passent par le préchargement de navigation
   (navigation preload) : la requête du navigateur part telle quelle, en-têtes de préchargement des pages compris. */

const CACHE = 'kinzo-' + VERSION;
const LIEN = /^\/(?:(?:film|serie|anime)\/\d+\/|calendrier\/)$/;

const gardable = (r) => r && r.ok && r.status === 200 && r.type === 'basic'
  && !/(?:^|,)\s*(?:no-store|private)\s*(?:,|$)/i.test(r.headers.get('Cache-Control') || '');

self.addEventListener('install', (e) => {
  // Routes fixes (Chromium) : seules les navigations et les fichiers de /assets/ passent par ce script ; images, scripts
  // de données et le reste vont droit au réseau, sans réveiller le service worker (le navigateur garde alors aussi son
  // cache d'images en mémoire). Ailleurs, le gestionnaire fetch ci-dessous laisse passer ces requêtes de lui-même.
  const routes = typeof e.addRoutes === 'function' && typeof URLPattern === 'function'
    ? e.addRoutes([
      { condition: { requestMode: 'navigate' }, source: 'fetch-event' },
      { condition: { urlPattern: new URLPattern({ pathname: '/assets/*' }) }, source: 'fetch-event' },
      { condition: { urlPattern: new URLPattern({ pathname: '/*' }) }, source: 'network' },
    ]).catch(() => {})
    : Promise.resolve();
  e.waitUntil((async () => {
    await routes;
    const cache = await caches.open(CACHE);
    await Promise.all(FICHIERS.map(async (adresse) => {
      // Page « Pas de réseau » demandée sans cookie : page de visiteur. Fichier versionné : le cache HTTP suffit ; sans
      // version : revalidé.
      const page = adresse === HORS_LIGNE;
      const r = await fetch(adresse, { credentials: page ? 'omit' : 'same-origin', cache: adresse.includes('?v=') ? 'default' : 'no-cache' });
      if (!gardable(r)) throw new Error('Fichier non gardable : ' + adresse);
      await cache.put(adresse, r);
    }));
    await self.skipWaiting();
  })());
});

self.addEventListener('activate', (e) => {
  e.waitUntil((async () => {
    const noms = await caches.keys();
    await Promise.all(noms.filter((n) => n !== CACHE).map((n) => caches.delete(n)));
    if (self.registration.navigationPreload) await self.registration.navigationPreload.enable();
    // Pas de clients.claim() : une page ouverte sans service worker le reste jusqu'à la navigation suivante (une page
    // reprise en cours de route perdrait le réemploi des images déjà chargées par le navigateur).
  })());
});

self.addEventListener('fetch', (e) => {
  const requete = e.request;
  if (requete.method !== 'GET') return;
  const url = new URL(requete.url);
  if (url.origin !== self.location.origin) return;
  if (requete.mode === 'navigate') {
    e.respondWith((async () => {
      try {
        const prechargee = await e.preloadResponse;
        if (prechargee) return prechargee;
        return await fetch(requete);
      } catch (erreur) {
        const page = await caches.match(HORS_LIGNE, { cacheName: CACHE });
        return page || Response.error();
      }
    })());
    return;
  }
  if (!FICHIERS.includes(url.pathname + url.search) || url.pathname === HORS_LIGNE) return;
  e.respondWith((async () => (await caches.match(url.pathname + url.search, { cacheName: CACHE })) || fetch(requete))());
});

const b64 = (tampon) => btoa(String.fromCharCode(...new Uint8Array(tampon))).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');

self.addEventListener('push', (e) => {
  e.waitUntil((async () => {
    let n = {};
    try {
      const entetes = { Accept: 'application/json' };
      const abonnement = await self.registration.pushManager.getSubscription();
      const auth = abonnement && abonnement.getKey ? abonnement.getKey('auth') : null;
      if (abonnement && auth) {
        entetes['X-Abonnement'] = abonnement.endpoint;
        entetes['X-Abonnement-Cle'] = b64(auth);
      }
      const r = await fetch('/notifications/dernieres/', { credentials: 'same-origin', cache: 'no-store', headers: entetes });
      if (r.ok) n = await r.json();
    } catch (erreur) {
      n = {};
    }
    const titre = typeof n.titre === 'string' && n.titre !== '' ? n.titre : 'Kinzo';
    const corps = typeof n.corps === 'string' && n.corps !== '' ? n.corps : 'Regarde ton calendrier : de nouveaux épisodes de tes séries sont peut-être sortis.';
    const lien = typeof n.lien === 'string' && LIEN.test(n.lien) ? n.lien : '/calendrier/';
    await self.registration.showNotification(titre, { body: corps, icon: ICONE, badge: BADGE, tag: 'kinzo-episodes', lang: 'fr', data: { lien } });
  })());
});

self.addEventListener('notificationclick', (e) => {
  e.notification.close();
  const chemin = e.notification.data && typeof e.notification.data.lien === 'string' && LIEN.test(e.notification.data.lien) ? e.notification.data.lien : '/calendrier/';
  const adresse = new URL(chemin, self.location.origin).href;
  e.waitUntil((async () => {
    const fenetres = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
    const meme = fenetres.find((f) => f.url === adresse);
    if (meme) return meme.focus();
    const autre = fenetres.find((f) => typeof f.navigate === 'function');
    if (autre) {
      try {
        const ouverte = await autre.navigate(adresse);
        if (ouverte) return ouverte.focus();
      } catch (erreur) { /* fenêtre hors de la portée : nouvelle fenêtre */ }
    }
    return self.clients.openWindow(adresse);
  })());
});
