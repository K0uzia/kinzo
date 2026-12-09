/* SPDX-License-Identifier: GPL-3.0-or-later */
/* Choix d'une saison sur la fiche d'une série ou d'un anime ([data-fiche-saisons], serie.php), module demandé par
   fiche.js au premier choix (la page ne le charge pas). La fiche reste ouverte : la fiche de la saison demandée
   (?saison=n) est relue au serveur et seule sa zone des épisodes remplace l'actuelle (pastilles, progression, épisodes,
   « Tout cocher »). Pastille gardée à sa place à l'écran et focalisée, annonce « Saison 2, 10 épisodes » ; affiche de
   la saison en haut de fiche en portrait (TMDB n'a pas d'image de saison en paysage), en fondu court. Aucun calcul ici :
   tout vient de la page rendue par le serveur. Échec ou autre page : false, fiche.js suit le lien (page de la saison).
   Page d'une saison ([data-page-saison]) : changer(), autre saison ou autre page d'épisodes sans recharger. */

const ZONE = '[data-fiche-saisons]';
let tour = 0;

const doux = () => !matchMedia('(prefers-reduced-motion: reduce)').matches;
const visible = (el) => (el && el.getClientRects().length && (el.matches('summary') || !el.closest('details:not([open])')) ? el : null);
// Hauteur à l'écran, mesurée sur la ligne de la pastille (le survol déplace la pastille elle-même).
const hautDe = (el) => (el.closest('li') || el).getBoundingClientRect().top;
// Pastille de la saison montrée, ou le sélecteur replié qui la contient (au-delà de 7 saisons).
const repereDe = (zone) => visible(zone.querySelector('a[data-saison][aria-current]')) || visible(zone.querySelector('.saisons-repli summary'));

/** Conteneur qui défile autour de l'élément (la page, ou .defile sur téléphone). */
function defileur(el) {
  for (let p = el.parentElement; p && p !== document.body; p = p.parentElement) {
    const o = getComputedStyle(p).overflowY;
    if ((o === 'auto' || o === 'scroll') && p.scrollHeight > p.clientHeight) return p;
  }
  return document.scrollingElement || document.documentElement;
}

/** Source portrait du haut de fiche reprise de la page relue (affiche de la saison, ou de l'œuvre), en fondu court. */
function heros(doc) {
  const avant = document.querySelector('.fiche-heros__image source[media]');
  const apres = doc.querySelector('.fiche-heros__image source[media]');
  if (!avant || !apres || avant.getAttribute('srcset') === apres.getAttribute('srcset')) return;
  const img = avant.parentElement.querySelector('img');
  const poser = () => {
    avant.setAttribute('sizes', apres.getAttribute('sizes') || '100vw');
    avant.setAttribute('srcset', apres.getAttribute('srcset') || '');
  };
  if (!img || !img.animate || !doux() || !matchMedia('(orientation: portrait)').matches) {
    poser();
    return;
  }
  const sortie = img.animate([{ opacity: 1 }, { opacity: 0 }], { duration: 150, fill: 'forwards' });
  sortie.finished.then(() => {
    const entrer = () => {
      sortie.cancel();
      img.animate([{ opacity: 0 }, { opacity: 1 }], { duration: 200 });
    };
    img.addEventListener('load', entrer, { once: true });
    img.addEventListener('error', entrer, { once: true });
    poser();
  }, poser);
}

/**
 * Montre la saison n (null : celle que la fiche ouvre d'elle-même, adresse sans ?saison). lien : pastille utilisée
 * (null au retour arrière) ; historique : nouvelle entrée d'historique. true si la zone est remplacée (ou si un choix plus
 * récent s'en charge), false sinon.
 */
export async function montrer(n, lien, historique) {
  const zone = document.querySelector(ZONE);
  if (!zone) return false;
  const t = ++tour;
  const adresse = new URL(location.href);
  if (n === null) adresse.searchParams.delete('saison');
  else adresse.searchParams.set('saison', n);
  adresse.hash = '';
  // Pastille dans le sélecteur replié : la zone relue l'a refermé, son résumé garde sa place.
  const avant = (lien && lien.closest('details')?.querySelector('summary')) || visible(lien) || repereDe(zone);
  const haut = avant ? hautDe(avant) : null;
  const focus = lien !== null || zone.contains(document.activeElement);
  zone.setAttribute('aria-busy', 'true');
  let doc = null;
  try {
    const r = await fetch(adresse, { credentials: 'same-origin', headers: { Accept: 'text/html' } });
    if (r.ok && new URL(r.url).pathname === location.pathname) {
      // Exception à la règle sur l'analyse de HTML (web-code) : page du même site, rendue par le serveur, analysée sans
      // exécuter de script ; seule sa zone des épisodes est reprise (scripts retirés). lint-ok : page du même site.
      doc = new DOMParser().parseFromString(await r.text(), 'text/html');
    }
  } catch (erreur) {
    doc = null;
  }
  if (t !== tour) return true;
  const neuve = doc && doc.querySelector(ZONE);
  if (!neuve) {
    zone.removeAttribute('aria-busy');
    return false;
  }
  const copie = document.importNode(neuve, true);
  // Zone relue : les entrées de la page ne rejouent pas (site.css, comme zones.js).
  copie.setAttribute('data-relue', '');
  copie.querySelectorAll('script').forEach((s) => s.remove());
  zone.replaceWith(copie);
  if (historique) history.pushState({ ...(history.state || {}), saison: n }, '', adresse);
  const apres = repereDe(copie);
  if (apres && haut !== null) {
    const ecart = hautDe(apres) - haut;
    const boite = defileur(apres);
    if (Math.abs(ecart) >= 0.5) boite.scrollTo({ top: Math.round(boite.scrollTop + ecart), behavior: 'instant' });
  }
  if (apres && focus) apres.focus({ preventScroll: true });
  heros(doc);
  const annonce = document.querySelector('[data-suivi-annonce]');
  if (annonce) {
    annonce.textContent = '';
    setTimeout(() => { annonce.textContent = copie.dataset.ficheSaisons || ''; }, 50);
  }
  return true;
}

/**
 * Page d'une saison ([data-page-saison], saison.php) : une autre saison (pastille) ou une autre page d'épisodes, relue
 * au serveur sans recharger. Le contenu de la page (haut, épisodes, avis, saisons voisines) est remplacé dans une
 * enveloppe relue (data-relue : les entrées des hauts de page ne rejouent pas ; image du haut déjà chargée reprise), le
 * titre de l'onglet et l'adresse suivent. Pastille : gardée à sa place à l'écran et focalisée ; page d'épisodes : haut
 * de la liste amené sous l'en-tête, focus sur son titre. Annonce « Saison 2, épisodes 25 à 48 sur 61 ». lien : celui
 * utilisé (null au retour arrière) ; historique : nouvelle entrée. true si remplacé (ou si un choix plus récent s'en
 * charge), false sinon (fiche.js suit alors le lien).
 */
export async function changer(href, lien, historique) {
  const main = document.querySelector('main');
  const zone = document.querySelector('[data-page-saison]');
  if (!main || !zone) return false;
  const t = ++tour;
  const adresse = new URL(href, location.href);
  adresse.hash = '';
  const pagination = !!(lien && lien.closest('.episodes-pages'));
  const avant = pagination ? null : ((lien && lien.closest('details')?.querySelector('summary')) || visible(lien) || repereDe(zone));
  const haut = avant ? hautDe(avant) : null;
  const focus = lien !== null || zone.contains(document.activeElement);
  zone.setAttribute('aria-busy', 'true');
  let doc = null;
  try {
    const r = await fetch(adresse, { credentials: 'same-origin', headers: { Accept: 'text/html' } });
    if (r.ok && new URL(r.url).pathname === adresse.pathname) {
      // Exception à la règle sur l'analyse de HTML (web-code) : page du même site, rendue par le serveur, analysée sans
      // exécuter de script ; son contenu principal est repris (scripts retirés). lint-ok : page du même site.
      doc = new DOMParser().parseFromString(await r.text(), 'text/html');
    }
  } catch (erreur) {
    doc = null;
  }
  if (t !== tour) return true;
  const neuf = doc && doc.querySelector('main');
  if (!neuf || !neuf.querySelector('[data-page-saison]')) {
    zone.removeAttribute('aria-busy');
    return false;
  }
  const enveloppe = document.createElement('div');
  enveloppe.className = 'page-relue';
  enveloppe.setAttribute('data-relue', '');
  enveloppe.append(...[...neuf.childNodes].filter((n) => !(n instanceof Element && n.matches('[data-suivi-annonce]'))).map((n) => document.importNode(n, true)));
  enveloppe.querySelectorAll('script:not([type="application/ld+json"])').forEach((s) => s.remove());
  enveloppe.querySelectorAll('[autofocus]').forEach((el) => el.removeAttribute('autofocus'));
  // Images déjà chargées (fond et affiche de la série) reprises telles quelles : ni nouvelle demande ni fondu.
  const images = new Map([...main.querySelectorAll('img[src]')].map((i) => [i.getAttribute('src'), i]));
  enveloppe.querySelectorAll('img[src]').forEach((i) => {
    const ancienne = images.get(i.getAttribute('src'));
    if (!ancienne) return;
    images.delete(i.getAttribute('src'));
    const cadre = i.parentElement.tagName === 'PICTURE' && ancienne.parentElement.tagName === 'PICTURE';
    (cadre ? i.parentElement : i).replaceWith(cadre ? ancienne.parentElement : ancienne);
  });
  const annonce = main.querySelector(':scope > [data-suivi-annonce]');
  [...main.childNodes].forEach((n) => { if (n !== annonce) n.remove(); });
  main.insertBefore(enveloppe, annonce || null);
  document.title = doc.title;
  if (historique) history.pushState({ ...(history.state || {}), pageSaison: adresse.href }, '', adresse.href);
  const nouvelle = enveloppe.querySelector('[data-page-saison]');
  const boite = defileur(nouvelle);
  if (pagination) {
    // Autre page d'épisodes : le haut de la liste sous l'en-tête (scroll-padding-top du site), focus sur son titre.
    const titre = nouvelle.querySelector('.fiche-tete') || nouvelle;
    const entete = document.querySelector('[data-entete]');
    const ecart = titre.getBoundingClientRect().top - (entete ? entete.getBoundingClientRect().bottom : 0) - 16;
    if (Math.abs(ecart) >= 0.5) boite.scrollTo({ top: Math.round(boite.scrollTop + ecart), behavior: 'instant' });
    const h2 = nouvelle.querySelector('h2');
    if (h2) {
      h2.tabIndex = -1;
      h2.focus({ preventScroll: true });
    }
  } else {
    const apres = repereDe(nouvelle);
    if (apres && haut !== null) {
      const ecart = hautDe(apres) - haut;
      if (Math.abs(ecart) >= 0.5) boite.scrollTo({ top: Math.round(boite.scrollTop + ecart), behavior: 'instant' });
    }
    if (apres && focus) apres.focus({ preventScroll: true });
  }
  const region = document.querySelector('[data-suivi-annonce]');
  if (region) {
    region.textContent = '';
    setTimeout(() => { region.textContent = nouvelle.dataset.pageSaison || ''; }, 50);
  }
  return true;
}
