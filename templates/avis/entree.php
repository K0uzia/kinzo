<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Une ligne de « Notes et avis » : la note et l'avis d'un ami (ou le mien), ses « j'aime » et ses réponses (F38 à F40).
 * Avis à spoilers replié (details, « Afficher ») tant que le lecteur n'a pas tout vu, comme les titres d'épisodes (F26) ;
 * le texte reste dans la page, lu à la demande. Tout en formulaires POST, sans script ; textes échappés, retours à la
 * ligne rendus par CSS (white-space), jamais de HTML venu d'un membre.
 * @var array{id: int, pseudo: string, avatar: string} $auteur @var bool $lienProfil
 * @var ?int $note demi-points @var ?array{id: int, note: ?int, texte: ?string, spoiler: bool, ecrit_le: ?string} $avis
 * @var array{jaime: int, moi: bool, reponses: list<array{id: int, pseudo: string, avatar: string, texte: string, cree_le: string, supprimable: bool, moi: bool}>} $reactions
 * @var bool $mien @var bool $toutVu @var string $retour @var ?array{texte: string, erreur: string} $saisie réponse refusée
 * @var ?array{message: string, type: string} $message message du dernier envoi sur cet avis
 * Avis public (« Avis des membres », Publics) : $public vrai, ni réponse ni « Répondre » (les réponses restent entre
 * amis) ; $visiteur vrai : aucun formulaire, le nombre de « j'aime » seul. $signaler : volet « Signaler » (HTML déjà
 * rendu) sous l'avis public d'un autre, ou rien.
 * @var bool $public @var bool $visiteur @var string $signaler
 */
use App\Avis\Avis;
use App\Core\Csrf;
use App\Oeuvres\Format;

$public ??= false;
$visiteur ??= false;
$signaler ??= '';
$a = $avis;
$p = $auteur['pseudo'];
$avatar = static function (string $nom): string {
    ob_start();
    partial('avatar', ['avatar' => $nom]);
    return (string) ob_get_clean();
};
$coeur = '<svg class="ico" width="1.25em" height="1.25em" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M12 20s-7.5-4.6-7.5-10.2A4.3 4.3 0 0 1 12 7a4.3 4.3 0 0 1 7.5 2.8C19.5 15.4 12 20 12 20z" fill="currentColor" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/></svg>';
$id = $a !== null ? 'avis-' . $a['id'] : 'note-' . $auteur['id'];
$repliable = $a !== null && $a['spoiler'] && !$mien && !$toutVu;
?>
<li class="avis<?= $mien ? ' avis--mien' : '' ?>" id="<?= e($id) ?>">
  <div class="avis__tete">
    <span class="avatar avatar--petit avis__avatar"><?= $avatar($auteur['avatar']) ?></span>
    <p class="avis__qui"><?php if ($mien): ?><strong class="avis__pseudo">Toi</strong><?php elseif ($lienProfil): ?><a class="avis__pseudo" href="/@<?= e($p) ?>/"><?= e($p) ?></a><?php else: ?><strong class="avis__pseudo"><?= e($p) ?></strong><?php endif ?><?php if ($a !== null && $a['ecrit_le'] !== null): ?> <span class="avis__date">le <?= e(Format::date(substr($a['ecrit_le'], 0, 10))) ?></span><?php endif ?></p>
<?php if ($note !== null): ?>
    <p class="avis__note"><span class="avis-etoiles avis-etoiles--<?= (int) $note ?>" aria-hidden="true"></span><strong><?= e(Avis::chiffre($note)) ?></strong><span class="avis__sur"> sur 5</span></p>
<?php endif ?>
  </div>
<?php if ($a !== null && $a['texte'] !== null): ?>
<?php if ($repliable): ?>
  <details class="avis__spoiler">
    <summary><span class="avis__alerte"><?php partial('icone', ['nom' => 'cadenas']) ?>Contient des spoilers</span> <span class="avis__bascule"><span class="avis__afficher">Afficher l'avis</span><span class="avis__masquer">Masquer</span><span class="sr"> de <?= e($p) ?></span></span></summary>
    <p class="avis__texte"><?= e($a['texte']) ?></p>
  </details>
<?php else: ?>
<?php if ($a['spoiler']): ?>
  <p class="avis__etiquette"><?= $mien ? 'Marqué « contient des spoilers » : replié pour qui n\'a pas tout vu.' : 'Contient des spoilers. Tu as tout vu, il s\'affiche.' ?></p>
<?php endif ?>
  <p class="avis__texte"><?= e($a['texte']) ?></p>
<?php endif ?>
<?php if ($message !== null): ?>
<?php partial('messages', ['messages' => [$message], 'classe' => 'avis__message', 'confirmation' => true]) ?>
<?php endif ?>
<?php if ((!$mien && !$visiteur) || $reactions['jaime'] > 0 || $reactions['reponses'] !== []): ?>
  <div class="avis__reactions">
<?php if ($mien || $visiteur): $qui = $a['visibilite'] === 'public' ? ['membre aime', 'membres aiment'] : ['ami aime', 'amis aiment']; ?>
<?php if ($reactions['jaime'] > 0): ?>
    <p class="avis__jaimes"><?= $coeur ?><?= $reactions['jaime'] ?> <?= $qui[$reactions['jaime'] > 1 ? 1 : 0] ?> <?= $mien ? 'ton avis' : 'cet avis' ?></p>
<?php endif ?>
<?php else: ?>
    <form class="avis__jaime" method="post" action="/suivi/avis/jaime/">
<?= Csrf::field() ?>
      <input type="hidden" name="avis" value="<?= (int) $a['id'] ?>">
      <input type="hidden" name="aime" value="<?= $reactions['moi'] ? '0' : '1' ?>">
      <input type="hidden" name="retour" value="<?= e($retour) ?>">
      <button class="avis__bouton-jaime" type="submit" aria-pressed="<?= $reactions['moi'] ? 'true' : 'false' ?>"><?= $coeur ?>J'aime<span class="sr"> l'avis de <?= e($p) ?></span><?php if ($reactions['jaime'] > 0): ?> <span class="avis__compte"><?= $reactions['jaime'] ?><span class="sr"> en tout</span></span><?php endif ?></button>
    </form>
<?php endif ?>
<?php if (!$public && $reactions['reponses'] !== []): ?>
    <ul class="avis__reponses" aria-label="Réponses à <?= $mien ? 'ton avis' : 'l\'avis de ' . e($p) ?>">
<?php foreach ($reactions['reponses'] as $r): ?>
      <li class="reponse" id="reponse-<?= $r['id'] ?>">
        <span class="avatar reponse__avatar"><?= $avatar($r['avatar']) ?></span>
        <p class="reponse__texte"><strong class="reponse__qui"><?= $r['moi'] ? 'Toi' : e($r['pseudo']) ?></strong> <?= e($r['texte']) ?></p>
<?php if ($r['supprimable']): ?>
        <form class="reponse__supprimer" method="post" action="/suivi/avis/reponse/supprimer/">
<?= Csrf::field() ?>
          <input type="hidden" name="reponse" value="<?= $r['id'] ?>">
          <input type="hidden" name="avis" value="<?= (int) $a['id'] ?>">
          <input type="hidden" name="retour" value="<?= e($retour) ?>">
          <button class="avis__lien-bouton" type="submit">Supprimer<span class="sr"> la réponse de <?= $r['moi'] ? 'toi' : e($r['pseudo']) ?></span></button>
        </form>
<?php endif ?>
      </li>
<?php endforeach ?>
    </ul>
<?php endif ?>
<?php if (!$mien && !$public): // On ne se répond pas à soi-même ; les réponses des amis sous son avis restent lisibles. ?>
<?php $champ = 'reponse-texte-' . (int) $a['id']; $erreur = $saisie['erreur'] ?? null; ?>
    <details class="avis__volet"<?= $erreur !== null ? ' open' : '' ?>>
      <summary><?= $reactions['reponses'] === [] ? 'Répondre' : 'Répondre aussi' ?><span class="sr"> à <?= e($p) ?></span></summary>
    <form class="avis__repondre" method="post" action="/suivi/avis/repondre/">
<?= Csrf::field() ?>
      <input type="hidden" name="avis" value="<?= (int) $a['id'] ?>">
      <input type="hidden" name="retour" value="<?= e($retour) ?>">
      <label class="avis__libelle" for="<?= e($champ) ?>">Répondre à <?= e($p) ?><span class="sr"> (une ligne, <?= Avis::REPONSE_MAX ?> caractères au plus)</span></label>
<?php if ($erreur !== null): ?>
      <p class="avis__erreur" id="<?= e($champ) ?>-erreur"><?= e((string) $erreur) ?></p>
<?php endif ?>
      <div class="avis__ligne">
        <input class="avis__champ" type="text" id="<?= e($champ) ?>" name="texte" maxlength="<?= Avis::REPONSE_MAX ?>" autocomplete="off" value="<?= e((string) ($saisie['texte'] ?? '')) ?>"<?= $erreur !== null ? ' aria-invalid="true" aria-describedby="' . e($champ) . '-erreur"' . autofocus_erreur(true) : '' ?>>
        <button class="bouton-secondaire" type="submit">Envoyer<span class="sr"> la réponse à <?= e($p) ?></span></button>
      </div>
    </form>
    </details>
<?php endif ?>
  </div>
<?php endif ?>
<?= $signaler ?>
<?php endif ?>
</li>
