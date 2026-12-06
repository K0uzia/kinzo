/* SPDX-License-Identifier: GPL-3.0-or-later */
/* Kinzo, toutes les pages : en-tête collant, fenêtres de recherche et du compte (dialog natif, showModal).
   Fenêtres reprises de la brique composants/dialogue de la boîte à outils (ouverture, retour du focus, fermeture au fond)
   et de la recherche serveur de composants/palette-commandes (2 caractères, délai court, requête précédente annulée).
   Sans JavaScript : en-tête à fond plein, loupe et « Se connecter » en liens vers les vraies pages. */
(() => {
  'use strict';
  const racine = document.documentElement;
  if (racine.dataset.siteInit !== undefined) return;
  racine.dataset.siteInit = '';
  const modifie = (e) => e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey;

  /* ------------------------------------------------------------ en-tête */
  const entete = document.querySelector('[data-entete]');
  const defile = document.querySelector('.defile');
  if (entete) {
    // Hauteur réelle (texte agrandi, ligne repliée) : scroll-padding-top et décalage du haut de page la suivent.
    const mesurer = () => racine.style.setProperty('--entete-h', entete.offsetHeight + 'px');
    mesurer();
    if (window.ResizeObserver) new ResizeObserver(mesurer).observe(entete);
    // Page à haut plein cadre : en-tête transparent posé sur l'image tant qu'on n'a pas défilé (fenêtre ou .defile,
    // la zone qui défile sur téléphone pour un compte), plein dès qu'on défile.
    if (document.body.classList.contains('avec-heros')) {
      let image = 0;
      const suivre = () => {
        cancelAnimationFrame(image);
        image = requestAnimationFrame(() => {
          const y = Math.max(window.scrollY, defile ? defile.scrollTop : 0);
          entete.toggleAttribute('data-transparent', y < 8);
        });
      };
      document.addEventListener('scroll', suivre, { capture: true, passive: true });
      suivre();
    }
  }

  /* ------------------------------------------------------------ images à l'approche */
  // template[data-approche] (Affiches::differee) : l'image est posée quand son cadre approche de l'écran (ou de la zone
  // visible d'une rangée qui défile), jamais au chargement de la page.
  const differees = new Map();
  document.querySelectorAll('template[data-approche]').forEach((t) => { if (t.parentElement) differees.set(t.parentElement, t); });
  const poser = (cadre) => { const t = differees.get(cadre); differees.delete(cadre); if (t && t.isConnected) t.replaceWith(t.content.cloneNode(true)); };
  if (differees.size && 'IntersectionObserver' in window) {
    const io = new IntersectionObserver((entrees) => entrees.forEach((e) => { if (e.isIntersecting) { io.unobserve(e.target); poser(e.target); } }), { rootMargin: '200px' });
    differees.forEach((t, cadre) => io.observe(cadre));
  } else {
    [...differees.keys()].forEach(poser);
  }

  /* ------------------------------------------------------------ fenêtres */
  const declencheurs = new WeakMap();
  const ouvrir = (fenetre, origine) => {
    if (!fenetre || typeof fenetre.showModal !== 'function') return false;
    if (!fenetre.open) {
      declencheurs.set(fenetre, origine);
      fenetre.showModal();
    }
    return true;
  };
  document.querySelectorAll('dialog.fenetre').forEach((fenetre) => {
    fenetre.addEventListener('close', () => {
      const origine = declencheurs.get(fenetre);
      declencheurs.delete(fenetre);
      // Retour du focus au déclencheur (natif dans les navigateurs récents, assuré ici pour les autres).
      if (origine && origine.isConnected) origine.focus();
    });
    // Piège du focus : le reste de la page est inerte (showModal) ; Tab boucle aussi dans la fenêtre au lieu de partir
    // vers la barre du navigateur.
    fenetre.addEventListener('keydown', (e) => {
      if (e.key !== 'Tab') return;
      const focalisables = [...fenetre.querySelectorAll('a[href], button, input:not([type="hidden"]), select, textarea, [tabindex]:not([tabindex="-1"])')]
        .filter((el) => !el.disabled && el.tabIndex >= 0 && el.getClientRects().length > 0);
      if (focalisables.length === 0) return;
      const premier = focalisables[0];
      const dernier = focalisables[focalisables.length - 1];
      if (e.shiftKey && document.activeElement === premier) { e.preventDefault(); dernier.focus(); }
      else if (!e.shiftKey && document.activeElement === dernier) { e.preventDefault(); premier.focus(); }
    });
    // Clic ou toucher sur le fond (hors du cadre, appui commencé sur le fond aussi) : ferme la recherche, et la fenêtre
    // du compte tant que rien n'y est saisi ; une saisie en cours n'est jamais perdue ainsi (croix et Échap restent).
    // Croix « Fermer » : ferme la fenêtre, le focus revient au déclencheur par l'événement close.
    const surFond = (e) => {
      if (e.target !== fenetre) return false;
      const r = fenetre.getBoundingClientRect();
      return e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom;
    };
    const saisie = () => [...fenetre.querySelectorAll('input:not([type="hidden"]), textarea, select')]
      .some((c) => (c.type === 'checkbox' || c.type === 'radio' ? c.checked !== c.defaultChecked : c.value !== c.defaultValue));
    let appuiFond = false;
    fenetre.addEventListener('pointerdown', (e) => { appuiFond = surFond(e); });
    fenetre.addEventListener('click', (e) => {
      if (e.target instanceof Element && e.target.closest('[data-fenetre-fermer]')) { fenetre.close(); return; }
      if (!appuiFond || !surFond(e)) return;
      appuiFond = false;
      if (fenetre.hasAttribute('data-recherche-fenetre') || !saisie()) fenetre.close();
    });
  });

  /* ------------------------------------------------------------ recherche */
  const fr = document.querySelector('[data-recherche-fenetre]');
  if (fr) {
    const champ = fr.querySelector('[data-recherche-champ]');
    const liste = fr.querySelector('[data-recherche-liste]');
    const etat = fr.querySelector('[data-recherche-etat]');
    const tout = fr.querySelector('[data-recherche-tout]');
    const modele = fr.querySelector('template[data-recherche-modele]');
    const MAX = 8;
    let delai = 0;
    let requete = null;
    let derniere = '';

    const dire = (texte) => { etat.textContent = texte; };
    const vider = () => { liste.replaceChildren(); liste.hidden = true; };
    const afficher = (donnees, texte) => {
      const resultats = Array.isArray(donnees.resultats) ? donnees.resultats.slice(0, MAX) : [];
      vider();
      resultats.forEach((r) => {
        const li = modele.content.firstElementChild.cloneNode(true);
        const a = li.querySelector('a');
        // Lien local seulement : jamais une adresse d'un autre site, jamais javascript:.
        a.href = typeof r.lien === 'string' && /^\/(film|serie|anime)\/\d+\/$/.test(r.lien) ? r.lien : '/recherche/';
        const nom = li.querySelector('.fenetre-recherche__titre');
        nom.textContent = r.titre || '';
        if (typeof r.langueTitre === 'string' && /^[a-z]{2,3}$/.test(r.langueTitre)) nom.lang = r.langueTitre;
        li.querySelector('.fenetre-recherche__meta').textContent = [r.typeLibelle, r.annee, r.etat].filter(Boolean).join(' · ');
        const img = li.querySelector('img');
        if (r.affiche && typeof r.affiche.src === 'string' && r.affiche.src.startsWith('/images/')) {
          img.src = r.affiche.src;
          if (r.affiche.srcset) { img.srcset = r.affiche.srcset; img.sizes = '3rem'; }
          img.hidden = false;
        } else {
          img.remove();
        }
        liste.append(li);
      });
      liste.hidden = resultats.length === 0;
      const total = Number(donnees.total) || resultats.length;
      if (resultats.length === 0) dire('Rien trouvé pour « ' + texte + ' ». Vérifie l\'orthographe ou essaie le titre original.');
      else dire(total > resultats.length ? resultats.length + ' titres sur ' + total + '. Flèche bas pour les parcourir, Entrée pour tout voir.' : (resultats.length > 1 ? resultats.length + ' titres. Flèche bas pour les parcourir.' : '1 titre. Flèche bas pour l\'atteindre.'));
    };
    const chercher = () => {
      const texte = champ.value.trim();
      tout.href = texte.length > 0 ? '/recherche/?q=' + encodeURIComponent(texte) : '/recherche/';
      if (texte === derniere) return;
      derniere = texte;
      if (requete) requete.abort();
      if (texte.length < 2) {
        vider();
        dire('Tape au moins 2 lettres.');
        return;
      }
      requete = new AbortController();
      const signal = requete.signal;
      fr.setAttribute('aria-busy', 'true');
      fetch('/recherche/resultats.json?q=' + encodeURIComponent(texte), { headers: { Accept: 'application/json' }, credentials: 'same-origin', signal })
        .then((r) => {
          if (r.status === 429) throw new Error('debit');
          if (!r.ok) throw new Error('serveur');
          return r.json();
        })
        .then((donnees) => { if (!signal.aborted) afficher(donnees, texte); })
        .catch((err) => {
          if (signal.aborted) return;
          vider();
          dire(err.message === 'debit' ? 'Beaucoup de recherches d\'un coup : attends une minute.' : 'La recherche passe par TMDB, qui ne répond pas pour le moment. Réessaie dans une minute.');
          derniere = '';
        })
        .finally(() => { if (!signal.aborted) fr.removeAttribute('aria-busy'); });
    };
    champ.addEventListener('input', () => {
      clearTimeout(delai);
      delai = setTimeout(chercher, 220);
    });
    // Clavier : Échap ferme du premier coup (un champ de recherche le prendrait d'abord pour s'effacer) ;
    // flèches entre le champ et les liens de résultats.
    fr.addEventListener('keydown', (e) => {
      if (e.key === 'Escape') {
        e.preventDefault();
        fr.close();
        return;
      }
      if (e.key !== 'ArrowDown' && e.key !== 'ArrowUp') return;
      const liens = [...liste.querySelectorAll('a')];
      if (liste.hidden || liens.length === 0) return;
      const i = liens.indexOf(document.activeElement);
      if (document.activeElement !== champ && i < 0) return;
      e.preventDefault();
      if (e.key === 'ArrowDown') (i < 0 ? liens[0] : liens[Math.min(i + 1, liens.length - 1)]).focus();
      else if (i <= 0) champ.focus();
      else liens[i - 1].focus();
    });
    document.addEventListener('click', (e) => {
      const loupe = e.target.closest && e.target.closest('[data-recherche-ouvrir]');
      if (!loupe || modifie(e)) return;
      if (ouvrir(fr, loupe)) {
        e.preventDefault();
        champ.focus();
        champ.select();
      }
    });
  }

  /* ------------------------------------------------------------ compte */
  const fc = document.querySelector('[data-compte-fenetre]');
  if (fc) {
    const vues = [...fc.querySelectorAll('[data-compte-vue]')];
    const parPage = new Map(vues.map((v) => [v.dataset.page, v]));
    const montrer = (vue, focaliser) => {
      vues.forEach((v) => { v.hidden = v !== vue; });
      fc.setAttribute('aria-labelledby', vue.getAttribute('aria-labelledby'));
      if (focaliser) {
        const premier = vue.querySelector('input:not([type="hidden"]):not([tabindex="-1"])');
        if (premier) premier.focus();
      }
    };
    // Tout lien vers la connexion, la création de compte ou le mot de passe oublié : la fenêtre, sur la bonne vue.
    document.addEventListener('click', (e) => {
      const lien = e.target.closest && e.target.closest('a[href]');
      if (!lien || modifie(e)) return;
      let adresse;
      try { adresse = new URL(lien.href, location.href); } catch (err) { return; }
      if (adresse.origin !== location.origin || !parPage.has(adresse.pathname)) return;
      e.preventDefault();
      const dejaOuverte = fc.open;
      if (!dejaOuverte) ouvrir(fc, lien);
      montrer(parPage.get(adresse.pathname), true);
    });
  }
})();
