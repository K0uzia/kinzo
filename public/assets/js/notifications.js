/* SPDX-License-Identifier: GPL-3.0-or-later */
/* Réglages, section « Notifications » (templates/notifications/reglage.php). L'autorisation du navigateur n'est demandée
   qu'au clic sur « Activer sur cet appareil », jamais à l'ouverture de la page. Activer : autorisation, abonnement du
   navigateur (clé publique VAPID de la page), puis envoi classique du formulaire (la page revient sur la section avec
   sa phrase). Couper : désabonnement du navigateur, puis envoi du formulaire. « Cet appareil » est reconnu dans la liste
   par l'empreinte SHA-256 de son adresse d'envoi. Un abonnement que Kinzo ne connaît plus (retiré depuis un autre
   appareil) est défait en silence ici.
   Sans JavaScript : la liste et ses boutons « Retirer » marchent, la phrase dit pourquoi on ne peut pas activer. */
(() => {
  'use strict';
  const zone = document.querySelector('[data-notif]');
  if (!zone || zone.dataset.notifInit !== undefined) return;
  zone.dataset.notifInit = '';
  const etat = zone.querySelector('[data-notif-etat]');
  const activer = zone.querySelector('form[data-notif-activer]');
  const couper = zone.querySelector('form[data-notif-couper]');
  const sansScript = document.querySelector('[data-notif-sans-script]');
  const dire = (texte) => { etat.textContent = texte; };
  const montrer = (form, oui) => { form.hidden = !oui; };
  const occupe = (form, oui) => { const b = form.querySelector('button'); if (oui) b.setAttribute('aria-busy', 'true'); else b.removeAttribute('aria-busy'); };
  zone.hidden = false;
  if (sansScript) sansScript.hidden = true;

  const ios = /iP(hone|od|ad)/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
  const installee = (window.matchMedia && matchMedia('(display-mode: standalone)').matches) || navigator.standalone === true;
  const possible = window.isSecureContext && 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
  if (!possible) {
    dire(ios && !installee
      ? 'Sur iPhone et iPad (iOS 16.4 et plus) : dans Safari, touche Partager puis « Sur l\'écran d\'accueil », ouvre Kinzo depuis son icône, et reviens ici pour activer.'
      : 'Ce navigateur ne reçoit pas les notifications de Kinzo. Essaie avec un autre navigateur récent.');
    return;
  }

  const cle = (() => {
    const t = (zone.dataset.notifCle || '').replace(/-/g, '+').replace(/_/g, '/');
    const brut = atob(t + '='.repeat((4 - (t.length % 4)) % 4));
    return Uint8Array.from(brut, (c) => c.charCodeAt(0));
  })();
  const memeCle = (abonnement) => {
    const k = abonnement.options && abonnement.options.applicationServerKey;
    if (!k) return true;
    const a = new Uint8Array(k);
    return a.length === cle.length && a.every((v, i) => v === cle[i]);
  };
  const empreinte = async (texte) => [...new Uint8Array(await crypto.subtle.digest('SHA-256', new TextEncoder().encode(texte)))]
    .map((o) => o.toString(16).padStart(2, '0')).join('');
  const enregistrement = () => navigator.serviceWorker.register('/sw.js', { scope: '/', updateViaCache: 'all' }).then(() => navigator.serviceWorker.ready);
  const refuse = 'Tu as refusé les notifications pour Kinzo dans ce navigateur : réautorise-les dans les réglages du site (icône à gauche de l\'adresse), puis reviens ici.';

  const afficher = async () => {
    let abonnement = null;
    try {
      // Sans autorisation accordée, aucun abonnement ne peut exister : rien à lire (le WebKit d'essai se figeait sur cet appel).
      const reg = Notification.permission === 'granted' ? await navigator.serviceWorker.getRegistration('/') : null;
      abonnement = reg ? await reg.pushManager.getSubscription() : null;
    } catch (e) { abonnement = null; }
    // Boutons « Se déconnecter » de la page (Réglages et menu du compte) : l'adresse d'envoi de cet appareil part avec eux
    // (abonnement retiré côté serveur). Lue ici une seule fois, jamais au clic : l'envoi du formulaire reste celui du navigateur.
    document.querySelectorAll('form[data-deconnexion]').forEach((deconnexion) => {
      if (deconnexion.elements.endpoint) deconnexion.elements.endpoint.value = abonnement ? abonnement.endpoint : '';
    });
    let connu = false;
    if (abonnement) {
      const e = await empreinte(abonnement.endpoint);
      document.querySelectorAll('[data-notif-empreinte]').forEach((li) => {
        const ici = li.dataset.notifEmpreinte === e;
        connu = connu || ici;
        const marque = li.querySelector('.notif__ici');
        if (marque) marque.hidden = !ici;
      });
      // Abonnement défait ailleurs (« Retirer » depuis un autre appareil) ou fait avec d'autres clés : défait ici aussi.
      if (!connu || !memeCle(abonnement)) {
        await abonnement.unsubscribe().catch(() => {});
        connu = false;
      }
    }
    if (connu && Notification.permission === 'granted') {
      dire('Activées sur cet appareil.');
      montrer(activer, false);
      montrer(couper, true);
      return;
    }
    montrer(couper, false);
    if (Notification.permission === 'denied') {
      dire(refuse);
      montrer(activer, false);
      return;
    }
    dire('Pas encore activées sur cet appareil.');
    montrer(activer, true);
  };

  activer.addEventListener('submit', (e) => {
    e.preventDefault();
    if (activer.dataset.envoiEnCours !== undefined) return;
    activer.dataset.envoiEnCours = '';
    occupe(activer, true);
    // Demandée tout de suite, dans le geste (Safari refuse une demande faite après une attente).
    const demande = Notification.permission === 'granted' ? Promise.resolve('granted') : Notification.requestPermission();
    const fin = (texte) => { delete activer.dataset.envoiEnCours; occupe(activer, false); if (texte) dire(texte); };
    demande.then(async (permission) => {
      if (permission !== 'granted') {
        fin(permission === 'denied' ? refuse : 'Activation annulée : rien n\'a changé.');
        if (permission === 'denied') montrer(activer, false);
        return;
      }
      const reg = await enregistrement();
      let abonnement = await reg.pushManager.getSubscription();
      if (abonnement && !memeCle(abonnement)) {
        await abonnement.unsubscribe();
        abonnement = null;
      }
      abonnement = abonnement || await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: cle });
      const json = abonnement.toJSON();
      activer.elements.endpoint.value = abonnement.endpoint;
      activer.elements.p256dh.value = (json.keys && json.keys.p256dh) || '';
      activer.elements.auth.value = (json.keys && json.keys.auth) || '';
      activer.submit();
    }).catch(() => fin('L\'activation n\'a pas abouti. Vérifie ta connexion, puis réessaie.'));
  });

  couper.addEventListener('submit', (e) => {
    e.preventDefault();
    if (couper.dataset.envoiEnCours !== undefined) return;
    couper.dataset.envoiEnCours = '';
    occupe(couper, true);
    navigator.serviceWorker.getRegistration('/')
      .then((reg) => (reg ? reg.pushManager.getSubscription() : null))
      .then(async (abonnement) => {
        if (abonnement) {
          couper.elements.endpoint.value = abonnement.endpoint;
          await abonnement.unsubscribe().catch(() => {});
        }
        couper.submit();
      })
      .catch(() => { delete couper.dataset.envoiEnCours; occupe(couper, false); dire('Impossible de couper pour le moment : réessaie.'); });
  });

  afficher();
})();
