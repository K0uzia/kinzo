<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Amis (F11, blocage de F40 ; maquette docs/maquettes/amis.md, « Refonte 2026-12-06 ») : demandes reçues d'abord (le seul
 * bouton plein de l'écran est alors « Accepter »), colonne d'ajout par pseudo (réponse identique que le pseudo existe ou
 * non) avec son propre pseudo à partager, grille des amis (anneau de compatibilité, titres en commun, dernier vu, menu de
 * carte), membres bloqués repliés. Tout en formulaires POST, sans script ; amis.js n'ajoute que l'envoi sans
 * rechargement, le tri sur place, la recherche, le repli au-delà de 12 amis et le bouton « Copier ».
 * Ni ami ni demande : état vide centré, le formulaire d'ajout est la seule action (F31).
 * Un profil fermé (privé, ou réservé aux amis pour une demande) ne montre rien de son historique : ni pourcentage, ni
 * affiches, ni dernier titre vu.
 * @var list<array{id: int, pseudo: string, avatar: string, visibilite: string, depuis: string, profil: bool, compatibilite: ?int, nombre: int, communs: list<array{id: int, type: string, tmdb_id: int, titre: string, affiche: ?string}>, dernier: ?array{id: int, type: string, tmdb_id: int, titre: string, vu_le: string}}> $amis
 * @var list<array{id: int, pseudo: string, avatar: string, visibilite: string, depuis: string, profil: bool, compatibilite: ?int}> $recues
 * @var list<array{id: int, pseudo: string, avatar: string, visibilite: string, depuis: string}> $bloques
 * @var string $moi pseudo du membre @var string $monAvatar (pas repris dans l'état vide) @var string $tri clé de SocialController::TRIS
 * @var string $saisie pseudo saisi rendu après une erreur @var ?string $erreur erreur du champ
 */
use App\Core\Csrf;
use App\Core\View;
use App\Oeuvres\Affiches;
use App\Oeuvres\Catalogue;
use App\Oeuvres\Format;
use App\Social\SocialController;
use App\Social\VuAvec;

$action = static fn (array $v): string => View::capture('social/action', $v);
$avatar = static function (string $nom): string {
    ob_start();
    partial('avatar', ['avatar' => $nom]);
    return (string) ob_get_clean();
};
$nbAmis = count($amis);
$nbRecues = count($recues);
$vide = $amis === [] && $recues === [];
$nombre = static fn (int $n, string $un, string $plusieurs): string => $n . ' ' . ($n > 1 ? $plusieurs : $un);
// Date d'un événement récent, dite comme on la dirait : aujourd'hui, hier, il y a 3 jours, puis la date.
$quand = static function (string $moment): string {
    $jour = substr($moment, 0, 10);
    $ecart = (int) floor((strtotime(date('Y-m-d')) - (int) strtotime($jour)) / 86400);
    return match (true) {
        $ecart <= 0 => 'aujourd\'hui',
        $ecart === 1 => 'hier',
        $ecart < 7 => 'il y a ' . $ecart . ' jours',
        default => 'le ' . Format::date($jour),
    };
};
$points = App\Core\View::capture('partials/icone', ['nom' => 'plus']);
$cadenas = App\Core\View::capture('partials/icone', ['nom' => 'cadenas']);
// Menu « … » d'une carte : details, ouvert sans script ; amis.js le ferme avec Échap, un clic ailleurs ou un autre menu.
$menu = static function (string $p, string $nom, string $entrees) use ($points): string {
    return '<details class="ami-menu" data-amis-menu data-menu><summary class="ami-menu__bouton">' . $points . '<span class="sr">Plus d\'actions pour ' . e($nom) . '</span></summary>'
        . '<div class="ami-menu__panneau">' . $entrees . '</div></details>';
};
$formulaire = static function (bool $principal) use ($saisie, $erreur, $moi): void {
    $decrit = 'i-pseudo-ami-aide' . ($erreur !== null ? ' i-pseudo-ami-erreur' : '');
?>
  <section class="amis-ajout" id="ajout" aria-labelledby="t-ajout">
    <h2 id="t-ajout">Ajouter un ami</h2>
    <form class="amis-ajout__formulaire" method="post" action="/amis/demander/">
<?= Csrf::field() ?>
      <div class="champ amis-champ">
        <label for="i-pseudo-ami">Son pseudo</label>
        <p class="champ-aide" id="i-pseudo-ami-aide">Tel qu'il apparaît sur son profil.</p>
<?php if ($erreur !== null): ?>
        <p class="champ-erreur" id="i-pseudo-ami-erreur"><svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" focusable="false"><path d="M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20Zm1 15h-2v-2h2Zm0-4h-2V7h2Z"/></svg><?= e($erreur) ?></p>
<?php endif ?>
        <div class="amis-champ__saisie"><span class="amis-champ__arobase" aria-hidden="true">@</span><input id="i-pseudo-ami" name="pseudo" type="text" value="<?= e($saisie) ?>" autocomplete="off" spellcheck="false" autocapitalize="off" required aria-describedby="<?= $decrit ?>"<?= $erreur !== null ? ' aria-invalid="true"' : '' ?><?= autofocus_erreur($erreur !== null) ?>></div>
      </div>
      <button class="<?= $principal ? 'bouton' : 'bouton-secondaire amis-ajout__envoyer' ?>" type="submit">Envoyer la demande</button>
    </form>
    <div class="amis-partage">
      <p class="amis-partage__texte">Ton pseudo : <strong class="amis-partage__pseudo">@<?= e($moi) ?></strong></p>
      <button class="bouton-secondaire amis-partage__copier" type="button" data-amis-copier="<?= e($moi) ?>" hidden><span data-amis-copier-texte>Copier</span><span class="sr"> ton pseudo</span></button>
      <p class="p10-sous amis-partage__aide">Donne-le à tes amis : ils t'ajoutent en une ligne.</p>
    </div>
  </section>
<?php
};
$bloquesBloc = static function () use ($bloques, $action): void {
    if ($bloques === []) {
        return;
    }
?>
  <details class="amis-bloques">
    <summary class="amis-bloques__titre">Membres bloqués <span class="amis-bloques__nombre">(<?= count($bloques) ?>)</span><?php partial('icone', ['nom' => 'chevron']) ?></summary>
    <p class="p10-sous">Ils ne voient pas ton profil et leurs demandes ne t'arrivent pas.</p>
    <ul class="amis-bloques__liste">
<?php foreach ($bloques as $b): ?>
      <li><span class="amis-bloques__pseudo"><?= e($b['pseudo']) ?></span><?= $action(['action' => '/amis/debloquer/', 'pseudo' => $b['pseudo'], 'bouton' => 'bouton-secondaire', 'libelle' => 'Débloquer', 'sr' => ' ' . $b['pseudo']]) ?></li>
<?php endforeach ?>
    </ul>
  </details>
<?php
};
// Colonne d'ajout et membres bloqués : à droite sur grand écran ; sur téléphone, sous les demandes tant que les amis
// tiennent en quelques cartes, après la grille au-delà (un lien « Ajouter un ami » dans la tête y mène).
$ajoutApres = $nbAmis > 4;
$cote = static function () use ($formulaire, $bloquesBloc, $recues): void {
    echo '  <div class="amis-cote">' . PHP_EOL;
    $formulaire($recues === []);
    $bloquesBloc();
    echo '  </div>' . PHP_EOL;
};
?>
<?php partial('ariane', ['etapes' => [['/', 'Accueil'], ['/amis/', 'Amis']]]) ?>
<?php if ($vide): ?>
<div class="conteneur amis amis--vide" data-amis>
  <section class="amis-accueil" aria-labelledby="t-amis">
    <p class="amis-accueil__avatars" aria-hidden="true"><?php foreach (array_slice(array_values(array_diff(['pop-corn', 'clap', 'soda', 'bobine'], [$monAvatar])), 0, 3) as $dessin): ?><span class="avatar"><?= $avatar($dessin) ?></span><?php endforeach ?></p>
    <h1 id="t-amis">Amis</h1>
    <p class="amis-accueil__texte">Pas encore d'ami ici. Envoie une demande avec son pseudo : dès qu'il accepte, vous comparez vos titres et vos heures.</p>
  </section>
<?php $formulaire(true) ?>
  <section class="amis-promesses" aria-labelledby="t-promesses">
    <h2 id="t-promesses">Ce que tes amis ouvrent</h2>
    <ul class="amis-promesses__liste">
      <li><strong>Comparer vos goûts</strong><span>Vos titres en commun en pourcentage, vos genres face à face.</span></li>
      <li><strong>Noter « Vu avec »</strong><span>Sur la fiche d'un titre de ta liste. Ton binôme de canapé sort ensuite dans tes stats.</span></li>
      <li><strong>Choisir ce soir</strong><span>Kinzo pioche dans vos listes À voir, selon le temps que vous avez.</span></li>
    </ul>
  </section>
<?php $bloquesBloc() ?>
</div>
<?php else: ?>
<div class="conteneur amis<?= $recues !== [] ? ' amis--demandes' : '' ?>" data-amis>
  <header class="amis-tete page-tete">
    <h1 id="t-amis">Amis</h1>
    <p class="page-tete__intro"><?php if ($nbAmis > 0): ?><?= e($nombre($nbAmis, 'ami', 'amis')) ?>.<?php else: ?>Pas encore d'ami.<?php endif ?><?php if ($nbRecues > 0): ?> <strong class="amis-tete__attente"><?= e($nombre($nbRecues, 'demande t\'attend', 'demandes t\'attendent')) ?>.</strong><?php endif ?></p>
<?php if ($ajoutApres): ?>
    <a class="lien-fleche amis-tete__ajout" href="#ajout">Ajouter un ami<?php partial('icone', ['nom' => 'chevron']) ?></a>
<?php endif ?>
  </header>
<?php if ($recues !== []): ?>
  <section class="amis-demandes" aria-labelledby="t-recues">
    <h2 id="t-recues"><span class="amis-demandes__point" aria-hidden="true"></span>Demandes reçues <span class="amis-demandes__nombre"><?= $nbRecues ?></span></h2>
    <ul class="amis-demandes__liste">
<?php foreach ($recues as $i => $d): $p = $d['pseudo']; ?>
      <li class="demande" data-amis-carte="<?= e($p) ?>">
        <span class="avatar demande__avatar"><?= $avatar($d['avatar']) ?></span>
        <div class="demande__texte">
          <p class="demande__phrase"><?php if ($d['profil']): ?><a class="demande__pseudo" href="/@<?= e($p) ?>/"><?= e($p) ?></a><?php else: ?><strong class="demande__pseudo"><?= e($p) ?></strong><?php endif ?> veut être ton ami.</p>
          <p class="p10-sous demande__detail">Demande reçue <?= e($quand($d['depuis'])) ?><?php if ($d['compatibilite'] !== null && $d['compatibilite'] > 0): ?>. <span class="demande__commun"><?= $d['compatibilite'] ?>&nbsp;% en commun avec&nbsp;toi</span><?php endif ?></p>
        </div>
        <div class="demande__actions">
<?= $action(['action' => '/amis/accepter/', 'pseudo' => $p, 'bouton' => ($i === 0 ? 'bouton' : 'bouton-secondaire') . ' demande__accepter', 'libelle' => 'Accepter', 'sr' => ' la demande de ' . $p]) ?>
<?= $action(['action' => '/amis/refuser/', 'pseudo' => $p, 'bouton' => 'bouton-secondaire', 'libelle' => 'Refuser', 'sr' => ' la demande de ' . $p]) ?>
<?= $menu($p, $p, $action(['action' => '/amis/bloquer/', 'pseudo' => $p, 'bouton' => 'ami-menu__entree ami-menu__entree--danger', 'libelle' => 'Bloquer', 'sr' => ' ' . $p])
    . '<p class="ami-menu__aide">Refusée, il n\'en saura rien. Bloqué, il ne voit plus rien de toi et ne peut plus te demander.</p>') ?>
        </div>
      </li>
<?php endforeach ?>
    </ul>
  </section>
<?php endif ?>
<?php if (!$ajoutApres) $cote() ?>
  <section class="amis-mes" aria-labelledby="t-mes-amis">
    <div class="amis-mes__tete">
      <h2 id="t-mes-amis">Mes amis <span class="amis-mes__nombre"><span class="sr">: </span><?= $nbAmis ?></span></h2>
<?php if ($nbAmis >= 3): ?>
      <nav class="amis-tri" aria-label="Trier tes amis" data-amis-tri>
        <ul class="segment">
<?php foreach (SocialController::TRIS as $cle => $libelle): ?>
          <li><a href="/amis/?tri=<?= e($cle) ?>" data-tri="<?= e($cle) ?>"<?= $cle === $tri ? ' aria-current="true"' : '' ?>><?= e($libelle) ?></a></li>
<?php endforeach ?>
        </ul>
      </nav>
<?php endif ?>
    </div>
<?php if ($amis === []): ?>
    <p class="amis-mes__rien">Accepte une demande : ton premier ami arrive ici, avec ce que vous avez vu tous les deux.</p>
<?php else: ?>
    <p class="p10-sous amis-mes__aide">Le pourcentage : les titres que vous avez vus tous les deux, parmi tous ceux que l'un de vous a vus.</p>
<?php if ($nbAmis >= 9): ?>
    <div class="amis-filtre" data-amis-filtre hidden>
      <label class="amis-filtre__libelle" for="i-filtre-amis">Chercher parmi tes amis</label>
      <input class="amis-filtre__champ" id="i-filtre-amis" type="search" autocomplete="off" spellcheck="false" autocapitalize="off">
      <p class="p10-sous amis-filtre__compte" role="status" data-amis-compte></p>
    </div>
<?php endif ?>
    <ul class="amis-grille<?= $nbAmis === 1 ? ' amis-grille--seul' : '' ?>" data-amis-grille>
<?php foreach ($amis as $a):
    $p = $a['pseudo'];
    $pourcent = $a['compatibilite'];
    $entrees = ($a['profil'] ? '<a class="ami-menu__entree" href="/@' . e($p) . '/">Voir son profil</a>' : '')
        . $action(['action' => '/amis/retirer/', 'pseudo' => $p, 'bouton' => 'ami-menu__entree', 'libelle' => 'Retirer de mes amis', 'sr' => ' : ' . $p])
        . $action(['action' => '/amis/bloquer/', 'pseudo' => $p, 'bouton' => 'ami-menu__entree ami-menu__entree--danger', 'libelle' => 'Bloquer', 'sr' => ' ' . $p])
        . '<p class="ami-menu__aide">Retiré ou bloqué, les « vu avec » entre vous sont effacés. Bloqué, il ne voit plus rien de toi.</p>';
?>
      <li class="ami-carte<?= $a['profil'] ? '' : ' ami-carte--prive' ?>" data-amis-carte="<?= e($p) ?>" data-commun="<?= $pourcent ?? -1 ?>" data-nombre="<?= $a['nombre'] ?>" data-depuis="<?= e($a['depuis']) ?>">
        <div class="ami-carte__qui">
          <span class="avatar ami-carte__avatar"><?= $avatar($a['avatar']) ?></span>
          <div class="ami-carte__nom">
            <h3 class="ami-carte__pseudo"><?php if ($a['profil']): ?><a href="/@<?= e($p) ?>/"><?= e($p) ?><span class="sr"> : voir son profil</span></a><?php else: ?><?= e($p) ?><?php endif ?></h3>
            <p class="p10-sous ami-carte__depuis">Amis depuis <span class="insecable"><?= e((string) preg_replace('/^\d+ /', '', Format::date(substr($a['depuis'], 0, 10)))) ?></span></p>
          </div>
        </div>
        <div class="ami-carte__corps">
<?php if (!$a['profil']): ?>
          <p class="ami-carte__prive"><span class="ami-carte__pastille"><?= $cadenas ?>Profil privé</span> <span class="ami-carte__prive-texte">Il garde son historique pour lui.</span></p>
<?php else: ?>
          <div class="ami-carte__stats">
<?php if ($pourcent !== null): ?>
            <p class="anneau"><span class="anneau__rond"><svg class="anneau__dessin" viewBox="0 0 40 40" aria-hidden="true" focusable="false"><circle class="anneau__fond" cx="20" cy="20" r="17" pathLength="100"/><circle class="anneau__part" cx="20" cy="20" r="17" pathLength="100" stroke-dasharray="<?= $pourcent ?> 100"/></svg><span class="anneau__chiffre<?= $pourcent >= 100 ? ' anneau__chiffre--cent' : '' ?>"><?= $pourcent ?>&nbsp;%</span></span> <span class="anneau__libelle">en commun</span></p>
<?php endif ?>
            <div class="ami-carte__communs">
<?php if ($a['nombre'] > 0): ?>
              <p class="ami-carte__nombre"><strong class="ami-carte__chiffre"><?= $a['nombre'] ?></strong> <?= $a['nombre'] > 1 ? 'titres vus' : 'titre vu' ?> tous les deux<?php if ($a['communs'] !== []): ?><span class="sr">, dont <?= e(VuAvec::noms(array_column($a['communs'], 'titre'))) ?></span><?php endif ?></p>
<?php if ($a['communs'] !== []): ?>
              <ul class="ami-carte__affiches" aria-hidden="true">
<?php foreach ($a['communs'] as $t): $img = Affiches::attributs('oeuvre', $t['id'], Affiches::AFFICHE_PETITE, $t['affiche'], '3.25rem'); ?>
                <li class="affiche affiche--<?= e($t['type']) ?> ami-carte__affiche"><?php if ($img !== null): ?><img <?= $img ?> alt="" width="92" height="138" loading="lazy" decoding="async"><?php endif ?></li>
<?php endforeach ?>
              </ul>
<?php endif ?>
<?php else: ?>
              <p class="ami-carte__rien"><?= $pourcent === null ? e($p) . ' n\'a encore rien coché, toi non plus.' : 'Rien en commun pour l\'instant.' ?></p>
<?php endif ?>
            </div>
          </div>
<?php endif ?>
<?php if ($a['dernier'] !== null): $t = $a['dernier']; ?>
          <p class="ami-carte__dernier"><span class="ami-carte__etiquette">Dernier vu</span> <a href="<?= e(Catalogue::lien($t['type'], $t['tmdb_id'])) ?>"><?= e($t['titre']) ?></a><?php if ($t['vu_le'] !== ''): ?><span class="p10-sous">, <?= e($quand($t['vu_le'])) ?></span><?php endif ?></p>
<?php endif ?>
        </div>
        <div class="ami-carte__pied">
<?php if ($a['profil']): ?>
          <a class="bouton-secondaire ami-carte__comparer" href="/@<?= e($p) ?>/vs/">Comparer<span class="sr"> tes titres avec <?= e($p) ?></span></a>
<?php endif ?>
<?= $menu($p, $p, $entrees) ?>
        </div>
      </li>
<?php endforeach ?>
    </ul>
<?php if ($nbAmis > 12): ?>
    <p class="amis-tout" data-amis-tout hidden><button class="bouton-secondaire" type="button">Tout afficher (<?= $nbAmis ?>)</button></p>
<?php endif ?>
<?php endif ?>
  </section>
<?php if ($ajoutApres) $cote() ?>
</div>
<?php endif ?>
