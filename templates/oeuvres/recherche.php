<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Recherche (F4, F34) : un champ, type en liens réels (4 choix), genre et tri en listes déroulantes (au-delà de 7
 * choix), tout dans l'adresse (?q=&type=&genre=&tri=&page=) : la page marche sans JavaScript (bouton « Appliquer »).
 * Sans texte tapé : découverte par type et genre (TMDB /discover). Avec JavaScript (recherche.js) : résultats mis à jour
 * sans recharger, par /recherche/resultats.json (mêmes données), l'adresse suit.
 * Chaque résultat : lien vers la fiche, état du titre pour le membre (« Vu 2× », « En cours », « À voir »), bouton « Vu »
 * sur un film (P1), « Tout vu » sur une série ou un anime pas fini (coche tous ses épisodes diffusés, comme « Tout cocher
 * la série » de la fiche, question posée avant avec JavaScript, « Annuler » ensuite), et « Ajouter à Ma liste » (À voir)
 * sur un titre absent de la liste, remplacé par « Dans Ma liste » (lien vers Ma liste) dès qu'il y est (décision du
 * 2026-12-08). États : sans résultat, erreur de TMDB, limite.
 * Le modèle d'un résultat (template) sert à recherche.js ; textes posés par textContent, jamais de HTML reçu.
 * @var string $texte @var string $type @var ?string $genre @var string $tri @var int $page @var int $pages @var int $total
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
$tris = ['pertinence' => $texte !== '' ? 'Pertinence' : 'Popularité', 'popularite' => 'Popularité', 'note' => 'Note', 'annee' => 'Année'];
if ($texte === '') {
    unset($tris['popularite']);
}
$adresse = static fn (string $t, int $p = 1): string => '/recherche/?' . http_build_query(array_filter([
    'q' => $texte !== '' ? $texte : null, 'type' => $t !== 'tout' ? $t : null, 'genre' => $genre,
    'tri' => $tri !== 'pertinence' ? $tri : null, 'page' => $p > 1 ? $p : null,
]), '', '&');
$nb = count($resultats);
$vide = $nb === 0 && !$erreur && !$limite;
$statut = match (true) {
    $erreur => 'La recherche passe par TMDB, qui ne répond pas pour le moment. Réessaie dans une minute.',
    $limite => 'Beaucoup de recherches d\'un coup : attends une minute avant de recommencer.',
    $nb === 0 => $texte !== '' ? 'Rien trouvé. Vérifie l\'orthographe, tape un seul mot du titre ou essaie son titre original.' : 'Rien à proposer avec ces filtres. Change de type ou de genre.',
    $texte !== '' => $pages > 1 ? 'Page ' . $page . ' sur ' . $pages : ($nb > 1 ? $nb . ' titres trouvés' : '1 titre trouvé'),
    default => match ($tri) { 'note' => 'Les mieux notés', 'annee' => 'Les plus récents', default => 'Les plus populaires du moment' } . ($pages > 1 ? ', page ' . $page . ' sur ' . $pages : ''),
};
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
$resultat = static function (?array $r, int $rang = 0) use ($suivis, $visiteur, $entrees, $retour, $iconeCoche, $iconeAjout): void {
    $modele = $r === null;
    $sorte = $modele ? 'film' : (string) $r['type'];
    $titre = $modele ? '' : (string) $r['titre'];
    $media = $modele ? 'film' : (string) $r['media'];
    $tmdb = $modele ? 0 : (int) $r['tmdb_id'];
    $image = $modele ? null : Affiches::attributs('oeuvre', (int) $r['id'], Affiches::AFFICHE_PETITE, is_string($r['affiche']) ? $r['affiche'] : null, '(min-width: 48rem) 9rem, 6.5rem');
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
?>
<?php partial('ariane', ['etapes' => [['/', 'Accueil'], ['/recherche/', 'Recherche']]]) ?>
<div class="conteneur recherche" data-recherche-page<?= $visiteur ? '' : ' data-membre' ?>>
  <h1>Recherche</h1>
  <form class="recherche__formulaire" action="/recherche/" method="get" role="search" data-recherche-filtres>
    <label for="q">Titre d'un film, d'une série ou d'un anime</label>
    <div class="recherche__ligne">
      <input id="q" name="q" type="search" value="<?= e($texte) ?>" maxlength="100" autocomplete="off" spellcheck="false" enterkeyhint="search">
      <button class="bouton" type="submit"><?php partial('icone', ['nom' => 'recherche']) ?>Chercher</button>
    </div>
<?php if ($type !== 'tout'): ?>
    <input type="hidden" name="type" value="<?= e($type) ?>" data-recherche-type>
<?php else: ?>
    <input type="hidden" name="type" value="" data-recherche-type disabled>
<?php endif ?>
    <div class="recherche__reglages">
      <nav class="saisons p10-saisons recherche__types" aria-label="Type de titre">
        <ul>
<?php foreach ($filtres as $cle => $libelle): ?>
          <li><a href="<?= e($adresse($cle)) ?>" data-type="<?= e($cle) ?>"<?= $cle === $type ? ' aria-current="page"' : '' ?>><?= e($libelle) ?></a></li>
<?php endforeach ?>
        </ul>
      </nav>
      <div class="recherche__choix">
        <div class="champ">
          <label for="genre">Genre</label>
          <select id="genre" name="genre">
            <option value="">Tous les genres</option>
<?php foreach ($genres as $slug => $nom): ?>
            <option value="<?= e($slug) ?>"<?= $slug === $genre ? ' selected' : '' ?>><?= e($nom) ?></option>
<?php endforeach ?>
          </select>
        </div>
        <div class="champ">
          <label for="tri">Trier par</label>
          <select id="tri" name="tri">
<?php foreach ($tris as $cle => $libelle): ?>
            <option value="<?= e($cle) ?>"<?= $cle === $tri ? ' selected' : '' ?>><?= e($libelle) ?></option>
<?php endforeach ?>
          </select>
        </div>
        <button class="bouton-secondaire recherche__appliquer" type="submit" data-recherche-appliquer>Appliquer</button>
      </div>
    </div>
  </form>
  <section class="recherche__resultats" aria-labelledby="t-resultats" data-recherche-resultats>
    <h2 id="t-resultats" data-r-titre><?= $texte !== '' ? ($vide ? 'Rien trouvé pour « ' : 'Résultats pour « ') . e($texte) . ' »' : ($vide ? 'À découvrir : rien avec ces filtres' : 'À découvrir') ?></h2>
    <p class="recherche__compte<?= $erreur || $limite ? ' etat-oeuvres' : '' ?>" role="status" data-r-statut><?= e($statut) ?></p>
    <p data-r-vide data-r-sans-filtre<?= $vide && $texte !== '' && ($type !== 'tout' || $genre !== null) ? '' : ' hidden' ?>><a class="lien" href="<?= e('/recherche/?' . http_build_query(['q' => $texte], '', '&')) ?>">Chercher dans tous les types et genres</a></p>
    <p data-r-vide<?= $vide ? '' : ' hidden' ?>>Ou pars d'un genre :</p>
    <nav class="saisons p10-saisons" aria-label="Découvrir par genre" data-r-vide data-r-genres<?= $vide ? '' : ' hidden' ?>>
      <ul>
<?php foreach ($genres as $slug => $nom): ?>
        <li<?= $slug === $genre && $texte === '' ? ' hidden' : '' ?>><a href="<?= e('/recherche/?' . http_build_query(array_filter(['type' => $type !== 'tout' ? $type : null, 'genre' => $slug]), '', '&')) ?>" data-genre="<?= e($slug) ?>"><?= e($nom) ?></a></li>
<?php endforeach ?>
      </ul>
    </nav>
    <ul class="resultats" data-r-liste<?= $nb === 0 ? ' hidden' : '' ?>>
<?php foreach ($resultats as $i => $r) { $resultat($r, (int) $i); } ?>
    </ul>
    <nav class="recherche__pages" aria-label="Pages de résultats" data-r-pages<?= $pages > 1 ? '' : ' hidden' ?>>
      <a class="bouton-secondaire" href="<?= e($adresse($type, max(1, $page - 1))) ?>" rel="prev" data-r-precedente<?= $page > 1 ? '' : ' hidden' ?>>Page précédente</a>
      <a class="bouton-secondaire" href="<?= e($adresse($type, $page + 1)) ?>" rel="next" data-r-suivante<?= $page < min($pages, 50) ? '' : ' hidden' ?>>Page suivante</a>
    </nav>
  </section>
  <template data-modele-resultat>
<?php $resultat(null); ?>
  </template>
</div>
