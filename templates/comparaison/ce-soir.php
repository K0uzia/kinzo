<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * « Ce soir » /ce-soir/ (F22, P8 ; maquette docs/maquettes/ce-soir.md, piste 10) : formulaire GET (amis présents,
 * temps disponible, « Trouver »), puis les propositions tirées des listes À voir, chacune avec « On lance » (POST).
 * Propositions masquées tant que le formulaire n'est pas envoyé. Après l'envoi, le formulaire se replie en une ligne
 * de résumé (details, sans script) et la première proposition passe en vedette, « On lance » en bouton principal.
 * Sans ami : Kinzo pioche dans la seule liste du membre. Avec la barre du bas (téléphone), Ce soir est un sous-onglet de
 * Ma liste (décision du 2026-12-09) : sous-navigation Ma liste, centrée comme le titre ; sur grand écran, l'en-tête suffit.
 * @var list<array{id: int, pseudo: string, avatar: string, visibilite: string, depuis: string}> $amis amis qu'on peut cocher
 * @var int $caches amis au profil privé, absents @var list<string> $presents pseudos cochés @var ?string $temps
 * @var ?array{titres: list<array{id: int, media: string, type: string, tmdb_id: int, titre: string, affiche: ?string, fond: ?string, duree: int, episodes: ?int, listes: int, qui: list<string>}>, total: int, listes: int, vides: bool, communs: int} $propositions
 */
use App\Comparaison\CeSoir;
use App\Core\Csrf;
use App\Oeuvres\Affiches;
use App\Oeuvres\Catalogue;
use App\Oeuvres\Format;
use App\Social\VuAvec;
use App\Suivi\Suivi;

$choisi = $temps ?? CeSoir::TEMPS_DEFAUT;
$libelleTemps = CeSoir::TEMPS[$choisi][1];
$plusLong = $temps !== null ? CeSoir::plusLong($temps) : null;
$adresse = static fn (string $t): string => '/ce-soir/?' . http_build_query(['avec' => $presents, 'temps' => $t]) . '#t-ce-soir';
$envoye = $propositions !== null;
$n = $propositions['listes'] ?? 1;
$tempsTexte = $temps === 'nuit' ? 'toute la nuit' : 'en ' . $libelleTemps;
$resume = ($presents === [] ? 'Toi seul' : 'Avec ' . VuAvec::noms($presents)) . ', ' . $tempsTexte;

/** Le formulaire, ouvert avant l'envoi, replié dans le résumé après. */
$formulaire = static function () use ($amis, $caches, $presents, $choisi): void {
?>
    <form class="ce-soir__formulaire" method="get" action="/ce-soir/#t-ce-soir">
      <fieldset class="ce-soir__groupe">
        <legend>Avec qui&nbsp;?</legend>
<?php if ($amis === []): ?>
        <p class="p10-sous ce-soir__aide">Pas encore d'ami à cocher : Kinzo pioche dans ta seule liste. <a class="lien" href="/amis/">Ajouter un ami</a></p>
<?php else: ?>
        <ul class="vu-avec__amis ce-soir__amis">
<?php foreach ($amis as $a): $id = 'cs-' . $a['pseudo']; ?>
          <li>
            <input id="<?= e($id) ?>" type="checkbox" name="avec[]" value="<?= e($a['pseudo']) ?>"<?= in_array($a['pseudo'], $presents, true) ? ' checked' : '' ?>>
            <label for="<?= e($id) ?>"><span class="avatar amis__avatar"><?php partial('avatar', ['avatar' => $a['avatar']]) ?></span><?= e($a['pseudo']) ?></label>
          </li>
<?php endforeach ?>
        </ul>
        <p class="p10-sous ce-soir__aide"><?= CeSoir::AMIS_MAX ?> amis au plus. Personne de coché : ta liste seule.<?php if ($caches > 0): ?> <?= $caches > 1 ? $caches . ' amis ont un profil privé : leurs listes restent' : 'Un ami a un profil privé : sa liste reste' ?> à eux.<?php endif ?></p>
<?php endif ?>
      </fieldset>
      <fieldset class="ce-soir__groupe">
        <legend>Combien de temps&nbsp;?</legend>
        <div class="ce-soir__temps segment">
<?php foreach (CeSoir::TEMPS as $valeur => [, $libelle]): $id = 'cs-temps-' . $valeur; ?>
          <span><input id="<?= e($id) ?>" type="radio" name="temps" value="<?= e((string) $valeur) ?>"<?= (string) $valeur === $choisi ? ' checked' : '' ?>><label for="<?= e($id) ?>"><?= e($libelle) ?></label></span>
<?php endforeach ?>
        </div>
      </fieldset>
      <button class="bouton ce-soir__trouver" type="submit">Trouver</button>
    </form>
<?php
};

/** Une proposition ; $vedette : grande image 16:9 (sinon l'affiche), « On lance » en bouton principal. */
$carte = static function (array $t, bool $vedette) use ($presents, $n): void {
    $lien = Catalogue::lien($t['type'], $t['tmdb_id']);
    $paysage = $vedette ? Affiches::attributs('oeuvre', $t['id'], Affiches::FOND, $t['fond'], '(min-width: 64rem) 36rem, (min-width: 48rem) 55vw, 100vw') : null;
    $img = $paysage === null ? Affiches::attributs('oeuvre', $t['id'], $vedette ? Affiches::AFFICHE : Affiches::AFFICHE_PETITE, $t['affiche'], $vedette ? '(min-width: 48rem) 12rem, 8rem' : '(min-width: 48rem) 7rem, 4rem') : null;
    $balise = $vedette ? 'h2' : 'h3';
?>
<?php if ($paysage !== null): ?>
        <a class="ce-soir__paysage" href="<?= e($lien) ?>" tabindex="-1" aria-hidden="true">
          <span class="image169 image169--<?= e($t['type']) ?>"><img <?= $paysage ?> alt="" width="780" height="439" decoding="async"></span>
        </a>
<?php else: ?>
        <a class="ce-soir__affiche" href="<?= e($lien) ?>" tabindex="-1" aria-hidden="true">
          <span class="affiche affiche--<?= e($t['type']) ?> suivi-affiche"><?php if ($img !== null): ?><img <?= $img ?> alt="" width="<?= $vedette ? 342 : 185 ?>" height="<?= $vedette ? 513 : 278 ?>"<?= $vedette ? '' : ' loading="lazy"' ?> decoding="async"><?php else: ?><span class="affiche__titre"><?= e($t['titre']) ?></span><?php endif ?></span>
        </a>
<?php endif ?>
        <div class="ce-soir__texte">
<?php if ($vedette): ?>
          <p class="p10-pastille ce-soir__sur-titre">Notre idée</p>
<?php endif ?>
          <<?= $balise ?> class="ce-soir__titre"<?= $vedette ? ' id="t-vedette"' : '' ?>><a href="<?= e($lien) ?>"><?= e($t['titre']) ?></a></<?= $balise ?>>
          <p class="ce-soir__duree-texte"><span class="pastille<?= $t['type'] !== 'film' ? ' pastille--' . e($t['type']) : '' ?>"><?= e(Format::type($t['type'])) ?></span><?php if ($t['media'] === 'film'): ?><strong><?= e(Format::duree($t['duree'])) ?></strong><?php else: ?><strong class="insecable">Épisodes de <?= e(Format::duree($t['duree'])) ?></strong><?php if ($t['episodes'] !== null): ?><span><?= $t['episodes'] > 1 ? $t['episodes'] . ' épisodes tiennent dans la soirée' : 'un seul épisode tient dans la soirée' ?></span><?php endif ?><?php endif ?></p>
<?php if ($n > 2): ?>
          <p class="p10-sous ce-soir__qui">Dans <?= $t['listes'] ?> listes sur <?= $n ?> : <?= e(VuAvec::noms($t['qui'])) ?></p>
<?php endif ?>
          <form class="ce-soir__lancer" method="post" action="/ce-soir/lancer/">
<?= Csrf::field() ?>
            <input type="hidden" name="media" value="<?= e($t['media']) ?>">
            <input type="hidden" name="id" value="<?= $t['tmdb_id'] ?>">
            <input type="hidden" name="cle" value="<?= e(Suivi::cle()) ?>">
<?php foreach ($presents as $pseudo): ?>
            <input type="hidden" name="avec[]" value="<?= e($pseudo) ?>">
<?php endforeach ?>
            <button class="<?= $vedette ? 'bouton' : 'bouton-secondaire' ?>" type="submit">On lance<span class="sr"> : <?= e(Format::titrePrecis((string) $t['titre'], (string) $t['type'], isset($t['annee']) ? (int) $t['annee'] : null)) ?></span></button>
          </form>
<?php if ($vedette): ?>
          <p class="p10-sous ce-soir__note">« On lance » met le titre dans ta liste<?= $presents !== [] ? ' et note avec qui tu le regardes' : '' ?> ; une série passe En cours. Les listes de tes amis ne bougent pas.</p>
<?php endif ?>
        </div>
<?php
};
?>
<?php partial('ariane', ['etapes' => [['/', 'Accueil'], ['/ce-soir/', 'Ce soir']]]) ?>
<?php partial('sous-nav', ['espace' => 'liste', 'courante' => '/ce-soir/', 'telephone' => true, 'centree' => true]) ?>
<div class="conteneur ce-soir<?= $envoye ? ' ce-soir--envoye' : '' ?>">
  <section class="ce-soir__tete page-tete" aria-labelledby="t-ce-soir">
    <h1 id="t-ce-soir">On regarde quoi ce soir&nbsp;?</h1>
<?php if (!$envoye): ?>
    <p class="page-tete__intro">Coche qui est là et le temps que vous avez : Kinzo pioche dans vos listes À voir ce qui tient dans la soirée.</p>
<?php $formulaire() ?>
<?php else: ?>
    <details class="ce-soir__reglage">
      <summary><span class="ce-soir__resume-choix"><?= e($resume) ?></span><span class="ce-soir__modifier">Modifier<?php partial('icone', ['nom' => 'chevron']) ?></span></summary>
<?php $formulaire() ?>
    </details>
<?php endif ?>
  </section>
<?php if ($envoye): $liste = $propositions['titres']; ?>
  <section class="ce-soir__idees" id="idees" aria-labelledby="<?= $liste === [] ? 't-idees' : 't-vedette' ?>">
<?php if ($liste === []): ?>
    <div class="ce-soir__vide">
      <p class="amis-vide__avatars" aria-hidden="true"><?php foreach (['fauteuil', 'projecteur', 'soda'] as $dessin): ?><span class="avatar"><?php partial('avatar', ['avatar' => $dessin]) ?></span><?php endforeach ?></p>
      <h2 id="t-idees">Rien pour ce soir</h2>
<?php if ($propositions['vides']): ?>
      <p><?= $n > 1 ? 'Vos listes À voir sont vides.' : 'Ta liste À voir est vide.' ?> Ajoute des titres depuis la recherche, puis reviens.</p>
      <a class="lien-fleche" href="/recherche/">Chercher un titre<?php partial('icone', ['nom' => 'chevron']) ?></a>
<?php elseif ($propositions['communs'] === 0): ?>
      <p>Aucun titre n'est dans deux de vos listes À voir. Ajoute des titres depuis la recherche, ou coche d'autres amis.</p>
      <a class="lien-fleche" href="/recherche/">Chercher un titre<?php partial('icone', ['nom' => 'chevron']) ?></a>
<?php else: ?>
      <p><?= $n > 1 ? 'Rien en commun qui tienne dans ce temps.' : 'Rien dans ta liste qui tienne dans ce temps.' ?><?= $plusLong !== null ? ' Essaie plus long.' : '' ?></p>
<?php if ($plusLong !== null): ?>
      <a class="lien-fleche" href="<?= e($adresse($plusLong)) ?>">Essayer <?= e(mb_strtolower(CeSoir::TEMPS[$plusLong][1])) ?><?php partial('icone', ['nom' => 'chevron']) ?></a>
<?php endif ?>
<?php endif ?>
    </div>
<?php else: ?>
    <p class="p10-sous ce-soir__resume"><?= $propositions['total'] > 1 ? $propositions['total'] . ' idées' : 'Une idée' ?> <?= e($tempsTexte) ?>, tirée<?= $propositions['total'] > 1 ? 's' : '' ?> de <?= $n > 1 ? ($n === 2 ? 'vos deux listes' : 'vos ' . $n . ' listes') : 'ta liste' ?> À voir<?= $propositions['total'] > count($liste) ? ' ; voici les ' . count($liste) . ' premières' : '' ?>.</p>
    <article class="ce-soir__vedette<?= $liste[0]['fond'] !== null ? ' ce-soir__vedette--paysage' : '' ?>" aria-labelledby="t-vedette">
<?php $carte($liste[0], true) ?>
    </article>
<?php if (count($liste) > 1): ?>
    <h2 class="ce-soir__autres-titre" id="t-autres">Ou alors</h2>
    <ul class="ce-soir__liste" aria-labelledby="t-autres">
<?php foreach (array_slice($liste, 1) as $t): ?>
      <li class="ce-soir__idee">
<?php $carte($t, false) ?>
      </li>
<?php endforeach ?>
    </ul>
<?php endif ?>
<?php endif ?>
  </section>
<?php endif ?>
</div>
