<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

$projectRoot = dirname(__DIR__);
$datasetPath = $projectRoot . '/data/raw/ml-latest-small';
$databasePath = $projectRoot . '/data/app.sqlite';

$movieId = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$type = (string) ($_GET['type'] ?? 'poster');
$type = $type === 'backdrop' ? 'backdrop' : 'poster';

$repository = new MovieLensRepository($datasetPath, $databasePath);
$service = new ArtworkService($repository);
$result = $service->resolve($movieId, $type);

if ($result['mode'] === 'redirect') {
    header('Cache-Control: public, max-age=86400');
    header('Location: ' . $result['url'], true, 302);
    exit;
}

header('Content-Type: ' . ($result['content_type'] ?? 'image/svg+xml; charset=utf-8'));
header('Cache-Control: public, max-age=3600');
echo $result['content'];
