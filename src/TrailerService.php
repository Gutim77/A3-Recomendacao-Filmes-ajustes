<?php

declare(strict_types=1);

final class TrailerService
{
    public function __construct(
        private readonly MovieLensRepository $repository
    ) {
    }

    public function resolve(int $movieId): array
    {
        $movie = $this->repository->getMovieById($movieId);
        if ($movie === null) {
            return [
                'status' => 'missing',
                'search_url' => null,
                'search_url_pt' => null,
            ];
        }

        $cache = $this->repository->getTrailerCache($movieId);
        if (($cache['status'] ?? null) === 'ready' && !empty($cache['video_key'])) {
            return $this->buildResponse($movie, (string) $cache['site'], (string) $cache['video_key'], (string) ($cache['title'] ?? 'Trailer'));
        }

        if (($cache['status'] ?? null) !== 'failed') {
            $scraped = $this->scrapeTmdbTrailer($movie);
            if ($scraped !== null) {
                $this->repository->saveTrailerCache(
                    $movieId,
                    $scraped['site'],
                    $scraped['video_key'],
                    $scraped['title'],
                    'ready'
                );

                return $this->buildResponse($movie, $scraped['site'], $scraped['video_key'], $scraped['title']);
            }

            $this->repository->saveTrailerCache($movieId, null, null, null, 'failed');
        }

        return [
            'status' => 'fallback',
            'search_url' => $this->buildSearchUrl($movie, false),
            'search_url_pt' => $this->buildSearchUrl($movie, true),
            'title' => 'Trailer não encontrado automaticamente',
        ];
    }

    private function buildResponse(array $movie, string $site, string $videoKey, string $title): array
    {
        $siteLower = strtolower($site);
        if ($siteLower === 'youtube') {
            return [
                'status' => 'ready',
                'site' => $site,
                'video_key' => $videoKey,
                'title' => $title !== '' ? $title : 'Trailer',
                'embed_url' => 'https://www.youtube-nocookie.com/embed/' . rawurlencode($videoKey)
                    . '?rel=0&modestbranding=1&hl=pt-BR&cc_lang_pref=pt&cc_load_policy=1',
                'watch_url' => 'https://www.youtube.com/watch?v=' . rawurlencode($videoKey),
                'search_url' => $this->buildSearchUrl($movie, false),
                'search_url_pt' => $this->buildSearchUrl($movie, true),
            ];
        }

        return [
            'status' => 'fallback',
            'site' => $site,
            'video_key' => $videoKey,
            'title' => $title !== '' ? $title : 'Trailer',
            'search_url' => $this->buildSearchUrl($movie, false),
            'search_url_pt' => $this->buildSearchUrl($movie, true),
        ];
    }

    private function scrapeTmdbTrailer(array $movie): ?array
    {
        $tmdbId = $movie['tmdb_id'] ?? null;
        if ($tmdbId === null) {
            return null;
        }

        $url = 'https://www.themoviedb.org/movie/' . (int) $tmdbId;
        $context = stream_context_create([
            'http' => [
                'timeout' => 12,
                'header' => "User-Agent: Mozilla/5.0\r\nAccept-Language: pt-BR,pt;q=0.9,en-US;q=0.8,en;q=0.7\r\n",
            ],
        ]);

        $urls = [
            $url . '?language=pt-BR',
            $url,
        ];

        $html = null;
        foreach ($urls as $candidateUrl) {
            $response = @file_get_contents($candidateUrl, false, $context);
            if ($response !== false && $response !== '') {
                $html = $response;
                break;
            }
        }

        if ($html === null || $html === '') {
            return null;
        }

        if (
            preg_match(
                '/play_trailer[^>]*data-site="([^"]+)"[^>]*data-id="([^"]+)"[^>]*data-title="([^"]*)"/i',
                $html,
                $matches
            ) === 1
        ) {
            return [
                'site' => trim(html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5, 'UTF-8')),
                'video_key' => trim($matches[2]),
                'title' => trim(html_entity_decode($matches[3], ENT_QUOTES | ENT_HTML5, 'UTF-8')),
            ];
        }

        return null;
    }

    private function buildSearchUrl(array $movie, bool $preferPortuguese): string
    {
        $query = trim((string) ($movie['title'] ?? '')) . ' trailer';
        if ($preferPortuguese) {
            $query .= ' dublado portugues';
        }
        if (!empty($movie['year'])) {
            $query .= ' ' . (string) $movie['year'];
        }

        return 'https://www.youtube.com/results?search_query=' . rawurlencode($query);
    }
}
