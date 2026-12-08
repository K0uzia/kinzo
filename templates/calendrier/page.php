<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Calendrier (F25 ; maquette docs/maquettes/calendrier.md ; piste 10 « Soirée ») : sorties des 7 jours qui viennent,
 * regroupées par jour (Aujourd'hui, Demain, puis la date, en ambre), affiche, titre, type et épisode, jamais le titre
 * d'un épisode à venir (anti-spoiler). « Plus tard » : les autres séries suivies, à leur prochaine date connue ou
 * « date pas encore annoncée ». « Récap par e-mail » : case non pré-cochée, envoi en POST, phrase de confirmation
 * dans la section (aucune bulle).
 * Aucune série suivie : une phrase et une seule action (chercher une série). Semaine vide : « Aucune sortie cette
 * semaine pour tes séries. », et « Plus tard » remonte sous cet encadré (aucune colonne vide à gauche). Un seul jour ou
 * une seule sortie : lignes pleine largeur, aucune grille à moitié vide ; sur grand écran, l'épisode se range à droite
 * de la rangée, comme dans Ma liste.
 * @var int $suivies @var list<array{date: string, sorties: list<array<string, mixed>>}> $jours
 * @var list<array{oeuvre: array<string, mixed>, prochain: ?array{saison: int, episode: ?int, date: ?string}}> $plusTard
 * @var int $enAttente @var string $debut @var string $fin @var bool $recap @var string $prochainEnvoi
 * @var ?string $message @var bool $tout
 */
use App\Calendrier\Calendrier;
use App\Calendrier\Mail;
use App\Core\Csrf;
use App\Oeuvres\Affiches;
use App\Oeuvres\Catalogue;
use App\Oeuvres\Format;

$max = max(1, (int) Calendrier::reglage('plus_tard_max', 12));
// Semaine vide : la prochaine sortie connue est dite dans l'encadré « Aucune sortie », pas répétée dans « Plus tard ».
$prochaine = $jours === [] ? (array_values(array_filter($plusTard, static fn (array $t): bool => ($t['prochain']['date'] ?? null) !== null))[0] ?? null) : null;
$plusTard = array_values(array_filter($plusTard, static fn (array $t): bool => $t !== $prochaine));
$montres = $tout ? $plusTard : array_slice($plusTard, 0, $max);
$lang = static fn (array $o): string => ($l = Catalogue::langueTitre($o['titre'] ?? null, $o['langue'] ?? null)) !== null ? ' lang="' . e($l) . '"' : '';
ob_start();
partial('icone', ['nom' => 'chevron']);
$iconeChevron = (string) ob_get_clean();
$plusTardSection = static function () use ($plusTard, $montres, $tout, $lang, $iconeChevron): void {
    if ($plusTard === []) {
        return;
    }
?>
      <section class="calendrier__ensuite" aria-labelledby="t-ensuite">
        <h2 id="t-ensuite">Plus tard</h2>
        <p class="p10-sous"><?= count($plusTard) > 1 ? 'Tes ' . count($plusTard) . ' autres séries, à leur prochaine date connue.' : 'Ton autre série, à sa prochaine date connue.' ?></p>
        <ul class="cal-ensuite">
<?php foreach ($montres as $t):
    $o = $t['oeuvre'];
    $p = $t['prochain'];
?>
          <li class="cal-ensuite__ligne">
            <a class="cal-ensuite__nom" href="<?= e(Catalogue::lien((string) $o['type'], (int) $o['tmdb_id'])) ?>"<?= $lang($o) ?>><?= e((string) $o['titre']) ?></a>
            <p class="cal-ensuite__quand"><?php if ($p !== null): ?><span class="cal-sortie__code"><?= e(Calendrier::code((int) $p['saison'], $p['episode'])) ?></span> <?php endif ?><?php if ($p !== null && $p['date'] !== null): ?><time class="insecable" datetime="<?= e($p['date']) ?>"><?= e(Calendrier::dateLongue($p['date'])) ?></time><?php else: ?><span class="cal-ensuite__inconnue">date pas encore annoncée</span><?php endif ?></p>
          </li>
<?php endforeach ?>
        </ul>
<?php if (!$tout && count($plusTard) > count($montres)): ?>
        <a class="lien-fleche" href="/calendrier/?tout=1#t-ensuite">Tout afficher<span class="sr"> : les <?= count($plusTard) ?> séries</span> (<?= count($plusTard) ?>)<?= $iconeChevron ?></a>
<?php endif ?>
      </section>
<?php
};
$recapSection = static function () use ($recap, $prochainEnvoi, $message): void {
?>
<section class="calendrier__recap" id="recap" aria-labelledby="t-recap">
  <h2 id="t-recap">Récap par e-mail</h2>
  <p>Chaque lundi matin, les sorties de la semaine de tes séries, à l'adresse de ton compte. Une semaine sans sortie, rien n'est envoyé.</p>
  <form class="calendrier__formulaire" method="post" action="/calendrier/recap/">
    <?= Csrf::field() ?>
    <div class="cal-case">
      <input type="checkbox" id="recap-case" name="recap" value="1" aria-describedby="recap-aide"<?= $recap ? ' checked' : '' ?>>
      <label for="recap-case">M'envoyer le récap chaque lundi</label>
    </div>
<?php if ($message !== null): // Après l'envoi : la phrase de confirmation tient lieu d'état, une seule phrase. ?>
    <p class="message" id="recap-aide" role="status"><?= e($message) ?></p>
<?php else: ?>
    <p class="p10-sous" id="recap-aide"><?= $recap ? 'Activé. Décoche puis enregistre pour l\'arrêter, ou utilise le lien de chaque e-mail.' : 'Désactivé. Premier envoi le <span class="insecable">' . e($prochainEnvoi) . '</span> si tu l\'actives.' ?></p>
<?php endif ?>
    <button class="bouton-secondaire" type="submit">Enregistrer</button>
  </form>
</section>
<?php
};
?>
<?php partial('ariane', ['etapes' => [['/', 'Accueil'], ['/liste/', 'Ma liste'], ['/calendrier/', 'Calendrier']]]) ?>
<?php if ($suivies === 0): ?>
<?php partial('sous-nav', ['espace' => 'liste', 'courante' => '/calendrier/']) ?>
<section class="conteneur suivi-vide" aria-labelledby="t-calendrier">
  <img class="suivi-vide__logo" src="/assets/kinzo-mark.svg" width="160" height="160" alt="">
  <h1 id="t-calendrier">Calendrier</h1>
  <p class="suivi-vide__texte">Aucune série en cours pour l'instant. Commence une série : ses prochains épisodes s'afficheront ici, jour par jour.</p>
  <a class="bouton" href="/recherche/?type=serie"><?php partial('icone', ['nom' => 'recherche']) ?>Chercher une série</a>
</section>
<?php if ($recap): ?>
<div class="conteneur calendrier calendrier--seul"><?php $recapSection() ?></div>
<?php endif ?>
<?php else: ?>
<div class="conteneur calendrier">
  <header class="calendrier__tete">
    <h1 id="t-calendrier">Calendrier</h1>
    <p class="calendrier__intro">Les sorties de la semaine, rien d'autre. <a class="lien" href="#recap">Récap par e-mail</a></p>
  </header>
<?php partial('sous-nav', ['espace' => 'liste', 'courante' => '/calendrier/', 'dans' => true]) ?>
  <div class="calendrier__corps">
    <div class="calendrier__principal">
    <section class="calendrier__semaine" aria-labelledby="t-semaine">
      <div class="titre-ligne">
        <h2 id="t-semaine">Les 7 prochains jours</h2>
        <p class="p10-sous">Du <span class="insecable"><?= e(Calendrier::dateLongue($debut)) ?></span> au <span class="insecable"><?= e(Calendrier::dateLongue($fin)) ?></span></p>
      </div>
<?php if ($jours === []): ?>
      <div class="calendrier__vide">
        <p>Aucune sortie cette semaine pour tes séries.</p>
<?php if ($prochaine !== null): ?>
        <p class="p10-sous">Prochaine&nbsp;: <a class="lien" href="<?= e(Catalogue::lien((string) $prochaine['oeuvre']['type'], (int) $prochaine['oeuvre']['tmdb_id'])) ?>"<?= $lang($prochaine['oeuvre']) ?>><?= e((string) $prochaine['oeuvre']['titre']) ?></a>, <?= e(Calendrier::code((int) $prochaine['prochain']['saison'], $prochaine['prochain']['episode'])) ?>, le <span class="insecable"><?= e(Calendrier::dateLongue((string) $prochaine['prochain']['date'])) ?></span>.</p>
<?php endif ?>
      </div>
<?php else: ?>
      <ol class="calendrier__jours">
<?php
// Chaque jour des 7 a sa ligne : un jour sans sortie le dit en une ligne courte.
$parDate = array_column($jours, 'sorties', 'date');
$nombreJours = (new DateTimeImmutable($debut))->diff(new DateTimeImmutable($fin))->days + 1;
foreach (Calendrier::jours(new DateTimeImmutable($debut, Calendrier::fuseau()), $nombreJours) as $date):
    $j = ['date' => $date, 'sorties' => $parDate[$date] ?? []];
    // Aujourd'hui et Demain en grand avec la date dessous ; sinon le jour de la semaine en grand, le quantième dessous.
    $libelle = Calendrier::libelleJour($j['date']);
    $proche = $libelle !== Calendrier::dateLongue($j['date']);
    $nom = $proche ? $libelle : Calendrier::JOURS[(int) (new DateTimeImmutable($j['date']))->format('N')];
    $long = $proche ? Calendrier::dateLongue($j['date']) : Calendrier::dateLongue($j['date'], false);
?>
        <li class="cal-jour<?= $libelle === "Aujourd'hui" ? ' cal-jour--aujourdhui' : '' ?><?= $j['sorties'] === [] ? ' cal-jour--vide' : '' ?>">
          <h3 class="cal-jour__titre"><time datetime="<?= e($j['date']) ?>"><span class="cal-jour__nom"><?= e(mb_strtoupper(mb_substr($nom, 0, 1)) . mb_substr($nom, 1)) ?></span> <span class="cal-jour__date"><?= e($long) ?></span></time></h3>
<?php if ($j['sorties'] === []): ?>
          <p class="cal-jour__rien">Rien de prévu.</p>
<?php else: ?>
          <ul class="cal-jour__sorties">
<?php foreach ($j['sorties'] as $s):
    $o = $s['oeuvre'];
    $type = (string) $o['type'];
    $code = Calendrier::code((int) $s['saison'], $s['debut'], $s['fin']);
    $note = Mail::note($s);
    $image = Affiches::attributs('oeuvre', (int) $o['id'], Affiches::AFFICHE_PETITE, is_string($o['affiche']) ? $o['affiche'] : null, '3.5rem');
?>
            <li class="cal-sortie">
              <span class="affiche affiche--<?= e($type) ?> cal-sortie__affiche" aria-hidden="true">
<?php if ($image !== null): ?>
                <img <?= $image ?> alt="" width="92" height="138" loading="lazy" decoding="async">
<?php endif ?>
              </span>
              <div class="cal-sortie__texte">
                <a class="cal-sortie__nom" href="<?= e(Catalogue::lien($type, (int) $o['tmdb_id'])) ?>"<?= $lang($o) ?>><?= e((string) $o['titre']) ?></a>
                <p class="cal-sortie__infos"><?php if ($type === 'anime'): // pastille seulement quand elle distingue (anime parmi les séries) ?><span class="pastille pastille--anime">Anime</span> <?php endif ?><span class="cal-sortie__code"><?= e($code) ?></span><?php if ($note !== ''): ?> <span class="cal-sortie__note"><?= e($note) ?></span><?php endif ?></p>
              </div>
            </li>
<?php endforeach ?>
          </ul>
<?php endif ?>
        </li>
<?php endforeach ?>
      </ol>
<?php endif ?>
<?php if ($enAttente > 0): ?>
      <p class="p10-sous calendrier__attente"><?= $enAttente > 1 ? $enAttente . ' séries ne sont' : 'Une série n\'est' ?> pas encore à jour : leurs dates arrivent dans quelques minutes.</p>
<?php endif ?>
    </section>
<?php if ($jours === []) { $plusTardSection(); } ?>
    </div>
    <div class="calendrier__cote">
<?php if ($jours !== []) { $plusTardSection(); } ?>
<?php $recapSection() ?>
    </div>
  </div>
</div>
<?php endif ?>
