<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

$projectRoot = dirname(__DIR__);
$datasetPath = $projectRoot . '/data/raw/ml-latest-small';
$databasePath = $projectRoot . '/data/app.sqlite';

$repository = new MovieLensRepository($datasetPath, $databasePath);
$auth = new AuthService($repository);
$auth->logout();

header('Location: login.php');
exit;
