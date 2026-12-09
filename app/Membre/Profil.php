<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Membre;

/**
 * Profil d'un membre (F2) : avatar choisi parmi les dessins de Kinzo (config membres.avatars, fichiers
 * public/assets/avatars/<nom>.svg) et visibilité du profil (public, amis, privé), lue par les pages /@pseudo/ en V1.
 * Les listes sont aussi gardées par les contraintes CHECK de migrations/300_profil.sql : les deux changent ensemble.
 */
final class Profil
{
    /** Visibilité de départ : « amis par défaut » (cahier des charges, F37). */
    public const VISIBILITE_DEFAUT = 'amis';

    /** Valeur enregistrée => libellé et phrase d'explication affichés dans Mon compte. */
    public const VISIBILITES = [
        'public' => ['Public', 'Tous les membres de Kinzo voient ton profil. Il reste invisible des moteurs de recherche.'],
        'amis' => ['Amis', 'Seuls tes amis voient ton profil. C\'est le réglage de départ.'],
        'prive' => ['Privé', 'Ton profil reste pour toi seul, même tes amis ne le voient pas.'],
    ];

    public const AVATAR_INCONNU = 'Choisis un avatar dans la liste.';
    public const VISIBILITE_INCONNUE = 'Choisis qui voit ton profil : public, amis ou privé.';
    public const RECAP_INCONNU = 'Choisis qui voit ton récap : toi seul, tes amis ou tous les membres.';

    /** @return array<string, string> nom du fichier => nom affiché */
    public static function avatars(): array
    {
        $liste = config('membres.avatars', []);
        return is_array($liste) ? array_map('strval', $liste) : [];
    }

    /** Avatar attribué à l'inscription : le même pour un même identifiant, tour à tour dans la liste. */
    public static function avatarParDefaut(int $id): string
    {
        $noms = array_keys(self::avatars());
        return $noms[(max($id, 1) - 1) % count($noms)];
    }

    /** Avatar à afficher : celui enregistré s'il est encore dans la liste, sinon celui de l'identifiant. */
    public static function avatar(mixed $enregistre, int $id): string
    {
        return is_string($enregistre) && isset(self::avatars()[$enregistre]) ? $enregistre : self::avatarParDefaut($id);
    }

    public static function visibilite(mixed $enregistree): string
    {
        return is_string($enregistree) && isset(self::VISIBILITES[$enregistree]) ? $enregistree : self::VISIBILITE_DEFAUT;
    }

    /**
     * Avatar, visibilité du profil et du récap envoyés par le formulaire, en liste blanche (clé = colonne de membres).
     * Une clé absente ne change rien.
     * @param array<string, mixed> $saisie
     * @return array{0: array<string, string>, 1: array<string, string>} valeurs à enregistrer, erreurs par champ
     */
    public static function valider(array $saisie): array
    {
        $valeurs = [];
        $erreurs = [];
        if (array_key_exists('avatar', $saisie)) {
            $avatar = $saisie['avatar'];
            if (is_string($avatar) && isset(self::avatars()[$avatar])) {
                $valeurs['avatar'] = $avatar;
            } else {
                $erreurs['avatar'] = self::AVATAR_INCONNU;
            }
        }
        if (array_key_exists('visibilite', $saisie)) {
            $visibilite = $saisie['visibilite'];
            if (is_string($visibilite) && isset(self::VISIBILITES[$visibilite])) {
                $valeurs['visibilite'] = $visibilite;
            } else {
                $erreurs['visibilite'] = self::VISIBILITE_INCONNUE;
            }
        }
        // « Qui voit mon récap » (App\Recap\Recap::VISIBILITES), indépendant de la visibilité du profil.
        if (array_key_exists('recap_visibilite', $saisie)) {
            $recap = $saisie['recap_visibilite'];
            if (is_string($recap) && isset(\App\Recap\Recap::VISIBILITES[$recap])) {
                $valeurs['recap_visibilite'] = $recap;
            } else {
                $erreurs['recap_visibilite'] = self::RECAP_INCONNU;
            }
        }
        return [$valeurs, $erreurs];
    }
}
