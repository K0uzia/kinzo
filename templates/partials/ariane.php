<?php
/**
 * Fil d'Ariane visible et BreadcrumbList en JSON-LD (rule web-seo), sur toute page sauf l'accueil.
 * @var list<array{0: string, 1: string}> $etapes [chemin, libellé] ; la dernière est la page courante.
 */
$base = rtrim((string) config('legal.url', ''), '/');
$elements = [];
foreach ($etapes as $i => [$chemin, $libelle]) {
    $elements[] = ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $libelle, 'item' => $base . $chemin];
}
$dernier = count($etapes) - 1;
// Nœud et éléments identifiés par l'adresse de la page courante (dernière étape) : un @id stable par nœud.
$page = $base . $etapes[$dernier][0];
foreach ($elements as $i => $el) {
    $elements[$i] = ['@id' => $page . '#ariane-' . ($i + 1)] + $el;
}
?>
<nav class="ariane conteneur" aria-label="Fil d'Ariane">
  <ol>
<?php foreach ($etapes as $i => [$chemin, $libelle]): ?>
    <li><?php if ($i === $dernier): ?><span aria-current="page"><?= e($libelle) ?></span><?php else: ?><a href="<?= e($chemin) ?>"><?= e($libelle) ?></a><?php endif ?></li>
<?php endforeach ?>
  </ol>
</nav>
<script type="application/ld+json"><?= json_encode(['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', '@id' => $page . '#ariane', 'itemListElement' => $elements], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
