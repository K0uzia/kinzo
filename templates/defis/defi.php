<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Un défi /defis/{slug}/ (F24, P9 ; maquette docs/maquettes/defis-fiche.md) : tête centrée (origine ou auteur, nom,
 * description, période et temps), règle en clair, progression à paliers (rejoint), badges à gagner, actions (Rejoindre,
 * Quitter ; cœur, vote et Signaler d'un défi de membre), classement entre amis, titres à cocher (source visible), titres
 * qui comptent déjà ; chez l'auteur : Modifier, Supprimer (comme Signaler : en fenêtre avec JavaScript, avis-fenetre.js ;
 * dans la page sans lui). Chaque affiche (à cocher, comptée, idée, mosaïque du haut)
 * est un lien vers la fiche de son titre (décision du 2026-12-08) ; sous une affiche à cocher, « Vu » est un vrai
 * formulaire (suivi.js) ; après une coche ou un envoi, les zones se relisent sans rechargement (zones.js) : bande
 * d'affiches, tête et progression, badges, actions, entre amis, titres qui comptent, titres à cocher et idées.
 * @var array<string, mixed> $defi @var bool $moi @var bool $participe @var ?string $depuis jour d'où ses visionnages comptent
 * (Defis::rejointLe) @var array<string, mixed> $progression
 * @var list<array<string, mixed>> $classement @var list<array<string, mixed>> $aCocher @var int $nombreACocher @var bool $tout
 * @var array<string, array<string, mixed>> $etats @var list<array{palier: int, gagne: bool, seuil: int}> $badges
 * @var bool $auteurVisible @var string $retour @var string $coeur @var ?array $vote @var ?int $score @var ?array $signaler
 * @var ?array{message: string, type: string} $message @var array<string, mixed> $saisie
 * @var list<array<string, mixed>> $apercu quatre affiches du haut (Defis::apercu)
 * @var list<array<string, mixed>> $idees titres proposés (Defis::idees), défi sans titres à cocher
 */
use App\Communaute\ListesPerso;
use App\Communaute\Votes;
use App\Core\Csrf;
use App\Core\View;
use App\Defis\Defis;
use App\Oeuvres\Affiches;
use App\Oeuvres\Catalogue;
use App\Oeuvres\Format;

$d = $defi;
$p = $progression;
$etat = Defis::etat($d);
$masque = $d['masque_le'] !== null;
$heures = $d['mesure'] === 'heures';
$valeur = $heures ? $p['valeur'] . "\u{00A0}h" : (string) $p['valeur'];
$prochain = null;
foreach ($badges as $b) {
    if (!$b['gagne'] && $prochain === null) {
        $prochain = $b;
    }
}
$phrase = $p['valeur'] >= $p['objectif']
    ? 'Défi réussi. Bravo !'
    : ($prochain !== null && $p['valeur'] < $prochain['seuil']
        ? 'Prochain palier : ' . $prochain['palier'] . "\u{00A0}%, encore " . Defis::objectifTexte($d, $prochain['seuil'] - $p['valeur']) . '.'
        : 'Encore ' . Defis::objectifTexte($d, $p['objectif'] - $p['valeur']) . ' pour finir.');
$amisInscrits = array_values(array_filter($classement, static fn (array $c): bool => !$c['moi']));
$etapes = [['/', 'Accueil'], ['/defis/', 'Défis'], [(string) $d['adresse'], (string) $d['nom']]];
$erreurs = is_array($saisie['erreurs'] ?? null) ? $saisie['erreurs'] : [];
$valeurs = is_array($saisie['valeurs'] ?? null) ? $saisie['valeurs'] : ['nom' => $d['nom'], 'description' => $d['description'] ?? '', 'visibilite' => $d['visibilite'], 'sur_profil' => $d['sur_profil'] ? '1' : '0'];
$sizes = Affiches::sizesRemplissage(9.5, 1);
$iconeCoche = View::capture('partials/icone', ['nom' => 'coche']);
$reussi = $participe && $etat !== 'a_venir' && $p['valeur'] >= $p['objectif'];
// Dépassement écrit en clair (« 44 h, 220 % de l'objectif ») : la barre, elle, s'arrête à 100 %.
$depasse = $reussi && $p['valeur'] > $p['objectif'] ? $valeur . ', ' . (int) floor(100 * $p['valeur'] / max(1, $p['objectif'])) . "\u{00A0}% de l'objectif" : null;
// Moments forts (docs/maquettes/animations.md) : palier gagné à l'ouverture de cette page (Badges::actualiser du
// contrôleur) salué à son arrivée à l'écran ; gagné sans rechargement, zones.js le salue (data-moment apparu).
$neuf = static fn (int $palier): bool => App\Defis\Badges::nouveau($d['origine'] === 'kinzo' ? 'defi_kinzo' : 'defi', $d['origine'] === 'kinzo' ? (string) $d['slug'] : (string) $d['id'], [$palier]);
// Affiches d'une rangée courte (titres qui comptent, idées) : colonnes de 9,5 rem centrées ; affiche et nom dans un seul
// lien vers la fiche, nommé par le titre (puis la date, « compté »).
$vignette = static function (array $o, string $sous, bool $compte = false) use (&$iconeCoche): string {
    $image = Affiches::attributs('oeuvre', (int) $o['id'], Affiches::AFFICHE, $o['affiche'], '9.5rem');
    $langue = Catalogue::langueTitre((string) $o['titre'], $o['langue'] ?? null);
    return '<li class="defi-comptes__titre"><a class="defi-comptes__lien" href="' . e(Catalogue::lien((string) $o['type'], (int) $o['tmdb_id'])) . '">'
        . '<span class="affiche affiche--' . e((string) $o['type']) . ' defi-comptes__affiche">'
        // Sous la mosaïque du haut : posée à l'approche (un chargement paresseux natif la prendrait avec la page).
        . ($image !== null ? Affiches::differee('<img ' . $image . ' alt="" width="342" height="513" decoding="async">') : '<span class="affiche__titre" aria-hidden="true">' . e((string) $o['titre']) . '</span>')
        . ($compte ? '<span class="defi-comptes__coche" aria-hidden="true">' . $iconeCoche . '</span>' : '')
        . '</span><span class="defi-comptes__nom"' . ($langue !== null ? ' lang="' . e($langue) . '"' : '') . '>' . e((string) $o['titre']) . '</span>'
        . '<span class="p10-sous">' . e($sous) . ($compte ? '<span class="sr">, compté</span>' : '') . '</span></a></li>';
};
?>
<?php partial('ariane', ['etapes' => $etapes]) ?>
<div class="conteneur liste-genre defi-page">
  <div class="defi-haut">
<?= View::capture('defis/mosaique', ['apercu' => $apercu, 'type' => $d['type'], 'classe' => 'defi-haut__mosaique', 'sizes' => '(min-width: 116.28rem) 19.5rem, (min-width: 69.77rem) calc(17.2vw - 1rem), (min-width: 62rem) 11.25rem, (min-width: 48rem) calc(20vw - 1.25rem), 22vw', 'zone' => 'defi-apercu']) ?>
  <div class="defi-haut__texte">
  <header class="defi-page__tete" data-zone="defi-tete">
<?php if ($d['origine'] === 'kinzo'): ?>
    <p class="liste-genre__type"><?= e(Defis::mois($d)) ?> · défi de Kinzo</p>
<?php else: ?>
    <p class="liste-perso-page__auteur"><span class="avatar avatar--petit"><?php partial('avatar', ['avatar' => (string) $d['avatar']]) ?></span><?php if ($moi): ?><span>Ton défi</span><?php elseif ($auteurVisible): ?><span>par <a class="lien" href="/@<?= e(rawurlencode((string) $d['pseudo'])) ?>/">@<?= e((string) $d['pseudo']) ?></a></span><?php else: ?><span>par @<?= e((string) $d['pseudo']) ?></span><?php endif ?></p>
<?php endif ?>
    <h1><?= e((string) $d['nom']) ?></h1>
<?php if ($d['description'] !== null): ?>
    <p class="liste-genre__phrase liste-perso-page__description"><?= e((string) $d['description']) ?></p>
<?php endif ?>
    <p class="defi-page__meta"><?php if ($d['origine'] === 'membre'): ?><span class="liste-perso-page__visibilite"><?php if ($masque): ?>Masqué<?php else: ?><?= $d['visibilite'] === 'prive' ? View::capture('partials/icone', ['nom' => 'cadenas']) : View::capture('communaute/icone', ['nom' => $d['visibilite'] === 'public' ? 'globe' : 'amis']) ?><span><?= e($moi ? (string) (ListesPerso::VISIBILITES[$d['visibilite']][0] ?? '') : (string) (Defis::VISIBILITES_LECTEUR[$d['visibilite']] ?? '')) ?></span><?php endif ?></span><?php endif ?><span><?= e(Defis::periode($d)) ?></span><span class="defi-page__temps defi-page__temps--<?= e($etat) ?>"><?= e(Defis::temps($d)) ?></span></p>
    <p class="defi-page__regle"><strong>Objectif : <?= e(Defis::objectifTexte($d)) ?>.</strong> <?= e(Defis::regle($d)) ?><?php if ($depuis !== null && $depuis > $d['debut'] && $etat !== 'a_venir'): ?> Pour toi, depuis le <?= e(Defis::jour($depuis)) ?>, jour où tu l'as <?= $moi ? 'lancé' : 'rejoint' ?>.<?php elseif (!$participe && $etat === 'en_cours' && !$masque): ?> Ce que tu regardes compte à partir du jour où tu le rejoins.<?php endif ?></p>
<?php if ($participe && $etat !== 'a_venir'): ?>
    <div class="defi-page__progres">
      <p class="liste-genre__compte"><span data-compte="defi" class="liste-genre__chiffre"><?= e($valeur) ?></span> <span class="liste-genre__sur">/ <?= e(Defis::objectifTexte($d)) ?></span></p>
<?= View::capture('listes/barre', ['vus' => min($p['valeur'], $p['objectif']), 'total' => $p['objectif']]) ?>
<?php if ($reussi): ?>
      <p class="defi-reussi__titre" data-moment="defi-reussi" data-moment-sorte="texte"<?= $neuf(100) ? ' data-moment-nouveau="texte"' : '' ?>>Défi réussi !</p>
      <p class="defi-reussi__texte"><?= e($depasse !== null ? $depasse . '. Tu peux continuer, tout compte jusqu\'au ' . Defis::jour((string) $d['fin']) . '.' : 'Objectif atteint, médaille de 100 % gagnée.') ?></p>
<?php else: ?>
      <p class="p10-sous"><?= e($etat === 'fini' ? 'Défi fini. Tes badges gagnés restent à toi.' : $phrase) ?></p>
<?php endif ?>
    </div>
<?php endif ?>
  </header>
  <section class="defi-page__badges" aria-labelledby="t-a-gagner" data-zone="defi-badges">
    <h2 class="sr" id="t-a-gagner">Badges à gagner</h2>
    <ul class="defi-medailles defi-medailles--ligne">
<?php foreach ($badges as $b): ?>
      <li class="defi-medailles__une<?= $b['gagne'] ? ' defi-medailles__une--gagnee' : '' ?>"<?= $b['gagne'] ? ' data-moment="palier-' . (int) $b['palier'] . '"' . ($neuf((int) $b['palier']) ? ' data-moment-nouveau' : '') : '' ?>>
<?= View::capture('defis/medaille', ['palier' => $b['palier'], 'gagne' => $b['gagne']]) ?>
        <span class="defi-medailles__texte"><strong><?= $b['palier'] ?>&nbsp;%</strong> <span class="p10-sous"><?= e(Defis::objectifTexte($d, $b['seuil'])) ?><?= $b['gagne'] ? ', gagné' : '' ?></span></span>
      </li>
<?php endforeach ?>
    </ul>
  </section>
  <div class="defi-page__actions" data-zone="defi-actions">
<?php if ($participe && $etat !== 'fini' && !$masque && ($aCocher !== [] || $idees !== [])): ?>
    <a class="bouton" href="#<?= $aCocher !== [] ? 't-a-cocher' : 't-idees' ?>"><?= $aCocher !== [] ? 'Cocher la suite' : 'Voir des idées' ?></a>
<?php endif ?>
<?php if (!$masque && !$moi && ($etat !== 'fini' || $participe)): ?>
<?= View::capture('defis/rejoindre', ['defi' => $d, 'participe' => $participe, 'retour' => $retour]) ?>
<?php endif ?>
<?= $coeur ?>
<?php if ($vote !== null): ?>
<?= View::capture('communaute/vote', ['sorte' => 'defi', 'id' => (int) $d['id'], 'nom' => (string) $d['nom'], 'retour' => $retour] + $vote) ?>
<?php elseif ($moi && $score !== null): ?>
    <p class="liste-perso-page__score"><?php if ($score !== 0): ?><span class="liste-perso__score"><span class="sr">Score : </span><?= View::capture('communaute/icone', ['nom' => 'haut', 'plein' => true]) ?><?= e(Votes::texte($score)) ?></span><span class="p10-sous">score des votes des membres</span><?php else: ?><span class="p10-sous">Public, pas encore de vote.</span><?php endif ?></p>
<?php endif ?>
<?php if ($moi): ?>
    <h2 class="sr" id="t-gestion">Gérer ton défi</h2>
    <details class="liste-gestion__volet defi-page__gerer" id="modifier" data-fenetre-titre="Modifier ton défi"<?= $saisie !== [] ? ' open' : '' ?>>
      <summary class="liste-gestion__ouvrir">Modifier</summary>
      <form class="formulaire liste-form" method="post" action="/suivi/defis/modifier/">
<?= Csrf::field() ?>
        <input type="hidden" name="defi" value="<?= (int) $d['id'] ?>">
<?php if (is_string($saisie['message'] ?? null)): ?>
<?php partial('messages', ['messages' => [['message' => $saisie['message'], 'type' => 'erreur']]]) ?>
<?php endif ?>
<?= View::capture('defis/formulaire', ['prefixe' => 'modifier', 'valeurs' => $valeurs, 'erreurs' => $erreurs, 'complet' => false, 'listes' => []]) ?>
        <p class="champ-aide">La règle, la période et l'adresse ne changent pas : un lien déjà partagé reste bon.</p>
        <p><button class="bouton" type="submit">Enregistrer</button></p>
      </form>
    </details>
    <details class="liste-gestion__volet liste-gestion__volet--danger" data-fenetre-titre="Supprimer ton défi">
      <summary class="liste-gestion__ouvrir">Supprimer</summary>
      <form class="liste-gestion__supprimer" method="post" action="/suivi/defis/supprimer/">
<?= Csrf::field() ?>
        <input type="hidden" name="defi" value="<?= (int) $d['id'] ?>">
        <p>Le défi disparaît pour tout le monde<?= $d['visibilite'] === 'public' ? ', avec ses votes' : '' ?>. Les badges déjà gagnés restent à ceux qui les ont.</p>
        <button class="bouton bouton--danger" type="submit">Supprimer le défi<span class="sr"> « <?= e((string) $d['nom']) ?> »</span></button>
      </form>
    </details>
<?php endif ?>
<?php if ($signaler !== null): ?>
<?= View::capture('communaute/signaler', ['sorte' => 'defi', 'id' => (int) $d['id'], 'nom' => (string) $d['nom'], 'retour' => $retour] + $signaler) ?>
<?php endif ?>
<?php if ($message !== null): ?>
<?php partial('messages', ['messages' => [$message], 'classe' => 'defi-page__message']) ?>
<?php endif ?>
  </div>
<?php if ($etat === 'a_venir' && $amisInscrits !== []): ?>
  <p class="defi-page__inscrits"><?= count($amisInscrits) > 1 ? 'Tes amis déjà dans le défi :' : 'Déjà dans le défi :' ?>
<?php foreach ($amisInscrits as $i => $c): ?>
    <a class="lien" href="/@<?= e(rawurlencode((string) $c['pseudo'])) ?>/">@<?= e((string) $c['pseudo']) ?></a><?= $i < count($amisInscrits) - 1 ? ',' : '.' ?>
<?php endforeach ?>
  </p>
<?php endif ?>
  </div>
  </div>
<?php if ($masque): ?>
  <div class="liste-perso-page__masquee" role="note">
    <p><strong>Masqué par la modération le <?= e(Defis::date((string) $d['masque_le'])) ?>.</strong> Raison : <?= e((string) $d['masque_raison']) ?></p>
<?php if ($moi): ?>
    <p>Les autres membres ne le voient plus. Tu peux le modifier ou le supprimer ; si tu n'es pas d'accord, la décision sera revue.</p>
    <p class="liste-perso-page__masquee-actions"><a class="bouton-secondaire" href="mailto:<?= e((string) config('legal.email', '')) ?>?subject=<?= e(rawurlencode('Contestation : ' . (string) $d['nom'])) ?>">Contester la décision</a></p>
<?php endif ?>
  </div>
<?php endif ?>
  <div class="defi-page__zone" data-zone="defi-amis">
<?php if ($etat !== 'a_venir' && $amisInscrits !== []): ?>
  <section class="liste-genre__amis" aria-labelledby="t-amis">
    <h2 id="t-amis">Entre amis</h2>
    <div class="defi-page__tableau">
    <table class="liste-amis">
      <caption class="sr">Progression de tes amis et de toi dans ce défi</caption>
      <thead><tr><th scope="col">Rang</th><th scope="col">Pseudo</th><th scope="col" class="defi-amis__barre">Progression</th><th scope="col"><?= $heures ? 'Heures' : 'Compte' ?></th></tr></thead>
      <tbody>
<?php foreach ($classement as $c): ?>
        <tr class="liste-amis__ligne<?= $c['rang'] <= 3 ? ' liste-amis__ligne--podium' : '' ?><?= $c['rang'] === 1 ? ' liste-amis__ligne--premier' : '' ?><?= $c['moi'] ? ' liste-amis__moi' : '' ?>">
          <td class="liste-amis__rang"><?= (int) $c['rang'] ?></td>
          <th scope="row"><a class="liste-amis__qui" href="/@<?= e(rawurlencode((string) $c['pseudo'])) ?>/"><span class="avatar avatar--petit"><?php partial('avatar', ['avatar' => (string) $c['avatar']]) ?></span><span class="liste-amis__pseudo"><?= e((string) $c['pseudo']) ?></span><?= $c['moi'] ? ' <span class="p10-sous">(toi)</span>' : '' ?></a></th>
          <td class="defi-amis__barre"><?= View::capture('listes/barre', ['vus' => min((int) $c['valeur'], (int) $d['objectif']), 'total' => (int) $d['objectif']]) ?></td>
          <td><?= (int) $c['valeur'] ?> / <?= (int) $d['objectif'] ?></td>
        </tr>
<?php endforeach ?>
      </tbody>
    </table>
    </div>
  </section>
<?php endif ?>
  </div>
<?php // Zone toujours là : après « Rejoindre » sans rechargement, la section y apparaît (zones.js ne remplace que l'existant). ?>
  <div class="defi-page__zone" data-zone="defi-comptes">
<?php // Vide avec des titres à cocher juste dessous : la section attend le premier titre compté. ?>
<?php if ($participe && $etat !== 'a_venir' && ($p['titres'] !== [] || $aCocher === [])): ?>
  <section class="defi-page__bloc" aria-labelledby="t-comptes">
    <h2 id="t-comptes">Ce qui compte déjà</h2>
<?php if ($p['titres'] === []): ?>
    <p class="defis__vide">Rien encore : le premier titre vu pendant le défi comptera ici.</p>
<?php else: ?>
    <ul class="defi-comptes">
<?php foreach (array_slice($p['titres'], 0, 30) as $t): if ($t['oeuvre'] === null) { continue; } ?>
<?= $vignette($t['oeuvre'] + ['tmdb_id' => $t['tmdb_id']], $d['mesure'] === 'episodes' ? Defis::objectifTexte(['mesure' => 'episodes', 'type' => null, 'objectif' => 0], $t['episodes']) : 'vu le ' . Defis::jour(substr($t['dernier'], 0, 10)), true) ?>
<?php endforeach ?>
<?php if (!$reussi && $etat === 'en_cours' && ($aCocher !== [] || $idees !== [])): ?>
      <li class="defi-comptes__titre defi-comptes__titre--suite"><a class="defi-comptes__lien defi-comptes__suite" href="#<?= $aCocher !== [] ? 't-a-cocher' : 't-idees' ?>"><span class="defi-comptes__case"><strong><?= e('Encore ' . Defis::objectifTexte($d, $p['objectif'] - $p['valeur'])) ?></strong><span><?= $aCocher !== [] ? 'À cocher plus bas' : 'Des idées plus bas' ?></span></span></a></li>
<?php endif ?>
    </ul>
<?php if (count($p['titres']) > 30): ?>
    <p class="p10-sous"><?= count($p['titres']) ?> titres comptent ; les 30 plus récents sont affichés.</p>
<?php endif ?>
<?php endif ?>
  </section>
<?php endif ?>
  </div>
<?php // Titres à cocher et idées : relus après une coche (le titre coché quitte la liste, le suivant y entre ; idées quand tout est vu). ?>
  <div class="defi-page__zone" data-zone="defi-a-cocher">
<?php if ($aCocher !== []): ?>
  <section class="defi-page__bloc" aria-labelledby="t-a-cocher">
    <h2 id="t-a-cocher">À cocher</h2>
    <p class="liste-genre__consigne"><?= $nombreACocher ?> <?= $nombreACocher > 1 ? 'titres pas encore vus' : 'titre pas encore vu' ?> dans la liste du défi. Touche une affiche pour ouvrir sa fiche, ou « Vu » pour le cocher d'ici.<?= $nombreACocher > count($aCocher) ? ' Les ' . count($aCocher) . ' premiers sont affichés.' : '' ?></p>
<?php // Liste repérée (id) : après une coche, la phrase et « Annuler » prennent la place du titre parti (zones.js). ?>
    <ol class="listes-grille" id="defi-a-cocher">
<?php foreach ($aCocher as $t):
    $cle = $t['media'] . ':' . $t['tmdb_id'];
    $e = $etats[$cle] ?? ['vu' => false, 'libelle' => '', 'statut' => null];
    $nom = (string) $t['titre'];
    $type = (string) $t['type'];
    $langue = Catalogue::langueTitre($nom, $t['langue'] ?? null);
    $image = Affiches::attributs('oeuvre', (int) $t['id'], ['a185', 'a342', 'a500'], $t['affiche'], $sizes);
    $serie = $t['media'] === 'serie';
?>
      <li class="liste-titre defi-cocher" value="<?= (int) $t['rang'] ?>">
<?php // Affiche et nom : un seul lien vers la fiche (décision du 2026-12-08) ; « Vu » coche d'ici, sans quitter la page. ?>
        <a class="defi-cocher__lien" href="<?= e(Catalogue::lien($type, (int) $t['tmdb_id'])) ?>">
          <span class="affiche affiche--<?= e($type) ?> liste-titre__affiche"><?= $image !== null ? Affiches::differee('<img ' . $image . ' alt="" width="342" height="513" decoding="async">') : '<span class="affiche__titre" aria-hidden="true">' . e($nom) . '</span>' ?></span>
          <span class="liste-titre__ligne">
            <span class="liste-titre__rang" aria-hidden="true"><?= (int) $t['rang'] ?></span>
            <span class="liste-titre__nom"<?= $langue !== null ? ' lang="' . e($langue) . '"' : '' ?>><?= e($nom) ?></span>
          </span>
        </a>
        <span class="liste-titre__meta">
<?php if ($t['annee'] !== null): ?>
          <span class="p10-sous"><?= (int) $t['annee'] ?></span>
<?php endif ?>
          <span class="statut-titre<?= $e['statut'] !== null ? ' statut-titre--' . e((string) $e['statut']) : '' ?>" data-suivi-libelle="<?= e($cle) ?>"><?= e((string) $e['libelle']) ?></span>
        </span>
<?php partial('suivi/formulaire', [
    'action' => '/suivi/vu/', 'retour' => $retour, 'classe' => 'defi-cocher__formulaire',
    'champs' => ['media' => (string) $t['media'], 'id' => (int) $t['tmdb_id'], 'portee' => $serie ? 'serie' : 'film'],
    'bouton' => 'bouton-secondaire defi-cocher__vu',
    'etiquette' => 'Cocher ' . Format::titrePrecis($nom, $type, $t['annee'] !== null ? (int) $t['annee'] : null) . ($serie ? ' comme vue en entier' : ' comme vu'),
    'confirmer' => $serie ? 'Cocher toute la série ?' : null,
    'contenu' => $iconeCoche . '<span>Vu</span>',
]) ?>
      </li>
<?php endforeach ?>
    </ol>
<?php if ($nombreACocher > count($aCocher)): ?>
    <p class="liste-genre__tout"><a class="bouton-secondaire" href="<?= e((string) $d['adresse']) ?>?tout=1#t-a-cocher">Tout afficher (<?= $nombreACocher ?> titres)</a></p>
<?php endif ?>
  </section>
<?php endif ?>
<?php if ($idees !== []): ?>
  <section class="defi-page__bloc" aria-labelledby="t-idees">
    <h2 id="t-idees">Des idées pour ce défi</h2>
    <p class="liste-genre__consigne">Des titres qui comptent et que tu n'as pas encore vus, parmi ceux déjà ouverts sur Kinzo.</p>
    <ul class="defi-comptes">
<?php foreach ($idees as $o): ?>
<?= $vignette($o, $o['annee'] !== null ? (string) $o['annee'] : '') ?>
<?php endforeach ?>
    </ul>
  </section>
<?php endif ?>
  </div>
</div>
