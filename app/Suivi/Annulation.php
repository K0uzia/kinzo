<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Suivi;

/** Annulation refusée en cours de transaction (un geste plus récent sur le même titre) : tout est défait. */
final class Annulation extends \RuntimeException
{
}
