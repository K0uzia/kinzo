<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Oeuvres;

/**
 * Client de l'API v3 de TMDB, côté serveur seulement, sans bibliothèque : extension curl (connexions gardées ouvertes
 * d'un appel à l'autre, réponses compressées, appels en parallèle), sinon flux HTTPS de PHP (extension openssl), un
 * appel après l'autre.
 * Jeton de lecture v4 (TMDB_API_READ) envoyé en en-tête Authorization, sinon clé v3 (TMDB_API_KEY) en paramètre.
 * Aucune donnée du visiteur ne part chez TMDB : ni son adresse IP, ni ses en-têtes, ni son identifiant.
 * Délai court (config tmdb.delai), taille lue plafonnée, redirections refusées pour l'API.
 */
final class Tmdb implements Source, SourceGroupee
{
    private const TAILLES = ['w92', 'w154', 'w185', 'w300', 'w342', 'w500', 'w780', 'w1280', 'original'];
    /** Appels simultanés au plus vers un même hôte de TMDB. */
    private const PARALLELES = 6;

    /** Poignée curl gardée pendant la requête : ses connexions servent aux appels suivants (pas de nouvelle poignée TLS). */
    private ?\CurlMultiHandle $multi = null;

    public function __construct(
        private readonly string $jeton,
        private readonly string $cle,
        private readonly string $api,
        private readonly string $images,
        private readonly string $langue,
        private readonly float $delai,
        private readonly int $maxOctets,
        /**
         * Transport remplacé par les tests (faux client HTTP) : reçoit les adresses d'un lot lu en parallèle et les en-têtes,
         * rend [statut, corps] par clé. Null : curl, sinon flux de PHP.
         * @var ?\Closure(array<array-key, string>, list<string>): array<array-key, array{0: int, 1: string}>
         */
        private readonly ?\Closure $transport = null,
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
        // et affiches en français ; vidéos (bande-annonce) en français puis en anglais. keywords : mots-clés de l'œuvre,
        // pour la découverte « Dans le même esprit » (Catalogue::requeteEsprit), jamais affichés.
        return $this->json('/movie/' . $id, [
            'append_to_response' => 'credits,images,videos,release_dates,recommendations,keywords',
            'include_image_language' => 'null,fr', 'include_video_language' => 'fr,en',
        ]);
    }

    public function serie(int $id): ?array
    {
        return $this->serieAvecSaisons($id, []);
    }

    public function serieAvecSaisons(int $id, array $numeros): ?array
    {
        // TMDB joint 20 ressources au plus par appel : 7 pour la fiche, une par saison (10 au plus ici).
        $saisons = array_slice(array_values(array_unique(array_filter($numeros, static fn ($n): bool => is_int($n) && $n >= 0 && $n <= 999))), 0, 10);
        return $this->json('/tv/' . $id, [
            'append_to_response' => implode(',', ['credits', 'aggregate_credits', 'images', 'videos', 'content_ratings', 'recommendations', 'keywords',
                ...array_map(static fn (int $n): string => 'season/' . $n, $saisons)]),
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
            if (in_array($cle, ['sort_by', 'with_genres', 'without_genres', 'with_keywords', 'with_original_language', 'vote_count.gte', 'primary_release_date.gte', 'primary_release_date.lte', 'first_air_date.gte', 'first_air_date.lte', 'page'], true)) {
                $params[$cle] = (string) $valeur;
            }
        }
        return $this->json($media === 'film' ? '/discover/movie' : '/discover/tv', $params) ?? ['page' => 1, 'total_pages' => 0, 'results' => []];
    }

    public function saison(int $serie, int $numero): ?array
    {
        return $this->json('/tv/' . $serie . '/season/' . $numero, []);
    }

    public function saisonEnLangue(int $serie, int $numero, string $langue): ?array
    {
        if (preg_match('/^[a-z]{2}-[A-Z]{2}$/', $langue) !== 1) {
            throw new SourceIndisponible('Langue TMDB invalide.');
        }
        return $this->json('/tv/' . $serie . '/season/' . $numero, ['language' => $langue]);
    }

    public function image(string $chemin, string $taille): ?string
    {
        return $this->images([$chemin], $taille)[$chemin] ?? null;
    }

    public function images(array $chemins, string $taille): array
    {
        $sortie = [];
        $adresses = [];
        foreach ($chemins as $chemin) {
            $sortie[$chemin] = null;
            if (in_array($taille, self::TAILLES, true) && preg_match('#^/[A-Za-z0-9_-]{1,80}\.(jpe?g|png|webp)$#', $chemin) === 1) {
                $adresses[$chemin] = $this->images . '/' . $taille . $chemin;
            }
        }
        foreach ($this->lirePlusieurs($adresses, ['Accept: image/*']) as $chemin => [$statut, $corps]) {
            if ($statut !== 200 && $statut !== 404) {
                throw new SourceIndisponible("Image TMDB : statut $statut.");
            }
            $sortie[$chemin] = $statut === 200 ? $corps : null;
        }
        return $sortie;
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
        $params['language'] ??= $this->langue;
        [$statut, $corps] = $this->lirePlusieurs(['api' => $this->api . $chemin . '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986)], $entetes)['api'];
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
     * Plusieurs GET, sans suivre de redirection : en parallèle avec curl, l'un après l'autre sinon. Une lecture en échec
     * (connexion, délai, taille) : SourceIndisponible pour l'ensemble.
     * @template K of array-key
     * @param array<K, string> $adresses
     * @param list<string> $entetes
     * @return array<K, array{0: int, 1: string}> statut et corps, par clé
     */
    private function lirePlusieurs(array $adresses, array $entetes): array
    {
        if ($this->transport !== null) {
            return $adresses === [] ? [] : ($this->transport)($adresses, $entetes);
        }
        if (!function_exists('curl_multi_init')) {
            return array_map(fn (string $url): array => $this->lireFlux($url, $entetes), $adresses);
        }
        $this->multi ??= $this->nouveauMulti();
        $poignees = [];
        $corps = [];
        $trop = false;
        // Délai : connexion et silence de TMDB bornés à tmdb.delai (comme le flux) ; durée totale bornée à quatre fois.
        $delai = max(1, (int) ceil($this->delai));
        foreach ($adresses as $cle => $url) {
            $corps[$cle] = '';
            $h = curl_init();
            curl_setopt_array($h, [
                CURLOPT_URL => $url,
                CURLOPT_HTTPHEADER => $entetes,
                CURLOPT_USERAGENT => 'Kinzo (+https://kinzo.kouzia.com)',
                CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_2TLS,
                CURLOPT_PIPEWAIT => true,
                CURLOPT_ENCODING => '',
                CURLOPT_CONNECTTIMEOUT => $delai,
                CURLOPT_LOW_SPEED_LIMIT => 1,
                CURLOPT_LOW_SPEED_TIME => $delai,
                CURLOPT_TIMEOUT => 4 * $delai,
                CURLOPT_WRITEFUNCTION => function (\CurlHandle $h, string $bloc) use ($cle, &$corps, &$trop): int {
                    if (strlen($corps[$cle]) + strlen($bloc) > $this->maxOctets) {
                        $trop = true;
                        return 0; // lecture arrêtée : réponse plus grande que tmdb.max_octets
                    }
                    $corps[$cle] .= $bloc;
                    return strlen($bloc);
                },
            ]);
            // Windows sans curl.cainfo : curl n'a pas de certificats racines, il lit ceux du système (le flux de PHP le
            // faisait déjà). Ailleurs (hub sous Linux), le paquet de certificats de curl suffit.
            if (PHP_OS_FAMILY === 'Windows' && defined('CURLSSLOPT_NATIVE_CA') && (string) ini_get('curl.cainfo') === '') {
                curl_setopt($h, CURLOPT_SSL_OPTIONS, CURLSSLOPT_NATIVE_CA);
            }
            curl_multi_add_handle($this->multi, $h);
            $poignees[$cle] = $h;
        }
        $resultats = [];
        try {
            do {
                $etat = curl_multi_exec($this->multi, $actifs);
                while (($info = curl_multi_info_read($this->multi)) !== false) {
                    $resultats[spl_object_id($info['handle'])] = $info['result'];
                }
                if ($actifs > 0 && $etat === CURLM_OK) {
                    curl_multi_select($this->multi, 1.0);
                }
            } while ($actifs > 0 && $etat === CURLM_OK);
            $sortie = [];
            foreach ($poignees as $cle => $h) {
                $code = $resultats[spl_object_id($h)] ?? CURLE_RECV_ERROR;
                if ($trop) {
                    throw new SourceIndisponible('Réponse de TMDB trop volumineuse.');
                }
                if ($code === CURLE_OPERATION_TIMEDOUT) {
                    throw new SourceIndisponible('TMDB n\'a pas répondu à temps.');
                }
                if ($code !== CURLE_OK) {
                    // Message de curl seul : jamais l'adresse appelée, qui peut porter la clé v3.
                    throw new SourceIndisponible('Connexion à TMDB impossible : ' . curl_strerror($code));
                }
                $sortie[$cle] = [(int) curl_getinfo($h, CURLINFO_RESPONSE_CODE), $corps[$cle]];
            }
            return $sortie;
        } finally {
            foreach ($poignees as $h) {
                curl_multi_remove_handle($this->multi, $h);
            }
        }
    }

    private function nouveauMulti(): \CurlMultiHandle
    {
        $multi = curl_multi_init();
        curl_multi_setopt($multi, CURLMOPT_MAX_HOST_CONNECTIONS, self::PARALLELES);
        curl_multi_setopt($multi, CURLMOPT_PIPELINING, CURLPIPE_MULTIPLEX);
        return $multi;
    }

    /**
     * GET en HTTPS par les flux de PHP (sans curl), sans suivre de redirection.
     * @param list<string> $entetes
     * @return array{0: int, 1: string} statut et corps
     */
    private function lireFlux(string $url, array $entetes): array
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
