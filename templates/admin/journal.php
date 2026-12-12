<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Journal de l'administration (/admin/journal/) : filtres dans l'adresse (liens), une carte par jour (Aujourd'hui, Hier,
 * date) avec sa frise, résultat en pastille, IP masquée ; décisions de modération comprises. Repris de
 * sections/admin-journal (sans export : un seul administrateur). Pagination par 50.
 * Le pseudo d'un compte est rappelé à côté de son numéro tant que le compte existe (le journal ne garde que le numéro).
 * @var list<array<string, mixed>> $lignes @var array<int, string> $pseudos @var int $total @var string $filtre @var string $periode @var int $page @var int $pages
 * @var array<string, mixed> $zone
 */
use App\Admin\Format;
use App\Admin\Journal;
use App\Core\View;

// Adresse d'un filtre : valeurs par défaut (tout, 30 jours, page 1) omises.
$adresse = static function (array $q): string {
    $q = array_filter([
        'filtre' => ($q['filtre'] ?? 'tout') !== 'tout' ? $q['filtre'] : null,
        'periode' => ($q['periode'] ?? '30') !== '30' ? $q['periode'] : null,
        'page' => ($q['page'] ?? 1) > 1 ? $q['page'] : null,
    ], static fn ($v): bool => $v !== null);
    return '/admin/journal/' . ($q !== [] ? '?' . http_build_query($q) : '');
};
$jours = [];
foreach ($lignes as $l) {
    $jours[substr((string) $l['date'], 0, 10)][] = $l;
}
$nomJour = static function (string $jour): string {
    return match ($jour) {
        date('Y-m-d') => 'Aujourd\'hui',
        date('Y-m-d', time() - 86400) => 'Hier',
        default => Format::jour($jour),
    };
};
$objets = ['message' => 'message', 'compte' => 'compte', 'reglage' => 'réglage', 'liste' => 'liste', 'defi' => 'défi', 'avis' => 'avis'];
?>
<?= View::capture('admin/tete', ['courante' => '/admin/journal/', 'titre' => 'Journal']) ?>
<div class="conteneur admin">
  <header class="admin__tete">
    <h1>Journal</h1>
    <p class="admin__resume">Chaque action de l'administration, gardée un an. Rien ne s'y modifie ni ne s'y efface avant.</p>
  </header>

  <nav class="admin-filtres" aria-label="Filtrer le journal">
    <ul aria-label="Sujet">
<?php foreach (Journal::FILTRES as $cle => $nom): ?>
      <li><a href="<?= e($adresse(['filtre' => $cle, 'periode' => $periode])) ?>"<?= $cle === $filtre ? ' aria-current="true"' : '' ?>><?= e($nom) ?></a></li>
<?php endforeach ?>
    </ul>
    <ul aria-label="Période">
<?php foreach (Journal::PERIODES as $cle => $nom): ?>
      <li><a href="<?= e($adresse(['filtre' => $filtre, 'periode' => (string) $cle])) ?>"<?= (string) $cle === $periode ? ' aria-current="true"' : '' ?>><?= e($nom) ?></a></li>
<?php endforeach ?>
    </ul>
  </nav>
  <p class="admin-note"><?= $total > 1 ? $total . ' actions' : ($total === 1 ? 'Une action' : 'Aucune action') ?><?= $periode === 'tout' ? '' : ' sur ' . e(Journal::PERIODES[$periode]) ?>.</p>

<?php if ($lignes === []): ?>
  <p class="admin-vide">Rien dans cette période.</p>
<?php else: ?>
<?php foreach ($jours as $jour => $entrees): ?>
  <section class="admin-jour" aria-labelledby="j-<?= e($jour) ?>">
    <h2 id="j-<?= e($jour) ?>"><?= e($nomJour($jour)) ?></h2>
    <ol class="admin-frise">
<?php foreach ($entrees as $l): ?>
      <li class="admin-frise__ligne<?= $l['reussi'] ? '' : ' admin-frise__ligne--echec' ?>">
        <span class="admin-frise__heure"><?= e(Format::heure((string) $l['date'])) ?></span>
        <span class="admin-frise__action"><?= e($l['libelle']) ?></span>
<?php if ($l['sorte'] === 'compte' && $l['objet'] !== null && isset($pseudos[$l['objet']])): ?>
        <span>compte <?= (int) $l['objet'] ?> (<a class="lien" href="<?= e(App\Admin\MembresController::fiche($pseudos[$l['objet']])) ?>"><?= e($pseudos[$l['objet']]) ?></a>)</span>
<?php elseif ($l['sorte'] !== null || $l['objet'] !== null): ?>
        <span><?= e(($objets[$l['sorte']] ?? (string) $l['sorte']) . ($l['objet'] !== null ? ' ' . $l['objet'] : '')) ?></span>
<?php endif ?>
        <?= View::capture('admin/pastille', $l['reussi'] ? ['ton' => 'succes', 'texte' => 'Réussi'] : ['ton' => 'erreur', 'texte' => 'Échec']) ?>
<?php if ($l['cause'] !== null): ?>
        <span class="admin-frise__cause"><?= e((string) $l['cause']) ?></span>
<?php endif ?>
<?php if ($l['ip'] !== null): ?>
        <span class="admin-frise__ip">depuis <?= e((string) $l['ip']) ?></span>
<?php endif ?>
      </li>
<?php endforeach ?>
    </ol>
  </section>
<?php endforeach ?>
<?php endif ?>

<?php if ($pages > 1): ?>
  <nav class="admin-pages" aria-label="Pages du journal">
<?php if ($page > 1): ?>
    <a class="bouton-secondaire" href="<?= e($adresse(['filtre' => $filtre, 'periode' => $periode, 'page' => $page - 1])) ?>">Plus récentes</a>
<?php endif ?>
    <span>Page <?= $page ?> sur <?= $pages ?></span>
<?php if ($page < $pages): ?>
    <a class="bouton-secondaire" href="<?= e($adresse(['filtre' => $filtre, 'periode' => $periode, 'page' => $page + 1])) ?>">Plus anciennes</a>
<?php endif ?>
  </nav>
<?php endif ?>
</div>
<?= View::capture('admin/minuteur', ['zone' => $zone]) ?>
