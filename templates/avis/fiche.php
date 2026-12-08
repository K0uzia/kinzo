<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * « Notes et avis » d'une fiche ou d'une saison (F37 à F40 ; maquettes film-fiche, serie-fiche, anime-fiche, saison :
 * « Notes et critiques des amis ») : posé par App\Avis\Blocs::fiche, pour un compte connecté seulement.
 * En tête, les moyennes en grand chiffre (tes amis à partir de deux notes ; saison : Kinzo dès la première note, décision
 * du 2026-12-08, jamais qui a noté ; une seule note d'ami : la sienne, nommée). Une seule grille dans tous les états :
 * avis des amis (ou invitation à en ajouter) à gauche, ta carte et ton top à droite ; sur téléphone, toujours ta carte,
 * puis les amis, puis ton top. Formulaire replié derrière « Écrire ton avis » tant qu'il est vide (colonnes équilibrées),
 * sauf juste après la note d'un film : déplié, la phrase de la note porte alors le seul « Écrire ton avis ».
 * Tes cartes, les mêmes sur toutes les fiches (décisions du 2026-12-08) : « Ta note » en demi-étoiles (titre : suivi/note ;
 * saison : même formulaire, envoyé à /suivi/avis/noter/), puis « Ton avis » de 500 caractères avec la case « contient des
 * spoilers » (deux blocs distincts, retour de l'humain du 2026-12-08 ; titre pas encore dans la liste : une seule carte
 * qui le dit), et sur une fiche ton top 10 (un bouton par top où le titre peut entrer). Après un envoi, la confirmation
 * (coche et phrase) se pose en tête de la carte visée, après la note ou sur l'avis visé, et prend le focus : lue par les
 * lecteurs d'écran, avec ou sans JavaScript (sans lui, retour sans ancre : AvisController::fin).
 * Zone « avis » (data-zone, zones.js) : relue après une action sans rechargement (coche, statut, note) ; ses formulaires
 * partent aussi sans rechargement avec JavaScript (zones.js), en vrais POST sans lui.
 * @var array<string, mixed> $oeuvre @var int $saison 0 : le titre @var string $retour
 * @var array{id: int, pseudo: string, avatar: string, visibilite: string} $moi @var bool $dansListe @var ?int $noteTitre
 * @var ?array{id: int, note: ?int, texte: ?string, spoiler: bool, ecrit_le: ?string} $mien
 * @var list<array{ami: array{id: int, pseudo: string, avatar: string}, note: ?int, avis: ?array<string, mixed>}> $amis
 * @var int $nbAmis @var array<int, array<string, mixed>> $reactions @var bool $toutVu @var ?array{nombre: int, moyenne: ?float} $kinzo
 * @var list<string> $listes @var array<string, int> $positions @var array<string, int> $comptes
 * @var ?array{message: string, type: string, cible: string} $message
 * @var ?array{texte: string, spoiler: bool, erreur: string, note?: ?string, visibilite?: string} $saisieAvis @var array<string, array<string, mixed>> $saisiesReponses
 * Avis publics (décision du 2026-12-08) : $choix vrai, le formulaire demande « Mes amis » (coché pour un nouvel avis) ou
 * « Public » ; l'avis public d'un ami garde sa place ici, avec « Signaler » ($signaler) ; ceux des autres membres sont
 * dans « Avis des membres » (avis/publics, après cette section), dont les ancres sont $ancresPubliques.
 * @var bool $choix @var ?callable(int, string): string $signaler @var list<string> $ancresPubliques
 */
use App\Avis\Avis;
use App\Avis\AvisController;
use App\Avis\Top;
use App\Core\Csrf;
use App\Core\View;
use App\Oeuvres\Catalogue;
use App\Oeuvres\OeuvresController;
use App\Suivi\Geste;
use App\Suivi\Notes;
use App\Suivi\SuiviController;

$media = (string) $oeuvre['media'];
$tmdb = (int) $oeuvre['tmdb_id'];
$type = (string) $oeuvre['type'];
$titre = (string) $oeuvre['titre'];
$nomSaison = $saison > 0 ? OeuvresController::nomSaison($saison) : '';
$laSaison = $saison > 0 ? 'la ' . mb_strtolower($nomSaison) : '';
$ceci = $saison > 0 ? 'cette saison' : match ($type) { 'film' => 'ce film', 'anime' => 'cet anime', default => 'cette série' };
$moyenne = Avis::moyenne(array_column($amis, 'note'));
$nbNotes = count(array_filter(array_column($amis, 'note'), 'is_int'));
$seul = $nbAmis === 0;
$seuleNote = $moyenne === null && $nbNotes === 1 ? array_values(array_filter($amis, static fn (array $a): bool => is_int($a['note'])))[0] : null;
$cle = AvisController::cleCible($media, $tmdb, $saison);
$idTexte = 'avis-texte-' . str_replace(':', '-', $cle);
$msg = static fn (string $cible): ?array => $message !== null && $message['cible'] === $cible ? $message : null;
$aUnAvis = $mien !== null && $mien['texte'] !== null;
// Un message se pose à côté de ce qu'il confirme ; si cet endroit n'est plus dans la page, en tête du bloc.
$ancres = ['avis-moi', ...($dansListe ? ['ta-note'] : []), ...($listes !== [] ? ['avis-top'] : []), ...($aUnAvis ? ['avis-' . $mien['id']] : []),
    ...array_map(static fn (array $a): string => 'avis-' . $a['avis']['id'], array_filter($amis, static fn (array $a): bool => $a['avis'] !== null)), ...$ancresPubliques];
$messageLibre = $message !== null && !in_array($message['cible'], $ancres, true) ? $message : null;
$entree = static fn (array $v): string => View::capture('avis/entree', $v + ['retour' => $retour, 'toutVu' => $toutVu]);
$champsCible = Csrf::field() . '<input type="hidden" name="media" value="' . e($media) . '"><input type="hidden" name="id" value="' . $tmdb . '">'
    . '<input type="hidden" name="saison" value="' . $saison . '"><input type="hidden" name="retour" value="' . e($retour) . '">';
$texteSaisi = $saisieAvis['texte'] ?? ($mien['texte'] ?? '');
$spoilerSaisi = $saisieAvis !== null ? (bool) $saisieAvis['spoiler'] : (bool) ($mien['spoiler'] ?? false);
$erreurAvis = $saisieAvis['erreur'] ?? null;
// Note d'une saison saisie avec un avis refusé (envoi commun encore accepté par /suivi/avis/ecrire/) : rendue telle quelle.
$noteSaisie = isset($saisieAvis['note']) ? ($saisieAvis['note'] === '' ? null : (int) $saisieAvis['note']) : ($mien['note'] ?? null);
// Qui lit l'avis : la saisie refusée, sinon l'avis écrit, sinon « Mes amis » (rien d'ouvert à tous sans un geste, RGPD art. 25, 2).
$visibiliteSaisie = $saisieAvis['visibilite'] ?? ($aUnAvis ? $mien['visibilite'] : 'amis');
$prive = $moi['visibilite'] === 'prive';
$etoiles = static fn (int $demiPoints): string => '<span class="avis-etoiles avis-etoiles--' . max(1, min(10, $demiPoints)) . '" aria-hidden="true"></span>';
// Film tout juste noté : la phrase de la note porte « Écrire ton avis » vers le champ ; le formulaire est alors déplié,
// sans son propre « Écrire ton avis » juste dessous (un seul chemin, maquette film-fiche).
$suiteNote = $saison === 0 && $media === 'film' && (Geste::courant()['lien']['href'] ?? null) === SuiviController::lienAvis($tmdb);
/**
 * Avis (titre ou saison) : formulaire entier replié tant qu'il est vide. La note a son propre formulaire. Volet replié
 * (data-fenetre-titre) : ouvert dans une fenêtre avec JavaScript (avis-fenetre.js), déplié dans la page sans lui.
 */
$formulaire = static function () use ($champsCible, $idTexte, $texteSaisi, $spoilerSaisi, $erreurAvis, $aUnAvis, $suiteNote, $choix, $visibiliteSaisie, $prive): void {
    $replie = !$aUnAvis && $erreurAvis === null && $texteSaisi === '' && !$suiteNote;
?>
<?php if ($replie): ?>
      <details class="avis-ecrire" data-fenetre-titre="Écrire ton avis">
        <summary>Écrire ton avis</summary>
<?php endif ?>
      <form class="avis-form"<?= $suiteNote ? ' id="avis-ecrire"' : '' ?> method="post" action="/suivi/avis/ecrire/">
<?= $champsCible ?>
        <label class="avis-form__libelle" for="<?= e($idTexte) ?>"><?= $aUnAvis ? 'Ton avis' : 'Écris ton avis' ?></label>
        <p class="avis-form__aide" id="<?= e($idTexte) ?>-aide">Court : <?= Avis::TEXTE_MAX ?> caractères au plus.</p>
<?php if ($erreurAvis !== null): ?>
        <p class="avis__erreur" id="<?= e($idTexte) ?>-erreur"><?= e((string) $erreurAvis) ?></p>
<?php endif ?>
        <textarea class="avis__champ" id="<?= e($idTexte) ?>" name="texte" rows="4" maxlength="<?= Avis::TEXTE_MAX ?>" aria-describedby="<?= e($idTexte) ?>-aide<?= $erreurAvis !== null ? ' ' . e($idTexte) . '-erreur' : '' ?>"<?= $erreurAvis !== null ? ' aria-invalid="true"' . autofocus_erreur(true) : '' ?>><?= e((string) $texteSaisi) ?></textarea>
        <label class="avis-case"><input type="checkbox" name="spoiler" value="1"<?= $spoilerSaisi ? ' checked' : '' ?>> Contient des spoilers <span class="avis-form__aide">(replié pour qui n'a pas tout vu)</span></label>
<?php if ($choix): ?>
        <fieldset class="avis-portee">
          <legend>Qui le lit ?</legend>
          <label class="avis-case"><input type="radio" name="visibilite" value="amis"<?= $visibiliteSaisie !== 'public' ? ' checked' : '' ?>> Mes amis<?= $prive ? ' <span class="avis-form__aide">(personne d\'autre : ton profil est privé)</span>' : '' ?></label>
          <label class="avis-case"><input type="radio" name="visibilite" value="public"<?= $visibiliteSaisie === 'public' ? ' checked' : '' ?>> Public <span class="avis-form__aide">(tout visiteur de la fiche, avec ton pseudo et ta note)</span></label>
          <p class="avis-form__aide">Un avis public suit les <a class="lien" href="/mentions/#publier">conditions de publication</a>.</p>
        </fieldset>
<?php endif ?>
        <button class="bouton avis-form__envoi" type="submit"><?= $aUnAvis ? 'Enregistrer' : 'Publier' ?></button>
      </form>
<?php if ($replie): ?>
      </details>
<?php endif ?>
<?php
};
?>
<section class="p10-bloc avis-bloc" id="avis" aria-labelledby="t-avis" data-zone="avis">
  <div class="conteneur">
    <h2 id="t-avis"><?= $saison > 0 ? 'Notes et avis sur ' . e($laSaison) : 'Notes et avis de tes amis' ?></h2>
<?php if ($moyenne !== null || $seuleNote !== null || $kinzo !== null): ?>
    <div class="avis-moyennes">
<?php if ($moyenne !== null): ?>
      <p class="avis-moyenne"><strong class="avis-moyenne__chiffre"><?= e(Avis::moyenneTexte($moyenne)) ?></strong><span class="avis-moyenne__detail"><?= $etoiles((int) round($moyenne * 2)) ?><span>sur 5 pour tes <?= $nbNotes ?> amis</span></span></p>
<?php endif ?>
<?php if ($seuleNote !== null): ?>
      <p class="avis-moyenne"><strong class="avis-moyenne__chiffre"><?= e(Avis::chiffre($seuleNote['note'])) ?></strong><span class="avis-moyenne__detail"><?= $etoiles($seuleNote['note']) ?><span>sur 5, seule note de tes amis (<?= e($seuleNote['ami']['pseudo']) ?>)</span></span></p>
<?php endif ?>
<?php if ($kinzo !== null): ?>
<?php if ($kinzo['moyenne'] !== null): ?>
      <p class="avis-moyenne"><strong class="avis-moyenne__chiffre"><?= e(Notes::chiffre($kinzo['moyenne'])) ?></strong><span class="avis-moyenne__detail"><?= $etoiles((int) round($kinzo['moyenne'] * 2)) ?><span>sur 5 pour <?= e(Notes::nombre($kinzo['nombre'])) ?> <?= $kinzo['nombre'] > 1 ? 'membres' : 'membre' ?> de Kinzo</span></span></p>
<?php else: ?>
      <p class="avis-moyenne avis-moyenne--vide">Pas encore de note sur Kinzo.</p>
<?php endif ?>
<?php endif ?>
    </div>
<?php endif ?>
<?php if ($messageLibre !== null): ?>
<?php partial('messages', ['messages' => [$messageLibre], 'confirmation' => true]) ?>
<?php endif ?>
    <div class="avis-grille<?= $amis === [] ? ' avis-grille--sans-amis' : '' ?>">
<?php ob_start() ?>
      <div class="avis-amis">
<?php if ($seul): ?>
        <p class="avis-rien">Pas encore d'ami ici : <a class="lien" href="/amis/">ajoute tes amis</a> pour lire leurs notes et leurs avis, et leur montrer les tiens.</p>
<?php elseif ($amis === []): ?>
        <p class="avis-rien">Aucun de tes amis n'a encore noté <?= e($ceci) ?> ni écrit d'avis.</p>
<?php else: ?>
        <ul class="avis-liste" aria-label="Notes et avis de tes amis">
<?php foreach ($amis as $x): $avisId = $x['avis']['id'] ?? null; ?>
<?= $entree([
    'auteur' => $x['ami'], 'lienProfil' => true, 'note' => $x['note'], 'avis' => $x['avis'], 'mien' => false,
    'reactions' => $avisId !== null ? $reactions[$avisId] : ['jaime' => 0, 'moi' => false, 'reponses' => []],
    'saisie' => $avisId !== null ? ($saisiesReponses[(string) $avisId] ?? null) : null,
    'message' => $avisId !== null ? $msg('avis-' . $avisId) : null,
    'signaler' => $avisId !== null && $signaler !== null && $x['avis']['visibilite'] === 'public' ? $signaler($avisId, 'avis de ' . $x['ami']['pseudo']) : '',
]) ?>
<?php endforeach ?>
        </ul>
<?php endif ?>
      </div>
<?php $blocAmis = (string) ob_get_clean(); ?>
<?php if ($amis === []): // Aucune note d'ami : la phrase d'abord, sous le titre auquel elle répond, puis les cartes côte à côte. ?>
<?= $blocAmis ?>
<?php endif ?>
<?php $surSaison = $saison > 0 ? '<span class="sr"> sur ' . e($laSaison) . '</span>' : ''; ?>
<?php if (!$dansListe): ?>
      <aside class="p10-carte avis-moi" id="avis-moi" aria-labelledby="t-mon-avis">
        <h3 id="t-mon-avis">Ta note et ton avis<?= $surSaison ?></h3>
<?php if (($m = $msg('avis-moi')) !== null): ?>
<?php partial('messages', ['messages' => [$m], 'confirmation' => true]) ?>
<?php endif ?>
        <p class="avis-moi__texte"><?php if ($saison > 0): ?>Ajoute <a class="lien" href="<?= e(Catalogue::lien($type, $tmdb)) ?>"><?= e($titre) ?></a> à ta liste, depuis sa fiche, pour noter ses saisons et écrire un avis.<?php else: ?>Ajoute <?= e($ceci) ?> à ta liste (statut dans <a class="lien" href="#t-suivi">« Ton suivi »</a>) pour le noter et écrire un avis.<?php endif ?></p>
<?php else: // Deux cartes (retour de l'humain du 2026-12-08) : la note, puis l'avis, chacune sa confirmation. ?>
      <section class="p10-carte avis-moi avis-note" id="ta-note" aria-labelledby="t-ta-note">
        <h3 id="t-ta-note">Ta note<?= $surSaison ?></h3>
<?php if (($m = $msg('ta-note')) !== null): ?>
<?php partial('messages', ['messages' => [$m], 'confirmation' => true]) ?>
<?php endif ?>
<?php if ($saison === 0): ?>
<?php partial('suivi/note', ['media' => $media, 'tmdb' => $tmdb, 'note' => $noteTitre, 'retour' => $retour, 'titre' => $titre]) ?>
<?php else: // Saison : même formulaire que la note d'un titre (étoiles, « Sans note », « Noter »), envoyé à part de l'avis. ?>
        <form class="suivi-note" method="post" action="/suivi/avis/noter/">
<?= $champsCible ?>
<?= View::capture('avis/etoiles', ['id' => 'avis-note-' . str_replace(':', '-', $cle), 'valeur' => $noteSaisie, 'legende' => 'Ta note']) ?>
          <p class="suivi-note__pied"><button class="bouton-secondaire" type="submit">Noter<span class="sr"> <?= e($laSaison) ?></span></button></p>
        </form>
<?php endif ?>
      </section>
      <aside class="p10-carte avis-moi" id="avis-moi" aria-labelledby="t-mon-avis">
        <h3 id="t-mon-avis">Ton avis<?= $surSaison ?></h3>
<?php if (($m = $msg('avis-moi')) !== null): ?>
<?php partial('messages', ['messages' => [$m], 'confirmation' => true]) ?>
<?php endif ?>
<?php if ($aUnAvis && $mien['masque'] !== null): ?>
        <p class="avis__erreur">Masqué par la modération de Kinzo : personne d'autre ne le lit. Raison : <?= e($mien['masque']) ?> <a class="lien" href="/mentions/#publier">Conditions de publication</a></p>
<?php endif ?>
<?php if ($aUnAvis): ?>
        <ul class="avis-liste avis-liste--mien" aria-label="Ton avis tel que <?= $mien['visibilite'] === 'public' ? 'les visiteurs le lisent' : 'tes amis le voient' ?>">
<?= $entree([
    'auteur' => ['id' => $moi['id'], 'pseudo' => $moi['pseudo'], 'avatar' => $moi['avatar']], 'lienProfil' => false,
    'note' => null, 'avis' => $mien, 'mien' => true,
    'reactions' => $reactions[$mien['id']], 'saisie' => $saisiesReponses[(string) $mien['id']] ?? null, 'message' => $msg('avis-' . $mien['id']),
]) ?>
        </ul>
        <div class="avis-moi__pied">
          <details class="avis-modifier" data-fenetre-titre="Modifier ton avis"<?= $erreurAvis !== null ? ' open' : '' ?>>
            <summary>Modifier ou supprimer mon avis</summary>
<?php $formulaire() ?>
            <form class="avis-supprimer" method="post" action="/suivi/avis/supprimer/">
<?= $champsCible ?>
              <button class="avis__lien-bouton avis__lien-bouton--danger" type="submit">Supprimer mon avis<span class="sr"> et ses réactions</span></button>
            </form>
          </details>
          <p class="avis-moi__portee"><?= e(Avis::portee($moi['visibilite'], $mien['visibilite'])) ?></p>
        </div>
<?php else: ?>
<?php $formulaire() ?>
<?php if (!$choix): // Avec le choix « Mes amis » ou « Public », le formulaire dit déjà qui lira l'avis. ?>
        <p class="avis-moi__portee"><?= e(Avis::portee($moi['visibilite'])) ?></p>
<?php endif ?>
<?php endif ?>
<?php endif ?>
      </aside>
<?= $amis !== [] ? $blocAmis : '' ?>
<?php if ($listes !== []): $libres = array_values(array_filter($listes, static fn (string $l): bool => !isset($positions[$l]) && ($comptes[$l] ?? 0) < Top::TAILLE)); ?>
      <section class="p10-carte avis-top" id="avis-top" aria-labelledby="t-avis-top">
        <h3 id="t-avis-top">Ton top 10</h3>
<?php if (($m = $msg('avis-top')) !== null): ?>
<?php partial('messages', ['messages' => [$m], 'confirmation' => true]) ?>
<?php endif ?>
<?php if ($positions !== []): ?>
          <ul class="avis-top__places">
<?php foreach ($positions as $l => $rang): ?>
            <li><a class="lien" href="<?= e(AvisController::adresseTop($moi['pseudo'], $l)) ?>"><?= $rang ?><?= $rang === 1 ? 're' : 'e' ?> de ton top <?= e(mb_strtolower(Top::LISTES[$l])) ?></a></li>
<?php endforeach ?>
          </ul>
<?php endif ?>
<?php if ($libres !== []): ?>
          <form class="avis-top__ajout" method="post" action="/suivi/top/ajouter/">
<?= Csrf::field() ?>
            <input type="hidden" name="media" value="<?= e($media) ?>">
            <input type="hidden" name="id" value="<?= $tmdb ?>">
            <input type="hidden" name="retour" value="<?= e($retour) ?>">
<?php foreach ($libres as $l): ?>
            <button class="bouton-secondaire" type="submit" name="liste" value="<?= e($l) ?>">Ajouter à mon top <?= e(mb_strtolower(Top::LISTES[$l])) ?></button>
<?php endforeach ?>
          </form>
<?php elseif ($positions === []): ?>
          <p class="p10-sous">Tes tops sont pleins. <a class="lien" href="<?= e(AvisController::adresseTop($moi['pseudo'], $listes[0])) ?>">Fais de la place</a></p>
<?php endif ?>
      </section>
<?php endif ?>
    </div>
  </div>
</section>
