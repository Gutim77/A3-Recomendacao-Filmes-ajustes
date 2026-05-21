<?php

declare(strict_types=1);

final class LocalTrailerService
{
    private string $publicMediaPath;
    private string $publicMediaUrl;

    public function __construct(private readonly string $projectRoot)
    {
        $this->publicMediaPath = $this->projectRoot . '/public/media';
        $this->publicMediaUrl = 'media';

        $trailersPath = $this->publicMediaPath . '/trailers';
        if (!is_dir($trailersPath)) {
            mkdir($trailersPath, 0777, true);
        }
    }

    public function resolve(array $movie): array
    {
        foreach ($this->buildCandidates($movie) as $candidate) {
            if (is_file($candidate['path'])) {
                return [
                    'mode' => 'local_movie',
                    'url' => $candidate['url'],
                    'filename' => basename($candidate['path']),
                ];
            }
        }

        return [
            'mode' => 'local_demo',
            'url' => $this->publicMediaUrl . '/trailer_demo_cinemax.mp4',
            'filename' => 'trailer_demo_cinemax.mp4',
        ];
    }

    private function buildCandidates(array $movie): array
    {
        $movieId = isset($movie['movie_id']) ? (int) $movie['movie_id'] : 0;
        $tmdbId = isset($movie['tmdb_id']) && $movie['tmdb_id'] !== null ? (int) $movie['tmdb_id'] : 0;
        $title = (string) ($movie['title'] ?? 'filme');
        $year = isset($movie['year']) && $movie['year'] !== null ? (int) $movie['year'] : null;

        $slug = $this->slugify($title, $year);
        $basePath = $this->publicMediaPath . '/trailers';
        $baseUrl = $this->publicMediaUrl . '/trailers';

        $candidates = [];
        if ($movieId > 0) {
            $candidates[] = [
                'path' => $basePath . '/' . $movieId . '.mp4',
                'url' => $baseUrl . '/' . $movieId . '.mp4',
            ];
        }

        if ($tmdbId > 0) {
            $candidates[] = [
                'path' => $basePath . '/tmdb-' . $tmdbId . '.mp4',
                'url' => $baseUrl . '/tmdb-' . $tmdbId . '.mp4',
            ];
        }

        $candidates[] = [
            'path' => $basePath . '/' . $slug . '.mp4',
            'url' => $baseUrl . '/' . $slug . '.mp4',
        ];

        return $candidates;
    }

    private function slugify(string $title, ?int $year): string
    {
        $base = mb_strtolower($title, 'UTF-8');
        $base = preg_replace('/\([^)]*\)/', '', $base) ?? $base;
        $base = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $base) ?: $base;
        $base = preg_replace('/[^a-z0-9]+/', '-', $base) ?? $base;
        $base = trim($base, '-');

        if ($base === '') {
            $base = 'filme';
        }

        if ($year !== null) {
            $base .= '-' . $year;
        }

        return $base;
    }
}
