<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Modération /admin/signalements/ dans la coquille de l'administration (maquette docs/maquettes/admin/maquette/
 * signalements.html, sections/admin-moderation ; DSA art. 16 et 17) : onglets À décider, Masqués, Décisions ; filtres
 * type et motif dans l'adresse ; une carte par contenu signalé, le plus anciennement signalé d'abord (auteur et repère
 * « Nouveau compte », contenu, signalements groupés avec leur motif écrit), décisions « Masquer » (raison obligatoire,
 * envoyée à l'auteur) et « Garder » (note pour soi) en dépliants, « Voir » sur le site ; contenus masqués avec
 * « Rétablir » ; journal des dernières décisions (identifiants seulement, ajout seul).
 * @var list<array{objet: array<string, mixed>, signalements: list<array<string, mixed>>}> $ouverts
 * @var list<array<string, mixed>> $masques @var list<array<string, mixed>> $journal @var array<string, array<string, string>> $saisies
 * @var array<int, string> $auteurs @var int $admin
 */
use App\Admin\Format;
use App\Admin\Icones;
use App\Communaute\Moderation;
use App\Communaute\Objets;
use App\Core\Csrf;

$ico = static fn (string $nom): string => Icones::svg($nom);
$sortes = ['liste' => ['Liste', 'Listes'], 'defi' => ['Défi', 'Défis'], 'avis' => ['Avis', 'Avis']];
$etat = is_string($_GET['etat'] ?? null) && in_array($_GET['etat'], ['masques', 'decisions'], true) ? $_GET['etat'] : 'ouverts';
$type = is_string($_GET['type'] ?? null) && isset($sortes[$_GET['type']]) ? $_GET['type'] : '';
$motif = is_string($_GET['motif'] ?? null) && isset(Moderation::MOTIFS[$_GET['motif']]) ? $_GET['motif'] : '';
$garder = static fn (array $o): bool => $type === '' || $o['sorte'] === $type;
$liste = array_values(array_filter($ouverts, static fn (array $x): bool => $garder($x['objet']) && ($motif === '' || in_array($motif, array_column($x['signalements'], 'motif'), true))));
$masquesVus = array_values(array_filter($masques, $garder));
$n = count($ouverts);
$nouveau = static fn (array $o): bool => isset($auteurs[(int) ($o['auteur'] ?? 0)]) && strtotime($auteurs[(int) $o['auteur']]) > time() - 14 * 86400;
$depuis = static fn (array $o): string => isset($auteurs[(int) ($o['auteur'] ?? 0)]) ? 'membre depuis ' . Format::mois($auteurs[(int) $o['auteur']]) : '';
$adresse = static function (string $e, string $t = '', string $mo = ''): string {
    $q = array_filter(['etat' => $e !== 'ouverts' ? $e : null, 'type' => $t !== '' ? $t : null, 'motif' => $mo !== '' ? $mo : null]);
    return '/admin/signalements/' . ($q !== [] ? '?' . http_build_query($q) : '');
};
$initiales = static fn (array $o): string => mb_strtoupper(mb_substr((string) ($o['auteur_pseudo'] ?? '?'), 0, 2));
$moment = static fn (string $d): string => Format::moment($d);
// Formulaire d'une décision, dans un dépliant ouvert après une erreur de saisie.
$decision = static function (array $o, string $decision, string $bouton, string $icone, bool $raisonRequise, string $libelle, string $aide, string $effet, array $saisie) use ($ico): string {
    $cle = $o['sorte'] . '-' . $o['id'] . '-' . $decision;
    $erreur = ($saisie['decision'] ?? '') === $decision ? ($saisie['erreur'] ?? null) : null;
    $valeur = ($saisie['decision'] ?? '') === $decision ? (string) ($saisie['raison'] ?? '') : '';
    ob_start();
?>
                <details class="kza-decision"<?= $erreur !== null ? ' open' : '' ?>>
                  <summary class="btn btn--neutre btn--petit"><?= $ico($icone) ?><?= e($bouton) ?><span class="adm-masque"> « <?= e((string) $o['nom']) ?> »</span></summary>
                  <form class="kza-decision__panneau adm-pile" method="post" action="/admin/signalements/decider/">
                    <?= Csrf::field() ?>
                    <input type="hidden" name="sorte" value="<?= e((string) $o['sorte']) ?>">
                    <input type="hidden" name="id" value="<?= (int) $o['id'] ?>">
                    <input type="hidden" name="decision" value="<?= e($decision) ?>">
                    <div class="adm-champ">
                      <label class="adm-champ__libelle" for="raison-<?= e($cle) ?>"><?= e($libelle) ?><?php if (!$raisonRequise): ?> <span class="adm-champ__facultatif">(facultatif)</span><?php endif ?></label>
                      <span class="adm-champ__aide" id="raison-<?= e($cle) ?>-aide"><?= e($aide) ?></span>
<?php if ($erreur !== null): ?>
                      <span class="adm-champ__erreur" id="raison-<?= e($cle) ?>-erreur"><?= $ico('erreur') ?><?= e($erreur) ?></span>
<?php endif ?>
                      <textarea class="adm-saisie" id="raison-<?= e($cle) ?>" name="raison" rows="3" maxlength="<?= Moderation::RAISON_MAX ?>"<?= $raisonRequise ? ' required' : '' ?> aria-describedby="raison-<?= e($cle) ?>-aide<?= $erreur !== null ? ' raison-' . e($cle) . '-erreur' : '' ?>"<?= $erreur !== null ? ' aria-invalid="true" autofocus' : '' ?>><?= e($valeur) ?></textarea>
                    </div>
                    <p class="adm-meta"><?= e($effet) ?></p>
                    <div class="adm-rangee"><button class="btn<?= $decision === 'masquer' ? ' btn--danger' : '' ?> btn--petit" type="submit"><?= e($bouton) ?><span class="adm-masque"> : <?= e((string) $o['nom']) ?></span></button></div>
                  </form>
                </details>
<?php
    return (string) ob_get_clean();
};
$onglets = ['ouverts' => ['À décider', $n, false], 'masques' => ['Masqués', count($masques), true], 'decisions' => ['Décisions', count($journal), true]];
?>
        <div class="admmod">
        <header class="adm-entete-page">
          <div class="adm-entete-page__textes">
            <h1 class="adm-entete-page__titre">Signalements</h1>
            <p class="adm-entete-page__sous-titre"><?= $n === 0 ? 'Rien à traiter : aucun signalement n\'attend de décision.' : ($n > 1 ? $n . ' contenus à décider, le plus ancien d\'abord.' : 'Un contenu attend ta décision.') ?> Chaque décision s'appuie sur les <a class="adm-lien" href="/mentions/#publier">conditions de publication</a> ou sur la loi : nomme la règle dans la raison, elle est envoyée à l'auteur.</p>
          </div>
          <div class="adm-entete-page__actions"><a class="btn btn--neutre btn--petit" href="/admin/journal/?filtre=moderation&amp;periode=tout"><?= $ico('journal') ?>Décisions passées</a></div>
        </header>
        <nav class="adm-onglets" aria-label="États des signalements">
          <ul>
<?php foreach ($onglets as $cle => [$nom, $nombre, $neutre]): ?>
            <li><a href="<?= e($adresse($cle, $type, $motif)) ?>"<?= $cle === $etat ? ' aria-current="page"' : '' ?>><?= e($nom) ?><span class="adm-compteur<?= $neutre || $nombre === 0 ? ' adm-compteur--neutre' : '' ?>" aria-hidden="true"><?= $nombre ?></span><span class="adm-masque">, <?= $nombre ?></span></a></li>
<?php endforeach ?>
          </ul>
        </nav>
<?php if ($etat !== 'decisions'): ?>
        <form class="admmod-filtres" method="get" action="/admin/signalements/">
<?php if ($etat !== 'ouverts'): ?>
          <input type="hidden" name="etat" value="<?= e($etat) ?>">
<?php endif ?>
          <div class="adm-champ"><label class="adm-champ__libelle" for="s-type">Type</label><select class="adm-saisie" id="s-type" name="type"><option value="">Tous les types</option><?php foreach ($sortes as $cle => [, $pluriel]): ?><option value="<?= $cle ?>"<?= $type === $cle ? ' selected' : '' ?>><?= e($pluriel) ?></option><?php endforeach ?></select></div>
<?php if ($etat === 'ouverts'): ?>
          <div class="adm-champ"><label class="adm-champ__libelle" for="s-motif">Motif</label><select class="adm-saisie" id="s-motif" name="motif"><option value="">Tous les motifs</option><?php foreach (Moderation::MOTIFS as $cle => $nom): ?><option value="<?= $cle ?>"<?= $motif === $cle ? ' selected' : '' ?>><?= e($nom) ?></option><?php endforeach ?></select></div>
<?php endif ?>
          <button class="btn btn--neutre" type="submit"><?= $ico('loupe') ?>Filtrer</button>
        </form>
<?php endif ?>
<?php if ($etat === 'ouverts'): ?>
<?php if ($liste === []): ?>
        <section class="adm-carte"><div class="adm-carte__corps"><p class="adm-meta"><?= $n === 0 ? 'Aucun signalement n\'attend de décision. Les prochains arriveront ici, le plus ancien d\'abord.' : 'Aucun contenu à décider pour ces filtres.' ?></p></div></section>
<?php else: ?>
        <ol class="admmod-file" aria-label="Contenus signalés à décider">
<?php foreach ($liste as ['objet' => $o, 'signalements' => $s]): $id = 'objet-' . $o['sorte'] . '-' . $o['id']; $saisie = $saisies[$o['sorte'] . '-' . $o['id']] ?? []; $premier = min(array_column($s, 'cree_le')); ?>
          <li class="admmod-item admmod-item--signale" id="<?= e($id) ?>" aria-labelledby="<?= e($id) ?>-titre">
            <div class="admmod-item__corps">
              <div class="admmod-item__tete">
                <span class="adm-avatar kza-avatar" aria-hidden="true"><?= e($initiales($o)) ?></span>
                <p class="admmod-item__auteur"><a class="adm-lien" href="/@<?= e(rawurlencode((string) ($o['auteur_pseudo'] ?? ''))) ?>/"><?= e((string) ($o['auteur_pseudo'] ?? '')) ?></a> <?= $nouveau($o) ? Icones::pastille('attention', 'Nouveau compte') : '<span class="adm-meta">' . e($depuis($o)) . '</span>' ?></p>
                <p class="admmod-item__quoi"><span class="pastille pastille--neutre"><?= e(($sortes[$o['sorte']][0] ?? 'Contenu') . ' ' . $o['id']) ?></span><time class="adm-meta" datetime="<?= e(str_replace(' ', 'T', substr($premier, 0, 16))) ?>">signalé le <?= e($moment($premier)) ?></time></p>
              </div>
              <h2 class="admmod-item__titre" id="<?= e($id) ?>-titre"><?= e((string) $o['nom']) ?></h2>
<?php if (($o['texte'] ?? null) !== null): ?>
              <p class="admmod-item__extrait"><?= e((string) $o['texte']) ?></p>
<?php endif ?>
              <div class="admmod-signal"><?= $ico('signalements') ?><div><p><strong><?= count($s) > 1 ? count($s) . ' signalements' : '1 signalement' ?></strong></p>
                <ul class="kza-motifs">
<?php foreach ($s as $x): ?>
                  <li><?= e(Moderation::MOTIFS[$x['motif']] ?? $x['motif']) ?><?php if ($x['precision'] !== null): ?> : « <?= e($x['precision']) ?> »<?php endif ?> <span class="adm-meta">par <?= e($x['pseudo']) ?>, le <?= e($moment($x['cree_le'])) ?></span></li>
<?php endforeach ?>
                </ul>
              </div></div>
            </div>
            <div class="admmod-item__actions" role="group" aria-label="Décision pour « <?= e((string) $o['nom']) ?> »">
<?= $decision($o, 'masquer', 'Masquer', 'masquer', true, 'Raison du masquage', 'La règle enfreinte et ce qui la montre (' . Moderation::RAISON_MAX . ' caractères). Envoyée à l\'auteur.', 'Le contenu disparaît pour les autres membres ; son auteur reçoit la raison par e-mail et la lit sur son contenu.', $saisie) ?>
<?= $decision($o, 'garder', 'Garder', 'coche', false, 'Note pour toi', 'Jamais envoyée.', 'Le contenu reste en ligne ; les membres qui ont signalé reçoivent la décision.', $saisie) ?>
              <a class="btn btn--discret btn--petit" href="<?= e((string) $o['adresse']) ?>"><?= $ico('oeil') ?>Voir<span class="adm-masque"> « <?= e((string) $o['nom']) ?> » sur le site</span></a>
            </div>
          </li>
<?php endforeach ?>
        </ol>
<?php endif ?>
<?php elseif ($etat === 'masques'): ?>
<?php if ($masquesVus === []): ?>
        <section class="adm-carte"><div class="adm-carte__corps"><p class="adm-meta">Aucun contenu masqué.</p></div></section>
<?php else: ?>
        <ol class="admmod-file" aria-label="Contenus masqués">
<?php foreach ($masquesVus as $o): $id = 'objet-' . $o['sorte'] . '-' . $o['id']; $saisie = $saisies[$o['sorte'] . '-' . $o['id']] ?? []; ?>
          <li class="admmod-item" id="<?= e($id) ?>" aria-labelledby="<?= e($id) ?>-titre">
            <div class="admmod-item__corps">
              <div class="admmod-item__tete">
                <span class="adm-avatar kza-avatar" aria-hidden="true"><?= e($initiales($o)) ?></span>
                <p class="admmod-item__auteur"><a class="adm-lien" href="/@<?= e(rawurlencode((string) ($o['auteur_pseudo'] ?? ''))) ?>/"><?= e((string) ($o['auteur_pseudo'] ?? '')) ?></a></p>
                <p class="admmod-item__quoi"><?= Icones::pastille('erreur', 'Masqué') ?><span class="pastille pastille--neutre"><?= e(($sortes[$o['sorte']][0] ?? 'Contenu') . ' ' . $o['id']) ?></span></p>
              </div>
              <h2 class="admmod-item__titre" id="<?= e($id) ?>-titre"><?= e((string) $o['nom']) ?></h2>
              <div class="admmod-signal"><?= $ico('masquer') ?><p><strong>Raison du masquage</strong> : <?= e((string) ($o['raison'] ?? '')) ?></p></div>
            </div>
            <div class="admmod-item__actions" role="group" aria-label="Décision pour « <?= e((string) $o['nom']) ?> »">
<?= $decision($o, 'retablir', 'Rétablir', 'oeil', false, 'Motif du rétablissement', 'Pour le journal.', 'Le contenu redevient visible ; son auteur est prévenu par e-mail.', $saisie) ?>
              <a class="btn btn--discret btn--petit" href="<?= e((string) $o['adresse']) ?>"><?= $ico('oeil') ?>Voir<span class="adm-masque"> « <?= e((string) $o['nom']) ?> » sur le site</span></a>
            </div>
          </li>
<?php endforeach ?>
        </ol>
<?php endif ?>
<?php else: ?>
        <section class="adm-carte" aria-labelledby="t-journal">
          <div class="adm-carte__entete"><h2 class="adm-carte__titre" id="t-journal">Journal des décisions</h2><span class="adm-meta">Les 20 dernières, gardées un an, jamais modifiées</span></div>
<?php if ($journal === []): ?>
          <div class="adm-carte__corps"><p class="adm-meta">Aucune décision pour l'instant.</p></div>
<?php else: ?>
          <div class="adm-tableau-cadre">
            <table class="adm-tableau adm-tableau--empile kza-tableau">
              <caption class="adm-masque">Dernières décisions de modération, les plus récentes d'abord</caption>
              <thead><tr><th scope="col">Quand</th><th scope="col">Décision</th><th scope="col">Contenu</th><th scope="col">Signalements</th></tr></thead>
              <tbody>
<?php foreach ($journal as $j): $vise = Objets::decrire($j['sorte'], $j['objet_id'], $admin); $nom = ucfirst(Objets::LIBELLES[$j['sorte']] ?? $j['sorte']) . ' ' . $j['objet_id']; ?>
                <tr>
                  <td class="kza-date"><time datetime="<?= e(str_replace(' ', 'T', substr((string) $j['cree_le'], 0, 16))) ?>"><?= e($moment((string) $j['cree_le'])) ?></time></td>
                  <th scope="row"><?= e(Moderation::DECISIONS[$j['decision']] ?? $j['decision']) ?><?php if ($j['raison'] !== null): ?><span class="kza-cause"><?= e((string) $j['raison']) ?></span><?php endif ?></th>
                  <td data-label="Contenu"><?php if ($vise !== null): ?><a class="adm-lien" href="<?= e((string) $vise['adresse']) ?>">« <?= e((string) $vise['nom']) ?> »</a> <?php endif ?><span class="adm-mono"><?= e($nom) ?>, auteur <?= (int) $j['auteur_id'] ?></span></td>
                  <td data-label="Signalements"><?= $j['signalements'] > 1 ? (int) $j['signalements'] . ' signalements' : ((int) $j['signalements'] === 1 ? 'un signalement' : 'aucun ouvert') ?></td>
                </tr>
<?php endforeach ?>
              </tbody>
            </table>
          </div>
<?php endif ?>
        </section>
<?php endif ?>
        </div>
