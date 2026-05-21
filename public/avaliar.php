<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

$projectRoot = dirname(__DIR__);
$datasetPath = $projectRoot . '/data/raw/ml-latest-small';
$databasePath = $projectRoot . '/data/app.sqlite';
$analysisPath = $projectRoot . '/data/processed/analysis.json';

$repository = new MovieLensRepository($datasetPath, $databasePath);
$auth = new AuthService($repository);
$appUser = $auth->requireUser();
$profiler = new PreferenceProfiler($analysisPath);
$aiProfile = $repository->getAppUserAiProfile((int) $appUser['id']);

if ($aiProfile !== null && $aiProfile['onboarding_completed']) {
    header('Location: index.php');
    exit;
}

$selectedGenres = $aiProfile['selected_genres'] ?? [];
if ($selectedGenres === []) {
    header('Location: cadastro.php');
    exit;
}

$candidateMovies = $repository->getMoviesByGenresExcluding($selectedGenres, [], 10);
$usedIds = [];
$movies = [];

foreach ($candidateMovies as $movie) {
    $movieId = (int) ($movie['movie_id'] ?? 0);
    if ($movieId <= 0 || isset($usedIds[$movieId])) {
        continue;
    }

    $movies[] = $movie;
    $usedIds[$movieId] = true;
    if (count($movies) >= 5) {
        break;
    }
}

if (count($movies) < 5) {
    $extras = $repository->getPopularMoviesExcluding(array_keys($usedIds), 5 - count($movies));
    foreach ($extras as $movie) {
        $movieId = (int) ($movie['movie_id'] ?? 0);
        if ($movieId <= 0 || isset($usedIds[$movieId])) {
            continue;
        }

        $movies[] = $movie;
        $usedIds[$movieId] = true;
        if (count($movies) >= 5) {
            break;
        }
    }
}

$erro = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $movieIds = array_values(array_unique(array_map(
        'intval',
        is_array($_POST['movie_ids'] ?? null) ? $_POST['movie_ids'] : []
    )));
    $ratingsInput = is_array($_POST['ratings'] ?? null) ? $_POST['ratings'] : [];

    if (count($movieIds) < 5) {
        $erro = 'Envie as 5 avaliações para refinar a IA.';
    } else {
        $ratedMovies = [];
        $ratingsToSave = [];

        foreach ($movieIds as $movieId) {
            $rating = isset($ratingsInput[$movieId]) ? (float) $ratingsInput[$movieId] : 0.0;
            if ($rating < 1 || $rating > 5) {
                $erro = 'Avalie todos os 5 filmes com notas de 1 a 5.';
                break;
            }

            $movie = $repository->getMovieById($movieId);
            if ($movie === null) {
                $erro = 'Um dos filmes enviados não foi encontrado.';
                break;
            }

            $ratedMovies[] = [
                'movie_id' => $movieId,
                'genres' => $movie['genres'] ?? [],
                'rating' => $rating,
            ];
            $ratingsToSave[] = [
                'movie_id' => $movieId,
                'rating' => $rating,
            ];
        }

        if ($erro === '') {
            $inference = $profiler->inferProfile($selectedGenres, $ratedMovies);
            $repository->saveAppUserMovieRatings((int) $appUser['id'], $ratingsToSave);
            $repository->updateAppUserProfileUserId((int) $appUser['id'], (int) $inference['profile_user_id']);
            $repository->saveAppUserAiProfile((int) $appUser['id'], $inference, true);
            $_SESSION['cinemax_ai_flash'] = $inference;
            header('Location: index.php');
            exit;
        }
    }
}

function h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function artworkUrl(int $movieId, string $type = 'poster'): string
{
    return 'artwork.php?id=' . $movieId . '&type=' . $type;
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Avaliar filmes | CineMax</title>
    <style>
        :root {
            --bg: #090909;
            --painel: rgba(15, 15, 15, 0.92);
            --linha: rgba(255,255,255,0.1);
            --texto: #f4f4f4;
            --texto-fraco: #b3b3b3;
            --vermelho: #e50914;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            font-family: "Helvetica Neue", Helvetica, Arial, sans-serif;
            color: var(--texto);
            background:
                linear-gradient(180deg, rgba(0,0,0,0.5), rgba(0,0,0,0.88)),
                radial-gradient(circle at top right, rgba(229, 9, 20, 0.22), transparent 24%),
                linear-gradient(135deg, #171717, #070707 65%);
            padding: 28px;
        }
        .wrap {
            width: min(1100px, 100%);
            margin: 0 auto;
        }
        .topo {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            margin-bottom: 22px;
        }
        .logo {
            font-size: 2rem;
            font-weight: 900;
            letter-spacing: 0.08em;
            color: var(--vermelho);
        }
        .painel {
            background: var(--painel);
            border: 1px solid var(--linha);
            border-radius: 24px;
            padding: 24px;
            box-shadow: 0 28px 70px rgba(0,0,0,0.36);
        }
        .tags {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            margin: 14px 0 0;
        }
        .tags span {
            border-radius: 999px;
            padding: 8px 12px;
            background: rgba(229, 9, 20, 0.16);
            border: 1px solid rgba(229, 9, 20, 0.35);
        }
        .grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 18px;
            margin-top: 22px;
        }
        .card {
            border: 1px solid var(--linha);
            border-radius: 20px;
            overflow: hidden;
            background: rgba(255,255,255,0.03);
        }
        .card img {
            width: 100%;
            display: block;
            aspect-ratio: 2 / 3;
            object-fit: cover;
            background: #111;
        }
        .info {
            padding: 14px;
        }
        .info h3 {
            margin: 0 0 8px;
            font-size: 1rem;
        }
        .info p {
            margin: 0 0 12px;
            color: var(--texto-fraco);
            line-height: 1.5;
            min-height: 48px;
        }
        select {
            width: 100%;
            border-radius: 12px;
            border: 1px solid var(--linha);
            background: rgba(255,255,255,0.06);
            color: var(--texto);
            padding: 12px;
            font: inherit;
        }
        button {
            margin-top: 22px;
            width: 100%;
            border: 0;
            border-radius: 16px;
            padding: 14px 16px;
            font: inherit;
            font-weight: 800;
            cursor: pointer;
            background: linear-gradient(135deg, var(--vermelho), #b1060f);
            color: #fff;
        }
        .erro {
            margin-top: 16px;
            padding: 12px 14px;
            border-radius: 14px;
            background: rgba(229, 9, 20, 0.15);
            border: 1px solid rgba(229, 9, 20, 0.35);
            color: #ffd8db;
        }
    </style>
</head>
<body>
    <div class="wrap">
        <div class="topo">
            <div class="logo">CINEMAX</div>
        </div>

        <main class="painel">
            <h1>Mais 1 passo para a IA te conhecer melhor</h1>
            <p>A IA já detectou seus gostos iniciais. Agora avalie 5 filmes para refinar ainda mais as recomendações e deixar o perfil mais convincente na apresentação.</p>
            <div class="tags">
                <?php foreach ($selectedGenres as $genre): ?>
                    <span><?= h(GenreTranslator::translate((string) $genre)) ?></span>
                <?php endforeach; ?>
            </div>

            <?php if ($erro !== ''): ?>
                <div class="erro"><?= h($erro) ?></div>
            <?php endif; ?>

            <form method="post">
                <div class="grid">
                    <?php foreach ($movies as $movie): ?>
                        <?php $movieId = (int) $movie['movie_id']; ?>
                        <article class="card">
                            <img src="<?= h(artworkUrl($movieId)) ?>" alt="Capa de <?= h((string) $movie['title']) ?>">
                            <div class="info">
                                <h3><?= h((string) $movie['title']) ?></h3>
                                <p><?= h((string) ($movie['genres_text_pt'] ?? '')) ?></p>
                                <input type="hidden" name="movie_ids[]" value="<?= $movieId ?>">
                                <select name="ratings[<?= $movieId ?>]" required>
                                    <option value="">Dê uma nota</option>
                                    <option value="1">1 estrela</option>
                                    <option value="2">2 estrelas</option>
                                    <option value="3">3 estrelas</option>
                                    <option value="4">4 estrelas</option>
                                    <option value="5">5 estrelas</option>
                                </select>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>

                <button type="submit">Finalizar análise da IA</button>
            </form>
        </main>
    </div>
</body>
</html>
