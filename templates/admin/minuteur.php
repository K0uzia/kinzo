<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Avertissement avant la fermeture de la zone d'administration (brique composants/minuteur-session, WCAG 2.2.1), posé
 * par la coquille (templates/admin/coquille.php) au bas de chaque page de l'administration quand la zone est ouverte. Fenêtre fermée tant que admin.js ne l'ouvre pas ; sans
 * JavaScript, rien ne s'affiche et la fermeture côté serveur s'applique (le code est redemandé). Textes changeants
 * (décompte, état fermé) écrits par le script (textContent).
 * @var array{statut: string, avant_inactivite: int, avant_absolue: int} $zone
 */
use App\Admin\Garde;
use App\Core\Csrf;

if (($zone['statut'] ?? '') !== 'valide' || Garde::codeCoupe()) {
    return;
}
$retour = Garde::retour($_SERVER['REQUEST_URI'] ?? null) ?? Garde::BASE;
?>
<div class="minuteur" data-minuteur
  data-restant="<?= (int) $zone['avant_inactivite'] ?>" data-absolu="<?= (int) $zone['avant_absolue'] ?>"
  data-inactivite="<?= (int) config('admin.inactivite', 900) ?>" data-avertir="<?= (int) config('admin.avertir', 120) ?>"
  data-etat="/admin/session/etat/" data-prolonger="/admin/session/prolonger/"
  data-expiree="<?= e(Garde::CODE . '?expiree=1&retour=' . rawurlencode($retour)) ?>">
  <dialog class="adm-dialogue minuteur__dialogue" id="minuteur-dialogue" aria-labelledby="minuteur-titre" aria-describedby="minuteur-texte" data-minuteur-dialogue>
    <h2 class="adm-dialogue__titre" id="minuteur-titre" data-minuteur-titre>L'administration va se fermer</h2>
    <div class="minuteur__compte" aria-hidden="true">
      <svg viewBox="0 0 24 24" focusable="false"><circle cx="12" cy="13" r="8"/><path d="M12 9v4l2.5 1.5M9.5 2.5h5M12 2.5V5"/></svg>
      <span data-minuteur-horloge>2:00</span>
    </div>
    <p id="minuteur-texte" data-minuteur-texte>Elle se ferme dans <strong data-minuteur-reste>2 min</strong>. Sans action de ta part, le code sera redemandé ; ta saisie en cours sera gardée sur cet appareil.</p>
    <p class="minuteur__erreur" role="alert" data-minuteur-erreur hidden></p>
    <p class="adm-masque" role="status" data-minuteur-annonce></p>
    <form class="minuteur__actions" method="post" action="/admin/session/prolonger/" data-minuteur-form>
      <?= Csrf::field() ?>
      <input type="hidden" name="retour" value="<?= e($retour) ?>">
      <button class="btn btn--neutre" type="submit" formaction="/admin/sortir/" data-minuteur-sortir>Sortir de l'administration</button>
      <a class="btn btn--neutre" href="<?= e(Garde::CODE . '?retour=' . rawurlencode($retour)) ?>" data-minuteur-reconnecter hidden>Saisir le code</a>
      <button class="btn" type="submit" data-minuteur-prolonger>Rester</button>
    </form>
  </dialog>
  <p class="adm-masque" role="status" data-minuteur-statut></p>
</div>
