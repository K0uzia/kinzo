<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Déclaration d'accessibilité (rule web-a11y) : le niveau affiché est celui que prouve l'audit, jamais un niveau visé.
 * @var string $page_titre @var list<string> $non_conformites
 */
$a = (array) config('legal.accessibilite', []);
$email = (string) config('legal.email', '');
$niveau = is_string($a['niveau'] ?? null) ? $a['niveau'] : null;
$date = is_string($a['date_audit'] ?? null) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $a['date_audit'], $m) === 1 ? $m : null;
$mois = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
$dateLettres = $date !== null ? ((int) $date[3] === 1 ? '1er' : (string) (int) $date[3]) . ' ' . $mois[(int) $date[2] - 1] . ' ' . $date[1] : null;
$recours = is_array($a['recours'] ?? null) ? $a['recours'] : null;
?>
<?php partial('ariane', ['etapes' => [['/', 'Accueil'], ['/accessibilite/', $page_titre]]]) ?>
<article class="legal conteneur">
  <h1><?= e($page_titre) ?></h1>
  <p class="legal__intro">Kinzo doit pouvoir s'utiliser au clavier, avec un lecteur d'écran, en grand zoom et sans JavaScript.</p>
  <section aria-labelledby="a-niveau">
    <h2 id="a-niveau">Référentiel et niveau</h2>
    <p>Référentiel : <?= e((string) ($a['referentiel'] ?? 'WCAG 2.2')) ?>.</p>
<?php if (is_string($a['perimetre'] ?? null)): ?>
    <p>Pages couvertes : <?= e((string) $a['perimetre']) ?>.</p>
<?php endif ?>
<?php if ($niveau !== null && $dateLettres !== null): ?>
    <p>Niveau atteint : <?= e($niveau) ?>, d'après l'audit du <?= e($dateLettres) ?>.</p>
<?php elseif ($dateLettres !== null): ?>
    <p>Niveau : pas encore établi. L'audit du <?= e($dateLettres) ?> n'a pas tout couvert (voir les limites ci-dessous) : aucun niveau n'est annoncé avant la fin de l'audit.</p>
<?php else: ?>
    <p>Le site n'a pas encore été audité : aucun niveau n'est annoncé avant l'audit.</p>
<?php endif ?>
  </section>
<?php if ($dateLettres !== null && is_string($a['methode'] ?? null)): ?>
  <section aria-labelledby="a-audit">
    <h2 id="a-audit">Dernier audit</h2>
    <p>Le <?= e($dateLettres) ?> : <?= e((string) $a['methode']) ?>.</p>
  </section>
<?php endif ?>
  <section aria-labelledby="a-raccourcis">
    <h2 id="a-raccourcis">Raccourcis clavier</h2>
    <p>Une fois connecté, sur ordinateur : <kbd>/</kbd> ouvre la recherche, <kbd>V</kbd> coche le bouton Vu d'une fiche, <kbd>←</kbd> et <kbd>→</kbd> passent d'un épisode à l'autre sur la page d'une saison. Ils ne réagissent jamais pendant que tu écris dans un champ, ni avec les touches Ctrl, Alt ou Cmd. Tu peux les couper dans Réglages, rubrique Préférences : le choix reste dans ton navigateur.</p>
  </section>
<?php if ($non_conformites !== []): ?>
  <section aria-labelledby="a-limites">
    <h2 id="a-limites">Limites connues</h2>
    <ul class="legal__liste">
<?php foreach ($non_conformites as $ligne): ?>
      <li><?= e($ligne) ?></li>
<?php endforeach ?>
    </ul>
  </section>
<?php endif ?>
<?php if ($email !== ''): ?>
  <section aria-labelledby="a-contact">
    <h2 id="a-contact">Un problème d'accès ?</h2>
    <p>Si tu n'arrives pas à utiliser une page ou une fonction, écris à <a href="mailto:<?= e($email) ?>"><?= e($email) ?></a> en disant laquelle. Tu recevras une réponse et, si possible, le contenu sous une autre forme.</p>
  </section>
<?php endif ?>
<?php if ($recours !== null): ?>
  <section aria-labelledby="a-recours">
    <h2 id="a-recours">Pas de réponse, ou une réponse qui ne te convient pas ?</h2>
    <p>Tu peux saisir le <?= e((string) $recours['nom']) ?> : formulaire en ligne sur <a href="<?= e((string) $recours['url']) ?>">defenseurdesdroits.fr</a>, ou un délégué près de chez toi.</p>
  </section>
<?php endif ?>
</article>
