/* SPDX-License-Identifier: GPL-3.0-or-later */
/* Galerie plein écran des images du bas d'une fiche (décision du 2026-12-08), module demandé par fiche.js au premier clic
   sur une image (la page ne le charge pas) ; sa feuille (galerie.css) arrive avec lui. Fenêtre native (dialog, showModal :
   le reste de la page est inerte), image en grand (srcset des grands formats, fabriqués à la demande par le serveur),
   compteur annoncé, flèches à l'écran et au clavier, glisser au doigt, Échap et fond pour fermer, focus rendu à l'image
   cliquée. Aucun bouton de téléchargement (images des ayants droit, reçues de TMDB pour l'affichage).
   Sans JavaScript, ou si ce module ne charge pas : le lien ouvre l'image seule. */

const NS = 'http://www.w3.org/2000/svg';
// Formats du serveur (App\Oeuvres\Affiches::FORMATS), largeur en pixels, du plus petit au plus grand. L'adresse d'une
// image change seulement par son format : /images/image/<id>/<format>.webp?v=<empreinte de l'image>.
const FORMATS = {
  fond: [['f780', 780], ['f1280', 1280], ['f1920', 1920], ['f2560', 2560]],
  affiche: [['a500', 500], ['a780', 780], ['a1280', 1280]],
};
// Place laissée autour de l'image : barre du haut et flèches (galerie.css).
const SIZES = { fond: 'min(100vw, (100dvh - 8rem) * 16 / 9)', affiche: 'min(100vw, (100dvh - 8rem) * 2 / 3)' };

let fen = null;
let etat = null;

function icone(trace) {
  const svg = document.createElementNS(NS, 'svg');
  const p = document.createElementNS(NS, 'path');
  svg.setAttribute('class', 'ico');
  svg.setAttribute('viewBox', '0 0 24 24');
  svg.setAttribute('aria-hidden', 'true');
  svg.setAttribute('focusable', 'false');
  svg.setAttribute('width', '1.25em');
  svg.setAttribute('height', '1.25em');
  // Même tracé que templates/partials/icone.php.
  [['d', trace], ['fill', 'none'], ['stroke', 'currentColor'], ['stroke-width', '2.2'], ['stroke-linecap', 'round'], ['stroke-linejoin', 'round']]
    .forEach(([n, v]) => p.setAttribute(n, v));
  svg.append(p);
  return svg;
}

function bouton(classe, nom, trace) {
  const b = document.createElement('button');
  b.type = 'button';
  b.className = 'icone-bouton galerie__bouton ' + classe;
  b.setAttribute('aria-label', nom);
  b.append(icone(trace));
  return b;
}

/** Images de la rangée : adresse, sorte (fond ou affiche), nom lu par le lecteur d'écran, vignette déjà chargée. */
function images(liste) {
  return [...liste.querySelectorAll('li > a[href]')].map((a) => {
    const sorte = a.parentElement.classList.contains('rangee__affiche') ? 'affiche' : 'fond';
    const sr = a.querySelector('.sr');
    const vignette = a.querySelector('img');
    return {
      lien: a,
      href: a.getAttribute('href'),
      sorte,
      nom: sr ? sr.textContent.replace(/, en grand$/, '').trim() : '',
      apercu: vignette && vignette.complete && vignette.naturalWidth > 0 ? vignette.currentSrc : '',
    };
  });
}

function sources(im) {
  const m = /^(\/images\/image\/\d+\/)([af]\d+)(\.webp(?:\?v=[0-9a-f]+)?)$/.exec(im.href);
  if (!m) return null;
  return FORMATS[im.sorte].map(([f, l]) => `${m[1]}${f}${m[3]} ${l}w`).join(', ');
}

function construire() {
  fen = document.createElement('dialog');
  fen.className = 'galerie';
  fen.setAttribute('aria-labelledby', 'galerie-titre');
  const haut = document.createElement('div');
  haut.className = 'galerie__haut';
  const titre = document.createElement('h2');
  titre.className = 'galerie__titre';
  titre.id = 'galerie-titre';
  const compte = document.createElement('p');
  compte.className = 'galerie__compte';
  compte.setAttribute('aria-hidden', 'true');
  const fermer = bouton('galerie__fermer', 'Fermer la galerie', 'M6 6 L18 18 M18 6 L6 18');
  haut.append(titre, fermer);
  const scene = document.createElement('div');
  scene.className = 'galerie__scene';
  const apercu = document.createElement('img');
  apercu.className = 'galerie__apercu';
  apercu.alt = '';
  apercu.setAttribute('aria-hidden', 'true');
  const image = document.createElement('img');
  image.className = 'galerie__image';
  image.decoding = 'async';
  scene.append(apercu, image);
  const prec = bouton('galerie__prec', 'Image précédente', 'M15 6 L9 12 L15 18');
  const suiv = bouton('galerie__suiv', 'Image suivante', 'M9 6 L15 12 L9 18');
  const bas = document.createElement('div');
  bas.className = 'galerie__bas';
  bas.append(prec, compte, suiv);
  const annonce = document.createElement('p');
  annonce.className = 'sr galerie__annonce';
  annonce.setAttribute('aria-live', 'polite');
  fen.append(haut, scene, bas, annonce);
  document.body.append(fen);

  fermer.addEventListener('click', () => fen.close());
  prec.addEventListener('click', () => aller(-1));
  suiv.addEventListener('click', () => aller(1));
  image.addEventListener('load', () => fen.removeAttribute('data-charge'));
  image.addEventListener('error', () => fen.removeAttribute('data-charge'));
  fen.addEventListener('keydown', (e) => {
    if (e.key === 'ArrowRight' || e.key === 'ArrowLeft') { e.preventDefault(); aller(e.key === 'ArrowRight' ? 1 : -1); }
    else if (e.key === 'Home' || e.key === 'End') { e.preventDefault(); montrer(e.key === 'Home' ? 0 : etat.images.length - 1); }
  });
  // Clic sur le fond (hors de l'image et des boutons) : ferme, comme les autres fenêtres du site.
  fen.addEventListener('click', (e) => { if (e.target === fen || e.target === scene) fen.close(); });
  fen.addEventListener('close', () => {
    const retour = etat && etat.images[etat.i] ? etat.images[etat.i].lien : null;
    if (retour && retour.isConnected) {
      retour.focus({ preventScroll: true });
      retour.scrollIntoView({ block: 'nearest', inline: 'nearest' });
    }
  });

  // Glisser au doigt : l'image suit le doigt, au-delà de 15 % de la largeur (ou d'un geste vif) elle change.
  let depart = null;
  scene.addEventListener('pointerdown', (e) => {
    if (e.pointerType === 'mouse' || !e.isPrimary) return;
    depart = { x: e.clientX, y: e.clientY, t: performance.now() };
    scene.setPointerCapture(e.pointerId);
  });
  scene.addEventListener('pointermove', (e) => {
    if (!depart) return;
    scene.style.setProperty('--glisse', `${e.clientX - depart.x}px`);
  });
  const finir = (e) => {
    if (!depart) return;
    const dx = e.clientX - depart.x;
    const dy = e.clientY - depart.y;
    const vif = Math.abs(dx) > 40 && performance.now() - depart.t < 250;
    depart = null;
    scene.style.removeProperty('--glisse');
    if (Math.abs(dx) > Math.abs(dy) && (Math.abs(dx) > scene.clientWidth * 0.15 || vif)) aller(dx < 0 ? 1 : -1);
  };
  scene.addEventListener('pointerup', finir);
  scene.addEventListener('pointercancel', () => { depart = null; scene.style.removeProperty('--glisse'); });
}

function montrer(i) {
  const n = etat.images.length;
  etat.i = (i + n) % n;
  const im = etat.images[etat.i];
  const image = fen.querySelector('.galerie__image');
  const apercu = fen.querySelector('.galerie__apercu');
  fen.dataset.sorte = im.sorte;
  fen.setAttribute('data-charge', '');
  apercu.hidden = !im.apercu;
  if (im.apercu) apercu.src = im.apercu;
  const srcset = sources(im);
  image.removeAttribute('srcset');
  image.sizes = SIZES[im.sorte];
  if (srcset) image.srcset = srcset;
  image.src = im.href;
  image.alt = im.nom;
  if (image.complete && image.naturalWidth > 0) fen.removeAttribute('data-charge');
  fen.querySelector('.galerie__compte').textContent = `${etat.i + 1} / ${n}`;
  fen.querySelector('.galerie__annonce').textContent = `Image ${etat.i + 1} sur ${n}`;
  fen.querySelectorAll('.galerie__prec, .galerie__suiv').forEach((b) => { b.hidden = n < 2; });
  // Voisine suivante demandée d'avance (même taille), pour un passage sans attente.
  const voisine = etat.images[(etat.i + 1) % n];
  if (n > 1 && sources(voisine)) {
    const avance = new Image();
    avance.sizes = SIZES[voisine.sorte];
    avance.srcset = sources(voisine);
  }
}

function aller(sens) {
  if (!etat || etat.images.length < 2) return;
  montrer(etat.i + sens);
}

let feuille = null;
/** Feuille de la galerie (data-galerie-style de la rangée), posée une fois ; promesse rejetée si elle ne charge pas. */
function style(liste) {
  feuille = feuille || new Promise((ok, ko) => {
    const l = document.createElement('link');
    l.rel = 'stylesheet';
    l.href = liste.dataset.galerieStyle;
    l.onload = ok;
    l.onerror = () => { feuille = null; l.remove(); ko(new Error('galerie.css')); };
    document.head.append(l);
  });
  return feuille;
}

/**
 * Ouvre la galerie de la rangée [data-galerie] du lien cliqué, sur son image. Promesse : false si la galerie ne peut pas
 * s'ouvrir (le lien ouvre alors l'image seule).
 */
export async function ouvrir(lien) {
  const liste = lien.closest('[data-galerie]');
  if (!liste || typeof HTMLDialogElement !== 'function' || !('showModal' in HTMLDialogElement.prototype)) return false;
  await style(liste);
  if (!fen) construire();
  const liste2 = images(liste);
  const i = liste2.findIndex((im) => im.lien === lien);
  if (i < 0 || fen.open) return i >= 0;
  etat = { images: liste2, i };
  const section = liste.closest('section');
  const h2 = section ? section.querySelector('h2') : null;
  const h1 = document.querySelector('main h1');
  // Titre d'une fiche : sa copie en casse normale (une.php) plutôt que le texte affiché en double.
  const nomH1 = h1 ? (h1.querySelector(':scope > .sr') || h1).textContent.replace(/\s+/g, ' ').trim() : '';
  fen.querySelector('.galerie__titre').textContent = `${h2 ? h2.textContent.trim() : 'Images'}${nomH1 ? ' de ' + nomH1 : ''}`;
  montrer(i);
  fen.showModal();
  fen.querySelector('.galerie__fermer').focus();
  return true;
}
