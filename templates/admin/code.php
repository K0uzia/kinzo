<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Code d'accès de l'administration (/admin/code/) : carte isolée et centrée dans la coquille sans barre latérale. Champ
 * unique one-time-code (brique composants/saisie-code : cases dessinées par admin.js, un seul vrai champ, visible tel quel
 * sans JavaScript), ou code de secours (?secours=1). Erreur reliée au champ (aria-describedby, aria-invalid).
 * @var string $retour @var bool $secours @var ?string $erreur @var ?string $raison
 */
use App\Admin\Icones;
use App\Core\Csrf;

$minutes = intdiv((int) config('admin.inactivite', 900), 60);
$raisons = [
    'inactivite' => "L'administration s'est fermée après $minutes minutes sans action : saisis un nouveau code.",
    'absolue' => "L'administration s'est fermée au bout d'une heure : saisis un nouveau code.",
];
$aide = $secours ? 'Un des codes de secours notés à l\'activation (« abcd-efgh »). Chacun ne sert qu\'une fois.' : 'Ouvre ton application d\'authentification et saisis le code de Kinzo (6 chiffres).';
$decrit = 'code-aide' . ($erreur !== null ? ' code-erreur' : '');
?>
        <div class="kza-isolee">
          <p class="kza-isolee__surtitre">Administration</p>
          <h1 class="kza-isolee__titre">Code d'accès</h1>
<?php if ($raison !== null && isset($raisons[$raison])): ?>
          <div class="adm-alerte adm-alerte--info" role="status"><?= Icones::svg('horloge') ?><p class="adm-alerte__texte"><?= e($raisons[$raison]) ?></p></div>
<?php endif ?>
          <form method="post" action="/admin/code/" novalidate>
            <?= Csrf::field() ?>
            <input type="hidden" name="retour" value="<?= e($retour) ?>">
<?php if ($secours): ?>
            <input type="hidden" name="mode" value="secours">
            <div class="adm-champ">
              <label class="adm-champ__libelle" for="code">Code de secours</label>
              <span class="adm-champ__aide" id="code-aide"><?= e($aide) ?></span>
<?php if ($erreur !== null): ?>
              <span class="adm-champ__erreur" id="code-erreur"><?= Icones::svg('erreur') ?><?= e($erreur) ?></span>
<?php endif ?>
              <input class="adm-saisie" id="code" name="code" type="text" autocomplete="off" spellcheck="false" autocapitalize="off" required maxlength="20" aria-describedby="<?= $decrit ?>"<?= $erreur !== null ? ' aria-invalid="true"' : '' ?> autofocus>
            </div>
<?php else: ?>
            <div class="champ-code">
              <label for="code">Code à 6 chiffres</label>
              <p class="aide" id="code-aide"><?= e($aide) ?></p>
<?php if ($erreur !== null): ?>
              <p class="erreur" id="code-erreur"><?= Icones::svg('erreur') ?><span><?= e($erreur) ?></span></p>
<?php endif ?>
              <div class="code-cases" data-code-cases data-envoi-auto>
                <input id="code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" minlength="6" maxlength="6" spellcheck="false" required aria-describedby="<?= $decrit ?>"<?= $erreur !== null ? ' aria-invalid="true"' : '' ?> autofocus>
                <div class="cases" aria-hidden="true"><span class="case-code"></span><span class="case-code"></span><span class="case-code"></span><span class="case-code"></span><span class="case-code"></span><span class="case-code"></span></div>
              </div>
            </div>
<?php endif ?>
            <button class="btn btn--plein" type="submit">Entrer</button>
          </form>
          <p class="kza-isolee__bas"><?php if ($secours): ?><a class="adm-lien" href="/admin/code/?retour=<?= e(rawurlencode($retour)) ?>">Utiliser l'application d'authentification</a><?php else: ?><a class="adm-lien" href="/admin/code/?secours=1&amp;retour=<?= e(rawurlencode($retour)) ?>">Utiliser un code de secours</a><?php endif ?></p>
        </div>
