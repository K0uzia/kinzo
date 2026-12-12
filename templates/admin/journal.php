<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Journal de l'administration (/admin/journal/, maquette docs/maquettes/admin/maquette/journal.html) : filtres dans
 * l'adresse (sujet, résultat, période, objet), résumé en role="status", tableau dense groupé par jour (heure, action,
 * objet, résultat et cause, IP masquée ou « tâche planifiée »), décisions de modération comprises, pagination par 50.
 * Repris de sections/admin-journal (sans export : un seul administrateur). Le pseudo d'un compte est rappelé à côté de son
 * numéro tant que le compte existe (le journal ne garde que le numéro).
 * @var list<array<string, mixed>> $lignes @var array<int, string> $pseudos @var int $total @var int $echecs @var string $filtre
 * @var string $periode @var string $resultat @var string $objet @var ?array{0: string, 1: int} $objetLu @var int $page @var int $pages
 */
use App\Admin\Format;
use App\Admin\Icones;
use App\Admin\Journal;
use App\Admin\MembresController;

$ico = static fn (string $nom): string => Icones::svg($nom);
// Adresse d'une page : valeurs par défaut (tout, 30 jours, page 1) omises.
$adresse = static function (int $p) use ($filtre, $periode, $resultat, $objet): string {
    $q = array_filter([
        'filtre' => $filtre !== 'tout' ? $filtre : null,
        'periode' => $periode !== '30' ? $periode : null,
        'resultat' => $resultat !== '' ? $resultat : null,
        'objet' => $objet !== '' ? $objet : null,
        'page' => $p > 1 ? $p : null,
    ], static fn ($v): bool => $v !== null);
    return '/admin/journal/' . ($q !== [] ? '?' . http_build_query($q) : '');
};
$jours = [];
foreach ($lignes as $l) {
    $jours[substr((string) $l['date'], 0, 10)][] = $l;
}
$nomJour = static fn (string $jour): string => match ($jour) { date('Y-m-d') => 'Aujourd\'hui', date('Y-m-d', time() - 86400) => 'Hier', default => Format::jour($jour) };
$objets = ['message' => 'message', 'compte' => 'compte', 'reglage' => 'réglage', 'liste' => 'liste', 'defi' => 'défi', 'avis' => 'avis'];
$sur = $periode === 'tout' ? '' : ' sur ' . Journal::PERIODES[$periode];
$resume = ($total > 1 ? $total . ' actions' : ($total === 1 ? 'Une action' : 'Aucune action')) . $sur . ($echecs > 0 ? ', dont ' . $echecs . ($echecs > 1 ? ' échecs' : ' échec') : '');
?>
        <header class="adm-entete-page">
          <div class="adm-entete-page__textes">
            <h1 class="adm-entete-page__titre">Journal</h1>
            <p class="adm-entete-page__sous-titre">Chaque action de l'administration, gardée un an. Rien ne s'y modifie ni ne s'y efface avant.</p>
          </div>
        </header>
        <section class="adm-carte ajr" aria-labelledby="journal-titre">
          <h2 class="adm-masque" id="journal-titre">Actions</h2>
          <form class="ajr-filtres" method="get" action="/admin/journal/">
            <div class="ajr-filtres__champs">
              <div class="adm-champ"><label class="adm-champ__libelle" for="j-sujet">Sujet</label><select class="adm-saisie" id="j-sujet" name="filtre"><?php foreach (Journal::FILTRES as $cle => $nom): ?><option value="<?= e($cle) ?>"<?= $cle === $filtre ? ' selected' : '' ?>><?= e($nom) ?></option><?php endforeach ?></select></div>
              <div class="adm-champ"><label class="adm-champ__libelle" for="j-resultat">Résultat</label><select class="adm-saisie" id="j-resultat" name="resultat"><option value="">Tous</option><option value="reussi"<?= $resultat === 'reussi' ? ' selected' : '' ?>>Réussi</option><option value="echec"<?= $resultat === 'echec' ? ' selected' : '' ?>>Échec</option></select></div>
              <div class="adm-champ"><label class="adm-champ__libelle" for="j-periode">Période</label><select class="adm-saisie" id="j-periode" name="periode"><?php foreach (Journal::PERIODES as $cle => $nom): ?><option value="<?= e((string) $cle) ?>"<?= (string) $cle === $periode ? ' selected' : '' ?>><?= e($nom) ?></option><?php endforeach ?></select></div>
              <div class="adm-champ"><label class="adm-champ__libelle" for="j-objet">Objet</label><input class="adm-saisie" id="j-objet" name="objet" type="search" value="<?= e($objet) ?>" placeholder="compte 9, message 412" autocomplete="off"></div>
            </div>
            <div class="ajr-filtres__actions"><button class="btn btn--neutre" type="submit"><?= $ico('loupe') ?>Filtrer</button></div>
          </form>
          <div class="ajr-resume adm-carte__pied"><p class="adm-meta" role="status"><strong><?= e($resume) ?></strong><?= $objet !== '' && $objetLu === null ? ' (objet non reconnu : « compte 9 », « message 412 »)' : '' ?></p></div>
<?php if ($lignes === []): ?>
          <div class="adm-carte__corps"><p class="adm-meta">Rien dans cette période.</p></div>
<?php else: ?>
          <div class="adm-tableau-cadre">
            <table class="adm-tableau adm-tableau--empile kza-tableau">
              <caption class="adm-masque">Actions de l'administration, les plus récentes d'abord, groupées par jour</caption>
              <thead><tr><th scope="col">Heure</th><th scope="col">Action</th><th scope="col">Objet</th><th scope="col">Résultat</th><th scope="col">Par</th></tr></thead>
<?php foreach ($jours as $jour => $entrees): ?>
              <tbody>
                <tr><th scope="colgroup" colspan="5"><time datetime="<?= e($jour) ?>"><?= e($nomJour($jour)) ?></time></th></tr>
<?php foreach ($entrees as $l): ?>
                <tr>
                  <td class="kza-date"><time datetime="<?= e(str_replace(' ', 'T', substr((string) $l['date'], 0, 16))) ?>"><?= e(Format::heure((string) $l['date'])) ?></time></td>
                  <th scope="row"><?= e((string) $l['libelle']) ?></th>
                  <td data-label="Objet"><?php if ($l['sorte'] === 'compte' && $l['objet'] !== null && isset($pseudos[$l['objet']])): ?>compte <?= (int) $l['objet'] ?> (<a class="adm-lien" href="<?= e(MembresController::fiche($pseudos[$l['objet']])) ?>"><?= e($pseudos[$l['objet']]) ?></a>)<?php elseif ($l['sorte'] !== null || $l['objet'] !== null): ?><?= e(($objets[$l['sorte']] ?? (string) $l['sorte']) . ($l['objet'] !== null ? ' ' . $l['objet'] : '')) ?><?php else: ?><span class="adm-meta">aucun</span><?php endif ?></td>
                  <td data-label="Résultat"><?= Icones::pastille($l['reussi'] ? 'succes' : 'erreur', $l['reussi'] ? 'Réussi' : 'Échec') ?><?php if ($l['cause'] !== null): ?><span class="adm-meta"><?= e((string) $l['cause']) ?></span><?php endif ?></td>
                  <td data-label="Par"><?php if ($l['ip'] !== null): ?><span class="adm-mono"><?= e((string) $l['ip']) ?></span><?php else: ?><span class="adm-meta"><?= $l['categorie'] === 'moderation' ? 'administration' : ($l['action'] === 'emails.resume' ? 'tâche planifiée' : 'serveur') ?></span><?php endif ?></td>
                </tr>
<?php endforeach ?>
              </tbody>
<?php endforeach ?>
            </table>
          </div>
<?php endif ?>
          <nav class="adm-pages" aria-label="Pages du journal">
<?php if ($page > 1): ?>
            <a class="btn btn--neutre btn--petit" href="<?= e($adresse($page - 1)) ?>">Plus récentes</a>
<?php endif ?>
            <p class="adm-pages__etat">Page <?= $page ?> sur <?= $pages ?>, <?= (int) config('admin.journal_par_page', 50) ?> actions par page</p>
<?php if ($page < $pages): ?>
            <a class="btn btn--neutre btn--petit" href="<?= e($adresse($page + 1)) ?>">Plus anciennes</a>
<?php endif ?>
          </nav>
        </section>
