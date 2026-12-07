<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Modération /admin/signalements/ (administrateur seul ; maquette docs/maquettes/admin-signalements.md) : une carte par
 * contenu signalé, le plus anciennement signalé d'abord (contenu, auteur, signalements groupés, « Masquer » avec raison
 * obligatoire et « Garder ») ; contenus masqués avec « Rétablir » ; journal des dernières décisions (identifiants
 * seulement) ; rappel des conditions de publication.
 * @var list<array{objet: array<string, mixed>, signalements: list<array<string, mixed>>}> $ouverts
 * @var int $admin @var list<array<string, mixed>> $masques @var list<array<string, mixed>> $journal @var array<string, array<string, string>> $saisies
 */
use App\Communaute\ListesPerso;
use App\Communaute\Moderation;
use App\Communaute\Objets;
use App\Oeuvres\Affiches;
use App\Core\Csrf;
use App\Core\View;
use App\Oeuvres\Format;

$n = count($ouverts);
$date = static fn (string $d): string => Format::date(substr($d, 0, 10)) . ' à ' . substr($d, 11, 5);
$sorte = static fn (array $o): string => match ($o['sorte']) {
    'liste' => 'Liste publique',
    'defi' => 'Défi public',
    default => 'Contenu',
};
$formulaire = static function (array $o, string $decision, string $bouton, bool $raisonRequise, string $libelle, string $aide, string $effet, array $saisie): string {
    $cle = $o['sorte'] . '-' . $o['id'] . '-' . $decision;
    $erreur = ($saisie['decision'] ?? '') === $decision ? ($saisie['erreur'] ?? null) : null;
    $valeur = ($saisie['decision'] ?? '') === $decision ? (string) ($saisie['raison'] ?? '') : '';
    ob_start();
?>
        <form class="moderation__decision" method="post" action="/admin/signalements/decider/">
<?= Csrf::field() ?>
          <input type="hidden" name="sorte" value="<?= e((string) $o['sorte']) ?>">
          <input type="hidden" name="id" value="<?= (int) $o['id'] ?>">
          <input type="hidden" name="decision" value="<?= e($decision) ?>">
          <div class="champ">
            <label for="raison-<?= e($cle) ?>"><?= e($libelle) ?><?= $raisonRequise ? '' : ' <span class="mbr-facultatif">(facultatif)</span>' ?></label>
            <p class="champ-aide" id="raison-<?= e($cle) ?>-aide"><?= e($aide) ?></p>
<?php if ($erreur !== null): ?>
            <p class="champ-erreur" id="raison-<?= e($cle) ?>-erreur"><?= e($erreur) ?></p>
<?php endif ?>
            <textarea id="raison-<?= e($cle) ?>" name="raison" rows="3" maxlength="<?= Moderation::RAISON_MAX ?>"<?= $raisonRequise ? ' required' : '' ?> aria-describedby="raison-<?= e($cle) ?>-aide<?= $erreur !== null ? ' raison-' . e($cle) . '-erreur' : '' ?>"<?= $erreur !== null ? ' aria-invalid="true"' . autofocus_erreur(true) : '' ?>><?= e($valeur) ?></textarea>
          </div>
          <button class="<?= $decision === 'masquer' ? 'bouton-secondaire bouton--danger' : 'bouton-secondaire' ?>" type="submit"><?= e($bouton) ?><span class="sr"> : <?= e((string) $o['nom']) ?></span></button>
          <p class="moderation__effet"><?= e($effet) ?></p>
        </form>
<?php
    return (string) ob_get_clean();
};
// Bande d'affiches d'une liste (reconnue d'un coup d'œil), rien pour une autre sorte.
$bande = static function (array $o): string {
    if ($o['sorte'] !== 'liste') {
        return '';
    }
    $apercu = ListesPerso::apercus([(int) $o['id']])[(int) $o['id']] ?? [];
    $html = '';
    foreach ($apercu as $a) {
        $img = Affiches::attributs('oeuvre', (int) $a['id'], Affiches::AFFICHE_PETITE, $a['affiche'], '3.5rem');
        $html .= '<span class="mosaique__case">' . ($img !== null ? '<img ' . $img . ' alt="" width="92" height="138" loading="lazy" decoding="async">' : '') . '</span>';
    }
    return $html === '' ? '' : '<span class="mosaique liste-perso__mosaique liste-perso__mosaique--n' . count($apercu) . ' moderation__mosaique" aria-hidden="true">' . $html . '</span>';
};
?>
<?php partial('ariane', ['etapes' => [['/', 'Accueil'], ['/admin/signalements/', 'Signalements']]]) ?>
<div class="conteneur moderation">
  <header class="listes-perso__tete">
    <h1>Signalements</h1>
    <p class="listes-perso__resume"><?= $n === 0 ? 'Aucun signalement ouvert' : $n . ($n > 1 ? ' contenus signalés attendent une décision' : ' contenu signalé attend une décision') ?><?= $masques !== [] ? ', ' . count($masques) . (count($masques) > 1 ? ' contenus masqués.' : ' contenu masqué.') : '.' ?></p>
  </header>
  <section class="moderation__bloc" aria-labelledby="t-ouverts">
    <h2 id="t-ouverts">Signalements ouverts</h2>
<?php if ($n === 0): ?>
    <p class="moderation__vide">Rien à traiter : aucun signalement n'attend de décision.</p>
<?php else: ?>
    <p class="p10-sous">Le plus ancien d'abord.</p>
    <ol class="moderation__liste">
<?php foreach ($ouverts as ['objet' => $o, 'signalements' => $s]):
    $saisie = $saisies[$o['sorte'] . '-' . $o['id']] ?? [];
    $l = $o['liste'] ?? null;
?>
      <li class="moderation__carte" id="objet-<?= e($o['sorte'] . '-' . $o['id']) ?>">
        <div class="moderation__contenu">
          <p class="liste-genre__type"><?= e($sorte($o)) ?></p>
          <h3><a class="lien" href="<?= e((string) $o['adresse']) ?>"><?= e((string) $o['nom']) ?></a></h3>
<?= $bande($o) ?>
          <p>par <a class="lien" href="/@<?= e(rawurlencode((string) ($o['auteur_pseudo'] ?? ''))) ?>/">@<?= e((string) ($o['auteur_pseudo'] ?? '')) ?></a><?= $l !== null ? ' · ' . ($nb = count(ListesPerso::titres((int) $l['id']))) . ($nb > 1 ? ' titres' : ' titre') . ' · mise à jour le ' . e(Format::date(substr((string) $l['maj_le'], 0, 10))) : '' ?></p>
<?php if (($o['texte'] ?? null) !== null): ?>
          <p class="moderation__texte"><?= e((string) $o['texte']) ?></p>
<?php endif ?>
        </div>
        <ul class="moderation__signalements" aria-label="<?= count($s) > 1 ? count($s) . ' signalements' : 'Un signalement' ?>">
<?php foreach ($s as $x): ?>
          <li><strong><?= e(Moderation::MOTIFS[$x['motif']] ?? $x['motif']) ?></strong> <span class="p10-sous">par <?= e($x['pseudo']) ?>, le <?= e($date($x['cree_le'])) ?></span><?php if ($x['precision'] !== null): ?><span class="moderation__precision"><?= e($x['precision']) ?></span><?php endif ?></li>
<?php endforeach ?>
        </ul>
        <div class="moderation__actions">
<?= $formulaire($o, 'masquer', 'Masquer', true, 'Raison du masquage', 'La règle enfreinte et ce qui la montre, ' . Moderation::RAISON_MAX . ' caractères au plus.', 'Le contenu disparaît pour les autres membres ; son auteur reçoit la raison par e-mail et la lit sur son contenu.', $saisie) ?>
<?= $formulaire($o, 'garder', 'Garder', false, 'Note pour le journal', 'Pour toi seul, jamais envoyée.', 'Le contenu reste en ligne ; les membres qui ont signalé reçoivent la décision.', $saisie) ?>
        </div>
      </li>
<?php endforeach ?>
    </ol>
<?php endif ?>
  </section>
<?php if ($masques !== []): ?>
  <section class="moderation__bloc" aria-labelledby="t-masques">
    <h2 id="t-masques">Contenus masqués</h2>
    <ul class="moderation__liste">
<?php foreach ($masques as $o): $saisie = $saisies[$o['sorte'] . '-' . $o['id']] ?? []; ?>
      <li class="moderation__carte moderation__carte--masque" id="objet-<?= e($o['sorte'] . '-' . $o['id']) ?>">
        <div class="moderation__contenu">
          <p class="liste-genre__type">Masqué<?= $o['sorte'] === 'liste' ? 'e' : '' ?></p>
          <h3><a class="lien" href="<?= e((string) $o['adresse']) ?>"><?= e((string) $o['nom']) ?></a></h3>
<?= $bande($o) ?>
          <p>par <a class="lien" href="/@<?= e(rawurlencode((string) ($o['auteur_pseudo'] ?? ''))) ?>/">@<?= e((string) ($o['auteur_pseudo'] ?? '')) ?></a></p>
          <p class="moderation__texte"><strong>Raison du masquage :</strong> <?= e((string) $o['raison']) ?></p>
        </div>
        <div class="moderation__actions">
<?= $formulaire($o, 'retablir', 'Rétablir', false, 'Motif du rétablissement', 'Pour le journal.', 'Le contenu redevient visible ; son auteur est prévenu par e-mail.', $saisie) ?>
        </div>
      </li>
<?php endforeach ?>
    </ul>
  </section>
<?php endif ?>
  <section class="moderation__bloc" aria-labelledby="t-journal">
    <h2 id="t-journal">Journal des décisions</h2>
<?php if ($journal === []): ?>
    <p class="p10-sous">Aucune décision pour l'instant.</p>
<?php else: ?>
    <p class="p10-sous">Les 20 dernières, en ajout seul : identifiants seulement, gardées un an.</p>
    <ol class="moderation__journal">
<?php foreach ($journal as $j): ?>
      <li><span class="moderation__journal-date"><?= e($date($j['cree_le'])) ?></span><strong><?= e(Moderation::DECISIONS[$j['decision']] ?? $j['decision']) ?></strong><?php $vise = Objets::decrire($j['sorte'], $j['objet_id'], $admin); ?><span><?php if ($vise !== null): ?><a class="lien" href="<?= e((string) $vise['adresse']) ?>"><?php endif ?><?= e(ucfirst(Objets::LIBELLES[$j['sorte']] ?? $j['sorte']) . ' n° ' . $j['objet_id']) ?><?php if ($vise !== null): ?></a><?php endif ?><?= e(', auteur n° ' . $j['auteur_id']) ?></span><span><?= $j['signalements'] > 1 ? (int) $j['signalements'] . ' signalements' : ((int) $j['signalements'] === 1 ? 'un signalement' : 'aucun signalement ouvert') ?></span><?php if ($j['raison'] !== null): ?><span class="moderation__precision"><?= e((string) $j['raison']) ?></span><?php endif ?></li>
<?php endforeach ?>
    </ol>
<?php endif ?>
  </section>
  <section class="moderation__bloc" aria-labelledby="t-conditions">
    <h2 id="t-conditions">Conditions de publication</h2>
    <p>Chaque décision s'appuie sur les <a class="lien" href="/mentions/#publier">conditions de publication</a> ou sur la loi : nomme la règle dans la raison.</p>
  </section>
</div>
