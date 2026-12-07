<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Oeuvres;

/**
 * Client de l'API v3 de TMDB, côté serveur seulement (flux HTTPS de PHP, extension openssl, sans curl ni bibliothèque).
 * Jeton de lecture v4 (TMDB_API_READ) envoyé en en-tête Authorization, sinon clé v3 (TMDB_API_KEY) en paramètre.
 * Aucune donnée du visiteur ne part chez TMDB : ni son adresse IP, ni ses en-têtes, ni son identifiant.
 * Délai court (config tmdb.delai), taille lue plafonnée, redirections refusées pour l'API.
 */
final class Tmdb implements Source
{
    private const TAILLES = ['w92', 'w154', 'w185', 'w300', 'w342', 'w500', 'w780', 'w1280', 'original'];

    public function __construct(
        private readonly string $jeton,
        private readonly string $cle,
        private readonly string $api,
        private readonly string $images,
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
            rtrim((string) config('tmdb.images', 'https://image.tmdb.org/t/p'), '/'),
            (string) config('tmdb.langue', 'fr-FR'),
            (float) config('tmdb.delai', 4),
            (int) config('tmdb.max_octets', 3 * 1024 * 1024),
        );
    }

    public function recherche(string $texte, string $type, int $page): array
    {
        $chemin = match ($type) {
            'film' => '/search/movie',
            'serie' => '/search/tv',
            default => '/search/multi',
        };
        return $this->json($chemin, ['query' => $texte, 'include_adult' => 'false', 'page' => (string) $page])
            ?? ['page' => 1, 'total_pages' => 0, 'results' => []];
    }

    public function tendances(string $media): array
    {
        return $this->json($media === 'film' ? '/trending/movie/week' : '/trending/tv/week', []) ?? ['results' => []];
    }

    public function connus(string $media): array
    {
        // Les plus notés de tous les temps : les titres que le plus de monde a vus.
        return $this->json($media === 'film' ? '/discover/movie' : '/discover/tv', ['sort_by' => 'vote_count.desc', 'include_adult' => 'false', 'page' => '1']) ?? ['results' => []];
    }

    public function recommandations(string $media, int $id): array
    {
        // Titres que TMDB rapproche de celui-ci (vus par les mêmes personnes), page 1 : 20 au plus.
        return $this->json(($media === 'film' ? '/movie/' : '/tv/') . $id . '/recommendations', ['page' => '1']) ?? ['results' => []];
    }

    public function film(int $id): ?array
    {
        // Fiche entière en un appel. include_image_language : images sans texte (null, candidates au fond de la fiche)
        // et affiches en français ; vidéos (bande-annonce) en français puis en anglais.
        return $this->json('/movie/' . $id, [
            'append_to_response' => 'credits,images,videos,release_dates,recommendations,similar',
            'include_image_language' => 'null,fr', 'include_video_language' => 'fr,en',
        ]);
    }

    public function serie(int $id): ?array
    {
        return $this->json('/tv/' . $id, [
            'append_to_response' => 'credits,aggregate_credits,images,videos,content_ratings,recommendations,similar',
            'include_image_language' => 'null,fr', 'include_video_language' => 'fr,en',
        ]);
    }

    public function collection(int $id): ?array
    {
        return $this->json('/collection/' . $id, []);
    }

    public function decouvrir(string $media, array $filtres): array
    {
        $params = ['include_adult' => 'false'];
        foreach ($filtres as $cle => $valeur) {
            // Paramètres de /discover connus seulement, valeurs déjà validées par Catalogue::decouverte.
            if (in_array($cle, ['sort_by', 'with_genres', 'without_genres', 'with_original_language', 'vote_count.gte', 'primary_release_date.lte', 'first_air_date.lte', 'page'], true)) {
                $params[$cle] = (string) $valeur;
            }
        }
        return $this->json($media === 'film' ? '/discover/movie' : '/discover/tv', $params) ?? ['page' => 1, 'total_pages' => 0, 'results' => []];
    }

    public function saison(int $serie, int $numero): ?array
    {
        return $this->json('/tv/' . $serie . '/season/' . $numero, []);
    }

    public function image(string $chemin, string $taille): ?string
    {
        if (!in_array($taille, self::TAILLES, true) || preg_match('#^/[A-Za-z0-9_-]{1,80}\.(jpe?g|png|webp)$#', $chemin) !== 1) {
            return null;
        }
        [$statut, $corps] = $this->lire($this->images . '/' . $taille . $chemin, ['Accept: image/*']);
        if ($statut === 404) {
            return null;
        }
        if ($statut !== 200) {
            throw new SourceIndisponible("Image TMDB : statut $statut.");
        }
        return $corps;
    }

    /**
     * Appel GET de l'API, réponse décodée ; null pour une ressource inconnue (404).
     * @param array<string, string> $params
     * @return ?array<string, mixed>
     */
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
        [$statut, $corps] = $this->lire($this->api . $chemin . '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986), $entetes);
        if ($statut === 404) {
            return null;
        }
        if ($statut !== 200) {
            // Jamais l'adresse appelée dans le journal : elle peut porter la clé v3.
            throw new SourceIndisponible("API TMDB $chemin : statut $statut.");
        }
        try {
            $donnees = json_decode($corps, true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new SourceIndisponible("API TMDB $chemin : réponse illisible.");
        }
        return is_array($donnees) ? $donnees : throw new SourceIndisponible("API TMDB $chemin : réponse inattendue.");
    }

    /**
     * GET en HTTPS, sans suivre de redirection.
     * @param list<string> $entetes
     * @return array{0: int, 1: string} statut et corps
     */
    private function lire(string $url, array $entetes): array
    {
        if (!in_array('https', stream_get_wrappers(), true)) {
            throw new SourceIndisponible('HTTPS indisponible : activer l\'extension openssl de PHP.');
        }
        $contexte = stream_context_create([
            'http' => [
                'method' => 'GET',
                'header' => implode("\r\n", $entetes),
                'user_agent' => 'Kinzo (+https://kinzo.kouzia.com)',
                'timeout' => $this->delai,
                'follow_location' => 0,
                'ignore_errors' => true,
                'protocol_version' => 1.1,
            ],
            'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
        ]);
        // Avertissement de connexion (DNS, délai, certificat) changé en exception : jamais affiché, jamais masqué par @.
        set_error_handler(static function (int $niveau, string $message): never {
            throw new SourceIndisponible('Connexion à TMDB impossible : ' . preg_replace('/https?:\/\/\S+/', '[adresse]', $message));
        });
        try {
            $flux = fopen($url, 'rb', false, $contexte);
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
        if ($corps === false || !empty($meta['timed_out'])) {
            throw new SourceIndisponible('TMDB n\'a pas répondu à temps.');
        }
        if (strlen($corps) > $this->maxOctets) {
            throw new SourceIndisponible('Réponse de TMDB trop volumineuse.');
        }
        $statut = 0;
        foreach ((array) ($meta['wrapper_data'] ?? []) as $ligne) {
            if (is_string($ligne) && preg_match('#^HTTP/\S+\s+(\d{3})#', $ligne, $m) === 1) {
                $statut = (int) $m[1];
            }
        }
        return [$statut, $corps];
    }
}
