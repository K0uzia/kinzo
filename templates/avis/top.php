<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Top 10 d'un profil, /@pseudo/top/ (F37 ; maquette docs/maquettes/@pseudo-top.md) : choix du top (Films, Séries,
 * Anime, Mixte, liens réels), classement numéroté (rang en grand chiffre ambre, affiche, titre, phrase facultative).
 * Propriétaire : ordre modifiable par les boutons Monter et Descendre (formulaires, sans JavaScript) et, avec
 * JavaScript, par la poignée (glisser, ou clavier : brique composants/liste-reordonnable, public/assets/js/top.js),
 * phrase modifiable (volet), retrait. Les titres s'ajoutent depuis leur fiche. Top vide : une phrase et une action.
 * Tête compacte et onglets de la famille du profil (social/profil-entete, maquette docs/maquettes/profil.md) ;
 * feuilles avis.css, top.css, profil.css et profil-onglets.css chargées par le contrôleur (AvisController::top).
 * @var array{id: int, pseudo: string, avatar: string, visibilite: string} $profil @var bool $moi @var string $liste
 * @var array<string, int> $comptes
 * @var list<array{cle: string, media: string, tmdb_id: int, rang: int, phrase: ?string, oeuvre: ?array{id: int, type: string, titre: string, affiche: ?string, annee: ?int}}> $titres
 * @var ?array{message: string, type: string, cible: string} $message @var array<string, array{texte: string, erreur: string}> $saisies
 */
use App\Avis\AvisController;
use App\Avis\Top;
use App\Core\Csrf;
use App\Oeuvres\Affiches;
use App\Oeuvres\Catalogue;
use App\Oeuvres\Format;

$p = $profil['pseudo'];
// « Top 10 d'essai_suivi », « Top 10 de lea ».
$de = preg_match('/^[aeiouyh]/', $p) === 1 ? 'd\'' . $p : 'de ' . $p;
$nom = mb_strtolower(Top::LISTES[$liste]);
$n = count($titres);
$fleche = static fn (string $d): string => '<svg class="ico" width="1.25em" height="1.25em" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="' . ($d === 'haut' ? 'M12 19V5M6 11l6-6 6 6' : 'M12 5v14M6 13l6 6 6-6') . '" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
$poignee = '<svg class="ico" width="1.25em" height="1.25em" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="9" cy="6" r="1.6"/><circle cx="15" cy="6" r="1.6"/><circle cx="9" cy="12" r="1.6"/><circle cx="15" cy="12" r="1.6"/><circle cx="9" cy="18" r="1.6"/><circle cx="15" cy="18" r="1.6"/></svg>';
$crayon = '<svg class="ico" width="1em" height="1em" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M4 20h4L19 9l-4-4L4 16v4zM13.5 6.5l4 4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
$champs = static fn (string $cle): string => Csrf::field() . '<input type="hidden" name="liste" value="' . e($liste) . '"><input type="hidden" name="cle" value="' . e($cle) . '">';
$ancre = static fn (string $cle): string => 'top-' . str_replace(':', '-', $cle);
$visiblePar = match ($profil['visibilite']) { 'public' => 'Visible de tous les membres de Kinzo, comme ' . ($moi ? 'ton' : 'son') . ' profil.', 'amis' => 'Visible de ' . ($moi ? 'tes' : 'ses') . ' amis, comme ' . ($moi ? 'ton' : 'son') . ' profil.', default => 'Visible de toi seul, comme ton profil.' };
$lecteur = (int) (App\Membre\MembreAuth::current()['id'] ?? 0);
$relation = App\Social\Profils::relation($lecteur, $profil['id']);
$ami = $relation === 'amis';
$messageEn = static fn (string $cle): bool => $message !== null && $message['cible'] === $cle;
?>
<?php partial('ariane', ['etapes' => [['/', 'Accueil'], ['/@' . $p . '/', $p], [current_path(), 'Top 10']]]) ?>
<?= App\Core\View::capture('social/profil-entete', ['profil' => $profil, 'relation' => $relation, 'compatibilite' => $moi ? null : App\Social\Amis::compatibilite($lecteur, $profil['id']), 'titre' => $moi ? 'Mon top 10' : 'Top 10 ' . $de, 'courante' => 'top', 'retour' => '/@' . $p . '/top/']) ?>
<div class="conteneur top<?= $moi ? '' : ' top--lecture' ?>">
  <div class="top__tete">
<?php if ($message !== null && ($message['cible'] === 'top' || !in_array($message['cible'], array_column($titres, 'cle'), true))): ?>
<?php partial('messages', ['messages' => [$message]]) ?>
<?php endif ?>
<?php $montrees = array_filter(array_keys(Top::LISTES), static fn (string $cle): bool => $moi || $cle === $liste || ($comptes[$cle] ?? 0) > 0); ?>
<?php if (count($montrees) > 1): ?>
    <nav class="top-choix" aria-label="Choix du top">
      <ul class="segment">
<?php foreach (Top::LISTES as $cle => $libelle): if (!$moi && $cle !== $liste && ($comptes[$cle] ?? 0) === 0) continue; ?>
        <li><a href="<?= e(AvisController::adresseTop($p, $cle)) ?>"<?= $cle === $liste ? ' aria-current="page"' : '' ?>><?= e($libelle) ?> <span class="segment__nombre"><?= $comptes[$cle] ?? 0 ?><span class="sr"> sur 10</span></span></a></li>
<?php endforeach ?>
      </ul>
    </nav>
<?php endif ?>
  </div>
<?php if ($titres === []): ?>
  <section class="suivi-vide top-vide" aria-labelledby="t-vide">
<?php if ($moi): ?>
    <span class="suivi-vide__icone" aria-hidden="true"><?php partial('icone', ['nom' => 'stats']) ?></span>
    <h2 class="top-vide__titre" id="t-vide">Ton top 10 <?= e($nom) ?> est vide.</h2>
    <p class="suivi-vide__texte">Ouvre la fiche d'un titre de ta liste : « Ajouter à mon top » le place ici, puis tu le ranges.</p>
    <a class="bouton" href="/recherche/"><?php partial('icone', ['nom' => 'recherche']) ?>Chercher un titre</a>
<?php else: ?>
    <span class="avatar top-vide__avatar"><?php partial('avatar', ['avatar' => $profil['avatar']]) ?></span>
    <h2 class="top-vide__titre" id="t-vide"><?= e($p) ?> n'a pas encore de top <?= e($nom) ?>.</h2>
<?php $autres = array_filter($comptes, static fn (int $c): bool => $c > 0); ?>
    <p class="suivi-vide__texte"><?php if ($autres !== []): ?>Essaie <a class="lien" href="<?= e(AvisController::adresseTop($p, (string) array_key_first($autres))) ?>">son top <?= e(mb_strtolower(Top::LISTES[(string) array_key_first($autres)])) ?></a>, ou <?php else: ?>Rien de rangé pour l'instant. <?php endif ?><a class="lien" href="/@<?= e($p) ?>/">retourne sur son profil</a>.</p>
<?php endif ?>
  </section>
<?php else: ?>
  <div class="top-corps">
  <section class="top-classement" id="top" aria-labelledby="t-classement"<?php if ($moi && $n > 1): ?> data-reord data-reord-url="/suivi/top/ordre/" data-reord-liste-nom="<?= e($liste) ?>" data-reord-jeton="<?= e(Csrf::token()) ?>"<?php endif ?>>
    <h2 class="sr" id="t-classement">Classement : top <?= e($nom) ?>, <?= $n ?> titre<?= $n > 1 ? 's' : '' ?></h2>
<?php if ($moi && $n > 1): ?>
    <p class="top-message" role="status" hidden data-reord-message><span data-reord-message-texte></span></p>
<?php endif ?>
<?php // Tailles d'affiche du n° 1 et des autres, relues par top.js qui les échange quand la vedette change sans recharger.
$tailles = ['premier' => '(min-width: 48rem) 9rem, 6rem', 'autre' => '(min-width: 48rem) 7.5rem, 5rem']; ?>
    <ol class="top-liste" data-reord-liste data-top-tailles-premier="<?= e($tailles['premier']) ?>" data-top-tailles="<?= e($tailles['autre']) ?>">
<?php foreach ($titres as $i => $t):
    $o = $t['oeuvre'];
    $titre = $o['titre'] ?? 'Titre indisponible pour le moment';
    $sorte = $o['type'] ?? ($t['media'] === 'film' ? 'film' : 'serie');
    $lien = Catalogue::lien($sorte, $t['tmdb_id']);
    $image = $o !== null ? Affiches::attributs('oeuvre', $o['id'], Affiches::AFFICHE, $o['affiche'], $tailles[$i === 0 ? 'premier' : 'autre']) : null;
    $saisie = $saisies[$liste . '|' . $t['cle']] ?? null;
    $idPhrase = 'phrase-' . $ancre($t['cle']);
?>
      <li class="top-ligne<?= $i === 0 ? ' top-ligne--premier' : '' ?>" id="<?= e($ancre($t['cle'])) ?>" data-reord-item data-id="<?= e($t['cle']) ?>">
<?php if ($moi && $n > 1): ?>
        <button class="top-ligne__poignee" type="button" aria-pressed="false" aria-describedby="top-aide" hidden data-reord-poignee><?= $poignee ?><span class="sr">Déplacer « <?= e($titre) ?> »</span></button>
<?php endif ?>
        <span class="top-ligne__rang" aria-hidden="true" data-reord-rang><?= $i + 1 ?></span>
        <a class="affiche affiche--<?= e($sorte) ?> top-ligne__affiche" href="<?= e($lien) ?>" tabindex="-1" aria-hidden="true">
<?php if ($image !== null): ?>
          <img <?= $image ?> alt="" width="342" height="513" loading="lazy" decoding="async">
<?php else: ?>
          <span class="affiche__titre"><?= e($titre) ?></span>
<?php endif ?>
        </a>
        <div class="top-ligne__texte">
          <p class="top-ligne__titre"><a href="<?= e($lien) ?>" data-reord-nom><?= e($titre) ?></a></p>
          <p class="top-ligne__meta"><?= e(Format::types($sorte, (bool) ($o['filmAnime'] ?? false))) ?><?= ($o['annee'] ?? null) !== null ? ' · ' . (int) $o['annee'] : '' ?></p>
<?php if ($t['phrase'] !== null): ?>
          <p class="top-ligne__phrase"><?= e($t['phrase']) ?></p>
<?php endif ?>
<?php if ($messageEn($t['cle'])): ?>
<?php partial('messages', ['messages' => [$message]]) ?>
<?php endif ?>
        </div>
<?php if ($moi): ?>
        <div class="top-ligne__outils">
<?php if ($n > 1): ?>
            <form class="top-ligne__sens" method="post" action="/suivi/top/ordre/">
<?= $champs($t['cle']) ?>
              <button class="top-ligne__bouton" type="submit" name="sens" value="haut" data-reord-sens="haut"<?= $i === 0 ? ' disabled' : '' ?>><?= $fleche('haut') ?><span class="sr">Monter « <?= e($titre) ?> »</span></button>
              <button class="top-ligne__bouton" type="submit" name="sens" value="bas" data-reord-sens="bas"<?= $i === $n - 1 ? ' disabled' : '' ?>><?= $fleche('bas') ?><span class="sr">Descendre « <?= e($titre) ?> »</span></button>
            </form>
<?php endif ?>
            <details class="top-ligne__volet"<?= $saisie !== null ? ' open' : '' ?>>
              <summary><?= $crayon ?><?= $t['phrase'] === null ? 'Ajouter une phrase' : 'Changer la phrase' ?><span class="sr"> : <?= e($titre) ?></span></summary>
              <form class="top-ligne__phrase-form" method="post" action="/suivi/top/phrase/">
<?= $champs($t['cle']) ?>
                <label for="<?= e($idPhrase) ?>">Pourquoi ce titre ? <span class="p10-sous">(<?= Top::PHRASE_MAX ?> caractères au plus, vide pour la retirer)</span></label>
<?php if ($saisie !== null): ?>
                <p class="avis__erreur" id="<?= e($idPhrase) ?>-erreur"><?= e($saisie['erreur']) ?></p>
<?php endif ?>
                <div class="avis__ligne">
                  <input class="avis__champ" type="text" id="<?= e($idPhrase) ?>" name="phrase" maxlength="<?= Top::PHRASE_MAX ?>" autocomplete="off" value="<?= e($saisie['texte'] ?? ($t['phrase'] ?? '')) ?>"<?= $saisie !== null ? ' aria-invalid="true" aria-describedby="' . e($idPhrase) . '-erreur"' . autofocus_erreur(true) : '' ?>>
                  <button class="bouton-secondaire" type="submit">Enregistrer</button>
                </div>
              </form>
            </details>
            <form class="top-ligne__retirer" method="post" action="/suivi/top/retirer/">
<?= $champs($t['cle']) ?>
              <button class="avis__lien-bouton" type="submit">Retirer<span class="sr"> « <?= e($titre) ?> » du top</span></button>
            </form>
        </div>
<?php endif ?>
      </li>
<?php endforeach ?>
    </ol>
<?php if ($moi && $n > 1): ?>
    <p class="sr" aria-live="assertive" data-reord-annonce></p>
<?php endif ?>
  </section>
  <aside class="p10-carte top-cote" aria-labelledby="t-cote">
    <div class="top-cote__qui">
      <p class="top-cote__pseudo" id="t-cote"><?= $moi ? 'Ton classement' : 'Le classement ' . e($de) ?></p>
    </div>
    <p class="top-cote__texte"><?= e($visiblePar) ?></p>
<?php if ($moi && $n > 1): ?>
    <details class="top-aide">
      <summary>Comment ranger</summary>
      <p id="top-aide">Les flèches montent ou descendent un titre d'une place. Avec la poignée : glisse le titre, ou au clavier Espace pour le saisir, flèches pour le déplacer, Espace pour le poser, Échap pour annuler.</p>
    </details>
<?php endif ?>
<?php if ($moi && $n < Top::TAILLE): ?>
    <p class="top-cote__texte">Encore <?= Top::TAILLE - $n ?> place<?= Top::TAILLE - $n > 1 ? 's' : '' ?> : ajoute un titre depuis sa fiche, avec « Ajouter à mon top ».</p>
<?php endif ?>
<?php if (($moi && $n < Top::TAILLE) || $ami): ?>
    <ul class="top-cote__liens">
<?php if ($moi && $n < Top::TAILLE): ?>
      <li><a class="lien-fleche" href="/recherche/">Chercher un titre<?php partial('icone', ['nom' => 'chevron']) ?></a></li>
<?php endif ?>
<?php if ($ami): ?>
      <li><a class="lien-fleche" href="/@<?= e($p) ?>/vs/">Comparer vos titres<?php partial('icone', ['nom' => 'chevron']) ?></a></li>
<?php endif ?>
    </ul>
<?php endif ?>
  </aside>
  </div>
<?php endif ?>
</div>
