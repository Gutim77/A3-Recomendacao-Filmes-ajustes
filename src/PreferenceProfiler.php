<?php

declare(strict_types=1);

final class PreferenceProfiler
{
    private const FALLBACK_PROFILES = [
        1 => [
            'Film-Noir' => 5.0,
            'Animation' => 4.8462,
            'Children' => 4.8,
            'Musical' => 4.7333,
            'War' => 4.5,
        ],
        2 => [
            'Romance' => 4.5,
            'Sci-Fi' => 4.5,
            'Comedy' => 4.2,
            'Adventure' => 4.1667,
            'Thriller' => 4.1429,
        ],
        3 => [
            'Horror' => 4.0,
            'Thriller' => 3.1667,
            'Action' => 3.0,
            'Sci-Fi' => 2.9,
            'Adventure' => 2.8,
        ],
        4 => [
            'Film-Noir' => 4.6667,
            'Children' => 4.1111,
            'Musical' => 4.0833,
            'Fantasy' => 4.0714,
            'Crime' => 4.0556,
        ],
    ];

    private array $profiles;

    public function __construct(
        private readonly string $analysisPath
    ) {
        $this->profiles = $this->loadProfiles();
    }

    public function inferProfile(array $favoriteGenres, array $ratedMovies = []): array
    {
        $favoriteGenres = array_values(array_unique(array_filter(array_map('strval', $favoriteGenres))));
        if ($favoriteGenres === []) {
            throw new InvalidArgumentException('Informe ao menos um gênero favorito para a IA classificar.');
        }

        $bestProfileId = 1;
        $bestScore = -INF;
        $bestMatches = [];
        $genreEvidence = $this->buildGenreEvidence($favoriteGenres, $ratedMovies);

        foreach ($this->profiles as $profileId => $weights) {
            $score = 0.0;
            $matches = [];

            foreach ($genreEvidence as $genre => $evidenceScore) {
                if (!isset($weights[$genre])) {
                    continue;
                }

                $weight = (float) $weights[$genre];
                $score += $weight * $evidenceScore;
                $matches[$genre] = $weight;
            }

            $score += count($matches) * 1.5;

            foreach (array_keys($genreEvidence) as $genre) {
                if (isset($matches[$genre])) {
                    continue;
                }

                $score += $this->relatedGenreBoost($genre, $weights) * ($genreEvidence[$genre] / 3.0);
            }

            if ($score > $bestScore) {
                $bestScore = $score;
                $bestProfileId = $profileId;
                $bestMatches = array_keys($matches);
            }
        }

        $profile = ProfileCatalog::get($bestProfileId) ?? [
            'id' => $bestProfileId,
            'nome' => 'Perfil ' . $bestProfileId,
            'descricao' => 'Perfil identificado automaticamente.',
        ];

        $translatedFavorites = GenreTranslator::translateMany($favoriteGenres);
        $translatedMatches = GenreTranslator::translateMany($bestMatches);
        arsort($genreEvidence);
        $detectedGenres = array_slice(array_keys($genreEvidence), 0, 3);
        $translatedDetectedGenres = GenreTranslator::translateMany($detectedGenres);

        return [
            'profile_user_id' => $bestProfileId,
            'profile' => $profile,
            'favorite_genres' => $favoriteGenres,
            'favorite_genres_pt' => $translatedFavorites,
            'matched_genres' => $bestMatches,
            'matched_genres_pt' => $translatedMatches,
            'detected_genres' => $detectedGenres,
            'detected_genres_pt' => $translatedDetectedGenres,
            'score' => round($bestScore, 2),
            'explanation' => $this->buildExplanation($profile, $translatedFavorites, $translatedMatches),
        ];
    }

    private function loadProfiles(): array
    {
        $profiles = [];
        $analysis = $this->loadAnalysis();

        if (is_array($analysis['users'] ?? null)) {
            foreach (array_keys(ProfileCatalog::all()) as $profileId) {
                $user = $analysis['users'][$profileId] ?? null;
                $scores = is_array($user['profile_scores'] ?? null) ? $user['profile_scores'] : [];
                $weights = [];
                $position = 0;

                foreach ($scores as $genreScore) {
                    $genre = isset($genreScore['genre']) ? (string) $genreScore['genre'] : '';

                    if ($genre !== '') {
                        $weights[$genre] = max(1.0, 5.0 - ($position * 0.7));
                        $position++;
                    }
                }

                if ($weights !== []) {
                    $profiles[$profileId] = $weights;
                }
            }
        }

        if ($profiles !== []) {
            return $profiles;
        }

        return self::FALLBACK_PROFILES;
    }

    private function loadAnalysis(): array
    {
        if (!is_file($this->analysisPath)) {
            return [];
        }

        try {
            $raw = file_get_contents($this->analysisPath);
            if ($raw === false) {
                return [];
            }

            $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
            return is_array($decoded) ? $decoded : [];
        } catch (JsonException) {
            return [];
        }
    }

    private function relatedGenreBoost(string $genre, array $weights): float
    {
        $groups = [
            ['Action', 'Adventure', 'Sci-Fi', 'Thriller'],
            ['Animation', 'Children', 'Fantasy', 'Musical'],
            ['Crime', 'Thriller', 'Drama', 'Mystery'],
            ['Romance', 'Comedy', 'Drama'],
            ['War', 'Drama', 'Film-Noir', 'Crime'],
            ['Horror', 'Thriller', 'Mystery'],
        ];

        foreach ($groups as $group) {
            if (!in_array($genre, $group, true)) {
                continue;
            }

            $boost = 0.0;
            foreach ($group as $relatedGenre) {
                if ($relatedGenre === $genre || !isset($weights[$relatedGenre])) {
                    continue;
                }

                $boost = max($boost, (float) $weights[$relatedGenre] * 0.35);
            }

            return $boost;
        }

        return 0.0;
    }

    private function buildGenreEvidence(array $favoriteGenres, array $ratedMovies): array
    {
        $evidence = [];

        foreach ($favoriteGenres as $genre) {
            $evidence[$genre] = ($evidence[$genre] ?? 0.0) + 3.0;
        }

        foreach ($ratedMovies as $ratedMovie) {
            $genres = is_array($ratedMovie['genres'] ?? null) ? $ratedMovie['genres'] : [];
            $rating = max(1.0, min(5.0, (float) ($ratedMovie['rating'] ?? 0.0)));

            foreach ($genres as $genre) {
                $evidence[$genre] = ($evidence[$genre] ?? 0.0) + ($rating / 1.4);
            }
        }

        return $evidence;
    }

    private function buildExplanation(array $profile, array $favoriteGenresPt, array $matchedGenresPt): string
    {
        $favoriteText = $this->formatGenreList($favoriteGenresPt);
        $matchedText = $matchedGenresPt !== []
            ? $this->formatGenreList($matchedGenresPt)
            : 'o padrão geral dos gêneros escolhidos';

        return 'A IA analisou os gêneros ' . $favoriteText .
            ' e identificou maior proximidade com o perfil "' . (string) $profile['nome'] .
            '" por causa de ' . $matchedText . '.';
    }

    private function formatGenreList(array $genres): string
    {
        $genres = array_values(array_unique(array_filter(array_map('strval', $genres))));
        $count = count($genres);

        if ($count === 0) {
            return 'nenhum gênero';
        }

        if ($count === 1) {
            return $genres[0];
        }

        if ($count === 2) {
            return $genres[0] . ' e ' . $genres[1];
        }

        $last = array_pop($genres);
        return implode(', ', $genres) . ' e ' . $last;
    }
}
