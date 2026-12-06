<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Oeuvres;

/** TMDB ne répond pas (réseau, délai, erreur du serveur, clé refusée) : la page affiche l'erreur du site, jamais une trace. */
final class SourceIndisponible extends \RuntimeException
{
}
