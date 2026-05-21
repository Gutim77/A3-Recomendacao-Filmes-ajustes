<?php

declare(strict_types=1);

final class ArtworkService
{
    public function __construct(
        private readonly MovieLensRepository $repository
    ) {
    }

    public function resolve(int $movieId, string $type): array
    {
        $movie = $this->repository->getMovieById($movieId);
        if ($movie === null) {
            return [
                'mode' => 'svg',
                'content' => CoverArtGenerator::posterSvg('Filme', null, []),
                'content_type' => 'image/svg+xml; charset=utf-8',
            ];
        }

        $cache = $this->repository->getArtworkCache($movieId);
        $column = $type === 'backdrop' ? 'backdrop_url' : 'poster_url';

        if (($cache[$column] ?? null) !== null) {
            return [
                'mode' => 'redirect',
                'url' => $cache[$column],
            ];
        }

        if (($cache['status'] ?? null) !== 'failed') {
            $scraped = $this->scrapeTmdbArtwork($movie);
            if ($scraped !== null) {
                $this->repository->saveArtworkCache(
                    $movieId,
                    $scraped['poster_url'] ?? null,
                    $scraped['backdrop_url'] ?? null,
                    'ready'
                );

                if (($scraped[$column] ?? null) !== null) {
                    return [
                        'mode' => 'redirect',
                        'url' => $scraped[$column],
                    ];
                }
            } else {
                $this->repository->saveArtworkCache($movieId, null, null, 'failed');
            }
        }

        $genres = $movie['genres'] ?? [];
        if (!is_array($genres)) {
            $genres = [];
        }

        return [
            'mode' => 'svg',
            'content' => $type === 'backdrop'
                ? CoverArtGenerator::backdropSvg($movie['title'], $movie['year'], $genres)
                : CoverArtGenerator::posterSvg($movie['title'], $movie['year'], $genres),
            'content_type' => 'image/svg+xml; charset=utf-8',
        ];
    }

    private function scrapeTmdbArtwork(array $movie): ?array
    {
        $tmdbId = $movie['tmdb_id'] ?? null;
        if ($tmdbId === null) {
            return null;
        }

        $url = 'https://www.themoviedb.org/movie/' . (int) $tmdbId;
        $context = stream_context_create([
            'http' => [
                'timeout' => 12,
                'header' => "User-Agent: Mozilla/5.0\r\nAccept-Language: en-US,en;q=0.9\r\n",
            ],
        ]);

        $html = @file_get_contents($url, false, $context);
        if ($html === false || $html === '') {
            return null;
        }

        $posterUrl = null;
        $backdropUrl = null;

        if (preg_match('/https:\/\/media\.themoviedb\.org\/t\/p\/w500\/[^"\']+/i', $html, $matches) === 1) {
            $posterUrl = $matches[0];
        } elseif (preg_match('/https:\/\/image\.tmdb\.org\/t\/p\/w500\/[^"\']+/i', $html, $matches) === 1) {
            $posterUrl = $matches[0];
        }

        if (preg_match('/https:\/\/media\.themoviedb\.org\/t\/p\/w1920_and_h800_multi_faces\/[^"\']+/i', $html, $matches) === 1) {
            $backdropUrl = $matches[0];
        } elseif (preg_match('/https:\/\/media\.themoviedb\.org\/t\/p\/w1066_and_h600_bestv2\/[^"\']+/i', $html, $matches) === 1) {
            $backdropUrl = $matches[0];
        }

        if ($posterUrl === null && $backdropUrl === null) {
            return null;
        }

        return [
            'poster_url' => $posterUrl,
            'backdrop_url' => $backdropUrl,
        ];
    }
}
