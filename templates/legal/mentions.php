<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/** Mentions légales (LCEN art. 6). Une donnée absente (null) masque sa ligne. @var string $page_titre */
$editeur = (array) config('legal.editeur', []);
$lignes = array_filter([
    'Éditeur' => $editeur['nom'] ?? null,
    'Directeur de la publication' => $editeur['directeur_publication'] ?? null,
    'SIRET' => $editeur['siret'] ?? null,
    'Immatriculation' => $editeur['immatriculation'] ?? null,
    'Adresse' => $editeur['adresse'] ?? null,
    'Téléphone' => $editeur['telephone'] ?? null,
], static fn ($v): bool => is_string($v) && $v !== '');
$email = (string) config('legal.email', '');
?>
<?php partial('ariane', ['etapes' => [['/', 'Accueil'], ['/mentions/', $page_titre]]]) ?>
<article class="legal conteneur">
  <h1><?= e($page_titre) ?></h1>
  <section aria-labelledby="m-editeur">
    <h2 id="m-editeur">Qui publie Kinzo</h2>
    <dl class="legal__fiche">
<?php foreach ($lignes as $terme => $valeur): ?>
      <div><dt><?= e($terme) ?></dt><dd><?= e($valeur) ?></dd></div>
<?php endforeach ?>
<?php if ($email !== ''): ?>
      <div><dt>Contact</dt><dd><a href="mailto:<?= e($email) ?>"><?= e($email) ?></a></dd></div>
<?php endif ?>
    </dl>
  </section>
  <section aria-labelledby="m-hebergeur">
    <h2 id="m-hebergeur">Hébergement</h2>
    <p><?= e((string) config('legal.hebergeur.texte', '')) ?></p>
  </section>
  <section aria-labelledby="m-propriete">
    <h2 id="m-propriete">Ce qui appartient à qui</h2>
    <p>Le nom, le logo et les textes de Kinzo appartiennent à son éditeur. Les fiches et les affiches des films, séries et anime viennent de TMDB et restent la propriété de leurs auteurs : le détail est sur la page <a href="/credits/">Crédits</a>.</p>
    <p>Le code de Kinzo est publié sous licence GPL version 3 ou ultérieure.</p>
  </section>
<?php if (config('legal.publication') !== null): ?>
  <section id="publier" aria-labelledby="m-publier">
    <h2 id="m-publier">Publier sur Kinzo</h2>
<?= App\Core\View::capture('communaute/conditions', ['niveau' => 'h3']) ?>
  </section>
<?php endif ?>
</article>
