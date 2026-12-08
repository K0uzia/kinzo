/* SPDX-License-Identifier: GPL-3.0-or-later */
/* Top 10 (F37), ordre modifiable : brique composants/liste-reordonnable de la boîte à outils, adaptée à Kinzo.
   Poignée à glisser (souris, doigt, stylet : pointer events) ou au clavier (Espace ou Entrée pour saisir, flèches,
   Début et Fin, Espace ou Entrée pour poser, Échap pour annuler) ; boutons Monter et Descendre déplacés sur place.
   Enregistrement : POST ids, liste et _csrf vers data-reord-url ; échec : ordre précédent rétabli, erreur affichée.
   Adaptations : liste du top envoyée (data-reord-liste-nom) ; message dans la page, sans délai ni bouton Fermer
   (décision du 2026-12-05 : rien ne disparaît seul), remplacé par l'action suivante ; tutoiement.
   Sans JavaScript : poignées masquées, Monter et Descendre en formulaires POST (page rechargée). */
(() => {
  'use strict';
  const SEUIL = 4;
  const reduit = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)');

  const init = (racine) => {
    racine.setAttribute('data-reord-pret', '');
    const liste = racine.querySelector('[data-reord-liste]');
    if (!liste) return;
    const annonce = racine.querySelector('[data-reord-annonce]');
    const message = racine.querySelector('[data-reord-message]');
    const champ = racine.querySelector('[data-reord-champ]');
    const items = () => [...liste.querySelectorAll(':scope > [data-reord-item]')];
    const nom = (li) => (li.querySelector('[data-reord-nom]') || li).textContent.trim();
    const rang = (li) => items().indexOf(li) + 1;
    const ordre = () => items().map((li) => li.dataset.id);
    let enregistre = ordre();

    racine.querySelectorAll('[data-reord-poignee], [data-reord-js]').forEach((b) => { b.hidden = false; });

    const annoncer = (texte) => {
      if (!annonce) return;
      annonce.textContent = '';
      setTimeout(() => { annonce.textContent = texte; }, 60);
    };

    // Message visible dans la page, gardé jusqu'à l'action suivante (aucun minuteur).
    const montrer = (texte, ton) => {
      if (!message) return;
      message.classList.toggle('top-message--erreur', ton === 'erreur');
      const t = message.querySelector('[data-reord-message-texte]');
      if (t) t.textContent = texte;
      message.hidden = false;
    };

    // Rang affiché, vedette du n° 1 (classe et tailles d'affiche, comme la page rendue par le serveur), boutons des
    // extrémités désactivés, positions et champ caché à jour.
    const synchroniser = () => {
      const lis = items();
      lis.forEach((li, i) => {
        const r = li.querySelector('[data-reord-rang]');
        if (r) r.textContent = String(i + 1);
        li.classList.toggle('top-ligne--premier', i === 0);
        const img = li.querySelector('.top-ligne__affiche img[sizes]');
        const tailles = i === 0 ? liste.dataset.topTaillesPremier : liste.dataset.topTailles;
        if (img && tailles && img.getAttribute('sizes') !== tailles) img.setAttribute('sizes', tailles);
        const haut = li.querySelector('[data-reord-sens="haut"]');
        const bas = li.querySelector('[data-reord-sens="bas"]');
        if (haut) haut.disabled = i === 0;
        if (bas) bas.disabled = i === lis.length - 1;
        const pos = li.querySelector('[data-reord-position]');
        if (pos) pos.value = String(i + 1);
      });
      if (champ) champ.value = ordre().join(',');
    };

    const placer = (li, index) => {
      const lis = items().filter((x) => x !== li);
      const borne = Math.max(0, Math.min(index, lis.length));
      if (borne === lis.length) liste.append(li); else lis[borne].before(li);
    };

    const enregistrer = () => {
      const nouvel = ordre();
      if (nouvel.join() === enregistre.join()) return;
      synchroniser();
      const url = racine.dataset.reordUrl;
      if (!url) { enregistre = nouvel; return; }
      const avant = enregistre;
      const corps = new URLSearchParams({ ids: nouvel.join(','), liste: racine.dataset.reordListeNom || '', _csrf: racine.dataset.reordJeton || '' });
      // Guide du socle (docs/maquettes/modernisation.md) : un envoi par script annonce un « submit » (annulé : rien ne
      // part) et garde aria-busy sur un formulaire pendant la requête ; le socle retire puis repose les règles de
      // préchargement à la fin (les pages préchargées montraient l'ancien ordre).
      const signal = racine.querySelector('form.top-ligne__sens');
      if (signal) {
        signal.addEventListener('submit', (e) => e.preventDefault(), { once: true });
        signal.setAttribute('aria-busy', 'true');
        signal.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
      }
      fetch(url, { method: 'POST', body: corps, credentials: 'same-origin', headers: { Accept: 'application/json' } })
        .then((r) => {
          if (!r.ok) throw new Error(String(r.status));
          enregistre = nouvel;
          montrer('Ordre enregistré.', 'succes');
        })
        .catch(() => {
          const parId = new Map(items().map((li) => [li.dataset.id, li]));
          avant.forEach((id) => { const li = parId.get(id); if (li) liste.append(li); });
          synchroniser();
          const texte = "L'ordre n'a pas pu être enregistré : l'ordre précédent est rétabli. Recharge la page et réessaie.";
          montrer(texte, 'erreur');
          annoncer(texte);
        })
        .finally(() => { if (signal) signal.removeAttribute('aria-busy'); });
    };

    const focaliser = (li, quoi) => {
      const cible = li.querySelector(quoi);
      if (cible && !cible.disabled) cible.focus({ preventScroll: false });
      else { const autre = li.querySelector('[data-reord-sens]:not(:disabled)') || li.querySelector('[data-reord-poignee]'); if (autre) autre.focus(); }
    };

    // Boutons Monter et Descendre (formulaires sans JavaScript) : déplacement sur place, focus gardé.
    liste.addEventListener('click', (e) => {
      const bouton = e.target.closest('[data-reord-sens]');
      if (!bouton || !liste.contains(bouton)) return;
      e.preventDefault();
      const li = bouton.closest('[data-reord-item]');
      const i = rang(li) - 1;
      const sens = bouton.dataset.reordSens;
      if ((sens === 'haut' && i === 0) || (sens === 'bas' && i === items().length - 1)) return;
      placer(li, sens === 'haut' ? i - 1 : i + 1);
      synchroniser();
      focaliser(li, `[data-reord-sens="${sens}"]`);
      annoncer(`« ${nom(li)} » déplacé en position ${rang(li)} sur ${items().length}.`);
      enregistrer();
    });

    // Clavier : la poignée saisit, déplace, pose ou annule.
    let saisi = null;
    let depart = 0;
    const poser = (annuler) => {
      if (!saisi) return;
      const li = saisi;
      saisi = null;
      li.removeAttribute('data-reord-saisi');
      const poignee = li.querySelector('[data-reord-poignee]');
      poignee.setAttribute('aria-pressed', 'false');
      if (annuler) {
        placer(li, depart);
        synchroniser();
        poignee.focus();
        annoncer(`Déplacement annulé. « ${nom(li)} » revient en position ${rang(li)} sur ${items().length}.`);
        return;
      }
      annoncer(`« ${nom(li)} » posé en position ${rang(li)} sur ${items().length}.`);
      enregistrer();
    };
    liste.addEventListener('keydown', (e) => {
      const poignee = e.target.closest('[data-reord-poignee]');
      if (!poignee) return;
      const li = poignee.closest('[data-reord-item]');
      if (e.key === ' ' || e.key === 'Enter') {
        e.preventDefault();
        if (saisi === li) { poser(false); return; }
        if (saisi) poser(false);
        saisi = li;
        depart = rang(li) - 1;
        li.setAttribute('data-reord-saisi', '');
        poignee.setAttribute('aria-pressed', 'true');
        annoncer(`« ${nom(li)} » saisi, position ${rang(li)} sur ${items().length}. Flèches pour déplacer, Espace pour poser, Échap pour annuler.`);
        return;
      }
      if (saisi !== li) return;
      const n = items().length;
      const i = rang(li) - 1;
      let cible = null;
      if (e.key === 'ArrowUp' || e.key === 'ArrowLeft') cible = Math.max(0, i - 1);
      else if (e.key === 'ArrowDown' || e.key === 'ArrowRight') cible = Math.min(n - 1, i + 1);
      else if (e.key === 'Home') cible = 0;
      else if (e.key === 'End') cible = n - 1;
      else if (e.key === 'Escape') {
        // Arrêté ici : un Échap traité ne ferme pas aussi la fenêtre ou le panneau qui contient la liste.
        e.preventDefault();
        e.stopPropagation();
        poser(true);
        return;
      } else if (e.key === 'Tab') { poser(false); return; }
      if (cible === null) return;
      e.preventDefault();
      if (cible === i) return;
      placer(li, cible);
      synchroniser();
      poignee.focus();
      annoncer(`« ${nom(li)} » en position ${rang(li)} sur ${n}.`);
    });
    liste.addEventListener('focusout', (e) => {
      if (saisi && !saisi.contains(e.relatedTarget) && e.relatedTarget) poser(false);
    });

    // Zone qui défile autour de la liste (.defile du compte sur téléphone, sinon la page) et sa bande visible, sous un
    // en-tête collant ou fixe qui la recouvre.
    const zoneDefilante = () => {
      for (let n = liste.parentElement; n && n !== document.body; n = n.parentElement) {
        const o = getComputedStyle(n).overflowY;
        if ((o === 'auto' || o === 'scroll') && n.scrollHeight > n.clientHeight) return n;
      }
      return document.scrollingElement || document.documentElement;
    };
    const bandeVisible = (zone) => {
      const page = zone === document.scrollingElement || zone === document.documentElement;
      const r = page ? { top: 0, bottom: window.innerHeight } : zone.getBoundingClientRect();
      let haut = r.top;
      const entete = document.querySelector('.entete');
      if (entete && /^(fixed|sticky)$/.test(getComputedStyle(entete).position)) haut = Math.max(haut, entete.getBoundingClientRect().bottom);
      return { haut, bas: Math.min(r.bottom, window.innerHeight) };
    };

    // Glisser au pointeur : la ligne suit le pointeur, les voisines s'écartent quand il passe leur milieu. Près du bord
    // haut ou bas de la zone visible, la zone défile (plus vite au plus près du bord) tant que la liste n'est pas au bout :
    // un titre se pose aussi à une place hors de l'écran.
    const BANDE = 72;
    const PAS = 16;
    let glisse = null;
    const suivre = (g) => {
      const li = g.li;
      const haut = g.y - g.prise; // haut voulu de la ligne, sous le pointeur
      const centre = haut + li.offsetHeight / 2;
      const milieu = (x) => { const r = x.getBoundingClientRect(); return r.top + r.height / 2; };
      // Plusieurs voisines franchies d'un coup (geste rapide) : on boucle.
      let bouge = false;
      for (let n = 0; n < 50; n++) {
        const apres = li.nextElementSibling;
        const avant = li.previousElementSibling;
        if (apres && apres.matches('[data-reord-item]') && centre > milieu(apres)) apres.after(li);
        else if (avant && avant.matches('[data-reord-item]') && centre < milieu(avant)) avant.before(li);
        else break;
        bouge = true;
      }
      if (bouge) synchroniser();
      const naturel = li.getBoundingClientRect().top - g.ty;
      g.ty = haut - naturel;
      li.style.transform = `translateY(${g.ty}px)`;
    };
    const defiler = () => {
      const g = glisse;
      if (!g || !g.actif) return;
      g.raf = requestAnimationFrame(defiler);
      const { haut, bas } = bandeVisible(g.zone);
      const r = liste.getBoundingClientRect();
      let v = 0;
      if (g.y < haut + BANDE && r.top < haut) v = -PAS * Math.min(1, (haut + BANDE - g.y) / BANDE);
      else if (g.y > bas - BANDE && r.bottom > bas) v = PAS * Math.min(1, (g.y - (bas - BANDE)) / BANDE);
      if (v === 0) return;
      const avant = g.zone.scrollTop;
      g.zone.scrollTop = avant + Math.round(v);
      if (g.zone.scrollTop !== avant) suivre(g);
    };
    liste.addEventListener('pointerdown', (e) => {
      const poignee = e.target.closest('[data-reord-poignee]');
      if (!poignee || e.button !== 0 || saisi) return;
      const li = poignee.closest('[data-reord-item]');
      const r = li.getBoundingClientRect();
      glisse = { li, poignee, id: e.pointerId, y0: e.clientY, y: e.clientY, prise: e.clientY - r.top, ty: 0, actif: false, depart: rang(li) - 1, zone: null, raf: 0 };
      poignee.setPointerCapture(e.pointerId);
    });
    // Suite du geste écoutée sur le document : déplacer la ligne dans la liste lui fait perdre la capture du pointeur, et le
    // pointeur peut être lâché hors de la liste (barre du bas, en-tête) pendant le défilement.
    document.addEventListener('pointermove', (e) => {
      if (!glisse || e.pointerId !== glisse.id) return;
      const g = glisse;
      g.y = e.clientY;
      if (!g.actif) {
        if (Math.abs(e.clientY - g.y0) < SEUIL) return;
        g.actif = true;
        g.li.setAttribute('data-reord-glisse', '');
        g.zone = zoneDefilante();
        g.raf = requestAnimationFrame(defiler);
        annoncer(`« ${nom(g.li)} » saisi, position ${rang(g.li)} sur ${items().length}.`);
      }
      e.preventDefault();
      suivre(g);
    });
    const finir = (e, annuler) => {
      if (!glisse || e.pointerId !== glisse.id) return;
      const g = glisse;
      glisse = null;
      cancelAnimationFrame(g.raf);
      if (g.poignee.hasPointerCapture(e.pointerId)) g.poignee.releasePointerCapture(e.pointerId);
      if (!g.actif) return;
      g.li.style.transform = '';
      g.li.removeAttribute('data-reord-glisse');
      if (annuler) { placer(g.li, g.depart); synchroniser(); annoncer('Déplacement annulé.'); return; }
      synchroniser();
      annoncer(`« ${nom(g.li)} » posé en position ${rang(g.li)} sur ${items().length}.`);
      enregistrer();
    };
    document.addEventListener('pointerup', (e) => finir(e, false));
    document.addEventListener('pointercancel', (e) => finir(e, true));
    // Un clic qui termine un glisser ne doit pas aussi activer la poignée.
    liste.addEventListener('click', (e) => { if (e.target.closest('[data-reord-poignee]')) e.preventDefault(); });

    synchroniser();
    if (reduit && reduit.matches) racine.setAttribute('data-reord-reduit', '');
  };

  document.querySelectorAll('[data-reord]:not([data-reord-pret])').forEach(init);
})();
