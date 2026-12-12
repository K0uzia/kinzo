<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Réglages d'envoi des e-mails dans la page E-mails (décision du 2026-12-12, App\Admin\ReglagesEnvoi, comme le module
 * envoi-email de la boîte) : serveur, port, sécurité (SSL sur 465 ou STARTTLS sur 587), identifiant, mot de passe (champ
 * toujours vide : « laisse vide pour garder », jamais réaffiché), adresse et nom de l'expéditeur. Source active écrite
 * (capteur, réglages de l'administration, variables du site), dernier test, retour aux variables du site (confirmé dans
 * une fenêtre ; sans JavaScript, bouton direct). Erreurs reliées à leur champ (aria-describedby, aria-invalid).
 * @var array<string, mixed> $resume @var ?array<string, mixed> $reglages @var bool $illisible @var string $moi
 * @var ?array{valeurs: array<string, string>, erreurs: array<string, string>} $saisie
 */
use App\Admin\Format;
use App\Admin\Icones;
use App\Admin\ReglagesEnvoi;
use App\Core\Csrf;

$ico = static fn (string $nom): string => Icones::svg($nom);
$erreurs = $saisie['erreurs'] ?? [];
$defaut = [
    'hote' => '', 'port' => '465', 'securite' => 'ssl', 'identifiant' => '',
    'expediteur' => (string) (($_ENV['SMTP_FROM'] ?? '') ?: ($_ENV['MAIL_FROM'] ?? '') ?: config('app.mail_from', '')), 'nom' => (string) config('app.name', 'Kinzo'),
];
$valeurs = $saisie['valeurs'] ?? ($reglages !== null ? [
    'hote' => $reglages['hote'], 'port' => (string) $reglages['port'], 'securite' => $reglages['securite'], 'identifiant' => $reglages['identifiant'],
    'expediteur' => $reglages['expediteur'], 'nom' => $reglages['nom'],
] : $defaut);
$source = match ($resume['source'] ?? null) {
    'capteur' => 'Le capteur d\'e-mails (MAIL_CATCHER) prime : aucun e-mail ne part vraiment.',
    'administration' => 'Les e-mails partent avec les réglages ci-dessous.',
    'variables' => 'Les e-mails partent avec les variables du site (SMTP_*) : les réglages saisis ici prendront leur place.',
    default => is_local() ? 'Développement : les e-mails restent dans data/mail.log.' : 'Aucun serveur d\'envoi réglé : rien ne part.',
};
if (is_local() && $reglages !== null && ($resume['source'] ?? null) !== 'capteur') {
    $source = 'Développement : ces réglages ne servent jamais à envoyer (les e-mails restent dans data/mail.log ou le capteur). Le test de connexion les essaie quand même.';
}
// Un champ : libellé, aide, erreur, puis la saisie ; HTML de la saisie sans ses attributs de description.
$champ = static function (string $nom, string $libelle, string $aide, string $saisie) use ($erreurs, $ico): string {
    $id = 'env-' . $nom;
    $decrit = ($aide !== '' ? $id . '-aide' : '') . (isset($erreurs[$nom]) ? ' ' . $id . '-erreur' : '');
    $attributs = (trim($decrit) !== '' ? ' aria-describedby="' . trim($decrit) . '"' : '') . (isset($erreurs[$nom]) ? ' aria-invalid="true"' : '');
    return '<div class="adm-champ"><label class="adm-champ__libelle" for="' . $id . '">' . e($libelle) . '</label>'
        . ($aide !== '' ? '<span class="adm-champ__aide" id="' . $id . '-aide">' . e($aide) . '</span>' : '')
        . (isset($erreurs[$nom]) ? '<span class="adm-champ__erreur" id="' . $id . '-erreur">' . $ico('erreur') . e($erreurs[$nom]) . '</span>' : '')
        . str_replace('{{a}}', $attributs, $saisie) . '</div>';
};
$premiere = array_key_first($erreurs);
$af = static fn (string $nom): string => $premiere === $nom ? ' autofocus' : '';
?>
          <section class="adm-carte" id="reglage" aria-labelledby="reglage-titre">
            <div class="adm-carte__entete"><h2 class="adm-carte__titre" id="reglage-titre">Réglages d'envoi</h2><span class="adm-meta"><?= $reglages !== null ? 'Enregistrés le ' . e(Format::moment((string) $reglages['maj_le'])) : 'Rien d\'enregistré ici' ?></span></div>
            <div class="adm-carte__corps adm-pile">
              <p class="adm-meta"><?= e($source) ?></p>
<?php if ($illisible): ?>
              <div class="adm-alerte adm-alerte--erreur" role="alert"><?= $ico('erreur') ?><p class="adm-alerte__texte">Le mot de passe enregistré ne se lit plus (clé de l'application changée) : saisis-le de nouveau. En attendant, les variables du site servent.</p></div>
<?php endif ?>
<?php if ($reglages !== null && $reglages['teste_le'] !== null): ?>
              <p class="adm-meta"><?= Icones::pastille($reglages['test_ok'] ? 'succes' : 'erreur', $reglages['test_ok'] ? 'Connexion réussie' : 'Connexion refusée') ?> au dernier test, le <?= e(Format::moment((string) $reglages['teste_le'])) ?>.</p>
<?php endif ?>
              <form class="adm-pile" id="form-reglages-envoi" method="post" action="/admin/e-mails/reglages/" novalidate data-minuteur-brouillon>
                <?= Csrf::field() ?>
                <div class="adm-grille-champs adm-grille-champs--2 kza-champs-haut">
                  <?= $champ('hote', 'Serveur', 'Chez Hostinger : smtp.hostinger.com.', '<input class="adm-saisie" id="env-hote" name="hote" type="text" autocomplete="off" spellcheck="false" autocapitalize="none" maxlength="190" required value="' . e($valeurs['hote']) . '"{{a}}' . $af('hote') . '>') ?>
                  <?= $champ('port', 'Port', '465 pour SSL, 587 pour STARTTLS.', '<input class="adm-saisie" id="env-port" name="port" type="text" inputmode="numeric" autocomplete="off" maxlength="5" required value="' . e($valeurs['port']) . '"{{a}}' . $af('port') . '>') ?>
                </div>
                <fieldset class="adm-cases"<?= isset($erreurs['securite']) ? ' aria-describedby="env-securite-erreur"' : '' ?>>
                  <legend>Sécurité</legend>
<?php if (isset($erreurs['securite'])): ?>
                  <span class="adm-champ__erreur" id="env-securite-erreur"><?= $ico('erreur') ?><?= e($erreurs['securite']) ?></span>
<?php endif ?>
<?php foreach (ReglagesEnvoi::SECURITES as $cle => $libelle): ?>
                  <label class="adm-case"><input type="radio" name="securite" value="<?= $cle ?>"<?= $valeurs['securite'] === $cle ? ' checked' : '' ?>><?= e($libelle) ?></label>
<?php endforeach ?>
                </fieldset>
                <div class="adm-grille-champs adm-grille-champs--2 kza-champs-haut">
                  <?= $champ('identifiant', 'Identifiant', 'D\'ordinaire l\'adresse complète de la boîte d\'envoi.', '<input class="adm-saisie" id="env-identifiant" name="identifiant" type="text" autocomplete="off" spellcheck="false" autocapitalize="none" maxlength="190" required value="' . e($valeurs['identifiant']) . '"{{a}}' . $af('identifiant') . '>') ?>
                  <?= $champ('mot_de_passe', 'Mot de passe', $reglages !== null && !$illisible ? 'Laisse vide pour garder celui enregistré. Jamais réaffiché.' : 'Celui de la boîte d\'envoi (pas celui du panneau de l\'hébergeur). Chiffré, jamais réaffiché.', '<input class="adm-saisie" id="env-mot_de_passe" name="mot_de_passe" type="password" autocomplete="new-password" spellcheck="false" autocapitalize="off" maxlength="500" value=""{{a}}' . $af('mot_de_passe') . '>') ?>
                  <?= $champ('expediteur', 'Adresse de l\'expéditeur', 'La boîte elle-même ou un alias autorisé de cette boîte.', '<input class="adm-saisie" id="env-expediteur" name="expediteur" type="email" autocomplete="off" spellcheck="false" maxlength="190" required value="' . e($valeurs['expediteur']) . '"{{a}}' . $af('expediteur') . '>') ?>
                  <?= $champ('nom', 'Nom de l\'expéditeur', 'Affiché dans la boîte de réception.', '<input class="adm-saisie" id="env-nom" name="nom" type="text" autocomplete="off" maxlength="100" value="' . e($valeurs['nom']) . '"{{a}}' . $af('nom') . '>') ?>
                </div>
                <div class="adm-rangee"><button class="btn" type="submit">Enregistrer</button></div>
              </form>
              <p class="adm-meta">« Tester la connexion », en haut de la page, essaie ces réglages sans rien envoyer ; « M'envoyer un essai » part vers l'adresse de ton compte (<?= e($moi) ?>), une fois par minute au plus.</p>
<?php if ($reglages !== null): ?>
              <div class="adm-rangee">
                <button class="btn btn--danger btn--secondaire btn--petit admin-js-seul" type="button" data-confirmer="effacer-reglages"><?= $ico('corbeille') ?>Revenir aux variables du site</button>
                <form class="admin-sans-js" method="post" action="/admin/e-mails/reglages/effacer/"><?= Csrf::field() ?><button class="btn btn--danger btn--secondaire btn--petit" type="submit"><?= $ico('corbeille') ?>Effacer ces réglages et revenir aux variables du site</button></form>
              </div>
              <dialog class="adm-dialogue" id="effacer-reglages" aria-labelledby="effacer-reglages-titre">
                <h2 class="adm-dialogue__titre" id="effacer-reglages-titre">Effacer les réglages d'envoi ?</h2>
                <p>Le serveur, l'identifiant et le mot de passe saisis ici sont effacés. Les variables du site (SMTP_*) reprennent la main ; sans elles, plus aucun e-mail ne part.</p>
                <form class="kza-actions" method="post" action="/admin/e-mails/reglages/effacer/">
                  <?= Csrf::field() ?>
                  <button class="btn btn--neutre" type="button" data-fenetre-fermer>Annuler</button>
                  <button class="btn btn--danger" type="submit">Effacer</button>
                </form>
              </dialog>
<?php endif ?>
            </div>
          </section>
