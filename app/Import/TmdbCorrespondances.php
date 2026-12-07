<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Import;

use App\Oeuvres\SourceIndisponible;

/**
 * Rapprochement par l'API v3 de TMDB, côté serveur : /search/movie et /search/tv avec l'année, /find pour un
 * identifiant TheTVDB ou IMDb, /tv/{id} pour les identifiants des saisons (F17). Mêmes réglages et mêmes garde-fous que App\Oeuvres\Tmdb (jeton v4 en en-tête sinon clé v3,
 * délai court, taille lue plafonnée, redirection refusée, adresse jamais journalisée) ; ces deux appels n'existent pas
 * dans App\Oeuvres\Source, partagée par d'autres domaines et leurs fausses sources de test.
 */
final class TmdbCorrespondances implements Correspondances
{
    public function __construct(
        private readonly string $jeton,
        private readonly string $cle,
        private readonly string $api,
        private readonly string $langue,
        private readonly float $delai,
        private readonly int $maxOctets,
    ) {
    }

    public static function depuisConfig(): self
    {
        return new self(
            trim((string) ($_ENV['TMDB_API_READ'] ?? '')),
            trim((string) ($_ENV['TMDB_API_KEY'] ?? '')),
            rtrim((string) config('tmdb.api', 'https://api.themoviedb.org/3'), '/'),
            (string) config('tmdb.langue', 'fr-FR'),
            (float) config('tmdb.delai', 4),
            (int) config('tmdb.max_octets', 3 * 1024 * 1024),
        );
    }

    public function chercher(string $media, string $titre, ?int $annee): array
    {
        $params = ['query' => $titre, 'include_adult' => 'false', 'page' => '1'];
        if ($annee !== null) {
            $params[$media === 'film' ? 'primary_release_year' : 'first_air_date_year'] = (string) $annee;
        }
        $brut = $this->json($media === 'film' ? '/search/movie' : '/search/tv', $params) ?? [];
        $sortie = [];
        foreach ((array) ($brut['results'] ?? []) as $r) {
            if (!is_array($r) || !is_int($r['id'] ?? null)) {
                continue;
            }
            $date = (string) ($media === 'film' ? ($r['release_date'] ?? '') : ($r['first_air_date'] ?? ''));
            $sortie[] = [
                'id' => $r['id'],
                'titre' => (string) ($media === 'film' ? ($r['title'] ?? '') : ($r['name'] ?? '')),
                'titre_original' => (string) ($media === 'film' ? ($r['original_title'] ?? '') : ($r['original_name'] ?? '')),
                'annee' => preg_match('/^(\d{4})-/', $date, $m) === 1 ? (int) $m[1] : null,
            ];
        }
        return $sortie;
    }

    public function trouver(string $media, string $source, string $id): ?int
    {
        if (!in_array($source, ['tvdb', 'imdb'], true) || preg_match('/^(tt)?[0-9]{1,12}$/', $id) !== 1) {
            return null;
        }
        $brut = $this->json('/find/' . $id, ['external_source' => $source . '_id']) ?? [];
        $r = ((array) ($brut[$media === 'film' ? 'movie_results' : 'tv_results'] ?? []))[0] ?? null;
        return is_array($r) && is_int($r['id'] ?? null) ? $r['id'] : null;
    }

    public function saisons(int $serie): array
    {
        $brut = $this->json('/tv/' . $serie, []) ?? [];
        $sortie = [];
        foreach ((array) ($brut['seasons'] ?? []) as $s) {
            if (is_array($s) && is_int($s['id'] ?? null) && is_int($s['season_number'] ?? null)) {
                $sortie[] = ['id' => $s['id'], 'numero' => $s['season_number'], 'episodes' => is_int($s['episode_count'] ?? null) ? $s['episode_count'] : null];
            }
        }
        return $sortie;
    }

    /** @param array<string, string> $params @return ?array<string, mixed> */
    private function json(string $chemin, array $params): ?array
    {
        $entetes = ['Accept: application/json'];
        if ($this->jeton !== '') {
            $entetes[] = 'Authorization: Bearer ' . $this->jeton;
        } elseif ($this->cle !== '') {
            $params['api_key'] = $this->cle;
        } else {
            throw new SourceIndisponible('Clé TMDB absente (TMDB_API_READ ou TMDB_API_KEY dans le .env).');
        }
        $params['language'] = $this->langue;
        if (!in_array('https', stream_get_wrappers(), true)) {
            throw new SourceIndisponible('HTTPS indisponible : activer l\'extension openssl de PHP.');
        }
        $contexte = stream_context_create([
            'http' => ['method' => 'GET', 'header' => implode("\r\n", $entetes), 'user_agent' => 'Kinzo (+https://kinzo.kouzia.com)',
                'timeout' => $this->delai, 'follow_location' => 0, 'ignore_errors' => true, 'protocol_version' => 1.1],
            'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
        ]);
        set_error_handler(static function (int $niveau, string $message): never {
            throw new SourceIndisponible('Connexion à TMDB impossible : ' . preg_replace('/https?:\/\/\S+/', '[adresse]', $message));
        });
        try {
            $flux = fopen($this->api . $chemin . '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986), 'rb', false, $contexte);
        } finally {
            restore_error_handler();
        }
        if ($flux === false) {
            throw new SourceIndisponible('Connexion à TMDB impossible.');
        }
        try {
            $corps = stream_get_contents($flux, $this->maxOctets + 1);
            $meta = stream_get_meta_data($flux);
        } finally {
            fclose($flux);
        }
        if ($corps === false || !empty($meta['timed_out']) || strlen($corps) > $this->maxOctets) {
            throw new SourceIndisponible('TMDB n\'a pas répondu correctement.');
        }
        $statut = 0;
        foreach ((array) ($meta['wrapper_data'] ?? []) as $ligne) {
            if (is_string($ligne) && preg_match('#^HTTP/\S+\s+(\d{3})#', $ligne, $m) === 1) {
                $statut = (int) $m[1];
            }
        }
        if ($statut === 404) {
            return null;
        }
        if ($statut !== 200) {
            throw new SourceIndisponible("API TMDB (import) : statut $statut.");
        }
        try {
            $donnees = json_decode($corps, true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new SourceIndisponible('API TMDB (import) : réponse illisible.');
        }
        return is_array($donnees) ? $donnees : null;
    }
}
