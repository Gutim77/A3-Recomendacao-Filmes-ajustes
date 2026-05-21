<?php

declare(strict_types=1);

require __DIR__ . '/src/bootstrap.php';

$projectRoot = __DIR__;
$datasetPath = $projectRoot . '/data/raw/ml-latest-small';
$databasePath = $projectRoot . '/data/app.sqlite';
$processedPath = $projectRoot . '/data/processed';
$resultsPath = $projectRoot . '/results';

if (!is_dir($datasetPath)) {
    fwrite(STDERR, "Dataset não encontrado em {$datasetPath}\n");
    exit(1);
}

if (!is_dir($processedPath)) {
    mkdir($processedPath, 0777, true);
}

if (!is_dir($resultsPath)) {
    mkdir($resultsPath, 0777, true);
}

$repository = new MovieLensRepository($datasetPath, $databasePath);
$recommender = new MovieRecommender($repository);
$analysis = $recommender->runAnalysis();

$analysisJson = json_encode($analysis, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
file_put_contents($processedPath . '/analysis.json', $analysisJson);
file_put_contents($resultsPath . '/metricas.json', json_encode($analysis['metrics'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
file_put_contents($resultsPath . '/destaques.json', json_encode($analysis['highlights'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
file_put_contents(
    $resultsPath . '/resumo_modelo.json',
    json_encode(
        [
            'dataset' => $analysis['dataset'],
            'model' => $analysis['model'],
            'metrics' => $analysis['metrics'],
            'clusters' => $analysis['clusters'],
        ],
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
    )
);

$sampleUserId = $analysis['sample_user_id'];
$sampleUser = $analysis['users'][$sampleUserId] ?? [];
$sampleRecommendations = $sampleUser['recommendations'] ?? [];
file_put_contents(
    $resultsPath . '/recomendacoes_usuario_exemplo.json',
    json_encode(
        [
            'user_id' => $sampleUserId,
            'user' => $sampleUser,
            'recommendations' => $sampleRecommendations,
        ],
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
    )
);

echo "Análise gerada com sucesso.\n";
echo "Usuários processados: {$analysis['dataset']['usuarios']}\n";
echo "Filmes considerados: {$analysis['dataset']['filmes_considerados']}\n";
echo "Banco de dados: {$analysis['dataset']['banco_de_dados']}\n";
echo "Melhor k: {$analysis['model']['melhor_k']}\n";
echo "Silhouette final: {$analysis['model']['silhouette_final']}\n";
echo "Precision@10: {$analysis['metrics']['precision_at_10']}\n";
echo "Recall@10: {$analysis['metrics']['recall_at_10']}\n";
echo "F1@10: {$analysis['metrics']['f1_at_10']}\n";
echo "Hit Rate@10: {$analysis['metrics']['hit_rate_at_10']}\n";
echo "Coverage: {$analysis['metrics']['coverage']}\n";
