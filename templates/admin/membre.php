<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Fiche d'un compte dans l'administration (/admin/membres/:pseudo/, maquette docs/maquettes/admin/maquette/membre.html,
 * sections/admin-fiche) : en-tête (retour, pseudo, état, numéro, dates au mois près), actions (lien de nouveau mot de
 * passe, lien de confirmation pour un compte non confirmé, menu « Plus »), carte Compte (adresse masquée), frise des
 * actions de l'administration sur ce compte (journal, identifiants seulement), zone de suppression à part (à la demande
 * écrite du membre, confirmée dans une fenêtre ; sans JavaScript, sur une page ; jamais pour un administrateur).
 * Jamais son journal, ses listes ni ses amis.
 * @var array<string, mixed> $compte @var ?array{pseudo: string, demande_le: string, erreurs: array<string, string>} $suppression
 * @var list<array<string, mixed>> $historique
 */
use App\Admin\Format;
use App\Admin\Icones;
use App\Admin\MembresController;
use App\Core\Csrf;
use App\Core\View;

$ico = static fn (string $nom): string => Icones::svg($nom);
$f = $compte;
$fiche = MembresController::fiche((string) $f['pseudo']);
$minutes = (int) config('membres.reinitialisation_minutes', 60);
$heures = intdiv((int) config('membres.confirmation_minutes', 2880), 60);
[$ton, $etat] = match (true) {
    !$f['confirme'] => ['attention', 'En attente de confirmation'],
    $f['bloque'] !== null => ['erreur', 'Connexion suspendue'],
    $f['averti'] !== null => ['attention', 'Averti pour inactivité'],
    default => ['succes', 'Confirmé'],
};
$initiales = mb_strtoupper(mb_substr((string) $f['pseudo'], 0, 2));
$journal = '/admin/journal/?' . http_build_query(['periode' => 'tout', 'objet' => 'compte ' . $f['id']]);
$icones = ['membres.mot-de-passe' => 'cle', 'membres.confirmation' => 'envoi', 'membres.recherche' => 'loupe', 'membres.suppression' => 'corbeille', 'emails.essai' => 'envoi'];
?>
        <article class="adm-fiche adm-fiche--compacte" aria-labelledby="fiche-titre">
          <header class="adm-fiche__entete">
            <a class="adm-retour" href="<?= e(MembresController::ADRESSE) ?>"><?= $ico('retour') ?>Membres</a>
            <div class="adm-fiche__tete">
              <div class="adm-fiche__identite adm-fiche__avec-avatar">
                <span class="adm-avatar kza-avatar adm-fiche__avatar" aria-hidden="true"><?= e($initiales) ?></span>
                <div>
                  <div class="adm-fiche__titre-ligne">
                    <h1 class="adm-fiche__titre" id="fiche-titre"><?= e((string) $f['pseudo']) ?></h1>
                    <?= Icones::pastille($ton, $etat) ?>
                  </div>
                  <ul class="adm-fiche__meta">
                    <li><span class="adm-masque">Numéro : </span><span class="adm-fiche__ref adm-mono">compte <?= (int) $f['id'] ?></span></li>
                    <li><?= $ico('calendrier') ?><span>Inscrit en <?= e(Format::mois((string) $f['inscrit'])) ?></span></li>
                    <li><?= $ico('horloge') ?><span><?= $f['connexion'] !== null ? 'Dernière connexion en ' . e(Format::mois((string) $f['connexion'])) : 'Jamais connecté' ?></span></li>
                  </ul>
                </div>
              </div>
              <div class="adm-fiche__actions" id="actions">
<?php if (!$f['confirme']): ?>
                <form class="adm-fiche__form" method="post" action="<?= e($fiche) ?>confirmation/"><?= Csrf::field() ?><input type="hidden" name="compte" value="<?= (int) $f['id'] ?>"><button class="btn btn--neutre" type="submit"><?= $ico('envoi') ?><span class="adm-fiche__libelle-replie">Renvoyer le lien de confirmation</span></button></form>
<?php endif ?>
                <form class="adm-fiche__form" method="post" action="<?= e($fiche) ?>mot-de-passe/"><?= Csrf::field() ?><input type="hidden" name="compte" value="<?= (int) $f['id'] ?>"><button class="btn btn--neutre" type="submit"><?= $ico('cle') ?><span class="adm-fiche__libelle-replie">Envoyer un lien de nouveau mot de passe</span></button></form>
                <details class="adm-menu adm-fiche__plus" data-adm-menu>
                  <summary class="btn btn--neutre btn--icone"><?= $ico('points') ?><span class="adm-masque">Plus d'actions</span></summary>
                  <div class="adm-menu__panneau">
                    <a class="adm-menu__item" href="<?= e($journal) ?>"><?= $ico('journal') ?>Voir dans le journal</a>
<?php if (!$f['admin']): ?>
                    <hr class="adm-menu__separateur">
                    <a class="adm-menu__item adm-menu__item--danger" href="#supprimer"><?= $ico('corbeille') ?>Supprimer ce compte</a>
<?php endif ?>
                  </div>
                </details>
              </div>
            </div>
          </header>
          <div class="adm-fiche__corps">
            <div class="adm-fiche__principal">
              <section class="adm-carte" aria-labelledby="f-compte">
                <div class="adm-carte__entete"><h2 class="adm-carte__titre" id="f-compte">Compte</h2></div>
                <dl class="adm-carte__corps adm-fiche__definitions">
                  <div><dt>Adresse</dt><dd><span class="adm-mono"><?= e((string) $f['adresse']) ?></span></dd></div>
                  <div><dt>Confirmé</dt><dd><?= $f['confirme'] ? 'oui' : 'pas encore (lien valable ' . $heures . ' heures)' ?></dd></div>
                  <div><dt>Dernière connexion</dt><dd><?= $f['connexion'] !== null ? e(Format::mois((string) $f['connexion'])) . ' (au mois près)' : 'jamais' ?></dd></div>
                  <div><dt>Connexion suspendue</dt><dd><?= $f['bloque'] !== null ? 'jusqu\'au ' . e(Format::moment((string) $f['bloque'])) . ' (trop d\'essais)' : 'non' ?></dd></div>
                  <div><dt>Averti pour inactivité</dt><dd><?= $f['averti'] !== null ? 'le ' . e(Format::jour((string) $f['averti'])) . ', suppression prévue le ' . e(Format::jour((string) $f['suppression'])) . ' sans connexion d\'ici là' : 'non' ?></dd></div>
                  <div><dt>Rôle</dt><dd><?= $f['admin'] ? 'administrateur' : 'membre' ?></dd></div>
                </dl>
                <div class="adm-carte__pied"><p class="adm-meta">Lien de nouveau mot de passe : valable <?= $minutes ?> minutes, le membre choisit lui-même le nouveau.</p></div>
              </section>
              <section class="adm-carte" aria-labelledby="f-historique">
                <div class="adm-carte__entete"><h2 class="adm-carte__titre" id="f-historique">Actions de l'administration sur ce compte</h2><a class="adm-lien" href="<?= e($journal) ?>">Tout le journal</a></div>
                <div class="adm-carte__corps">
<?php if ($historique === []): ?>
                  <p class="adm-meta">Aucune action notée sur ce compte.</p>
<?php else: ?>
                  <ol class="adm-frise">
<?php foreach ($historique as $h): ?>
                    <li class="adm-frise__evt adm-frise__evt--<?= $h['reussi'] ? 'statut' : 'alerte' ?>">
                      <span class="adm-frise__repere" aria-hidden="true"><span class="adm-frise__marque"><?= $ico($h['reussi'] ? ($icones[$h['action']] ?? 'journal') : 'erreur') ?></span><span class="adm-frise__fil"></span></span>
                      <div class="adm-frise__contenu"><p class="adm-frise__action"><?= e((string) $h['libelle']) ?><?= $h['reussi'] ? '' : ' <span class="adm-masque">(échec)</span>' ?><?= $h['cause'] !== null ? ' : ' . e((string) $h['cause']) : '' ?></p><p class="adm-meta"><time datetime="<?= e(str_replace(' ', 'T', substr((string) $h['date'], 0, 16))) ?>"><?= e(Format::moment((string) $h['date'])) ?></time></p></div>
                    </li>
<?php endforeach ?>
                  </ol>
<?php endif ?>
                </div>
              </section>
            </div>
            <aside class="adm-fiche__cote" aria-label="Rappels et suppression">
              <section class="adm-carte" aria-labelledby="f-jamais">
                <div class="adm-carte__entete"><h2 class="adm-carte__titre" id="f-jamais">Jamais visible ici</h2></div>
                <div class="adm-carte__corps"><p class="adm-meta">Son journal, ses notes, ses avis privés, ses listes, ses amis et son Wrapped ; son adresse en entier. Personne ne se connecte à sa place.</p></div>
              </section>
              <section class="adm-carte adm-carte--danger" aria-labelledby="t-supprimer" id="supprimer">
                <div class="adm-carte__entete"><h2 class="adm-carte__titre" id="t-supprimer">Supprimer ce compte</h2></div>
                <div class="adm-carte__corps adm-pile">
<?php if ($f['admin']): ?>
                  <p class="adm-meta">Compte administrateur : il ne se supprime pas d'ici.</p>
<?php else: ?>
                  <p class="adm-meta">Seulement à sa demande écrite (e-mail ou lettre). Tout son historique part avec lui, sans retour possible, comme s'il le supprimait lui-même ; il reçoit un e-mail qui le confirme.</p>
<?php if ($suppression !== null): ?>
                  <?= View::capture('admin/membre-suppression-form', ['compte' => $f, 'suppression' => $suppression, 'depuis' => 'fiche', 'prefixe' => 'sup', 'annuler' => '<a class="btn btn--neutre" href="' . e($fiche) . '">Annuler</a>']) ?>
<?php else: ?>
                  <div class="adm-rangee"><a class="btn btn--danger btn--secondaire btn--petit" href="<?= e($fiche) ?>supprimer/" data-confirmer="supprimer-compte"><?= $ico('corbeille') ?>Supprimer, demande en main</a></div>
                  <dialog class="adm-dialogue" id="supprimer-compte" aria-labelledby="supprimer-compte-titre">
                    <h2 class="adm-dialogue__titre" id="supprimer-compte-titre">Supprimer le compte de <?= e((string) $f['pseudo']) ?> ?</h2>
                    <p>Tout son historique part avec lui, sans retour possible.</p>
                    <?= View::capture('admin/membre-suppression-form', ['compte' => $f, 'suppression' => null, 'depuis' => 'fiche', 'prefixe' => 'fen', 'annuler' => '<button class="btn btn--neutre" type="button" data-fenetre-fermer>Annuler</button>']) ?>
                  </dialog>
<?php endif ?>
<?php endif ?>
                </div>
              </section>
            </aside>
          </div>
        </article>
