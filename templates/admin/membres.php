<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Membres de l'administration (/admin/membres/, maquette docs/maquettes/admin/maquette/membres.html) : recherche d'un
 * compte en tête (point focal), puis bandeau de chiffres. Aucune liste de comptes, ni triable, ni exportable. La recherche
 * part en POST : une adresse e-mail n'entre jamais dans l'adresse d'une page.
 * @var array{confirmes: int, attente: int, actifs7: int, actifs30: int, semaine: int, avertis: ?int, ceMois: ?int} $chiffres
 * @var ?array{valeur: string, erreur: string} $recherche
 */
use App\Admin\Icones;
use App\Core\Csrf;

$jours = (int) config('membres.non_confirmes_jours', 7);
$erreur = $recherche['erreur'] ?? null;
$c = $chiffres;
$indicateurs = [
    ['Comptes confirmés', $c['confirmes'], 'sur ' . ($c['confirmes'] + $c['attente']) . ' comptes'],
    ['En attente de confirmation', $c['attente'], 'supprimés à ' . $jours . ' jours'],
    ['Actifs sur 7 jours', $c['actifs7'], $c['actifs30'] . ' sur 30 jours'],
    ['Inscriptions, 7 jours', $c['semaine'], 'comptes créés'],
];
if ($c['avertis'] !== null) {
    $indicateurs[] = ['Avertis pour inactivité', $c['avertis'], 'sans connexion depuis 3 ans'];
    $indicateurs[] = ['À supprimer ce mois', (int) $c['ceMois'], '30 jours après l\'avertissement'];
}
?>
        <header class="adm-entete-page">
          <div class="adm-entete-page__textes">
            <h1 class="adm-entete-page__titre">Membres</h1>
            <p class="adm-entete-page__sous-titre">Pour aider un membre qui te l'a demandé. Aucune liste de comptes : on cherche un pseudo ou une adresse exacte.</p>
          </div>
        </header>
        <section class="adm-carte" id="recherche" aria-labelledby="t-recherche">
          <h2 class="adm-masque" id="t-recherche">Chercher un compte</h2>
          <form class="kza-recherche" method="post" action="/admin/membres/" role="search" novalidate>
            <?= Csrf::field() ?>
            <div class="adm-champ">
              <label class="adm-champ__libelle" for="q">Pseudo ou adresse e-mail exacte</label>
              <span class="adm-champ__aide" id="q-aide">Une adresse ne trouve que l'adresse entière, sans faute. Rien ne s'affiche de son journal, de ses listes ni de ses amis.</span>
<?php if ($erreur !== null): ?>
              <span class="adm-champ__erreur" id="q-erreur" role="alert"><?= Icones::svg('erreur') ?><?= e($erreur) ?></span>
<?php endif ?>
              <input class="adm-saisie" id="q" name="q" type="text" autocomplete="off" spellcheck="false" autocapitalize="none" maxlength="190" required value="<?= e((string) ($recherche['valeur'] ?? '')) ?>" aria-describedby="q-aide<?= $erreur !== null ? ' q-erreur' : '' ?>"<?= $erreur !== null ? ' aria-invalid="true" autofocus' : '' ?>>
            </div>
            <button class="btn" type="submit"><?= Icones::svg('loupe') ?>Chercher</button>
          </form>
        </section>
        <section class="adm-carte adm-bandeau kza-bandeau-6" aria-labelledby="t-totaux">
          <h2 class="adm-masque" id="t-totaux">Comptes</h2>
          <dl class="adm-indicateurs">
<?php foreach ($indicateurs as [$libelle, $valeur, $sous]): ?>
            <div class="adm-indicateur"><dt><?= e($libelle) ?></dt><dd class="adm-indicateur__valeur"><?= (int) $valeur ?></dd><dd class="adm-indicateur__sous"><?= e($sous) ?></dd></div>
<?php endforeach ?>
          </dl>
        </section>
        <p class="kza-hors-carte">Jamais montré ici : le journal, les notes, les avis privés, les amis et le Wrapped d'un membre ; une adresse en entier. Un compte jamais confirmé est supprimé au bout de <?= $jours ?> jours ; un compte sans connexion depuis 3 ans, 30 jours après un e-mail d'avertissement.</p>
