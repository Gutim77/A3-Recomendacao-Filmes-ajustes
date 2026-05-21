<?php

declare(strict_types=1);

final class KMeans
{
    private array $centroids = [];
    private array $labels = [];

    public function __construct(
        private readonly int $clusters,
        private readonly int $maxIterations = 100,
        private readonly int $seed = 42
    ) {
    }

    public function fit(array $samples): void
    {
        if ($samples === []) {
            throw new InvalidArgumentException('Não há amostras para clusterizar.');
        }

        $points = array_values($samples);
        $totalSamples = count($points);

        if ($this->clusters < 2 || $this->clusters > $totalSamples) {
            throw new InvalidArgumentException('Número de clusters inválido.');
        }

        $this->centroids = $this->initializeCentroids($points);
        $labels = array_fill(0, $totalSamples, 0);

        for ($iteration = 0; $iteration < $this->maxIterations; $iteration++) {
            $changed = false;

            foreach ($points as $index => $point) {
                $bestCluster = 0;
                $bestDistance = INF;

                foreach ($this->centroids as $clusterIndex => $centroid) {
                    $distance = self::euclideanDistance($point, $centroid);

                    if ($distance < $bestDistance) {
                        $bestDistance = $distance;
                        $bestCluster = $clusterIndex;
                    }
                }

                if ($labels[$index] !== $bestCluster) {
                    $labels[$index] = $bestCluster;
                    $changed = true;
                }
            }

            $updatedCentroids = $this->recalculateCentroids($points, $labels);
            if ($updatedCentroids === $this->centroids && !$changed) {
                break;
            }

            $this->centroids = $updatedCentroids;
        }

        $this->labels = $labels;
    }

    public function getLabels(): array
    {
        return $this->labels;
    }

    public function getCentroids(): array
    {
        return $this->centroids;
    }

    public static function silhouetteScore(array $samples, array $labels): float
    {
        $points = array_values($samples);
        if (count($points) < 3) {
            return 0.0;
        }

        $clusters = [];
        foreach ($labels as $index => $label) {
            $clusters[$label][] = $index;
        }

        $scores = [];
        foreach ($points as $index => $point) {
            $label = $labels[$index];
            $inCluster = $clusters[$label] ?? [];

            if (count($inCluster) <= 1) {
                $scores[] = 0.0;
                continue;
            }

            $a = self::averageDistanceToCluster($index, $points, $inCluster);
            $b = INF;

            foreach ($clusters as $otherLabel => $members) {
                if ($otherLabel === $label || $members === []) {
                    continue;
                }

                $distance = self::averageDistanceToCluster($index, $points, $members);
                if ($distance < $b) {
                    $b = $distance;
                }
            }

            if (!is_finite($b) || max($a, $b) === 0.0) {
                $scores[] = 0.0;
                continue;
            }

            $scores[] = ($b - $a) / max($a, $b);
        }

        return array_sum($scores) / count($scores);
    }

    public static function euclideanDistance(array $a, array $b): float
    {
        $sum = 0.0;
        foreach ($a as $index => $value) {
            $delta = $value - $b[$index];
            $sum += $delta * $delta;
        }

        return sqrt($sum);
    }

    private function initializeCentroids(array $points): array
    {
        $indices = range(0, count($points) - 1);
        mt_srand($this->seed);
        shuffle($indices);

        $centroids = [];
        for ($i = 0; $i < $this->clusters; $i++) {
            $centroids[] = $points[$indices[$i]];
        }

        return $centroids;
    }

    private function recalculateCentroids(array $points, array $labels): array
    {
        $dimensions = count($points[0]);
        $sums = array_fill(0, $this->clusters, array_fill(0, $dimensions, 0.0));
        $counts = array_fill(0, $this->clusters, 0);

        foreach ($points as $index => $point) {
            $label = $labels[$index];
            $counts[$label]++;

            foreach ($point as $dimension => $value) {
                $sums[$label][$dimension] += $value;
            }
        }

        $centroids = [];
        foreach ($sums as $clusterIndex => $sumVector) {
            if ($counts[$clusterIndex] === 0) {
                $centroids[$clusterIndex] = $this->centroids[$clusterIndex];
                continue;
            }

            $centroids[$clusterIndex] = array_map(
                static fn (float $value): float => $value / $counts[$clusterIndex],
                $sumVector
            );
        }

        return $centroids;
    }

    private static function averageDistanceToCluster(int $sourceIndex, array $points, array $clusterMemberIndices): float
    {
        $distances = [];

        foreach ($clusterMemberIndices as $memberIndex) {
            if ($memberIndex === $sourceIndex) {
                continue;
            }

            $distances[] = self::euclideanDistance($points[$sourceIndex], $points[$memberIndex]);
        }

        if ($distances === []) {
            return 0.0;
        }

        return array_sum($distances) / count($distances);
    }
}
