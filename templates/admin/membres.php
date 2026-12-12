<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Membres de l'administration (/admin/membres/) : bandeau d'indicateurs compact, puis la liste des comptes reprise de
 * sections/admin-liste (segments d'état à compteurs, recherche, puce de filtre effaçable, tableau triable par liens
 * serveur qui devient des cartes au téléphone, plage et pagination ; états vide et aucun résultat) et de
 * sections/admin-adherents (statut en pastille et texte, action rapide sur la ligne). Les plus récents d'abord, 25 par
 * page. Adresse toujours masquée ; jamais le journal, les notes, les listes ni les amis. La recherche part en POST : un
 * début de pseudo revient en ?q=, une adresse entière ouvre la fiche sans jamais entrer dans une adresse de page.
 * @var array{confirmes: int, attente: int, actifs7: int, actifs30: int, semaine: int, avertis: ?int, ceMois: ?int} $chiffres
 * @var array{lignes: list<array<string, mixed>>, total: int, comptes: array<string, int>, pages: int, page: int} $liste
 * @var array{etat: string, tri: string, sens: string, q: ?string, qIllisible: bool} $filtres
 * @var ?array{valeur: string, erreur: string} $recherche
 */
use App\Admin\Format;
use App\Admin\Icones;
use App\Admin\Membres;
use App\Admin\MembresController;
use App\Core\Csrf;

$ico = static fn (string $nom): string => Icones::svg($nom);
$nb = static fn (int $v): string => number_format($v, 0, ',', "\u{202F}");
$c = $chiffres;
$f = $filtres;
$total = $c['confirmes'] + $c['attente'];
$indicateurs = [
    ['Confirmés', $c['confirmes'], 'sur ' . $total],
    ['En attente', $c['attente'], 'de confirmation'],
    ['Actifs, 7 jours', $c['actifs7'], $c['actifs30'] . ' sur 30 jours'],
    ['Inscrits, 7 jours', $c['semaine'], 'comptes créés'],
];
if ($c['avertis'] !== null) {
    $indicateurs[] = ['Avertis', $c['avertis'], 'inactifs depuis 3 ans'];
    $indicateurs[] = ['À supprimer ce mois', (int) $c['ceMois'], 'sans connexion d\'ici là'];
}
$params = ['etat' => $f['etat'], 'q' => $f['q'], 'tri' => $f['tri'], 'sens' => $f['sens'], 'page' => $liste['page']];
/** Adresse de la liste avec des paramètres changés ; tout changement de filtre revient en page 1. */
$lien = static fn (array $changes): string => MembresController::liste(array_merge($params, ['page' => 1], $changes));
$ici = MembresController::liste($params);
// Colonne triable => [libellé, texte de l'ordre croissant, texte de l'ordre décroissant].
$colonnes = [
    'pseudo' => ['Pseudo', 'de A à Z', 'de Z à A'],
    'inscrit' => ['Inscrit le', 'du plus ancien au plus récent', 'du plus récent au plus ancien'],
    'confirme' => ['E-mail confirmé', 'du plus ancien au plus récent', 'du plus récent au plus ancien'],
    'connexion' => ['Dernière connexion', 'de la plus ancienne à la plus récente', 'de la plus récente à la plus ancienne'],
];
/** En-tête triable : lien vers l'ordre suivant, aria-sort sur la colonne triée. */
$tri = static function (string $col) use ($colonnes, $f, $lien, $ico): string {
    [$libelle, $texteAsc, $texteDesc] = $colonnes[$col];
    $courante = $col === $f['tri'];
    $suivant = $courante ? ($f['sens'] === 'asc' ? 'desc' : 'asc') : Membres::TRIS[$col][1];
    return '<a class="adml-tri" href="' . e($lien(['tri' => $col, 'sens' => $suivant])) . '">' . e($libelle) . $ico($courante ? $f['sens'] : 'tri')
        . '<span class="adm-masque">, trier ' . e($suivant === 'asc' ? $texteAsc : $texteDesc) . '</span></a>';
};
$aria = static fn (string $col): string => $col === $f['tri'] ? ' aria-sort="' . ($f['sens'] === 'asc' ? 'ascending' : 'descending') . '"' : '';
$moisCourts = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
$jourCourt = static function (string $date) use ($moisCourts): string {
    $t = strtotime($date);
    return $t === false ? $date : (int) date('j', $t) . "\u{00A0}" . $moisCourts[(int) date('n', $t) - 1] . "\u{00A0}" . date('Y', $t);
};
$quand = static fn (string $date): string => '<time datetime="' . e(str_replace(' ', 'T', substr($date, 0, 16))) . '">' . e(Format::court($date)) . '</time>';
$parPage = (int) config('admin.membres_par_page', 25);
$premier = $liste['total'] > 0 ? ($liste['page'] - 1) * $parPage + 1 : 0;
$dernier = min($liste['total'], $liste['page'] * $parPage);
$numeros = [];
for ($k = 1; $k <= $liste['pages']; $k++) {
    if ($liste['pages'] <= 7 || $k === 1 || $k === $liste['pages'] || abs($k - $liste['page']) <= 1) {
        $numeros[] = $k;
    } elseif (end($numeros) !== null) {
        $numeros[] = null;
    }
}
$erreur = $recherche['erreur'] ?? null;
$valeur = (string) ($recherche['valeur'] ?? ($f['q'] ?? ''));
$filtre = $f['q'] !== null || $f['qIllisible'];
$triTexte = mb_strtolower($colonnes[$f['tri']][0]) . ', ' . $colonnes[$f['tri']][$f['sens'] === 'asc' ? 1 : 2];
?>
        <header class="adm-entete-page">
          <div class="adm-entete-page__textes">
            <h1 class="adm-entete-page__titre adml-titre" id="liste-titre">Membres <span class="adm-compteur adm-compteur--neutre" aria-hidden="true"><?= $nb($total) ?></span><span class="adm-masque">, <?= $nb($total) ?> au total</span></h1>
          </div>
        </header>
        <section class="adm-carte adm-bandeau kza-bandeau-6 kza-bandeau--compact" aria-labelledby="t-totaux">
          <h2 class="adm-masque" id="t-totaux">Comptes</h2>
          <dl class="adm-indicateurs">
<?php foreach ($indicateurs as [$libelle, $v, $sous]): ?>
            <div class="adm-indicateur"><dt><?= e($libelle) ?></dt><dd class="adm-indicateur__valeur"><?= $nb((int) $v) ?></dd><dd class="adm-indicateur__sous"><?= e($sous) ?></dd></div>
<?php endforeach ?>
          </dl>
        </section>
        <section class="adm-carte adml kza-membres" aria-labelledby="liste-titre" id="liste">
          <nav class="adml-segments" aria-label="État des comptes">
            <ul>
<?php foreach (Membres::SEGMENTS as $cle => $libelle): ?>
              <li><a class="adml-segment" href="<?= e($lien(['etat' => $cle])) ?>"<?= $cle === $f['etat'] ? ' aria-current="page"' : '' ?>><?= e($libelle) ?> <span class="adm-compteur adm-compteur--neutre"><?= $nb((int) $liste['comptes'][$cle]) ?></span></a></li>
<?php endforeach ?>
            </ul>
          </nav>
          <div class="adml-outils">
            <form class="adml-recherche kza-membres__recherche" role="search" method="post" action="<?= e(MembresController::ADRESSE) ?>" novalidate>
              <?= Csrf::field() ?>
              <input type="hidden" name="etat" value="<?= e($f['etat']) ?>"><input type="hidden" name="tri" value="<?= e($f['tri']) ?>"><input type="hidden" name="sens" value="<?= e($f['sens']) ?>">
              <label class="adm-masque" for="q">Chercher un membre : début du pseudo ou adresse e-mail entière</label>
              <?= $ico('loupe') ?>
              <input class="adm-saisie" id="q" name="q" type="search" value="<?= e($valeur) ?>" placeholder="Pseudo ou adresse entière" autocomplete="off" spellcheck="false" autocapitalize="none" maxlength="190"<?= $erreur !== null ? ' aria-invalid="true" aria-describedby="q-erreur" autofocus' : '' ?>>
              <button class="btn btn--neutre btn--petit" type="submit">Chercher</button>
            </form>
<?php if ($erreur !== null): ?>
            <p class="adm-champ__erreur kza-membres__erreur" id="q-erreur" role="alert"><?= $ico('erreur') ?><?= e($erreur) ?></p>
<?php endif ?>
<?php if ($filtre): ?>
            <div class="adml-actifs">
              <p class="adml-actifs__titre" id="liste-actifs">Filtre actif</p>
              <ul aria-labelledby="liste-actifs">
                <li><a class="adm-puce" href="<?= e($lien(['q' => null])) ?>"><?= $f['q'] !== null ? 'Pseudo : ' . e($f['q']) . '…' : 'Recherche illisible' ?><?= $ico('fermer') ?><span class="adm-masque">, retirer ce filtre</span></a></li>
              </ul>
            </div>
<?php endif ?>
          </div>
<?php if ($liste['comptes']['tous'] === 0 && !$filtre): ?>
          <div class="adml-etat">
            <span class="adml-etat__icone"><?= $ico('membres') ?></span>
            <h2 class="adml-etat__titre">Aucun compte pour l'instant</h2>
          </div>
<?php elseif ($liste['lignes'] === []): ?>
          <div class="adml-etat">
            <span class="adml-etat__icone"><?= $ico('aucun') ?></span>
            <h2 class="adml-etat__titre"><?= e(Membres::AUCUN) ?></h2>
            <div class="adml-etat__actions"><a class="btn btn--neutre btn--petit" href="<?= e(MembresController::ADRESSE) ?>">Effacer les filtres</a></div>
          </div>
<?php else: ?>
          <div class="tableau-cadre">
            <table class="tableau tableau-cartes adml-tableau">
              <caption class="adm-masque">Comptes, triés par <?= e($triTexte) ?>. Page <?= (int) $liste['page'] ?> sur <?= (int) $liste['pages'] ?>.</caption>
              <thead>
                <tr>
                  <th scope="col"<?= $aria('pseudo') ?>><?= $tri('pseudo') ?></th>
                  <th scope="col"<?= $aria('inscrit') ?>><?= $tri('inscrit') ?></th>
                  <th scope="col"<?= $aria('confirme') ?>><?= $tri('confirme') ?></th>
                  <th scope="col"<?= $aria('connexion') ?>><?= $tri('connexion') ?></th>
                  <th scope="col" class="adml-th--secondaire">État</th>
                  <th scope="col" class="adml-th--secondaire"><span class="adm-masque">Actions</span></th>
                </tr>
              </thead>
              <tbody>
<?php foreach ($liste['lignes'] as $l): $fiche = MembresController::fiche((string) $l['pseudo']); ?>
                <tr>
                  <th scope="row" class="is-main"><span class="adml-principal"><span class="adm-avatar kza-avatar" aria-hidden="true"><?= e(mb_strtoupper(mb_substr((string) $l['pseudo'], 0, 2))) ?></span><span class="kza-membres__qui"><a class="adml-nom" href="<?= e($fiche) ?>"><?= e((string) $l['pseudo']) ?></a><span class="adm-mono"><span class="adm-masque">Adresse : </span><?= str_replace('@', '@<wbr>', e((string) $l['adresse'])) ?></span></span></span></th>
                  <td data-label="Inscrit le"><?= $quand((string) $l['inscrit']) ?></td>
                  <td data-label="E-mail"><?= $l['confirme'] !== null ? Icones::pastille('succes', 'Confirmé le ' . $jourCourt((string) $l['confirme'])) : Icones::pastille('attention', 'En attente') ?></td>
                  <td data-label="Dernière connexion"><?= $l['connexion'] !== null ? $quand((string) $l['connexion']) : '<span class="adm-meta">jamais</span>' ?></td>
                  <td data-label="État"><?php $etats = array_filter([$l['admin'] ? Icones::pastille('info', 'Admin') : null, $l['averti'] ? Icones::pastille('attention', 'Averti') : null, $l['bloque'] ? Icones::pastille('erreur', 'Bloqué') : null]); ?><?= $etats !== [] ? '<span class="kza-membres__etats">' . implode('', $etats) . '</span>' : '<span class="adm-meta">Membre</span>' ?></td>
                  <td data-label=""><?php if ($l['confirme'] === null): ?><form class="actions-ligne" method="post" action="<?= e($fiche) ?>confirmation/"><?= Csrf::field() ?><input type="hidden" name="compte" value="<?= (int) $l['id'] ?>"><input type="hidden" name="retour" value="<?= e($ici) ?>"><button class="btn btn--neutre btn--petit" type="submit"><?= $ico('envoi') ?><span class="kza-membres__libelle">Renvoyer</span><span class="adm-masque"> le lien de confirmation à <?= e((string) $l['pseudo']) ?></span></button></form><?php endif ?></td>
                </tr>
<?php endforeach ?>
              </tbody>
            </table>
          </div>
          <footer class="adml-pied">
            <p class="adml-plage"><strong><?= $premier ?> à <?= $dernier ?></strong> sur <?= $nb((int) $liste['total']) ?></p>
<?php if ($liste['pages'] > 1): ?>
            <nav class="pagination pagination--compacte" aria-label="Pages des comptes">
<?php if ($liste['page'] > 1): ?>
              <a class="pagination__pas" href="<?= e(MembresController::liste(array_merge($params, ['page' => $liste['page'] - 1]))) ?>" rel="prev"><?= $ico('retour') ?><span class="pagination__libelle">Page précédente</span></a>
<?php endif ?>
              <ol>
<?php foreach ($numeros as $k): ?>
<?php if ($k === null): ?>
                <li class="pagination__saut" aria-hidden="true">…</li>
<?php else: ?>
                <li><a href="<?= e(MembresController::liste(array_merge($params, ['page' => $k]))) ?>"<?= $k === $liste['page'] ? ' aria-current="page"' : '' ?>><span class="adm-masque">Page </span><?= $k ?></a></li>
<?php endif ?>
<?php endforeach ?>
              </ol>
              <p class="pagination__resume"><?= $premier ?> à <?= $dernier ?> sur <?= $nb((int) $liste['total']) ?></p>
<?php if ($liste['page'] < $liste['pages']): ?>
              <a class="pagination__pas" href="<?= e(MembresController::liste(array_merge($params, ['page' => $liste['page'] + 1]))) ?>" rel="next"><span class="pagination__libelle">Page suivante</span><?= $ico('chevron') ?></a>
<?php endif ?>
            </nav>
<?php endif ?>
          </footer>
<?php endif ?>
        </section>
