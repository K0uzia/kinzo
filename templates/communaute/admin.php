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
// Espaces insécables dans la date : « 7 déc. 2026 » ne se coupe jamais entre le jour et le mois.
$insecable = static fn (string $s): string => str_replace(' ', "\u{00A0}", $s);
$date = static fn (string $d): string => $insecable(Format::date(substr($d, 0, 10))) . ' à ' . substr($d, 11, 5);
$sorte = static fn (array $o): string => match ($o['sorte']) {
    'liste' => 'Liste publique',
    'defi' => 'Défi public',
    'avis' => 'Avis public',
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
// Pile d'affiches d'une liste (reconnue d'un coup d'œil), rien pour une autre sorte.
$bande = static function (array $o): string {
    if ($o['sorte'] !== 'liste') {
        return '';
    }
    $apercu = ListesPerso::apercus([(int) $o['id']])[(int) $o['id']] ?? [];
    return View::capture('communaute/pile', ['apercu' => $apercu, 'sizes' => '6rem', 'differee' => false, 'classe' => 'moderation__pile']);
};
$signalements = array_sum(array_map(static fn (array $x): int => count($x['signalements']), $ouverts));
?>
<?php // Page de l'administration (décision du 2026-12-11) : fil d'Ariane Accueil › Administration › Signalements et sous-navigation de l'administration. ?>
<?= View::capture('admin/tete', ['courante' => '/admin/signalements/', 'titre' => 'Signalements']) ?>
<div class="conteneur moderation">
  <header class="moderation__tete">
    <div class="listes-perso__tete">
      <h1>Signalements</h1>
      <p class="moderation__regle"><strong><?= $n === 0 ? "Rien à traiter : aucun signalement n'attend de décision." : ($n > 1 ? "Le plus ancien d'abord : décide, puis passe au suivant." : 'Un contenu attend ta décision.') ?></strong> Chaque décision s'appuie sur les <a class="lien" href="/mentions/#publier">conditions de publication</a> ou sur la loi : nomme la règle dans la raison.</p>
    </div>
    <dl class="moderation__compteurs">
      <div class="moderation__compteur<?= $n > 0 ? ' moderation__compteur--attente' : '' ?>"><dt><?= $n > 1 ? 'contenus à décider' : 'contenu à décider' ?><?php if ($signalements > 0): ?><span class="moderation__compteur-suite"><?= $signalements > 1 ? $signalements . ' signalements' : 'un signalement' ?></span><?php endif ?></dt><dd><?= $n ?></dd></div>
      <div class="moderation__compteur"><dt><?= count($masques) > 1 ? 'contenus masqués' : 'contenu masqué' ?></dt><dd><?= count($masques) ?></dd></div>
    </dl>
  </header>
  <section class="moderation__bloc" aria-labelledby="t-ouverts">
    <h2 id="t-ouverts">Signalements ouverts</h2>
<?php if ($n === 0): ?>
    <p class="moderation__vide">Aucun signalement n'attend de décision. Les prochains arriveront ici, le plus ancien d'abord.</p>
<?php else: ?>
    <ol class="moderation__liste">
<?php foreach ($ouverts as $i => ['objet' => $o, 'signalements' => $s]):
    $saisie = $saisies[$o['sorte'] . '-' . $o['id']] ?? [];
    $l = $o['liste'] ?? null;
    $premier = min(array_column($s, 'cree_le'));
?>
      <li class="moderation__carte<?= $i === 0 ? ' moderation__carte--premier' : '' ?>" id="objet-<?= e($o['sorte'] . '-' . $o['id']) ?>">
<?= $bande($o) ?>
        <div class="moderation__contenu">
          <p class="moderation__sur"><span class="liste-genre__type"><?= e($sorte($o)) ?></span><?php if ($i === 0 && $n > 1): ?><span class="moderation__ordre">À traiter d'abord</span><?php endif ?></p>
          <h3 class="moderation__nom"><a class="lien" href="<?= e((string) $o['adresse']) ?>"><?= e((string) $o['nom']) ?></a></h3>
          <p>par <a class="lien" href="/@<?= e(rawurlencode((string) ($o['auteur_pseudo'] ?? ''))) ?>/">@<?= e((string) ($o['auteur_pseudo'] ?? '')) ?></a><?= $l !== null ? ' · ' . ($nb = count(ListesPerso::titres((int) $l['id']))) . ($nb > 1 ? ' titres' : ' titre') . ' · mise à jour le ' . e($insecable(Format::date(substr((string) $l['maj_le'], 0, 10)))) : '' ?></p>
<?php if (($o['texte'] ?? null) !== null): ?>
          <p class="moderation__texte"><?= e((string) $o['texte']) ?></p>
<?php endif ?>
        </div>
        <div class="moderation__motifs">
        <p class="moderation__nombre"><strong><?= count($s) > 1 ? count($s) . ' signalements' : 'Un signalement' ?></strong><span class="p10-sous">depuis le <?= e($date($premier)) ?></span></p>
        <ul class="moderation__signalements" aria-label="<?= count($s) > 1 ? count($s) . ' signalements' : 'Un signalement' ?>">
<?php foreach ($s as $x): ?>
          <li><strong><?= e(Moderation::MOTIFS[$x['motif']] ?? $x['motif']) ?></strong> <span class="p10-sous">par @<?= e($x['pseudo']) ?>, le <?= e($date($x['cree_le'])) ?></span><?php if ($x['precision'] !== null): ?><span class="moderation__precision"><?= e($x['precision']) ?></span><?php endif ?></li>
<?php endforeach ?>
        </ul>
        </div>
        <div class="moderation__actions">
<?= $formulaire($o, 'masquer', 'Masquer', true, 'Masquer ce contenu : la raison', 'La règle enfreinte et ce qui la montre (' . Moderation::RAISON_MAX . ' caractères).', 'Le contenu disparaît pour les autres membres ; son auteur reçoit la raison par e‑mail et la lit sur son contenu.', $saisie) ?>
<?= $formulaire($o, 'garder', 'Garder', false, 'Le garder en ligne : une note', 'Pour toi seul, jamais envoyée.', 'Le contenu reste en ligne ; les membres qui ont signalé reçoivent la décision.', $saisie) ?>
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
<?= $bande($o) ?>
        <div class="moderation__contenu">
          <p class="moderation__sur"><span class="liste-genre__type">Masqué<?= $o['sorte'] === 'liste' ? 'e' : '' ?></span></p>
          <h3 class="moderation__nom"><a class="lien" href="<?= e((string) $o['adresse']) ?>"><?= e((string) $o['nom']) ?></a></h3>
          <p>par <a class="lien" href="/@<?= e(rawurlencode((string) ($o['auteur_pseudo'] ?? ''))) ?>/">@<?= e((string) ($o['auteur_pseudo'] ?? '')) ?></a></p>
        </div>
        <div class="moderation__motifs">
          <p class="moderation__nombre"><strong>Raison du masquage</strong></p>
          <p class="moderation__texte"><?= e((string) $o['raison']) ?></p>
        </div>
        <div class="moderation__actions">
<?= $formulaire($o, 'retablir', 'Rétablir', false, 'Le rétablir : le motif', 'Pour le journal.', 'Le contenu redevient visible ; son auteur est prévenu par e‑mail.', $saisie) ?>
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
    <p class="p10-sous">Les 20 dernières décisions, gardées un an, jamais modifiées. Le journal ne garde que les numéros du contenu et de son auteur : le titre affiché est lu en direct, tant que le contenu existe.</p>
    <ol class="moderation__journal">
<?php foreach ($journal as $j): ?>
      <li class="moderation__entree moderation__entree--<?= e((string) $j['decision']) ?>"><span class="moderation__journal-date"><?= e($date($j['cree_le'])) ?></span><strong><?= e(Moderation::DECISIONS[$j['decision']] ?? $j['decision']) ?></strong><?php $vise = Objets::decrire($j['sorte'], $j['objet_id'], $admin); ?><span><?php if ($vise !== null): ?><a class="lien" href="<?= e((string) $vise['adresse']) ?>"><?php endif ?><?= $vise !== null ? '« ' . e((string) $vise['nom']) . ' » (' . e((Objets::LIBELLES[$j['sorte']] ?? $j['sorte']) . " n°\u{00A0}" . $j['objet_id']) . ')' : e(ucfirst(Objets::LIBELLES[$j['sorte']] ?? $j['sorte']) . " n°\u{00A0}" . $j['objet_id']) ?><?php if ($vise !== null): ?></a><?php endif ?><?= e(", auteur\u{00A0}n°\u{00A0}" . $j['auteur_id']) ?></span><span><?= $j['signalements'] > 1 ? (int) $j['signalements'] . ' signalements' : ((int) $j['signalements'] === 1 ? 'un signalement' : 'aucun signalement ouvert') ?></span><?php if ($j['raison'] !== null): ?><span class="moderation__precision"><?= e((string) $j['raison']) ?></span><?php endif ?></li>
<?php endforeach ?>
    </ol>
<?php endif ?>
  </section>
</div>
<?= View::capture('admin/minuteur', ['zone' => $zone ?? []]) ?>
