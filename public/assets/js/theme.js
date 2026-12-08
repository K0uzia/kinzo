/* SPDX-License-Identifier: GPL-3.0-or-later */
/* Thème : sombre par défaut. Le choix du thème clair reste dans ce navigateur (préférence légère, aucun cookie).
   Chargé dans le head sans defer, pour poser le thème avant le premier affichage.
   Deux commandes, même état : le bouton de l'en-tête (aria-pressed) et le choix « Thème » des Réglages (F36, radios
   [data-theme-choix]) ; sans JavaScript, ni l'un ni l'autre n'apparaît.
   Aussi, parce qu'il faut les poser avant le premier affichage : images qui arrivent et transitions entre pages. */
(function () {
  var racine = document.documentElement;
  var CLE = 'kinzo-theme';
  try {
    if (localStorage.getItem(CLE) === 'light') racine.setAttribute('data-theme', 'light');
  } catch (e) { /* stockage indisponible : thème sombre */ }
  /* JavaScript présent, posé avant le premier affichage : l'en-tête d'un haut plein cadre est transparent dès la première
     image (site.css), au lieu de passer de plein à transparent quand site.js arrive. */
  racine.classList.add('js');
  /* Page rendue d'avance (règles de préchargement) : ses animations attendent qu'elle soit montrée (site.css). */
  if (document.prerendering) {
    racine.setAttribute('data-prerendu', '');
    document.addEventListener('prerenderingchange', function () { racine.removeAttribute('data-prerendu'); }, { once: true });
  }

  document.addEventListener('DOMContentLoaded', function () {
    if (racine.dataset.themePret) return;
    racine.dataset.themePret = '1';
    var bouton = document.querySelector('[data-theme-bascule]');
    var choix = document.querySelector('[data-theme-choix]');
    var actuel = function () { return racine.getAttribute('data-theme') === 'light' ? 'light' : 'dark'; };
    var afficher = function () {
      var theme = actuel();
      if (bouton) bouton.setAttribute('aria-pressed', String(theme === 'light'));
      if (choix) {
        choix.querySelectorAll('input[name="theme"]').forEach(function (radio) { radio.checked = radio.value === theme; });
      }
    };
    var poser = function (theme) {
      racine.setAttribute('data-theme', theme === 'light' ? 'light' : 'dark');
      try { localStorage.setItem(CLE, theme === 'light' ? 'light' : 'dark'); } catch (e) { /* choix gardé pour cette page seulement */ }
      afficher();
    };
    afficher();
    if (bouton) {
      bouton.hidden = false;
      bouton.addEventListener('click', function () { poser(actuel() === 'light' ? 'dark' : 'light'); });
    }
    if (choix) {
      choix.hidden = false;
      choix.addEventListener('change', function (e) {
        if (e.target instanceof HTMLInputElement && e.target.name === 'theme') poser(e.target.value);
      });
    }
  });

  /* Images qui arrivent : transparentes jusqu'à leur chargement, puis fondu (site.css). Écoute posée avant la
     première image ; erreur : le fond du cadre reste. Sans JavaScript : rien de masqué.
     Fondu réservé aux images qui arrivent vraiment après l'affichage : la classe js-images n'est posée que 150 ms après
     la lecture de la page ; une image venue du cache avant (mesuré : 15 à 60 ms) s'affiche tout de suite, sans fondu ni
     clignotement, et la transition entre pages la montre déjà en place. Une image dont le dessin a commencé (dimensions
     connues) n'est jamais masquée. Image ajoutée ensuite (zones, rangées à l'approche) : fondu à son arrivée. */
  var arrivee = function (e) { if (e.target instanceof HTMLImageElement) e.target.setAttribute('data-charge', ''); };
  document.addEventListener('load', arrivee, true);
  document.addEventListener('error', arrivee, true);
  document.addEventListener('DOMContentLoaded', function () {
    setTimeout(function () {
      document.querySelectorAll('img:not([data-charge])').forEach(function (img) { if (img.naturalWidth > 0) img.setAttribute('data-charge', ''); });
      racine.classList.add('js-images');
    }, 150);
  });

  /* Transitions entre pages : l'affiche cliquée devient le haut de la fiche (image, voile et titre : aucun saut à la fin),
     et inversement au retour ; le panneau de suivi passe au-dessus. Pas de transition pour une page rechargée sur
     elle-même. pagereveal s'écoute avant le premier affichage (head). */
  if (!('onpagereveal' in window) || (window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches)) return;
  var lien = null;
  var nommes = [];
  var adresse = function (u) { try { var x = new URL(u, location.href); return x.pathname + x.search; } catch (err) { return ''; } };
  var nommer = function (el, nom) {
    var r = el && el.getBoundingClientRect();
    if (!r || r.width === 0 || r.bottom < 0 || r.top > window.innerHeight) return false;
    el.style.viewTransitionName = nom || 'affiche';
    nommes.push(el);
    return true;
  };
  // Promesses rejetées quand une transition est sautée ou annulée : attrapées, jamais d'erreur en console.
  var taire = function (vt) { vt.ready.catch(effacer); vt.updateCallbackDone.catch(effacer); vt.finished.then(effacer, effacer); };
  var effacer = function () { nommes.splice(0).forEach(function (el) { el.style.viewTransitionName = ''; }); };
  // Retour arrière dans l'historique : la page monte dans l'autre sens (site.css, type « retour »).
  var arriere = function (vt, entree, depuis) {
    if (vt.types && entree && depuis && entree.index < depuis.index) vt.types.add('retour');
  };
  // Image de la fiche (voile compris, oeuvres.css) nommée seule : le texte, le fil d'Ariane et le panneau ont leur nom
  // pour passer au-dessus d'elle pendant la transition, au lieu d'être rétrécis avec elle.
  var fiche = function () {
    var oui = nommer(document.querySelector('.fiche-heros__image'));
    if (oui) {
      nommer(document.querySelector('.fiche-heros__texte'), 'fiche-texte');
      nommer(document.querySelector('.fiche-heros__scene > .ariane'), 'ariane');
      nommer(document.querySelector('.fiche-heros__panneau'), 'panneau');
    }
    return oui;
  };
  document.addEventListener('click', function (e) { lien = e.target.closest ? e.target.closest('a[href]') : null; }, true);
  window.addEventListener('pageswap', function (e) {
    effacer();
    if (!e.viewTransition) return;
    taire(e.viewTransition);
    if (!e.activation || !e.activation.entry) return;
    if (e.activation.navigationType === 'traverse') arriere(e.viewTransition, e.activation.entry, e.activation.from);
    if (lien && adresse(lien.href) === adresse(e.activation.entry.url)) nommer(lien.querySelector('img'));
    else if (e.activation.navigationType === 'traverse') fiche();
  });
  window.addEventListener('pagereveal', function (e) {
    effacer();
    // Retour dans l'historique (page relue, pas tirée du cache) : les entrées des hauts de page ne rejouent pas (site.css).
    if (window.navigation && navigation.activation && navigation.activation.navigationType === 'traverse') racine.setAttribute('data-retour', '');
    var vt = e.viewTransition;
    if (!vt) return;
    taire(vt);
    var venu = window.navigation && navigation.activation && navigation.activation.from;
    if (!venu) return;
    if (navigation.activation.navigationType === 'traverse') arriere(vt, navigation.activation.entry, venu);
    var de = adresse(venu.url);
    if (de === location.pathname + location.search) { vt.skipTransition(); return; }
    if (!fiche()) {
      // Retour vers une carte dont l'image n'est posée qu'à l'approche (rangées « À voir ensuite », Affiches::differee) :
      // elle est posée tout de suite, pour que l'image de la fiche rejoigne sa carte comme ailleurs.
      var carte = Array.prototype.find.call(document.querySelectorAll('main a[href]'), function (a) { return adresse(a.href) === de && a.querySelector('img, template[data-approche]'); });
      var plus = carte && !carte.querySelector('img') && carte.querySelector('template[data-approche]');
      if (plus) plus.replaceWith(plus.content.cloneNode(true));
      // L'image de la fiche rapetisse vers sa carte : elle reste jusqu'au bout (site.css, type « rapetisse »).
      if (carte && nommer(carte.querySelector('img')) && vt.types) vt.types.add('rapetisse');
    }
  });
})();
