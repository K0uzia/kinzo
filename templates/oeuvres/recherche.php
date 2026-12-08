<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Recherche (F4, F34) : un champ, type en commande segmentée (4 liens réels), genre, tri et initiale en listes
 * déroulantes natives stylées (au-delà de 7 choix), années de sortie en deux champs ; tout dans l'adresse
 * (?q=&type=&genre=&tri=&de=&a=&lettre=&page=&vue=&par=) : la page marche sans JavaScript (bouton « Appliquer », liens).
 * Sans texte tapé : découverte par type, genre et années (TMDB /discover). Ce que TMDB ne fait pas (initiale, années et
 * ordre alphabétique avec un texte) s'applique à la page reçue, et la page le dit ($aide). Affichage (vue : cartes,
 * affiches, liste ; par : titres par ligne sur grand écran) en liens ; avec JavaScript, appliqué sans recharger et gardé
 * dans le navigateur. Pages par blocs de 5 numéros, précédente et suivante. Avec JavaScript (recherche.js) : résultats mis
 * à jour sans recharger, par /recherche/resultats.json (mêmes données, mêmes textes), l'adresse suit.
 * Chaque résultat : lien vers la fiche, état du titre pour le membre (« Vu 2× », « En cours », « À voir »), bouton « Vu »
 * sur un film (P1), « Tout vu » sur une série ou un anime pas fini (coche tous ses épisodes diffusés, comme « Tout cocher
 * la série » de la fiche, question posée avant avec JavaScript, « Annuler » ensuite), et « Ajouter à Ma liste » (À voir)
 * sur un titre absent de la liste, remplacé par « Dans Ma liste » (lien vers Ma liste) dès qu'il y est (décision du
 * 2026-12-08). États : sans résultat, erreur de TMDB, limite.
 * Le modèle d'un résultat (template) sert à recherche.js ; textes posés par textContent, jamais de HTML reçu.
 * @var string $texte @var string $type @var ?string $genre @var string $tri @var int $page @var int $pages @var int $total
 * @var ?int $de @var ?int $a @var int $anneeMax @var ?string $lettre @var ?string $vue @var ?int $par
 * @var string $titre @var string $statut @var string $aide textes de OeuvresController (mêmes que le JSON)
 * @var bool $erreur @var bool $limite @var array<string, string> $genres
 * @var list<array<string, mixed>> $resultats @var array<string, array<string, mixed>> $suivis @var string $retour
 * @var bool $visiteur visiteur sans compte : aucun état, « Vu » et « Ajouter » en liens vers la création de compte
 * @var array{inscription: string, connexion: string} $entrees
 * Sans résultat : le titre le dit, la phrase d'état donne les pistes, un lien enlève le type et le genre, et les genres
 * mènent à la découverte (marques data-r-vide, que recherche.js montre ou cache). Titre en écriture non latine : lang.
 */
use App\Oeuvres\Affiches;
use App\Oeuvres\Catalogue;
use App\Oeuvres\Format;
use App\Suivi\Suivi;

$filtres = ['tout' => 'Tout', 'film' => 'Films', 'serie' => 'Séries', 'anime' => 'Anime'];
// « Pertinence » seulement avec un texte ; sans texte, le tri par défaut est la popularité (OeuvresController).
$tris = ($texte !== '' ? ['pertinence' => 'Pertinence'] : []) + ['popularite' => 'Popularité', 'note' => 'Note', 'annee' => 'Année', 'az' => 'Titre, de A à Z', 'za' => 'Titre, de Z à A'];
$lettres = ['' => 'Toutes'];
foreach (Catalogue::LETTRES as $l) {
    $lettres[$l] = $l === 'autre' ? 'Chiffre ou autre' : strtoupper($l);
}
$vues = ['cartes' => 'Cartes', 'affiches' => 'Affiches', 'liste' => 'Liste'];
$parDefaut = ['cartes' => 2, 'affiches' => 5, 'liste' => 2];
$vueCourante = $vue ?? 'cartes';
$parCourant = $par ?? $parDefaut[$vueCourante];
// Taille affichée des affiches par affichage (srcset) : recherche.js la change avec l'affichage.
$tailles = ['cartes' => '(min-width: 48rem) 9rem, 6.5rem', 'affiches' => '(min-width: 48rem) 14rem, 33vw', 'liste' => '4rem'];
// Adresse de la page avec des paramètres changés (null : retiré) ; paramètres par défaut jamais écrits.
$params = [
    'q' => $texte !== '' ? $texte : null, 'type' => $type !== 'tout' ? $type : null, 'genre' => $genre,
    'tri' => $tri !== ($texte !== '' ? 'pertinence' : 'popularite') ? $tri : null, 'de' => $de, 'a' => $a, 'lettre' => $lettre,
    'page' => $page > 1 ? $page : null, 'vue' => $vue, 'par' => $par,
];
$adresse = static function (array $change) use ($params): string {
    $p = array_filter(array_merge($params, $change), static fn ($v): bool => $v !== null && $v !== '');
    return '/recherche/' . ($p !== [] ? '?' . http_build_query($p, '', '&') : '');
};
$nb = count($resultats);
$vide = $nb === 0 && !$erreur && !$limite;
$filtre = $type !== 'tout' || $genre !== null || $de !== null || $a !== null || $lettre !== null;
// Pages : bloc de 5 numéros qui contient la page courante (1 à 5, 6 à 10…), 50 pages au plus (OeuvresController).
$derniere = min($pages, 50);
$debutBloc = intdiv(min($page, max(1, $derniere)) - 1, 5) * 5 + 1;
$finBloc = min($debutBloc + 4, $derniere);
$chevron = App\Core\View::capture('partials/icone', ['nom' => 'chevron']);
ob_start();
partial('icone', ['nom' => 'coche']);
$iconeCoche = (string) ob_get_clean();
$iconeAjout = App\Core\View::capture('communaute/icone', ['nom' => 'ajout']);
/**
 * Un résultat. $r : ligne d'œuvre, ou null pour le modèle vide de recherche.js (marques data-r-*). $rang : place dans la
 * page ; les deux premières (première vue d'un téléphone) chargées tout de suite, jamais en différé ; les suivantes
 * posées à l'approche (Affiches::differee) : un chargement paresseux natif les prendrait toutes dans les 1 250 px.
 * @param ?array<string, mixed> $r
 */
$taille = $tailles[$vueCourante];
$resultat = static function (?array $r, int $rang = 0) use ($suivis, $visiteur, $entrees, $retour, $iconeCoche, $iconeAjout, $taille): void {
    $modele = $r === null;
    $sorte = $modele ? 'film' : (string) $r['type'];
    $titre = $modele ? '' : (string) $r['titre'];
    $media = $modele ? 'film' : (string) $r['media'];
    $tmdb = $modele ? 0 : (int) $r['tmdb_id'];
    $image = $modele ? null : Affiches::attributs('oeuvre', (int) $r['id'], Affiches::AFFICHE_PETITE, is_string($r['affiche']) ? $r['affiche'] : null, $taille);
    $original = !$modele && is_string($r['titre_original']) && $r['titre_original'] !== $r['titre'] ? $r['titre_original'] : '';
    $langueTitre = $modele ? null : Catalogue::langueTitre($titre, $r['langue'] ?? null);
    $langueOriginal = $original !== '' ? Catalogue::langueTitre($original, $r['langue'] ?? null) : null;
    $cleOeuvre = $media . ':' . $tmdb;
    $ligne = $modele ? null : ($suivis[$cleOeuvre] ?? null);
    // Titre dans les textes masqués : marqué dans le modèle seulement (recherche.js l'y pose), écrit tel quel sinon.
    $nomSr = $modele ? '<span data-r="titre"></span>' : ($langueTitre !== null ? '<span lang="' . e($langueTitre) . '">' . e($titre) . '</span>' : e($titre));
?>
    <li class="resultats__ligne">
      <a class="resultat" href="<?= e($modele ? '/recherche/' : Catalogue::lien($sorte, $tmdb)) ?>" data-r="lien">
        <span class="affiche affiche--<?= e($sorte) ?> resultat__affiche" data-r="affiche">
<?php if ($modele): ?>
          <img src="data:," hidden alt="" width="154" height="231" loading="lazy" decoding="async">
<?php elseif ($image !== null): $img = '<img ' . $image . ' alt="" width="154" height="231" decoding="async">' ?>
          <?= $rang >= 2 ? Affiches::differee($img) : $img ?>
<?php endif ?>
        </span>
        <span class="resultat__texte">
          <span class="resultat__titre" data-r="titre"<?= $langueTitre !== null ? ' lang="' . e($langueTitre) . '"' : '' ?>><?= e($titre) ?></span>
<?php if ($original !== '' || $modele): ?>
          <span class="resultat__original" data-r="original"<?= $langueOriginal !== null ? ' lang="' . e($langueOriginal) . '"' : '' ?>><?= e($original) ?></span>
<?php endif ?>
          <span class="resultat__meta"><span class="pastille<?= $sorte !== 'film' ? ' pastille--' . e($sorte) : '' ?>" data-r="type"><?= e(Format::type($sorte)) ?></span><span data-r="annee"><?= !$modele && $r['annee'] !== null ? ' ' . e((string) $r['annee']) : '' ?></span></span>
          <span class="resultat__etat" data-r="etat" data-suivi-libelle="<?= e($cleOeuvre) ?>"><?= e(Suivi::libelle($ligne)) ?></span>
        </span>
      </a>
      <div class="resultat__actions" data-r="actions">
<?php if ($visiteur):
    // Geste gardé pendant l'inscription, fait sur la fiche du résultat (App\Suivi\GesteAttente) ; modèle : recherche.js
    // pose le lien, le titre et la phrase reçus dans le JSON (gestes).
    $invite = static fn (string $geste): string => $modele ? ' href="' . e($entrees['inscription']) . '"' : App\Suivi\GesteAttente::invite($geste, Catalogue::lien($sorte, $tmdb), $titre);
?>
<?php if ($media === 'film'): ?>
        <a class="bouton-secondaire"<?= $invite('vu') ?> data-r="vu"><?= $iconeCoche ?>Vu<span class="sr"> : <?= $nomSr ?>, crée ton compte pour le cocher</span></a>
<?php endif ?>
<?php if ($modele || $media !== 'film'): ?>
        <a class="bouton-secondaire"<?= $invite('vu') ?> data-r="tout-vu"><?= $iconeCoche ?>Tout vu<span class="sr"> : <?= $nomSr ?>, crée ton compte pour cocher tous ses épisodes</span></a>
<?php endif ?>
        <a class="bouton-secondaire"<?= $invite('ajout') ?> data-r="ajout"><?= $iconeAjout ?>Ajouter à Ma liste<span class="sr"> : <?= $nomSr ?>, crée ton compte</span></a>
<?php else: ?>
<?php if ($media === 'film'): ?>
<?php partial('suivi/formulaire', [
    'action' => '/suivi/vu/', 'retour' => $retour, 'champs' => ['media' => 'film', 'id' => $tmdb, 'portee' => 'film'], 'classe' => 'resultat__vu',
    'bouton' => 'bouton-secondaire', 'contenu' => $iconeCoche . '<span data-r="vu-libelle">' . (($ligne['fois'] ?? 0) > 0 ? 'Revu' : 'Vu') . '</span><span class="sr"> : ' . $nomSr . '</span>',
]) ?>
<?php endif ?>
<?php if ($modele || ($media !== 'film' && ($ligne['statut'] ?? null) !== 'vu')): ?>
<?php partial('suivi/formulaire', [
    'action' => '/suivi/vu/', 'retour' => $retour, 'champs' => ['media' => 'serie', 'id' => $tmdb, 'portee' => 'serie'], 'classe' => 'resultat__tout-vu', 'siComplet' => true,
    'confirmer' => 'Tout cocher ' . $titre . ' ?',
    'bouton' => 'bouton-secondaire', 'contenu' => $iconeCoche . 'Tout vu<span class="sr"> : ' . $nomSr . ', cocher tous ses épisodes</span>',
]) ?>
<?php endif ?>
<?php partial('suivi/dans-liste', ['oeuvre' => $cleOeuvre, 'statut' => $ligne['statut'] ?? null, 'nomSr' => $nomSr, 'classe' => 'bouton-secondaire']) ?>
<?php if ($ligne === null): ?>
<?php partial('suivi/formulaire', [
    'action' => '/suivi/statut/', 'retour' => $retour, 'champs' => ['media' => $media, 'id' => $tmdb, 'statut' => 'a_voir'], 'classe' => 'resultat__ajout', 'siAbsent' => true,
    'bouton' => 'bouton-secondaire', 'contenu' => $iconeAjout . 'Ajouter à Ma liste<span class="sr"> : ' . $nomSr . ', dans À voir</span>',
]) ?>
<?php endif ?>
<?php endif ?>
      </div>
<?= $visiteur || $modele ? '' : App\Suivi\Geste::zone($cleOeuvre) ?>
    </li>
<?php
};
/** Liste déroulante native aux couleurs du site : flèche dessinée par-dessus, comportement du navigateur gardé. @param array<string, string> $options */
$liste = static function (string $nom, string $libelle, array $options, string $courant) use ($chevron): void {
?>
        <div class="champ recherche__champ">
          <label for="<?= e($nom) ?>"><?= e($libelle) ?></label>
          <span class="liste-choix">
            <select id="<?= e($nom) ?>" name="<?= e($nom) ?>" autocomplete="off">
<?php foreach ($options as $cle => $texteOption): ?>
              <option value="<?= e((string) $cle) ?>"<?= (string) $cle === $courant ? ' selected' : '' ?>><?= e($texteOption) ?></option>
<?php endforeach ?>
            </select>
            <?= $chevron ?>
          </span>
        </div>
<?php
};
?>
<?php partial('ariane', ['etapes' => [['/', 'Accueil'], ['/recherche/', 'Recherche']]]) ?>
<div class="conteneur recherche" data-recherche-page<?= $visiteur ? '' : ' data-membre' ?>>
  <h1>Recherche</h1>
  <form class="recherche__formulaire" action="/recherche/" method="get" role="search" autocomplete="off" data-recherche-filtres>
    <label for="q">Titre d'un film, d'une série ou d'un anime</label>
    <div class="recherche__ligne">
      <input id="q" name="q" type="search" value="<?= e($texte) ?>" maxlength="100" autocomplete="off" spellcheck="false" enterkeyhint="search">
      <button class="bouton" type="submit"><?php partial('icone', ['nom' => 'recherche']) ?>Chercher</button>
    </div>
<?php // Champs cachés : type (choisi par les liens), affichage ; vides et désactivés au réglage par défaut (adresse courte). ?>
<?php foreach (['type' => $type !== 'tout' ? $type : null, 'vue' => $vue, 'par' => $par] as $nom => $valeur): ?>
    <input type="hidden" name="<?= $nom ?>" value="<?= e((string) $valeur) ?>" data-recherche-<?= $nom ?><?= $valeur === null ? ' disabled' : '' ?>>
<?php endforeach ?>
    <nav class="recherche__types" aria-label="Type de titre">
      <ul class="segment">
<?php foreach ($filtres as $cle => $libelle): ?>
        <li><a href="<?= e($adresse(['type' => $cle !== 'tout' ? $cle : null, 'page' => null])) ?>" data-type="<?= e($cle) ?>"<?= $cle === $type ? ' aria-current="page"' : '' ?>><?= e($libelle) ?></a></li>
<?php endforeach ?>
      </ul>
    </nav>
    <div class="recherche__choix">
<?php $liste('genre', 'Genre', ['' => 'Tous les genres'] + $genres, (string) $genre) ?>
      <fieldset class="recherche__annees">
        <legend>Années de sortie</legend>
        <div class="recherche__annees-champs">
<?php foreach (['de' => ['De', $de], 'a' => ['À', $a]] as $nom => [$libelle, $valeur]): ?>
          <span class="recherche__annee">
            <label for="<?= $nom ?>"><?= $libelle ?></label>
            <input id="<?= $nom ?>" name="<?= $nom ?>" type="number" inputmode="numeric" min="<?= App\Oeuvres\OeuvresController::ANNEE_MIN ?>" max="<?= $anneeMax ?>" step="1" value="<?= $valeur !== null ? $valeur : '' ?>" autocomplete="off">
          </span>
<?php endforeach ?>
        </div>
      </fieldset>
<?php $liste('tri', 'Trier par', $tris, $tri) ?>
<?php $liste('lettre', 'Initiale', $lettres, (string) $lettre) ?>
      <button class="bouton-secondaire recherche__appliquer" type="submit" data-recherche-appliquer>Appliquer</button>
    </div>
  </form>
  <section class="recherche__resultats" aria-labelledby="t-resultats" data-recherche-resultats>
    <div class="recherche__tete">
      <div class="recherche__entete">
        <h2 id="t-resultats" data-r-titre><?= e($titre) ?></h2>
        <p class="recherche__compte<?= $erreur || $limite ? ' etat-oeuvres' : '' ?>" role="status" data-r-statut><?= e($statut) ?></p>
      </div>
      <div class="recherche__affichage">
        <div class="recherche__groupe">
          <span class="recherche__libelle" id="g-vue">Affichage</span>
          <ul class="segment" aria-labelledby="g-vue">
<?php foreach ($vues as $cle => $libelle): ?>
            <li><a href="<?= e($adresse(['vue' => $cle, 'par' => null])) ?>" data-vue="<?= $cle ?>"<?= $cle === $vueCourante ? ' aria-current="true"' : '' ?>><?= $libelle ?></a></li>
<?php endforeach ?>
          </ul>
        </div>
        <div class="recherche__groupe recherche__groupe--par" data-r-par<?= $vueCourante === 'liste' ? ' hidden' : '' ?>>
          <span class="recherche__libelle" id="g-par">Par ligne</span>
          <ul class="segment" aria-labelledby="g-par">
<?php foreach (App\Oeuvres\OeuvresController::PAR_LIGNE as $n): ?>
            <li><a href="<?= e($adresse(['par' => $n])) ?>" data-par="<?= $n ?>"<?= $n === $parCourant ? ' aria-current="true"' : '' ?>><?= $n ?><span class="sr"> titres par ligne</span></a></li>
<?php endforeach ?>
          </ul>
        </div>
      </div>
    </div>
    <p class="recherche__aide" data-r-aide<?= $aide === '' ? ' hidden' : '' ?>><?= e($aide) ?></p>
    <p data-r-vide data-r-sans-filtre<?= $vide && $texte !== '' && $filtre ? '' : ' hidden' ?>><a class="lien" href="<?= e($adresse(['type' => null, 'genre' => null, 'tri' => null, 'de' => null, 'a' => null, 'lettre' => null, 'page' => null])) ?>">Chercher dans tous les types et genres</a></p>
    <p data-r-vide<?= $vide ? '' : ' hidden' ?>>Ou pars d'un genre :</p>
    <nav class="saisons p10-saisons" aria-label="Découvrir par genre" data-r-vide data-r-genres<?= $vide ? '' : ' hidden' ?>>
      <ul>
<?php foreach ($genres as $slug => $nom): ?>
        <li<?= $slug === $genre && $texte === '' ? ' hidden' : '' ?>><a href="<?= e('/recherche/?' . http_build_query(array_filter(['type' => $type !== 'tout' ? $type : null, 'genre' => $slug, 'vue' => $vue, 'par' => $par]), '', '&')) ?>" data-genre="<?= e($slug) ?>"><?= e($nom) ?></a></li>
<?php endforeach ?>
      </ul>
    </nav>
    <ul class="resultats resultats--<?= $vueCourante ?> resultats--par-<?= $parCourant ?>" data-r-liste data-affichage="<?= e(json_encode(['tailles' => $tailles, 'par' => $parDefaut], JSON_THROW_ON_ERROR)) ?>"<?= $nb === 0 ? ' hidden' : '' ?>>
<?php foreach ($resultats as $i => $r) { $resultat($r, (int) $i); } ?>
    </ul>
    <nav class="recherche__pages" aria-label="Pages de résultats" data-r-pages<?= $derniere > 1 ? '' : ' hidden' ?>>
      <a class="bouton-secondaire recherche__pas" href="<?= e($adresse(['page' => $page > 2 ? $page - 1 : null])) ?>" rel="prev" data-r-precedente<?= $page > 1 ? '' : ' hidden' ?>><span class="recherche__retour"><?= $chevron ?></span>Précédente</a>
      <ul class="recherche__numeros" data-r-numeros>
<?php for ($k = $debutBloc; $k <= $finBloc; $k++): ?>
        <li><a href="<?= e($adresse(['page' => $k > 1 ? $k : null])) ?>" data-page="<?= $k ?>"<?= $k === $page ? ' aria-current="page"' : '' ?>><span class="sr">Page </span><?= $k ?></a></li>
<?php endfor ?>
      </ul>
      <a class="bouton-secondaire recherche__pas" href="<?= e($adresse(['page' => min($page + 1, max(1, $derniere))])) ?>" rel="next" data-r-suivante<?= $page < $derniere ? '' : ' hidden' ?>>Suivante<?= $chevron ?></a>
    </nav>
  </section>
  <template data-modele-resultat>
<?php $resultat(null); ?>
  </template>
</div>
