<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

$projectRoot = dirname(__DIR__);
$datasetPath = $projectRoot . '/data/raw/ml-latest-small';
$databasePath = $projectRoot . '/data/app.sqlite';

$repository = new MovieLensRepository($datasetPath, $databasePath);
$auth = new AuthService($repository);
$appUser = $auth->requireUser();
$localTrailerService = new LocalTrailerService($projectRoot);
$trailerService = new TrailerService($repository);
$movieId = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$selectedUser = (int) ($appUser['profile_user_id'] ?? 1);
$movie = $movieId > 0 ? $repository->getMovieById($movieId) : null;
$profileData = ProfileCatalog::get($selectedUser);

if ($movie === null) {
    http_response_code(404);
    ?>
    <!DOCTYPE html>
    <html lang="pt-BR">
    <head>
        <meta charset="utf-8">
        <title>Filme não encontrado</title>
    </head>
    <body style="font-family:Arial,sans-serif;background:#111;color:#fff;padding:40px;">
        <h1>Filme não encontrado</h1>
        <p>Volte para o catálogo e tente novamente.</p>
        <p><a href="index.php" style="color:#fff;">Voltar ao catálogo</a></p>
    </body>
    </html>
    <?php
    exit;
}

function h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function artworkUrl(int $movieId, string $type = 'poster'): string
{
    return 'artwork.php?id=' . $movieId . '&type=' . $type;
}

function buildMovieBadge(array $movie): ?array
{
    $year = isset($movie['year']) && $movie['year'] !== null ? (int) $movie['year'] : null;
    $totalRatings = isset($movie['total_avaliacoes']) ? (int) $movie['total_avaliacoes'] : 0;
    $avgRating = isset($movie['media_nota']) ? (float) $movie['media_nota'] : 0.0;

    if ($year !== null && $year >= 2015) {
        return ['label' => 'Novo', 'class' => 'selo-novo'];
    }

    if ($totalRatings >= 80 || $avgRating >= 4.2) {
        return ['label' => 'Em alta', 'class' => 'selo-alta'];
    }

    return null;
}

function movieDetailUrl(int $movieId, int $userId): string
{
    return 'filme.php?id=' . $movieId;
}

function renderMovieCard(array $movie, int $userId): string
{
    $movieId = isset($movie['movie_id']) ? (int) $movie['movie_id'] : 0;
    $title = h((string) ($movie['title'] ?? 'Sem título'));
    $year = isset($movie['year']) && $movie['year'] !== null ? h((string) $movie['year']) : '';
    $genres = h((string) ($movie['genres_text_pt'] ?? $movie['genres_text'] ?? ''));
    $poster = h(artworkUrl($movieId, 'poster'));
    $link = h(movieDetailUrl($movieId, $userId));
    $badge = buildMovieBadge($movie);
    $badgeHtml = $badge !== null
        ? '<span class="cartao-selo ' . h($badge['class']) . '">' . h($badge['label']) . '</span>'
        : '';
    $rating = isset($movie['media_nota'])
        ? '<span class="cartao-meta-item estrela-nota">★ ' . h(number_format((float) $movie['media_nota'], 1, ',', '.')) . '</span>'
        : '';
    $reviews = isset($movie['total_avaliacoes'])
        ? '<span class="cartao-meta-item">' . h((string) $movie['total_avaliacoes']) . ' avaliações</span>'
        : '';

    return <<<HTML
    <article class="cartao-filme" data-detail-url="{$link}" tabindex="0">
        <div class="cartao-poster">
            <img src="{$poster}" alt="Capa de {$title}">
            {$badgeHtml}
        </div>
        <div class="cartao-info">
            <h3>{$title}</h3>
            <p class="cartao-subtitulo">{$year}</p>
            <p class="cartao-generos">{$genres}</p>
            <div class="cartao-meta">{$rating}{$reviews}</div>
        </div>
    </article>
HTML;
}

$genres = $movie['genres'] ?? [];
$badge = buildMovieBadge($movie);
$poster = artworkUrl((int) $movie['movie_id'], 'poster');
$backdrop = artworkUrl((int) $movie['movie_id'], 'backdrop');
$related = $repository->getMoviesByGenresExcluding($genres, [(int) $movie['movie_id']], 12);
$localTrailer = $localTrailerService->resolve($movie);
$trailer = $trailerService->resolve((int) $movie['movie_id']);
$trailerEmbedUrl = (string) ($trailer['embed_url'] ?? '');
$localTrailerUrl = (string) ($localTrailer['url'] ?? 'media/trailer_demo_cinemax.mp4');
$hasSpecificLocalTrailer = ($localTrailer['mode'] ?? '') === 'local_movie';
$trailerActionUrl = (string) (($trailer['search_url_pt'] ?? '') !== ''
    ? $trailer['search_url_pt']
    : (($trailer['watch_url'] ?? '') !== ''
        ? $trailer['watch_url']
        : ($trailer['search_url'] ?? '#')));
$synopsis = 'Filme recomendado para quem gosta de ' .
    mb_strtolower((string) ($movie['genres_text_pt'] ?? 'grandes histórias'), 'UTF-8') .
    ', com presença forte no catálogo e perfil de audiência consistente.';
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= h((string) $movie['title']) ?> | CineMax</title>
    <style>
        :root {
            --bg: #080808;
            --painel: rgba(18, 18, 18, 0.9);
            --linha: rgba(255, 255, 255, 0.08);
            --texto: #f5f5f5;
            --texto-fraco: #b3b3b3;
            --vermelho: #e50914;
        }

        * { box-sizing: border-box; }
        body {
            margin: 0;
            font-family: "Helvetica Neue", Helvetica, Arial, sans-serif;
            background:
                linear-gradient(180deg, rgba(0,0,0,0.18), rgba(0,0,0,0.92)),
                linear-gradient(90deg, rgba(0,0,0,0.92), rgba(0,0,0,0.58)),
                url('<?= h($backdrop) ?>') center/cover fixed no-repeat;
            color: var(--texto);
        }

        a { color: inherit; text-decoration: none; }
        img { display: block; width: 100%; }

        .topo {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            padding: 20px 28px;
            background: linear-gradient(180deg, rgba(0,0,0,0.88), rgba(0,0,0,0.28));
            position: sticky;
            top: 0;
            z-index: 20;
            backdrop-filter: blur(8px);
        }

        .logo {
            font-size: 2rem;
            font-weight: 900;
            letter-spacing: 0.08em;
            color: var(--vermelho);
        }

        .botao {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 12px 18px;
            border-radius: 999px;
            background: #fff;
            color: #111;
            font-weight: 700;
        }

        .conteudo {
            padding: 30px 28px 54px;
        }

        .hero {
            display: grid;
            grid-template-columns: 280px minmax(0, 1fr);
            gap: 28px;
            align-items: end;
            min-height: 72vh;
        }

        .poster {
            border-radius: 22px;
            overflow: hidden;
            border: 1px solid rgba(255,255,255,0.08);
            box-shadow: 0 28px 60px rgba(0,0,0,0.45);
            background: #000;
        }

        .info {
            max-width: 840px;
        }

        .selo {
            display: inline-flex;
            padding: 7px 12px;
            border-radius: 999px;
            font-weight: 800;
            font-size: 0.82rem;
            margin-bottom: 18px;
        }

        .selo-novo {
            background: rgba(16, 185, 129, 0.96);
            color: #07130f;
        }

        .selo-alta {
            background: rgba(234, 179, 8, 0.96);
            color: #201507;
        }

        h1 {
            margin: 0;
            font-size: clamp(2.8rem, 6vw, 5rem);
            line-height: 0.95;
            text-transform: uppercase;
        }

        .meta {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin: 18px 0;
        }

        .meta span,
        .tag {
            padding: 8px 12px;
            border-radius: 999px;
            background: rgba(255,255,255,0.1);
            border: 1px solid rgba(255,255,255,0.08);
        }

        .descricao {
            max-width: 62ch;
            color: #ececec;
            line-height: 1.7;
            font-size: 1.02rem;
        }

        .blocos {
            display: grid;
            grid-template-columns: 1.05fr 0.95fr;
            gap: 18px;
            margin-top: 24px;
        }

        .painel {
            background: var(--painel);
            border: 1px solid var(--linha);
            border-radius: 22px;
            padding: 22px;
            box-shadow: 0 22px 60px rgba(0,0,0,0.35);
        }

        .painel h2 {
            margin: 0 0 14px;
            font-size: 1.3rem;
        }

        .painel-intro {
            margin: -2px 0 14px;
            color: var(--texto-fraco);
            line-height: 1.6;
        }

        .lista-tags {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
        }

        .trilho {
            display: grid;
            grid-auto-flow: column;
            grid-auto-columns: 210px;
            gap: 16px;
            overflow-x: auto;
            padding: 12px 4px 16px;
        }

        .trailer-box {
            position: relative;
            aspect-ratio: 16 / 9;
            border-radius: 22px;
            overflow: hidden;
            background: #000;
            border: 1px solid rgba(255,255,255,0.08);
            box-shadow: 0 22px 60px rgba(0,0,0,0.35);
        }

        .trailer-box iframe {
            width: 100%;
            height: 100%;
            border: 0;
        }

        .trailer-box video {
            width: 100%;
            height: 100%;
            object-fit: cover;
            background: #000;
        }

        .trailer-shell {
            position: relative;
            width: 100%;
            height: 100%;
            background:
                linear-gradient(180deg, rgba(0,0,0,0.24), rgba(0,0,0,0.82)),
                url('<?= h($backdrop) ?>') center/cover no-repeat;
            display: grid;
            place-items: center;
            text-align: center;
            padding: 28px;
        }

        .trailer-shell strong {
            display: block;
            margin-bottom: 10px;
            font-size: 1.3rem;
        }

        .trailer-acoes {
            display: flex;
            justify-content: center;
            gap: 12px;
            flex-wrap: wrap;
            margin-top: 18px;
        }

        .botao-secundario {
            background: rgba(255,255,255,0.08);
            color: #fff;
            border: 1px solid rgba(255,255,255,0.14);
        }

        .trailer-fallback {
            display: grid;
            place-items: center;
            min-height: 280px;
            text-align: center;
            padding: 24px;
            background: linear-gradient(180deg, rgba(20,20,20,0.94), rgba(7,7,7,1));
        }

        .trailer-fallback p {
            margin: 0 0 16px;
            color: var(--texto-fraco);
            line-height: 1.6;
        }

        .trailer-fallback strong {
            display: block;
            margin-bottom: 10px;
            font-size: 1.2rem;
        }

        .cartao-filme {
            background: #141414;
            border: 1px solid rgba(255,255,255,0.06);
            border-radius: 18px;
            overflow: hidden;
            cursor: pointer;
            transition: transform 220ms ease, border-color 220ms ease, box-shadow 220ms ease;
        }

        .cartao-filme:hover {
            transform: translateY(-10px) scale(1.04);
            border-color: rgba(229, 9, 20, 0.55);
            box-shadow: 0 24px 48px rgba(0, 0, 0, 0.5);
        }

        .cartao-poster {
            position: relative;
            aspect-ratio: 2 / 3;
            background: #000;
            overflow: hidden;
        }

        .cartao-poster img {
            height: 100%;
            object-fit: cover;
        }

        .cartao-selo {
            position: absolute;
            top: 12px;
            left: 12px;
            padding: 7px 10px;
            border-radius: 999px;
            font-size: 0.78rem;
            font-weight: 800;
        }

        .cartao-info h3 {
            margin: 0;
            font-size: 1rem;
        }

        .cartao-info {
            padding: 14px;
        }

        .cartao-subtitulo,
        .cartao-generos,
        .cartao-meta {
            margin: 8px 0 0;
            color: var(--texto-fraco);
            font-size: 0.9rem;
        }

        .cartao-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
        }

        .cartao-meta-item {
            padding: 6px 9px;
            border-radius: 999px;
            background: rgba(255,255,255,0.06);
        }

        .estrela-nota {
            color: #ffd54a;
            font-weight: 700;
        }

        @media (max-width: 900px) {
            .hero,
            .blocos {
                grid-template-columns: 1fr;
            }

            .poster {
                max-width: 320px;
            }

            .conteudo {
                padding: 24px 18px 40px;
            }
        }
    </style>
</head>
<body>
    <header class="topo">
        <div class="logo">CINEMAX</div>
        <a class="botao" href="index.php">Voltar ao catálogo</a>
    </header>

    <main class="conteudo">
        <section class="hero">
            <div class="poster">
                <img src="<?= h($poster) ?>" alt="Capa de <?= h((string) $movie['title']) ?>">
            </div>
            <div class="info">
                <?php if ($badge !== null): ?>
                    <span class="selo <?= h($badge['class']) ?>"><?= h($badge['label']) ?></span>
                <?php endif; ?>
                <h1><?= h((string) $movie['title']) ?></h1>
                <div class="meta">
                    <?php if (isset($movie['year']) && $movie['year'] !== null): ?>
                        <span><?= h((string) $movie['year']) ?></span>
                    <?php endif; ?>
                    <?php if (isset($movie['media_nota']) && $movie['media_nota'] !== null): ?>
                        <span>★ <?= h(number_format((float) $movie['media_nota'], 1, ',', '.')) ?></span>
                    <?php endif; ?>
                    <span><?= h((string) ($movie['total_avaliacoes'] ?? 0)) ?> avaliações</span>
                </div>
                <p class="descricao"><?= h($synopsis) ?></p>

                <div class="blocos">
                    <section class="painel">
                        <h2>Detalhes do filme</h2>
                        <div class="lista-tags">
                            <?php foreach (($movie['genres_pt'] ?? []) as $genre): ?>
                                <span class="tag"><?= h((string) $genre) ?></span>
                            <?php endforeach; ?>
                            <?php if (!empty($movie['imdb_id'])): ?>
                                <span class="tag">IMDb: <?= h((string) $movie['imdb_id']) ?></span>
                            <?php endif; ?>
                            <?php if (!empty($movie['tmdb_id'])): ?>
                                <span class="tag">TMDB: <?= h((string) $movie['tmdb_id']) ?></span>
                            <?php endif; ?>
                        </div>
                    </section>

                    <section class="painel">
                        <h2>Resumo rápido</h2>
                        <div class="lista-tags">
                            <span class="tag">Título em destaque</span>
                            <span class="tag">Catálogo com imagens reais</span>
                            <span class="tag"><?= h((string) $appUser['nome']) ?></span>
                            <span class="tag"><?= h((string) ($profileData['nome'] ?? ('Perfil ' . $selectedUser))) ?></span>
                        </div>
                    </section>
                </div>
            </div>
        </section>

        <section class="painel" style="margin-top:28px;">
            <h2>Trailer</h2>
            <?php if ($hasSpecificLocalTrailer): ?>
                <div class="trailer-box">
                    <video controls playsinline preload="metadata" poster="<?= h($backdrop) ?>">
                        <source src="<?= h($localTrailerUrl) ?>" type="video/mp4">
                        Seu navegador não conseguiu abrir o trailer local.
                    </video>
                </div>
                <div class="lista-tags" style="margin-top:14px;">
                    <span class="tag">Trailer local do filme carregado no CineMax</span>
                    <span class="tag"><?= h((string) ($localTrailer['filename'] ?? 'arquivo local')) ?></span>
                </div>
            <?php elseif ($trailerEmbedUrl !== ''): ?>
                <div class="trailer-box" id="trailer-player" data-embed-url="<?= h($trailerEmbedUrl) ?>">
                    <div class="trailer-shell">
                        <div>
                            <strong>Assista ao trailer oficial</strong>
                            <p>Abra o trailer dentro do CineMax e, se preferir, use a opção externa para ver em outra aba.</p>
                            <div class="trailer-acoes">
                                <button class="botao" id="trailer-play" type="button">Assistir aqui</button>
                                <a class="botao botao-secundario" href="<?= h($trailerActionUrl) ?>" target="_blank" rel="noopener noreferrer">Abrir fora do site</a>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="lista-tags" style="margin-top:14px;">
                    <span class="tag">Trailer oficial disponível no CineMax</span>
                    <span class="tag">Opção externa disponível</span>
                </div>
            <?php else: ?>
                <div class="trailer-box">
                    <video controls playsinline preload="metadata" poster="<?= h($backdrop) ?>">
                        <source src="<?= h($localTrailerUrl) ?>" type="video/mp4">
                        Seu navegador não conseguiu abrir o trailer demonstrativo.
                    </video>
                </div>
                <div class="lista-tags" style="margin-top:14px;">
                    <span class="tag">Trailer demonstrativo do CineMax</span>
                    <span class="tag">Estrutura pronta para substituir por trailer local real</span>
                    <a class="tag" href="<?= h($trailerActionUrl) ?>" target="_blank" rel="noopener noreferrer">Buscar trailer real fora do site</a>
                </div>
            <?php endif; ?>
        </section>

        <section class="painel" style="margin-top:28px;">
            <h2>Recomendados porque você assistiu este trailer</h2>
            <p class="painel-intro">Esses títulos foram separados por semelhança de gênero e perfil, para você continuar vendo filmes parecidos.</p>
            <?php if ($related !== []): ?>
                <div class="trilho">
                    <?php foreach ($related as $relatedMovie): ?>
                        <?= renderMovieCard($relatedMovie, $selectedUser) ?>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="lista-tags">
                    <span class="tag">Não encontrei filmes parecidos neste momento.</span>
                </div>
            <?php endif; ?>
        </section>
    </main>

    <script>
        const trailerPlay = document.querySelector('#trailer-play');
        const trailerPlayer = document.querySelector('#trailer-player');

        if (trailerPlay && trailerPlayer) {
            trailerPlay.addEventListener('click', () => {
                const embedUrl = trailerPlayer.dataset.embedUrl;
                if (!embedUrl) {
                    return;
                }

                trailerPlayer.innerHTML = `
                    <iframe
                        src="${embedUrl}&autoplay=1"
                        title="Trailer do filme"
                        loading="lazy"
                        allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share"
                        allowfullscreen></iframe>
                `;
            }, { once: true });
        }

        document.addEventListener('click', (event) => {
            const card = event.target.closest('.cartao-filme');
            if (!card) {
                return;
            }

            const link = card.dataset.detailUrl;
            if (link) {
                window.location.href = link;
            }
        });

        document.addEventListener('keydown', (event) => {
            if (event.key !== 'Enter') {
                return;
            }

            const card = event.target.closest('.cartao-filme');
            if (!card) {
                return;
            }

            const link = card.dataset.detailUrl;
            if (link) {
                window.location.href = link;
            }
        });
    </script>
</body>
</html>
