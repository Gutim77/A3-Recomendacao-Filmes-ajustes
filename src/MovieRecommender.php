<?php

declare(strict_types=1);

final class MovieRecommender
{
    private const MIN_USER_RATINGS = 20;
    private const MIN_MOVIE_RATINGS = 20;
    private const TEST_RATIO = 0.2;
    private const TOP_N = 10;
    private const RANDOM_SEED = 42;
    private const CONTENT_WEIGHT = 0.7;
    private const CLUSTER_WEIGHT = 0.3;

    public function __construct(
        private readonly MovieLensRepository $repository
    ) {
    }

    public function runAnalysis(): array
    {
        $movieData = $this->repository->loadMovies();
        $movies = $movieData['movies'];
        $genres = $movieData['genres'];
        $ratings = $this->repository->loadRatings();

        $filtered = $this->filterRatings($ratings);
        $ratings = $filtered['ratings'];
        $allowedMovieIds = $filtered['allowed_movie_ids'];

        $split = $this->splitTrainTest($ratings);
        $train = $split['train'];
        $test = $split['test'];

        $profiles = $this->buildUserProfiles($train, $movies, $genres);
        $standardized = $this->standardizeProfiles($profiles, $genres);
        $clusterSelection = $this->selectBestClusterCount($standardized);

        $kmeans = new KMeans($clusterSelection['best_k'], 100, self::RANDOM_SEED);
        $kmeans->fit($standardized);
        $labels = $kmeans->getLabels();

        $userIds = array_keys($profiles);
        $userClusters = [];
        foreach ($userIds as $index => $userId) {
            $userClusters[$userId] = $labels[$index];
        }

        $trainWithCluster = array_map(function (array $rating) use ($userClusters): array {
            $rating['cluster'] = $userClusters[$rating['user_id']] ?? 0;
            return $rating;
        }, $train);

        $clusterMovieStats = $this->buildClusterMovieStats($trainWithCluster);
        $seenByUser = $this->buildSeenMovies($train);
        $relevantByUser = $this->buildRelevantMovies($test);
        $userRatingStats = $this->buildUserRatingStats($train, $test, $relevantByUser);

        $recommendations = $this->generateRecommendations(
            $profiles,
            $userClusters,
            $seenByUser,
            $movies,
            $allowedMovieIds,
            $clusterMovieStats,
            $genres
        );

        $metrics = $this->evaluateRecommendations($recommendations, $relevantByUser, $allowedMovieIds);
        $clusters = $this->summarizeClusters($profiles, $userClusters, $genres, $clusterMovieStats, $movies);
        $highlights = $this->buildHighlights($train, $movies);
        $users = $this->buildUserSummaries($profiles, $userClusters, $recommendations, $genres, $userRatingStats);
        $sampleUserId = array_key_first($users);

        return [
            'generated_at' => date(DATE_ATOM),
            'dataset' => [
                'fonte' => 'MovieLens Latest Small',
                'banco_de_dados' => basename($this->repository->getDatabasePath()),
                'usuarios' => count($profiles),
                'filmes_considerados' => count($allowedMovieIds),
                'avaliacoes_treino' => count($train),
                'avaliacoes_teste' => count($test),
                'media_avaliacao_treino' => round($this->average(array_column($train, 'rating')), 4),
                'media_avaliacao_teste' => round($this->average(array_column($test, 'rating')), 4),
                'media_avaliacoes_por_usuario' => round(count($train) / max(1, count($profiles)), 2),
                'filtro_minimo_usuario' => self::MIN_USER_RATINGS,
                'filtro_minimo_filme' => self::MIN_MOVIE_RATINGS,
            ],
            'model' => [
                'abordagem' => 'Conexionista com agrupamento K-Means e recomendação híbrida por gênero',
                'melhor_k' => $clusterSelection['best_k'],
                'silhouette_por_k' => $clusterSelection['scores'],
                'silhouette_final' => round($clusterSelection['best_score'], 4),
                'top_n' => self::TOP_N,
                'pesos' => [
                    'conteudo' => self::CONTENT_WEIGHT,
                    'cluster' => self::CLUSTER_WEIGHT,
                ],
            ],
            'metrics' => $metrics,
            'highlights' => $highlights,
            'clusters' => $clusters,
            'users' => $users,
            'sample_user_id' => $sampleUserId,
        ];
    }

    private function filterRatings(array $ratings): array
    {
        $userCounts = [];
        $movieCounts = [];

        foreach ($ratings as $rating) {
            $userCounts[$rating['user_id']] = ($userCounts[$rating['user_id']] ?? 0) + 1;
            $movieCounts[$rating['movie_id']] = ($movieCounts[$rating['movie_id']] ?? 0) + 1;
        }

        $allowedUsers = [];
        foreach ($userCounts as $userId => $count) {
            if ($count >= self::MIN_USER_RATINGS) {
                $allowedUsers[$userId] = true;
            }
        }

        $allowedMovies = [];
        foreach ($movieCounts as $movieId => $count) {
            if ($count >= self::MIN_MOVIE_RATINGS) {
                $allowedMovies[$movieId] = true;
            }
        }

        $filtered = array_values(array_filter(
            $ratings,
            static fn (array $rating): bool =>
                isset($allowedUsers[$rating['user_id']]) &&
                isset($allowedMovies[$rating['movie_id']])
        ));

        ksort($allowedMovies);

        return [
            'ratings' => $filtered,
            'allowed_movie_ids' => array_map('intval', array_keys($allowedMovies)),
        ];
    }

    private function splitTrainTest(array $ratings): array
    {
        $byUser = [];
        foreach ($ratings as $rating) {
            $byUser[$rating['user_id']][] = $rating;
        }

        $train = [];
        $test = [];

        foreach ($byUser as $userId => $userRatings) {
            usort(
                $userRatings,
                static fn (array $left, array $right): int => $left['movie_id'] <=> $right['movie_id']
            );

            mt_srand(self::RANDOM_SEED + $userId);
            shuffle($userRatings);

            $testCount = (int) floor(count($userRatings) * self::TEST_RATIO);
            $testCount = max(1, min($testCount, count($userRatings) - 1));

            foreach ($userRatings as $index => $rating) {
                if ($index < $testCount) {
                    $test[] = $rating;
                    continue;
                }

                $train[] = $rating;
            }
        }

        return [
            'train' => $train,
            'test' => $test,
        ];
    }

    private function buildUserProfiles(array $trainRatings, array $movies, array $genres): array
    {
        $genreTotals = [];
        $genreCounts = [];

        foreach ($trainRatings as $rating) {
            $userId = $rating['user_id'];
            $movie = $movies[$rating['movie_id']] ?? null;

            if ($movie === null || $movie['genres'] === []) {
                continue;
            }

            foreach ($movie['genres'] as $genre) {
                $genreTotals[$userId][$genre] = ($genreTotals[$userId][$genre] ?? 0.0) + $rating['rating'];
                $genreCounts[$userId][$genre] = ($genreCounts[$userId][$genre] ?? 0) + 1;
            }
        }

        $profiles = [];
        foreach ($genreTotals as $userId => $totals) {
            $profile = [];

            foreach ($genres as $genre) {
                $total = $totals[$genre] ?? 0.0;
                $count = $genreCounts[$userId][$genre] ?? 0;
                $profile[$genre] = $count > 0 ? round($total / $count, 4) : 0.0;
            }

            $profiles[$userId] = $profile;
        }

        ksort($profiles);

        return $profiles;
    }

    private function standardizeProfiles(array $profiles, array $genres): array
    {
        $means = [];
        $stds = [];
        $count = count($profiles);

        foreach ($genres as $genre) {
            $sum = 0.0;
            foreach ($profiles as $profile) {
                $sum += $profile[$genre];
            }
            $means[$genre] = $count > 0 ? $sum / $count : 0.0;
        }

        foreach ($genres as $genre) {
            $sumSquares = 0.0;
            foreach ($profiles as $profile) {
                $delta = $profile[$genre] - $means[$genre];
                $sumSquares += $delta * $delta;
            }

            $std = $count > 0 ? sqrt($sumSquares / $count) : 0.0;
            $stds[$genre] = $std > 0.0 ? $std : 1.0;
        }

        $standardized = [];
        foreach ($profiles as $profile) {
            $vector = [];
            foreach ($genres as $genre) {
                $vector[] = ($profile[$genre] - $means[$genre]) / $stds[$genre];
            }
            $standardized[] = $vector;
        }

        return $standardized;
    }

    private function selectBestClusterCount(array $samples): array
    {
        $scores = [];
        $bestK = 3;
        $bestScore = -INF;

        for ($k = 3; $k <= 6; $k++) {
            $kmeans = new KMeans($k, 100, self::RANDOM_SEED);
            $kmeans->fit($samples);
            $labels = $kmeans->getLabels();
            $score = KMeans::silhouetteScore($samples, $labels);
            $scores[$k] = round($score, 4);

            if ($score > $bestScore) {
                $bestScore = $score;
                $bestK = $k;
            }
        }

        return [
            'best_k' => $bestK,
            'best_score' => $bestScore,
            'scores' => $scores,
        ];
    }

    private function buildClusterMovieStats(array $trainRatings): array
    {
        $stats = [];

        foreach ($trainRatings as $rating) {
            $cluster = $rating['cluster'];
            $movieId = $rating['movie_id'];
            $stats[$cluster][$movieId]['sum'] = ($stats[$cluster][$movieId]['sum'] ?? 0.0) + $rating['rating'];
            $stats[$cluster][$movieId]['count'] = ($stats[$cluster][$movieId]['count'] ?? 0) + 1;
        }

        $clusterMovieStats = [];
        foreach ($stats as $cluster => $movies) {
            $maxCount = 1;
            foreach ($movies as $movieStats) {
                $maxCount = max($maxCount, $movieStats['count']);
            }

            foreach ($movies as $movieId => $movieStats) {
                $mean = $movieStats['sum'] / $movieStats['count'];
                $popularity = $movieStats['count'] / $maxCount;
                $score = round((($mean / 5.0) * 0.8) + ($popularity * 0.2), 6);

                $clusterMovieStats[$cluster][$movieId] = [
                    'score' => $score,
                    'mean' => round($mean, 4),
                    'count' => $movieStats['count'],
                ];
            }
        }

        return $clusterMovieStats;
    }

    private function buildSeenMovies(array $trainRatings): array
    {
        $seen = [];
        foreach ($trainRatings as $rating) {
            $seen[$rating['user_id']][$rating['movie_id']] = true;
        }

        return $seen;
    }

    private function buildRelevantMovies(array $testRatings): array
    {
        $relevant = [];
        foreach ($testRatings as $rating) {
            if ($rating['rating'] >= 4.0) {
                $relevant[$rating['user_id']][$rating['movie_id']] = true;
            }
        }

        return $relevant;
    }

    private function buildUserRatingStats(array $trainRatings, array $testRatings, array $relevantByUser): array
    {
        $stats = [];

        foreach ($trainRatings as $rating) {
            $userId = $rating['user_id'];
            $stats[$userId]['train_count'] = ($stats[$userId]['train_count'] ?? 0) + 1;
            $stats[$userId]['train_sum'] = ($stats[$userId]['train_sum'] ?? 0.0) + $rating['rating'];
        }

        foreach ($testRatings as $rating) {
            $userId = $rating['user_id'];
            $stats[$userId]['test_count'] = ($stats[$userId]['test_count'] ?? 0) + 1;
        }

        foreach ($stats as $userId => $userStats) {
            $trainCount = $userStats['train_count'] ?? 0;
            $testCount = $userStats['test_count'] ?? 0;

            $stats[$userId] = [
                'train_count' => $trainCount,
                'test_count' => $testCount,
                'train_average' => $trainCount > 0 ? round(($userStats['train_sum'] ?? 0.0) / $trainCount, 4) : 0.0,
                'relevant_test_count' => isset($relevantByUser[$userId]) ? count($relevantByUser[$userId]) : 0,
            ];
        }

        return $stats;
    }

    private function generateRecommendations(
        array $profiles,
        array $userClusters,
        array $seenByUser,
        array $movies,
        array $allowedMovieIds,
        array $clusterMovieStats,
        array $genres
    ): array {
        $recommendations = [];

        foreach ($profiles as $userId => $profile) {
            $cluster = $userClusters[$userId];
            $normalizedProfile = $this->normalizeVector($profile, $genres);
            $topGenres = $this->rankGenresWithScores($profile, 5);
            $seenMovies = $seenByUser[$userId] ?? [];
            $scoredMovies = [];

            foreach ($allowedMovieIds as $movieId) {
                if (isset($seenMovies[$movieId]) || !isset($movies[$movieId])) {
                    continue;
                }

                $movie = $movies[$movieId];
                $contentScore = $this->cosineSimilarity($normalizedProfile, $movie['genre_vector'], $genres);
                $clusterScore = $clusterMovieStats[$cluster][$movieId]['score'] ?? 0.0;
                $finalScore = round((self::CONTENT_WEIGHT * $contentScore) + (self::CLUSTER_WEIGHT * $clusterScore), 6);
                $matchedGenres = $this->findMatchedGenres($topGenres, $movie['genres']);

                $scoredMovies[] = [
                    'movie_id' => $movieId,
                    'title' => $movie['title'],
                    'year' => $movie['year'],
                    'genres' => implode(', ', $movie['genres']),
                    'score' => $finalScore,
                    'content_score' => round($contentScore, 6),
                    'cluster_score' => round($clusterScore, 6),
                    'matched_genres' => $matchedGenres,
                    'reason' => $this->buildRecommendationReason($matchedGenres, $cluster, $contentScore, $clusterScore),
                ];
            }

            usort($scoredMovies, static function (array $left, array $right): int {
                $scoreComparison = $right['score'] <=> $left['score'];
                if ($scoreComparison !== 0) {
                    return $scoreComparison;
                }

                return strcmp($left['title'], $right['title']);
            });

            $recommendations[$userId] = array_slice($scoredMovies, 0, self::TOP_N);
        }

        return $recommendations;
    }

    private function evaluateRecommendations(
        array $recommendations,
        array $relevantByUser,
        array $allowedMovieIds
    ): array {
        $precisionValues = [];
        $recallValues = [];
        $hitCount = 0;
        $recommendedUnique = [];
        $usersEvaluated = 0;

        foreach ($relevantByUser as $userId => $relevantMovies) {
            $relevantIds = array_keys($relevantMovies);
            if ($relevantIds === [] || !isset($recommendations[$userId])) {
                continue;
            }

            $recommendedIds = array_column($recommendations[$userId], 'movie_id');
            if ($recommendedIds === []) {
                continue;
            }

            $intersection = array_intersect($recommendedIds, $relevantIds);
            $hitSize = count($intersection);

            $precision = $hitSize / self::TOP_N;
            $recall = $hitSize / count($relevantIds);

            $precisionValues[] = $precision;
            $recallValues[] = $recall;
            $hitCount += $hitSize > 0 ? 1 : 0;
            $usersEvaluated++;

            foreach ($recommendedIds as $movieId) {
                $recommendedUnique[$movieId] = true;
            }
        }

        $precisionAvg = $this->average($precisionValues);
        $recallAvg = $this->average($recallValues);
        $f1 = ($precisionAvg + $recallAvg) > 0
            ? (2 * $precisionAvg * $recallAvg) / ($precisionAvg + $recallAvg)
            : 0.0;

        return [
            'precision_at_10' => round($precisionAvg, 4),
            'recall_at_10' => round($recallAvg, 4),
            'f1_at_10' => round($f1, 4),
            'hit_rate_at_10' => round($usersEvaluated > 0 ? $hitCount / $usersEvaluated : 0.0, 4),
            'coverage' => round(count($recommendedUnique) / max(1, count($allowedMovieIds)), 4),
            'usuarios_avaliados' => $usersEvaluated,
        ];
    }

    private function summarizeClusters(
        array $profiles,
        array $userClusters,
        array $genres,
        array $clusterMovieStats,
        array $movies
    ): array {
        $clusterProfiles = [];

        foreach ($profiles as $userId => $profile) {
            $cluster = $userClusters[$userId];
            $clusterProfiles[$cluster][] = $profile;
        }

        ksort($clusterProfiles);
        $summary = [];
        $totalUsers = count($profiles);

        foreach ($clusterProfiles as $cluster => $items) {
            $genreMeans = [];
            foreach ($genres as $genre) {
                $genreMeans[$genre] = round($this->average(array_column($items, $genre)), 4);
            }

            arsort($genreMeans);
            $topGenres = [];
            foreach (array_slice($genreMeans, 0, 5, true) as $genre => $score) {
                $topGenres[] = [
                    'genre' => $genre,
                    'score' => $score,
                ];
            }

            $representativeMovies = $this->topMoviesForCluster($cluster, $clusterMovieStats, $movies);

            $summary[] = [
                'cluster' => $cluster,
                'usuarios' => count($items),
                'percentual_usuarios' => round((count($items) / max(1, $totalUsers)) * 100, 2),
                'top_generos' => $topGenres,
                'representative_movies' => $representativeMovies,
            ];
        }

        return $summary;
    }

    private function buildHighlights(array $trainRatings, array $movies): array
    {
        $genreCounts = [];
        $movieStats = [];

        foreach ($trainRatings as $rating) {
            $movieId = $rating['movie_id'];
            $movie = $movies[$movieId] ?? null;
            if ($movie === null) {
                continue;
            }

            foreach ($movie['genres'] as $genre) {
                $genreCounts[$genre] = ($genreCounts[$genre] ?? 0) + 1;
            }

            $movieStats[$movieId]['sum'] = ($movieStats[$movieId]['sum'] ?? 0.0) + $rating['rating'];
            $movieStats[$movieId]['count'] = ($movieStats[$movieId]['count'] ?? 0) + 1;
        }

        arsort($genreCounts);
        $genreTotal = array_sum($genreCounts);
        $topGenres = [];
        foreach (array_slice($genreCounts, 0, 8, true) as $genre => $count) {
            $topGenres[] = [
                'genre' => $genre,
                'count' => $count,
                'percentual' => round(($count / max(1, $genreTotal)) * 100, 2),
            ];
        }

        $popularMovies = [];
        foreach ($movieStats as $movieId => $stats) {
            $popularMovies[] = [
                'movie_id' => $movieId,
                'title' => $movies[$movieId]['title'],
                'year' => $movies[$movieId]['year'],
                'genres' => implode(', ', $movies[$movieId]['genres']),
                'total_ratings' => $stats['count'],
                'avg_rating' => round($stats['sum'] / $stats['count'], 4),
            ];
        }

        usort($popularMovies, static function (array $left, array $right): int {
            $countComparison = $right['total_ratings'] <=> $left['total_ratings'];
            if ($countComparison !== 0) {
                return $countComparison;
            }

            return $right['avg_rating'] <=> $left['avg_rating'];
        });

        $bestRatedPopular = array_values(array_filter(
            $popularMovies,
            static fn (array $movie): bool => $movie['total_ratings'] >= 50
        ));

        usort($bestRatedPopular, static function (array $left, array $right): int {
            $ratingComparison = $right['avg_rating'] <=> $left['avg_rating'];
            if ($ratingComparison !== 0) {
                return $ratingComparison;
            }

            return $right['total_ratings'] <=> $left['total_ratings'];
        });

        return [
            'top_generos_gerais' => array_slice($topGenres, 0, 6),
            'filmes_mais_avaliados' => array_slice($popularMovies, 0, 6),
            'filmes_melhor_avaliados_populares' => array_slice($bestRatedPopular, 0, 6),
        ];
    }

    private function buildUserSummaries(
        array $profiles,
        array $userClusters,
        array $recommendations,
        array $genres,
        array $userRatingStats
    ): array {
        $users = [];

        foreach ($profiles as $userId => $profile) {
            $rankedGenres = $this->rankGenresWithScores($profile, 5);
            $users[$userId] = [
                'cluster' => $userClusters[$userId],
                'stats' => $userRatingStats[$userId] ?? [
                    'train_count' => 0,
                    'test_count' => 0,
                    'train_average' => 0.0,
                    'relevant_test_count' => 0,
                ],
                'top_generos' => array_column($rankedGenres, 'genre'),
                'profile_scores' => $rankedGenres,
                'recommendations' => $recommendations[$userId] ?? [],
            ];
        }

        ksort($users);

        return $users;
    }

    private function rankGenresWithScores(array $profile, int $limit): array
    {
        arsort($profile);
        $result = [];

        foreach (array_slice($profile, 0, $limit, true) as $genre => $score) {
            $result[] = [
                'genre' => $genre,
                'score' => round($score, 4),
            ];
        }

        return $result;
    }

    private function normalizeVector(array $vector, array $genres): array
    {
        $max = 0.0;
        foreach ($genres as $genre) {
            $max = max($max, $vector[$genre]);
        }

        $divider = $max > 0.0 ? $max : 1.0;
        $normalized = [];
        foreach ($genres as $genre) {
            $normalized[$genre] = $vector[$genre] / $divider;
        }

        return $normalized;
    }

    private function cosineSimilarity(array $left, array $right, array $genres): float
    {
        $dot = 0.0;
        $normLeft = 0.0;
        $normRight = 0.0;

        foreach ($genres as $genre) {
            $leftValue = $left[$genre] ?? 0.0;
            $rightValue = $right[$genre] ?? 0.0;
            $dot += $leftValue * $rightValue;
            $normLeft += $leftValue * $leftValue;
            $normRight += $rightValue * $rightValue;
        }

        if ($normLeft === 0.0 || $normRight === 0.0) {
            return 0.0;
        }

        return $dot / (sqrt($normLeft) * sqrt($normRight));
    }

    private function findMatchedGenres(array $topGenres, array $movieGenres): array
    {
        $topGenreNames = array_column($topGenres, 'genre');
        $matches = array_values(array_intersect($topGenreNames, $movieGenres));

        return array_slice($matches, 0, 3);
    }

    private function buildRecommendationReason(array $matchedGenres, int $cluster, float $contentScore, float $clusterScore): string
    {
        $translatedGenres = GenreTranslator::translateMany($matchedGenres);
        $genrePart = $matchedGenres !== []
            ? 'combina com ' . implode(', ', $translatedGenres)
            : 'combina com o perfil geral do usuário';

        $strongerSignal = $contentScore >= $clusterScore ? 'conteúdo' : 'cluster';

        return sprintf(
            'Filme indicado porque %s e teve reforço pelo %s %d.',
            $genrePart,
            $strongerSignal === 'conteúdo' ? 'perfil de gênero do usuário no cluster' : 'comportamento do cluster',
            $cluster
        );
    }

    private function topMoviesForCluster(int $cluster, array $clusterMovieStats, array $movies): array
    {
        if (!isset($clusterMovieStats[$cluster])) {
            return [];
        }

        $items = [];
        foreach ($clusterMovieStats[$cluster] as $movieId => $stats) {
            if (!isset($movies[$movieId])) {
                continue;
            }

            $items[] = [
                'movie_id' => $movieId,
                'title' => $movies[$movieId]['title'],
                'year' => $movies[$movieId]['year'],
                'genres' => implode(', ', $movies[$movieId]['genres']),
                'score' => $stats['score'],
                'mean' => $stats['mean'],
                'count' => $stats['count'],
            ];
        }

        usort($items, static function (array $left, array $right): int {
            $scoreComparison = $right['score'] <=> $left['score'];
            if ($scoreComparison !== 0) {
                return $scoreComparison;
            }

            return $right['count'] <=> $left['count'];
        });

        return array_slice($items, 0, 4);
    }

    private function average(array $values): float
    {
        if ($values === []) {
            return 0.0;
        }

        return array_sum($values) / count($values);
    }
}
