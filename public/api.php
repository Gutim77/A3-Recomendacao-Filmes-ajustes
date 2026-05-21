<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

$projectRoot = dirname(__DIR__);
$analysisPath = $projectRoot . '/data/processed/analysis.json';
$datasetPath = $projectRoot . '/data/raw/ml-latest-small';
$databasePath = $projectRoot . '/data/app.sqlite';

header('Content-Type: application/json; charset=utf-8');

if (!is_file($analysisPath)) {
    http_response_code(500);
    echo json_encode(
        ['erro' => 'Arquivo de análise não encontrado. Execute php run_analysis.php primeiro.'],
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
    );
    exit;
}

$repository = new MovieLensRepository($datasetPath, $databasePath);
$analysis = json_decode((string) file_get_contents($analysisPath), true, 512, JSON_THROW_ON_ERROR);
$acao = (string) ($_GET['acao'] ?? 'resumo');

$traduzirUsuario = static function (array $user): array {
    $user['top_generos_pt'] = GenreTranslator::translateMany($user['top_generos'] ?? []);
    $user['profile_scores_pt'] = array_map(
        static function (array $item): array {
            return [
                'genero' => GenreTranslator::translate((string) $item['genre']),
                'pontuacao' => $item['score'],
            ];
        },
        $user['profile_scores'] ?? []
    );

    $user['recommendations'] = array_map(
        static function (array $movie): array {
            $generos = array_filter(array_map('trim', explode(',', (string) ($movie['genres'] ?? ''))));
            $movie['generos_pt'] = GenreTranslator::translateMany($generos);
            $movie['matched_genres_pt'] = GenreTranslator::translateMany($movie['matched_genres'] ?? []);
            return $movie;
        },
        $user['recommendations'] ?? []
    );

    return $user;
};

switch ($acao) {
    case 'filme':
        $movieId = isset($_GET['id']) ? (int) $_GET['id'] : 0;
        $filme = $movieId > 0 ? $repository->getMovieById($movieId) : null;

        if ($filme === null) {
            http_response_code(404);
            echo json_encode(['erro' => 'Filme não encontrado.'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
            exit;
        }

        $badge = null;
        $year = $filme['year'] ?? null;
        $totalRatings = $filme['total_avaliacoes'] ?? 0;
        $avgRating = $filme['media_nota'] ?? 0.0;

        if ($year !== null && (int) $year >= 2015) {
            $badge = ['label' => 'Novo', 'class' => 'selo-novo'];
        } elseif ((int) $totalRatings >= 80 || (float) $avgRating >= 4.2) {
            $badge = ['label' => 'Em alta', 'class' => 'selo-alta'];
        }

        echo json_encode(
            [
                'filme' => array_merge($filme, ['badge' => $badge]),
            ],
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
        );
        break;

    case 'usuario':
        $userId = isset($_GET['user']) ? (int) $_GET['user'] : (int) $analysis['sample_user_id'];
        $limit = isset($_GET['limit']) ? max(1, min(20, (int) $_GET['limit'])) : 10;

        if (!isset($analysis['users'][$userId])) {
            http_response_code(404);
            echo json_encode(['erro' => 'Usuário não encontrado.'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
            exit;
        }

        $user = $traduzirUsuario($analysis['users'][$userId]);
        $user['recommendations'] = array_slice($user['recommendations'], 0, $limit);

        echo json_encode(
            [
                'gerado_em' => $analysis['generated_at'],
                'user_id' => $userId,
                'usuario' => $user,
                'modelo' => $analysis['model'],
                'metricas' => $analysis['metrics'],
            ],
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
        );
        break;

    case 'buscar':
        $query = trim((string) ($_GET['q'] ?? ''));
        $resultados = $query !== '' ? $repository->searchMovies($query, 24) : [];
        echo json_encode(
            [
                'consulta' => $query,
                'resultados' => $resultados,
            ],
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
        );
        break;

    case 'catalogo':
        echo json_encode(
            [
                'em_alta' => $repository->getPopularMovies(18),
                'lancamentos' => $repository->getRecentMovies(18),
            ],
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
        );
        break;

    default:
        echo json_encode(
            [
                'gerado_em' => $analysis['generated_at'],
                'dataset' => $analysis['dataset'],
                'modelo' => $analysis['model'],
                'metricas' => $analysis['metrics'],
                'clusters' => $analysis['clusters'],
                'sample_user_id' => $analysis['sample_user_id'],
                'rotas' => [
                    'usuario' => 'api.php?acao=usuario&user=1',
                    'filme' => 'api.php?acao=filme&id=1',
                    'buscar' => 'api.php?acao=buscar&q=toy',
                    'catalogo' => 'api.php?acao=catalogo',
                ],
            ],
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
        );
        break;
}
