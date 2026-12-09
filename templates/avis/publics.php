<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * « Avis des membres » d'une fiche ou d'une saison (décision du 2026-12-08, « Commentaires publics sur les fiches ») :
 * avis publics des membres, hors ceux du lecteur et de ses amis (déjà dans « Notes et avis de tes amis », juste au-dessus).
 * Posé par App\Avis\Blocs::fiche seulement s'il y en a au moins un (sinon rien, ni section ni feuille). Pour tous, visiteur
 * compris (fiches ouvertes en noindex) : pseudo (lien vers le profil si le lecteur le voit), date, note de l'auteur sur la
 * cible, texte (spoilers repliés pour qui n'a pas tout vu, toujours pour un visiteur), nombre de « j'aime ». Membre :
 * « J'aime » et « Signaler » (DSA art. 16) ; visiteur : « Signaler par e-mail » (mécanisme ouvert à tous, même sans compte)
 * et « Écrire un avis », qui mène à la création du compte. Ni réponse ni « Répondre » : les réponses restent entre amis.
 * Ordre : les plus aimés d'abord, ou les plus récents (?avis=recents) ; les Publics::PREMIERS premiers, puis « Tout
 * afficher » (?tous-avis=1). Zone « avis-membres » (zones.js) : relue sans rechargement après un « J'aime » ou un
 * signalement.
 * @var array<string, mixed> $oeuvre @var int $saison @var string $retour @var list<array<string, mixed>> $publics
 * @var int $total @var bool $tous @var string $tri @var bool $membre @var ?array{message: string, type: string, cible: string} $message
 * @var ?callable(int, string): string $signaler @var string $inscription @var string $connexion @var bool $toutVu
 * @var string $contact @var string $base adresse publique du site (liens des e-mails), vide si inconnue
 */
use App\Avis\Publics;
use App\Core\View;
use App\Oeuvres\OeuvresController;

$surSaison = $saison > 0 ? ' sur la ' . mb_strtolower(OeuvresController::nomSaison($saison)) : '';
$lien = static function (string $t, bool $toutes): string {
    $q = array_filter(['avis' => $t === 'recents' ? 'recents' : null, 'tous-avis' => $toutes ? '1' : null]);
    return ($q === [] ? '?' : '?' . http_build_query($q)) . '#avis-membres';
};
// Visiteur : signalement par e-mail à l'adresse de contact de l'éditeur, adresse de l'avis préremplie.
$parMail = static function (array $p) use ($contact, $base, $oeuvre, $saison): string {
    if ($contact === '') {
        return '';
    }
    $adresse = $base . Publics::adresse((string) $oeuvre['type'], (int) $oeuvre['tmdb_id'], $saison, (int) $p['id']);
    $href = 'mailto:' . $contact . '?subject=' . rawurlencode('Signalement d\'un avis sur Kinzo') . '&body=' . rawurlencode("Avis : $adresse\nCe qui ne va pas : ");
    return '<p class="avis-publics__signaler"><a href="' . e($href) . '">' . View::capture('communaute/icone', ['nom' => 'drapeau'])
        . '<span>Signaler<span class="sr"> l\'avis de ' . e((string) $p['auteur']['pseudo']) . '</span> par e-mail</span></a></p>';
};
?>
<section class="p10-bloc avis-bloc avis-publics" id="avis-membres" aria-labelledby="t-avis-membres" data-zone="avis-membres">
  <div class="conteneur">
    <h2 id="t-avis-membres">Avis des membres<?= e($surSaison) ?></h2>
    <p class="avis-publics__compte"><?= $total ?> <?= $total > 1 ? 'avis publics' : 'avis public' ?></p>
<?php if ($total > 1): ?>
    <nav class="avis-publics__tri" aria-label="Ordre des avis des membres">
<?php foreach (Publics::TRIS as $t => $libelle): ?>
      <a class="avis-publics__ordre" href="<?= e($lien($t, $tous)) ?>"<?= $t === $tri ? ' aria-current="true"' : '' ?>><?= e($libelle) ?></a>
<?php endforeach ?>
    </nav>
<?php endif ?>
    <ul class="avis-liste avis-publics__liste" aria-label="Avis publics des membres">
<?php foreach ($publics as $p):
    $m = $message !== null && $message['cible'] === 'avis-' . $p['id'] ? $message : null;
?>
<?= View::capture('avis/entree', [
    'auteur' => $p['auteur'], 'lienProfil' => $p['lienProfil'], 'note' => $p['note'], 'avis' => $p['avis'], 'mien' => false,
    'reactions' => ['jaime' => $p['jaime'], 'moi' => $p['moi'], 'reponses' => []], 'saisie' => null, 'message' => $m,
    'public' => true, 'visiteur' => !$membre, 'retour' => $retour, 'toutVu' => $toutVu,
    'signaler' => $membre ? ($signaler !== null ? $signaler((int) $p['id'], 'avis de ' . $p['auteur']['pseudo']) : '') : $parMail($p),
]) ?>
<?php endforeach ?>
    </ul>
<?php if (!$tous && $total > count($publics)): ?>
    <p class="avis-publics__suite"><a class="bouton-secondaire" href="<?= e($lien($tri, true)) ?>">Tout afficher<span class="sr"> : les <?= $total ?> avis publics</span></a></p>
<?php endif ?>
<?php if (!$membre): ?>
    <p class="avis-publics__invite"><a class="bouton-secondaire" href="<?= e($inscription) ?>">Écrire un avis<span class="sr"> : crée ton compte</span></a> <span>Crée ton compte gratuit pour écrire le tien et noter ce titre. Déjà un compte&nbsp;? <a class="lien" href="<?= e($connexion) ?>">Se connecter</a></span></p>
<?php endif ?>
  </div>
</section>
