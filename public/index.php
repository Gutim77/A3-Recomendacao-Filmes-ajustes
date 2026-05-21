<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

$projectRoot = dirname(__DIR__);
$analysisPath = $projectRoot . '/data/processed/analysis.json';
$datasetPath = $projectRoot . '/data/raw/ml-latest-small';
$databasePath = $projectRoot . '/data/app.sqlite';

$repository = new MovieLensRepository($datasetPath, $databasePath);
$auth = new AuthService($repository);
$appUser = $auth->requireUser();
$appUserAiProfile = $repository->getAppUserAiProfile((int) $appUser['id']);
$analysis = is_file($analysisPath)
    ? json_decode((string) file_get_contents($analysisPath), true, 512, JSON_THROW_ON_ERROR)
    : null;

if ($analysis === null) {
    http_response_code(500);
?>
    <!DOCTYPE html>
    <html lang="pt-BR">

    <head>
        <meta charset="utf-8">
        <title>CineMax</title>
    </head>

    <body style="font-family:Arial,sans-serif;background:#111;color:#fff;padding:40px;">
        <h1>Falta gerar a análise do projeto</h1>
        <p>Execute <code>php run_analysis.php</code> antes de abrir o site.</p>
    </body>

    </html>
<?php
    exit;
}

$users = $analysis['users'];
$clusters = $analysis['clusters'];
$metrics = $analysis['metrics'];
$highlights = $analysis['highlights'];
$dataset = $analysis['dataset'];
$selectedUser = (int) ($appUser['profile_user_id'] ?? (int) $analysis['sample_user_id']);
if (!isset($users[$selectedUser])) {
    $selectedUser = (int) $analysis['sample_user_id'];
}
$profileData = ProfileCatalog::get($selectedUser);
$aiFlash = $_SESSION['cinemax_ai_flash'] ?? null;
if (is_array($aiFlash)) {
    unset($_SESSION['cinemax_ai_flash']);
} else {
    $aiFlash = null;
}

$searchQuery = trim((string) ($_GET['q'] ?? ''));
$user = $users[$selectedUser];
$clusterAtual = null;
foreach ($clusters as $cluster) {
    if ((int) $cluster['cluster'] === (int) $user['cluster']) {
        $clusterAtual = $cluster;
        break;
    }
}

$recomendados = array_slice($user['recommendations'], 0, 12);
$maisAssistidos = $repository->getPopularMovies(18);
$melhorAvaliados = $repository->getTopRatedMovies(18);
$lancamentos = $repository->getRecentMovies(18);
$busca = $searchQuery !== '' ? $repository->searchMovies($searchQuery, 18) : [];

$filmeDestaque = $recomendados[0] ?? $maisAssistidos[0] ?? $melhorAvaliados[0] ?? $lancamentos[0] ?? null;
$filmesCluster = $clusterAtual['representative_movies'] ?? [];
$quantidadePerfil = max(12, count($recomendados));

$idsCluster = [];
foreach ($filmesCluster as $movie) {
    if (isset($movie['movie_id'])) {
        $idsCluster[(int) $movie['movie_id']] = true;
    }
}

if (count($filmesCluster) < $quantidadePerfil) {
    $idsVisiveis = $idsCluster;
    foreach (array_merge($recomendados, $maisAssistidos, $melhorAvaliados, $lancamentos) as $movieVisivel) {
        if (isset($movieVisivel['movie_id'])) {
            $idsVisiveis[(int) $movieVisivel['movie_id']] = true;
        }
    }

    $extrasPerfil = $repository->getPopularMoviesExcluding(
        array_keys($idsVisiveis),
        $quantidadePerfil - count($filmesCluster)
    );

    foreach ($extrasPerfil as $movieExtra) {
        $movieId = isset($movieExtra['movie_id']) ? (int) $movieExtra['movie_id'] : 0;
        if ($movieId <= 0 || isset($idsCluster[$movieId])) {
            continue;
        }

        $filmesCluster[] = $movieExtra;
        $idsCluster[$movieId] = true;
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

function movieDetailUrl(int $movieId, int $userId): string
{
    return 'filme.php?id=' . $movieId;
}

function traduzirTextoExibido(string $texto, string $nomeUsuario = ''): string
{
    $mapa = [
        'perfil geral do usuário' => $nomeUsuario !== '' ? 'gosto de ' . $nomeUsuario : 'gosto do usuário',
        'Perfil geral do usuário' => $nomeUsuario !== '' ? 'gosto de ' . $nomeUsuario : 'gosto do usuário',
        'cluster' => 'perfil',
        'Cluster' => 'Perfil',
    ];

    $texto = strtr($texto, $mapa);

    if ($nomeUsuario !== '') {
        $texto = preg_replace('/\bperfil\s+\d+\b/ui', $nomeUsuario, $texto) ?? $texto;
    }

    return $texto;
}

function buildMovieBadge(array $movie): ?array
{
    $year = isset($movie['year']) && $movie['year'] !== null ? (int) $movie['year'] : null;
    $totalRatings = isset($movie['total_ratings']) ? (int) $movie['total_ratings'] : 0;
    $avgRating = isset($movie['avg_rating']) ? (float) $movie['avg_rating'] : 0.0;
    $score = isset($movie['score']) ? (float) $movie['score'] : 0.0;

    if ($year !== null && $year >= 2015) {
        return ['label' => 'Novo', 'class' => 'selo-novo'];
    }

    if ($totalRatings >= 80 || $avgRating >= 4.2 || $score >= 0.62) {
        return ['label' => 'Em alta', 'class' => 'selo-alta'];
    }

    return null;
}

function renderMovieCard(array $movie, bool $mostrarScore = false, ?int $userId = null): string
{
    $movieId = isset($movie['movie_id']) ? (int) $movie['movie_id'] : 0;
    $rawTitle = (string) ($movie['title'] ?? 'Sem título');
    $titulo = h((string) ($movie['title'] ?? 'Sem título'));
    $rawTitleEscaped = h($rawTitle);
    $genres = $movie['genres'] ?? ($movie['genres_text'] ?? '');
    $genreList = is_array($genres) ? $genres : array_filter(array_map('trim', explode(',', (string) $genres)));
    $posterSource = isset($movie['movie_id']) ? artworkUrl((int) $movie['movie_id'], 'poster') : ($movie['poster_url'] ?? CoverArtGenerator::posterDataUrl(
        (string) ($movie['title'] ?? 'Sem título'),
        isset($movie['year']) && $movie['year'] !== null ? (int) $movie['year'] : null,
        $genreList
    ));
    $poster = h((string) $posterSource);
    $ano = isset($movie['year']) && $movie['year'] !== null ? h((string) $movie['year']) : '';
    $generos = $movie['genres_text_pt']
        ?? implode(', ', GenreTranslator::translateMany($genreList));
    $generos = h((string) $generos);
    $badge = buildMovieBadge($movie);
    $badgeLabel = $badge['label'] ?? '';
    $badgeClass = $badge['class'] ?? '';
    $badgeHtml = $badge !== null
        ? '<span class="cartao-selo ' . h($badge['class']) . '">' . h($badge['label']) . '</span>'
        : '';
    $scoreValue = isset($movie['score']) ? number_format((float) $movie['score'], 3, '.', '') : '';
    $score = $mostrarScore && isset($movie['score'])
        ? '<span class="cartao-score">' . h(number_format((float) $movie['score'], 3, ',', '.')) . '</span>'
        : '';
    $avgRatingValue = isset($movie['avg_rating']) ? number_format((float) $movie['avg_rating'], 1, '.', '') : '';
    $nota = isset($movie['avg_rating'])
        ? '<span class="cartao-meta-item estrela-nota">★ ' . h(number_format((float) $movie['avg_rating'], 1, ',', '.')) . '</span>'
        : '';
    $ratingsCount = isset($movie['total_ratings']) ? (string) ((int) $movie['total_ratings']) : '';
    $avaliacoes = isset($movie['total_ratings'])
        ? '<span class="cartao-meta-item">' . h((string) $movie['total_ratings']) . ' avaliações</span>'
        : '';
    $favorito = $movieId > 0
        ? '<button class="favorito-btn" type="button" data-movie-id="' . $movieId . '" aria-label="Favoritar ' . $titulo . '" title="Favoritar">♡</button>'
        : '';
    $acoes = '<div class="cartao-acoes"><button class="acao-card acao-play" type="button" aria-label="Ver filme">▶</button>' . $favorito . '</div>';
    $detailUrl = $movieId > 0 && $userId !== null ? h(movieDetailUrl($movieId, $userId)) : '';
    $detailAttr = $detailUrl !== '' ? ' data-detail-url="' . $detailUrl . '" tabindex="0"' : '';

    return <<<HTML
    <article class="cartao-filme"{$detailAttr}
        data-movie-id="{$movieId}"
        data-title="{$titulo}"
        data-title-raw="{$rawTitleEscaped}"
        data-year="{$ano}"
        data-genres="{$generos}"
        data-poster="{$poster}"
        data-badge-label="{$badgeLabel}"
        data-badge-class="{$badgeClass}"
        data-avg-rating="{$avgRatingValue}"
        data-total-ratings="{$ratingsCount}"
        data-score="{$scoreValue}">
        <div class="cartao-poster">
            <img src="{$poster}" alt="Capa de {$titulo}">
            {$badgeHtml}
            {$score}
        </div>
        <div class="cartao-info">
            <h3>{$titulo}</h3>
            <p class="cartao-subtitulo">{$ano}</p>
            <p class="cartao-generos">{$generos}</p>
            {$acoes}
            <div class="cartao-meta">{$nota}{$avaliacoes}</div>
        </div>
    </article>
HTML;
}

function buildHeroSlide(array $movie, string $nomeUsuario): array
{
    $heroGenres = $movie['genres'] ?? ($movie['genres_text'] ?? '');
    $heroGenreList = is_array($heroGenres) ? $heroGenres : array_filter(array_map('trim', explode(',', (string) $heroGenres)));
    $backdrop = isset($movie['movie_id'])
        ? artworkUrl((int) $movie['movie_id'], 'backdrop')
        : (string) ($movie['backdrop_url'] ?? CoverArtGenerator::backdropDataUrl(
            (string) ($movie['title'] ?? 'Sem título'),
            isset($movie['year']) && $movie['year'] !== null ? (int) $movie['year'] : null,
            $heroGenreList
        ));

    return [
        'movie_id' => isset($movie['movie_id']) ? (int) $movie['movie_id'] : 0,
        'title' => (string) ($movie['title'] ?? 'Sem título'),
        'year' => isset($movie['year']) && $movie['year'] !== null ? (string) $movie['year'] : '',
        'score' => isset($movie['score']) ? number_format((float) $movie['score'], 3, ',', '.') : '',
        'reason' => traduzirTextoExibido((string) ($movie['reason'] ?? 'Escolha principal do catálogo para este perfil.'), $nomeUsuario),
        'backdrop' => $backdrop,
    ];
}

$heroSlides = [];
$heroSlideIds = [];
foreach (array_merge($recomendados, $maisAssistidos, $melhorAvaliados, $lancamentos) as $heroMovie) {
    $movieId = isset($heroMovie['movie_id']) ? (int) $heroMovie['movie_id'] : 0;
    if ($movieId > 0 && isset($heroSlideIds[$movieId])) {
        continue;
    }

    $heroSlides[] = buildHeroSlide($heroMovie, (string) $appUser['nome']);
    if ($movieId > 0) {
        $heroSlideIds[$movieId] = true;
    }

    if (count($heroSlides) >= 5) {
        break;
    }
}

if ($heroSlides === [] && $filmeDestaque !== null) {
    $heroSlides[] = buildHeroSlide($filmeDestaque, (string) $appUser['nome']);
}

$heroSlideInicial = $heroSlides[0] ?? null;
$heroSlidesJson = json_encode($heroSlides, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
?>
<!DOCTYPE html>
<html lang="pt-BR">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>CineMax | Recomendação de Filmes</title>
    <style>
        :root {
            --bg: #080808;
            --bg-soft: #121212;
            --painel: rgba(18, 18, 18, 0.88);
            --linha: rgba(255, 255, 255, 0.08);
            --texto: #f5f5f5;
            --texto-fraco: #b3b3b3;
            --vermelho: #e50914;
            --vermelho-escuro: #8b0000;
            --destaque: #ffb3b7;
            --sombra: 0 22px 60px rgba(0, 0, 0, 0.4);
        }

        * {
            box-sizing: border-box;
        }

        html {
            scroll-behavior: smooth;
        }

        body {
            margin: 0;
            font-family: "Helvetica Neue", Helvetica, Arial, sans-serif;
            background:
                radial-gradient(circle at top right, rgba(229, 9, 20, 0.18), transparent 22%),
                linear-gradient(180deg, #161616 0%, #090909 24%, #080808 100%);
            color: var(--texto);
        }

        img {
            display: block;
            width: 100%;
        }

        a {
            color: inherit;
            text-decoration: none;
        }

        .topo {
            position: sticky;
            top: 0;
            z-index: 40;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            padding: 18px 28px;
            background: linear-gradient(180deg, rgba(0, 0, 0, 0.85), rgba(0, 0, 0, 0.35));
            backdrop-filter: blur(8px);
        }

        .marca {
            display: flex;
            align-items: center;
            gap: 16px;
        }

        .logo {
            font-size: 2rem;
            font-weight: 900;
            letter-spacing: 0.08em;
            color: var(--vermelho);
        }

        .menu {
            display: flex;
            gap: 18px;
            color: var(--texto-fraco);
            font-size: 0.95rem;
        }

        .topo-formularios {
            display: flex;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
        }

        .topo-formularios form,
        .acoes-topo {
            display: flex;
            gap: 10px;
            align-items: center;
            flex-wrap: wrap;
        }

        .saudacao-topo {
            color: var(--texto-fraco);
            font-size: 0.95rem;
        }

        select,
        input,
        button {
            border: 1px solid var(--linha);
            background: rgba(255, 255, 255, 0.06);
            color: var(--texto);
            border-radius: 999px;
            padding: 11px 16px;
            font: inherit;
        }

        input::placeholder {
            color: #8f8f8f;
        }

        button {
            background: linear-gradient(135deg, var(--vermelho), #b1060f);
            border: 0;
            font-weight: 700;
            cursor: pointer;
        }

        .botao-topo {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 11px 16px;
            border-radius: 999px;
            background: #fff;
            color: #111;
            font-weight: 700;
        }

        .botao-topo-secundario {
            background: rgba(255, 255, 255, 0.08);
            color: #fff;
            border: 1px solid rgba(255, 255, 255, 0.14);
        }

        .hero {
            min-height: 78vh;
            display: flex;
            align-items: flex-end;
            padding: 96px 32px 42px;
            position: relative;
            overflow: hidden;
        }

        .hero-fundos {
            position: absolute;
            inset: 0;
            z-index: 0;
        }

        .hero-fundo {
            position: absolute;
            inset: 0;
            opacity: 0;
            transition: opacity 900ms ease;
            background-position: center;
            background-size: cover;
            background-repeat: no-repeat;
        }

        .hero-fundo::after {
            content: "";
            position: absolute;
            inset: 0;
            background:
                linear-gradient(90deg, rgba(0, 0, 0, 0.82) 0%, rgba(0, 0, 0, 0.46) 42%, rgba(0, 0, 0, 0.18) 70%, rgba(0, 0, 0, 0.55) 100%),
                linear-gradient(180deg, rgba(0, 0, 0, 0.00), rgba(0, 0, 0, 0.78));
        }

        .hero-fundo.ativo {
            opacity: 1;
        }

        .hero-conteudo {
            max-width: 680px;
            position: relative;
            z-index: 2;
        }

        .selo {
            display: inline-flex;
            padding: 6px 12px;
            border-radius: 999px;
            background: rgba(229, 9, 20, 0.14);
            color: #ffd6d8;
            font-size: 0.85rem;
            font-weight: 700;
            letter-spacing: 0.04em;
            margin-bottom: 16px;
        }

        .hero h1 {
            margin: 0;
            font-size: clamp(2.4rem, 6vw, 5rem);
            line-height: 0.95;
            text-transform: uppercase;
        }

        .hero-meta {
            margin-top: 18px;
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }

        .hero-meta span,
        .mini-metrica,
        .tag-cluster {
            padding: 7px 12px;
            border-radius: 999px;
            background: rgba(255, 255, 255, 0.10);
            border: 1px solid rgba(255, 255, 255, 0.10);
            color: #f1f1f1;
            font-size: 0.92rem;
        }

        .hero p {
            max-width: 58ch;
            margin: 16px 0 0;
            color: #e6e6e6;
            line-height: 1.65;
            font-size: 1.02rem;
        }

        .hero-indicadores {
            display: flex;
            gap: 10px;
            margin-top: 24px;
        }

        .hero-controles {
            position: absolute;
            inset: 0;
            z-index: 2;
            display: flex;
            align-items: center;
            justify-content: space-between;
            pointer-events: none;
            padding: 0 22px;
        }

        .hero-seta {
            pointer-events: auto;
            width: 52px;
            height: 52px;
            border-radius: 999px;
            border: 1px solid rgba(255, 255, 255, 0.16);
            background: rgba(0, 0, 0, 0.28);
            color: #fff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 1.6rem;
            line-height: 1;
            cursor: pointer;
            transition: transform 180ms ease, background 180ms ease, border-color 180ms ease;
        }

        .hero-seta:hover {
            transform: scale(1.06);
            background: rgba(229, 9, 20, 0.28);
            border-color: rgba(229, 9, 20, 0.44);
        }

        .hero-indicador {
            width: 12px;
            height: 12px;
            border-radius: 999px;
            border: 0;
            padding: 0;
            cursor: pointer;
            background: rgba(255, 255, 255, 0.36);
            transition: transform 180ms ease, background 180ms ease;
        }

        .hero-indicador.ativo {
            background: var(--vermelho);
            transform: scale(1.15);
        }

        .conteudo {
            padding: 0 28px 44px;
            margin-top: -18px;
            position: relative;
            z-index: 2;
        }

        .painel-ia {
            margin-bottom: 20px;
            padding: 18px 22px;
            display: grid;
            gap: 10px;
            background: linear-gradient(135deg, rgba(229, 9, 20, 0.22), rgba(255, 179, 183, 0.08));
        }

        .painel-ia strong {
            font-size: 1.02rem;
        }

        .painel-ia p {
            margin: 0;
            color: #f3d7d9;
            line-height: 1.6;
        }

        .painel-ia .acoes-ia {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            margin-top: 6px;
        }

        .painel-ia .acoes-ia a,
        .painel-ia .acoes-ia span {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 999px;
            padding: 10px 14px;
            background: rgba(255,255,255,0.08);
            border: 1px solid rgba(255,255,255,0.12);
        }

        .generos-ia {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
        }

        .generos-ia span {
            display: inline-flex;
            align-items: center;
            border-radius: 999px;
            padding: 8px 12px;
            background: rgba(255, 179, 183, 0.14);
            border: 1px solid rgba(255, 179, 183, 0.28);
            color: #ffe5e7;
            font-weight: 700;
        }

        .painel {
            background: var(--painel);
            border: 1px solid var(--linha);
            border-radius: 22px;
            box-shadow: var(--sombra);
        }

        .metrica {
            padding: 18px;
        }

        .metrica strong {
            display: block;
            margin-top: 6px;
            font-size: 1.65rem;
            color: #fff;
        }

        .metrica span {
            color: var(--texto-fraco);
            font-size: 0.92rem;
        }

        .secao {
            margin-top: 26px;
        }

        .secao-topo {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 14px;
        }

        .secao h2 {
            margin: 0;
            font-size: 1.55rem;
        }

        .secao small {
            color: var(--texto-fraco);
        }

        .trilho {
            display: grid;
            grid-auto-flow: column;
            grid-auto-columns: 210px;
            gap: 16px;
            overflow-x: auto;
            padding: 12px 4px 16px;
        }

        .trilho::-webkit-scrollbar {
            height: 10px;
        }

        .trilho::-webkit-scrollbar-thumb {
            background: rgba(255, 255, 255, 0.16);
            border-radius: 999px;
        }

        .cartao-filme {
            background: #141414;
            border: 1px solid rgba(255, 255, 255, 0.06);
            border-radius: 18px;
            overflow: hidden;
            min-width: 210px;
            position: relative;
            cursor: pointer;
            transform-origin: center bottom;
            transition: transform 240ms ease, border-color 240ms ease, box-shadow 240ms ease;
        }

        .cartao-filme:hover {
            transform: translateY(-12px) scale(1.06);
            border-color: rgba(229, 9, 20, 0.55);
            box-shadow: 0 24px 48px rgba(0, 0, 0, 0.5);
            z-index: 5;
        }

        #minha-lista-trilho .cartao-filme:hover {
            transform: translateY(-8px);
        }

        .cartao-poster {
            position: relative;
            aspect-ratio: 2 / 3;
            overflow: hidden;
            background: #000;
        }

        .cartao-poster::before {
            content: "";
            position: absolute;
            inset: 0;
            background: linear-gradient(180deg, rgba(0, 0, 0, 0.02) 0%, rgba(0, 0, 0, 0.10) 58%, rgba(0, 0, 0, 0.78) 100%);
            opacity: 0.92;
            z-index: 1;
            transition: opacity 220ms ease;
        }

        .cartao-poster::after {
            content: "";
            position: absolute;
            inset: auto 0 0 0;
            height: 36%;
            z-index: 2;
            background: linear-gradient(180deg, rgba(0, 0, 0, 0.0), rgba(0, 0, 0, 0.72));
            opacity: 0.85;
            transition: opacity 220ms ease;
        }

        .cartao-poster img {
            height: 100%;
            object-fit: cover;
            transform: scale(1.01);
            transition: transform 260ms ease, filter 260ms ease;
        }

        .cartao-score {
            position: absolute;
            top: 12px;
            right: 12px;
            padding: 7px 10px;
            border-radius: 999px;
            background: rgba(229, 9, 20, 0.90);
            font-size: 0.82rem;
            font-weight: 700;
            z-index: 2;
            transition: transform 220ms ease, background 220ms ease;
        }

        .cartao-selo {
            position: absolute;
            top: 12px;
            left: 12px;
            z-index: 2;
            padding: 7px 10px;
            border-radius: 999px;
            font-size: 0.78rem;
            font-weight: 800;
            letter-spacing: 0.02em;
        }

        .selo-novo {
            background: rgba(16, 185, 129, 0.96);
            color: #07130f;
        }

        .selo-alta {
            background: rgba(234, 179, 8, 0.96);
            color: #201507;
        }

        .cartao-info {
            padding: 14px;
            background: linear-gradient(180deg, rgba(20, 20, 20, 0.90), rgba(20, 20, 20, 1));
            transition: background 220ms ease, transform 220ms ease;
        }

        .cartao-info h3 {
            margin: 0;
            font-size: 1rem;
            line-height: 1.25;
            transition: color 220ms ease;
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
            background: rgba(255, 255, 255, 0.06);
        }

        .estrela-nota {
            color: #ffd54a;
            font-weight: 700;
        }

        .cartao-acoes {
            display: flex;
            gap: 8px;
            margin-top: 12px;
            opacity: 0;
            transform: translateY(10px);
            transition: opacity 220ms ease, transform 220ms ease;
        }

        .acao-card,
        .favorito-btn {
            width: 34px;
            height: 34px;
            border-radius: 50%;
            border: 1px solid rgba(255, 255, 255, 0.2);
            background: rgba(255, 255, 255, 0.08);
            color: #fff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: transform 180ms ease, background 180ms ease, border-color 180ms ease;
        }

        .acao-play {
            background: #fff;
            color: #111;
            border-color: #fff;
        }

        .favorito-btn.ativo {
            background: rgba(229, 9, 20, 0.95);
            border-color: rgba(229, 9, 20, 0.95);
            color: #fff;
        }

        .cartao-filme:hover .cartao-poster::before {
            opacity: 0.62;
        }

        .cartao-filme:hover .cartao-poster img {
            transform: scale(1.1);
            filter: saturate(1.12) contrast(1.05);
        }

        .cartao-filme:hover .cartao-score {
            transform: scale(1.04);
            background: #ff1f2b;
        }

        .cartao-filme:hover .cartao-info {
            background: linear-gradient(180deg, rgba(24, 24, 24, 0.96), rgba(10, 10, 10, 1));
        }

        .cartao-filme:hover .cartao-info h3 {
            color: #fff;
        }

        .cartao-filme:hover .cartao-info {
            transform: translateY(-2px);
        }

        .cartao-filme:hover .cartao-acoes {
            opacity: 1;
            transform: translateY(0);
        }

        .cartao-encontrado {
            border-color: rgba(229, 9, 20, 0.95);
            box-shadow: 0 0 0 2px rgba(229, 9, 20, 0.36), 0 24px 48px rgba(0, 0, 0, 0.5);
        }

        .acao-card:hover {
            transform: scale(1.08);
            background: rgba(255, 255, 255, 0.18);
            border-color: rgba(255, 255, 255, 0.42);
        }

        .favorito-btn:hover {
            background: rgba(255, 255, 255, 0.18);
            border-color: rgba(255, 255, 255, 0.42);
        }

        .acao-play:hover {
            background: #fff;
            color: #111;
            border-color: #fff;
        }

        .painel-usuario {
            padding: 16px;
            margin-bottom: 22px;
        }

        .perfil-topo {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            margin-bottom: 10px;
        }

        .avatar {
            width: 42px;
            height: 42px;
            border-radius: 14px;
            background: linear-gradient(135deg, #e50914, #5e0308);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1rem;
            font-weight: 800;
        }

        .lista-tags,
        .lista-generos {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
        }

        .lista-generos span,
        .lista-tags span {
            padding: 6px 9px;
            border-radius: 999px;
            background: rgba(255, 255, 255, 0.07);
            color: #f3f3f3;
            font-size: 0.82rem;
        }

        .bloco-cluster {
            padding: 20px;
        }

        .cluster-item {
            padding: 14px 0;
            border-bottom: 1px solid rgba(255, 255, 255, 0.06);
        }

        .cluster-item:last-child {
            border-bottom: 0;
        }

        .cluster-item strong {
            display: block;
            margin-bottom: 8px;
        }

        .vitrine-busca {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(210px, 210px));
            gap: 16px;
        }

        .vazio-lista {
            padding: 18px 20px;
            color: var(--texto-fraco);
        }

        .vazio-lista strong {
            color: #fff;
        }

        .rodape {
            padding: 36px 28px 50px;
            color: #8c8c8c;
            font-size: 0.95rem;
        }

        @media (max-width: 980px) {
            .linha-principal {
                grid-template-columns: 1fr;
            }

            .topo {
                flex-direction: column;
                align-items: stretch;
            }

            .menu {
                display: none;
            }

            .hero {
                min-height: 64vh;
                padding: 80px 22px 36px;
            }

            .conteudo {
                padding: 0 18px 36px;
                margin-top: 0;
            }
        }
    </style>
</head>

<body>
    <header class="topo">
        <div class="marca">
            <div class="logo">CINEMAX</div>
            <nav class="menu">
                <a href="#para-voce">Para você</a>
                <a href="#mais-assistidos">Mais assistidos</a>
                <a href="#melhor-avaliados">Melhor avaliados</a>
                <a href="#lancamentos">Lançamentos</a>
            </nav>
        </div>

        <div class="topo-formularios">
            <div class="acoes-topo">
                <span class="saudacao-topo">Olá, <?= h((string) $appUser['nome']) ?></span>
                <a class="botao-topo" href="#para-voce">Assistir catálogo</a>
                <a class="botao-topo botao-topo-secundario" href="logout.php">Sair</a>
            </div>
            <form method="get">
                <input type="search" name="q" placeholder="Buscar filme no catálogo" value="<?= h($searchQuery) ?>">
                <button type="submit">Buscar</button>
            </form>
        </div>
    </header>

    <?php if ($heroSlideInicial !== null): ?>
        <section class="hero" data-hero-slides='<?= h($heroSlidesJson) ?>'>
            <div class="hero-fundos" aria-hidden="true">
                <?php foreach ($heroSlides as $index => $slide): ?>
                    <div
                        class="hero-fundo <?= $index === 0 ? 'ativo' : '' ?>"
                        data-hero-fundo="<?= (int) $index ?>"
                        style="background-image: url('<?= h((string) $slide['backdrop']) ?>');"></div>
                <?php endforeach; ?>
            </div>
            <?php if (count($heroSlides) > 1): ?>
                <div class="hero-controles" aria-hidden="true">
                    <button class="hero-seta" type="button" data-hero-seta="anterior" aria-label="Voltar destaque">‹</button>
                    <button class="hero-seta" type="button" data-hero-seta="proximo" aria-label="Avançar destaque">›</button>
                </div>
            <?php endif; ?>
            <div class="hero-conteudo">
                <h1 id="hero-titulo"><?= h((string) $heroSlideInicial['title']) ?></h1>
                <div class="hero-meta" id="hero-meta">
                    <?php if ($heroSlideInicial['year'] !== ''): ?>
                        <span id="hero-ano"><?= h((string) $heroSlideInicial['year']) ?></span>
                    <?php endif; ?>
                    <?php if ($heroSlideInicial['score'] !== ''): ?>
                        <span id="hero-score">Score <?= h((string) $heroSlideInicial['score']) ?></span>
                    <?php endif; ?>
                </div>
                <p id="hero-texto"><?= h((string) $heroSlideInicial['reason']) ?></p>
                <?php if (count($heroSlides) > 1): ?>
                    <div class="hero-indicadores" id="hero-indicadores">
                        <?php foreach ($heroSlides as $index => $slide): ?>
                            <button
                                class="hero-indicador <?= $index === 0 ? 'ativo' : '' ?>"
                                type="button"
                                data-hero-indicador="<?= (int) $index ?>"
                                aria-label="Mostrar destaque <?= h((string) $slide['title']) ?>"></button>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </section>
    <?php endif; ?>

    <main class="conteudo">
        <?php if ($aiFlash !== null): ?>
            <section class="painel painel-ia">
                <strong>IA do cadastro: perfil identificado como <?= h((string) ($aiFlash['profile']['nome'] ?? 'Perfil automático')) ?></strong>
                <p><?= h((string) ($aiFlash['explanation'] ?? 'A IA concluiu a análise inicial do seu gosto.')) ?></p>
                <?php if (($aiFlash['detected_genres_pt'] ?? []) !== []): ?>
                    <div class="generos-ia">
                        <?php foreach ($aiFlash['detected_genres_pt'] as $genre): ?>
                            <span><?= h((string) $genre) ?></span>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>
        <?php elseif ($appUserAiProfile !== null): ?>
            <section class="painel painel-ia">
                <strong>Perfil salvo pela IA: <?= h((string) $appUserAiProfile['profile_name']) ?></strong>
                <p><?= h((string) $appUserAiProfile['explanation']) ?></p>
                <?php if (($appUserAiProfile['detected_genres'] ?? []) !== []): ?>
                    <div class="generos-ia">
                        <?php foreach ($appUserAiProfile['detected_genres'] as $genre): ?>
                            <span><?= h(GenreTranslator::translate((string) $genre)) ?></span>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <?php if (!$appUserAiProfile['onboarding_completed']): ?>
                    <div class="acoes-ia">
                        <a href="avaliar.php">Refinar IA com 5 filmes</a>
                        <span>Análise inicial ainda pode melhorar</span>
                    </div>
                <?php endif; ?>
            </section>
        <?php endif; ?>

        <section class="painel painel-usuario">
            <div class="perfil-topo">
                <div>
                    <small style="color:var(--texto-fraco);">Conta conectada</small>
                    <h2 style="margin:4px 0 0;font-size:1.2rem;"><?= h((string) $appUser['nome']) ?></h2>
                </div>
                <div class="avatar"><?= h(mb_strtoupper(mb_substr((string) $appUser['nome'], 0, 2, 'UTF-8'), 'UTF-8')) ?></div>
            </div>

            <div class="lista-tags" style="margin-bottom:10px;">
                <span><?= h((string) $appUser['nome']) ?></span>
                <span><?= h((string) ($profileData['nome'] ?? ('Perfil ' . $selectedUser))) ?></span>
                <span><?= h((string) $user['stats']['train_count']) ?> avaliações</span>
            </div>

            <div class="lista-generos">
                <?php foreach ($user['top_generos'] as $genre): ?>
                    <span><?= h(GenreTranslator::translate($genre)) ?></span>
                <?php endforeach; ?>
            </div>
        </section>

        <section class="secao" id="minha-lista">
            <div class="secao-topo">
                <h2>Minha Lista</h2>
                <small id="minha-lista-contador">0 filmes salvos</small>
            </div>
            <div class="trilho" id="minha-lista-trilho"></div>
            <div class="painel vazio-lista" id="minha-lista-vazia">
                <strong>Nenhum favorito ainda.</strong> Clique no coração de um filme para salvar aqui.
            </div>
        </section>

        <section class="secao" id="para-voce">
            <div class="secao-topo">
                <h2>Recomendados para você</h2>
                <small><?= h((string) $appUser['nome']) ?></small>
            </div>
            <div class="trilho">
                <?php foreach ($recomendados as $movie): ?>
                    <?= renderMovieCard($movie, true, $selectedUser) ?>
                <?php endforeach; ?>
            </div>
        </section>

        <section class="secao" id="cluster">
            <div class="secao-topo">
                <h2>Mais fortes para <?= h((string) $appUser['nome']) ?></h2>
                <small><?= h((string) $appUser['nome']) ?></small>
            </div>
            <div class="trilho" id="perfil-trilho">
                <?php foreach ($filmesCluster as $movie): ?>
                    <?= renderMovieCard($movie, true, $selectedUser) ?>
                <?php endforeach; ?>
            </div>
        </section>

        <section class="secao" id="mais-assistidos">
            <div class="secao-topo">
                <h2>Mais assistidos</h2>
                <small>Filmes com maior volume de avaliações no catálogo</small>
            </div>
            <div class="trilho">
                <?php foreach ($maisAssistidos as $movie): ?>
                    <?= renderMovieCard($movie, false, $selectedUser) ?>
                <?php endforeach; ?>
            </div>
        </section>

        <section class="secao" id="melhor-avaliados">
            <div class="secao-topo">
                <h2>Melhor avaliados</h2>
                <small>Ranking por média de nota entre filmes populares</small>
            </div>
            <div class="trilho">
                <?php foreach ($melhorAvaliados as $movie): ?>
                    <?= renderMovieCard($movie, false, $selectedUser) ?>
                <?php endforeach; ?>
            </div>
        </section>

        <section class="secao" id="lancamentos">
            <div class="secao-topo">
                <h2>Lançamentos e anos mais recentes</h2>
                <small>Ordenado por ano</small>
            </div>
            <div class="trilho">
                <?php foreach ($lancamentos as $movie): ?>
                    <?= renderMovieCard($movie, false, $selectedUser) ?>
                <?php endforeach; ?>
            </div>
        </section>

        <section class="secao">
            <div class="secao-topo">
                <h2>Gêneros mais vistos na base</h2>
                <small><?= h((string) $dataset['avaliacoes_treino']) ?> avaliações de treino</small>
            </div>
            <div class="lista-tags">
                <?php foreach ($highlights['top_generos_gerais'] as $genre): ?>
                    <span><?= h(GenreTranslator::translate($genre['genre'])) ?> • <?= h((string) $genre['count']) ?></span>
                <?php endforeach; ?>
            </div>
        </section>

        <?php if ($searchQuery !== ''): ?>
            <section class="secao" id="resultado-busca">
                <div class="secao-topo">
                    <h2>Busca por "<?= h($searchQuery) ?>"</h2>
                    <small><?= h((string) count($busca)) ?> resultado(s)</small>
                </div>
                <div class="vitrine-busca">
                    <?php foreach ($busca as $movie): ?>
                        <?= renderMovieCard($movie, false, $selectedUser) ?>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>
    </main>

    <script>
        (() => {
            const chave = 'cinemax_favoritos';
            const chaveDetalhes = 'cinemax_favoritos_detalhes';
            const lerFavoritos = () => {
                try {
                    const dados = JSON.parse(localStorage.getItem(chave) || '[]');
                    return Array.isArray(dados) ? dados.map(Number) : [];
                } catch {
                    return [];
                }
            };

            const salvarFavoritos = (favoritos) => {
                localStorage.setItem(chave, JSON.stringify(favoritos));
            };

            const lerDetalhes = () => {
                try {
                    const dados = JSON.parse(localStorage.getItem(chaveDetalhes) || '{}');
                    return dados && typeof dados === 'object' ? dados : {};
                } catch {
                    return {};
                }
            };

            const salvarDetalhes = (detalhes) => {
                localStorage.setItem(chaveDetalhes, JSON.stringify(detalhes));
            };

            const escapeHtml = (valor) => String(valor ?? '')
                .replaceAll('&', '&amp;')
                .replaceAll('<', '&lt;')
                .replaceAll('>', '&gt;')
                .replaceAll('"', '&quot;')
                .replaceAll("'", '&#039;');

            const extrairDadosDoCard = (card) => {
                const id = Number(card.dataset.movieId || 0);
                if (!id) {
                    return null;
                }

                return {
                    movie_id: id,
                    title: card.dataset.titleRaw || card.dataset.title || '',
                    year: card.dataset.year || '',
                    genres: card.dataset.genres || '',
                    poster: card.dataset.poster || '',
                    detail_url: card.dataset.detailUrl || '',
                    badge_label: card.dataset.badgeLabel || '',
                    badge_class: card.dataset.badgeClass || '',
                    avg_rating: card.dataset.avgRating || '',
                    total_ratings: card.dataset.totalRatings || '',
                    score: card.dataset.score || ''
                };
            };

            const sincronizarDetalhesVisiveis = () => {
                const detalhes = lerDetalhes();
                document.querySelectorAll('.cartao-filme').forEach((card) => {
                    const data = extrairDadosDoCard(card);
                    if (!data) {
                        return;
                    }
                    detalhes[String(data.movie_id)] = data;
                });
                salvarDetalhes(detalhes);
            };

            const criarHtmlMinhaLista = (item, favoritosAtivos) => {
                const titulo = escapeHtml(item.title || '');
                const ano = escapeHtml(item.year || '');
                const generos = escapeHtml(item.genres || '');
                const poster = escapeHtml(item.poster || '');
                const detailUrl = escapeHtml(item.detail_url || `filme.php?id=${item.movie_id}`);
                const badge = item.badge_label ?
                    `<span class="cartao-selo ${escapeHtml(item.badge_class || '')}">${escapeHtml(item.badge_label)}</span>` :
                    '';
                const score = item.score ?
                    `<span class="cartao-score">${Number(item.score).toFixed(3).replace('.', ',')}</span>` :
                    '';
                const nota = item.avg_rating ?
                    `<span class="cartao-meta-item estrela-nota">★ ${Number(item.avg_rating).toFixed(1).replace('.', ',')}</span>` :
                    '';
                const avaliacoes = item.total_ratings ?
                    `<span class="cartao-meta-item">${item.total_ratings} avaliações</span>` :
                    '';
                const ativo = favoritosAtivos.has(Number(item.movie_id));

                return `
                    <article class="cartao-filme"
                        data-movie-id="${item.movie_id}"
                        data-title="${titulo}"
                        data-title-raw="${titulo}"
                        data-year="${ano}"
                        data-genres="${generos}"
                        data-poster="${poster}"
                        data-detail-url="${detailUrl}"
                        data-badge-label="${escapeHtml(item.badge_label || '')}"
                        data-badge-class="${escapeHtml(item.badge_class || '')}"
                        data-avg-rating="${escapeHtml(item.avg_rating || '')}"
                        data-total-ratings="${escapeHtml(item.total_ratings || '')}"
                        data-score="${escapeHtml(item.score || '')}">
                        <div class="cartao-poster">
                            <img src="${poster}" alt="Capa de ${titulo}">
                            ${badge}
                            ${score}
                        </div>
                        <div class="cartao-info">
                            <h3>${titulo}</h3>
                            <p class="cartao-subtitulo">${ano}</p>
                            <p class="cartao-generos">${generos}</p>
                            <div class="cartao-acoes">
                                <button class="acao-card acao-play" type="button" aria-label="Ver filme">▶</button>
                                <button class="favorito-btn ${ativo ? 'ativo' : ''}" type="button" data-movie-id="${item.movie_id}" aria-label="Favoritar ${titulo}" title="Favoritar">${ativo ? '♥' : '♡'}</button>
                            </div>
                            <div class="cartao-meta">${nota}${avaliacoes}</div>
                        </div>
                    </article>
                `;
            };

            const buscarFilme = async (movieId) => {
                const resposta = await fetch(`api.php?acao=filme&id=${movieId}`);
                if (!resposta.ok) {
                    return null;
                }

                const dados = await resposta.json();
                const filme = dados.filme || null;
                if (!filme) {
                    return null;
                }

                return {
                    movie_id: filme.movie_id,
                    title: filme.title,
                    year: filme.year || '',
                    genres: filme.genres_text_pt || filme.genres_text || '',
                    poster: `artwork.php?id=${filme.movie_id}&type=poster`,
                    detail_url: `filme.php?id=${filme.movie_id}`,
                    badge_label: filme.badge?.label || '',
                    badge_class: filme.badge?.class || '',
                    avg_rating: filme.media_nota || '',
                    total_ratings: filme.total_avaliacoes || '',
                    score: ''
                };
            };

            const atualizarBotoes = () => {
                const favoritos = new Set(lerFavoritos());
                document.querySelectorAll('.favorito-btn').forEach((botao) => {
                    const id = Number(botao.dataset.movieId);
                    const ativo = favoritos.has(id);
                    botao.classList.toggle('ativo', ativo);
                    botao.textContent = ativo ? '♥' : '♡';
                });
            };

            const renderizarMinhaLista = async () => {
                const trilho = document.querySelector('#minha-lista-trilho');
                const vazio = document.querySelector('#minha-lista-vazia');
                const contador = document.querySelector('#minha-lista-contador');
                const ids = lerFavoritos();
                const detalhes = lerDetalhes();
                const favoritosAtivos = new Set(ids);

                const faltantes = ids.filter((id) => !detalhes[String(id)]);
                for (const id of faltantes) {
                    const filme = await buscarFilme(id);
                    if (filme) {
                        detalhes[String(id)] = filme;
                    }
                }
                salvarDetalhes(detalhes);

                const itens = ids
                    .map((id) => detalhes[String(id)] || null)
                    .filter(Boolean);

                contador.textContent = `${itens.length} filme(s) salvo(s)`;

                if (itens.length === 0) {
                    trilho.innerHTML = '';
                    vazio.style.display = 'block';
                    return;
                }

                vazio.style.display = 'none';
                trilho.innerHTML = itens.map((item) => criarHtmlMinhaLista(item, favoritosAtivos)).join('');
                atualizarBotoes();
            };

            document.addEventListener('click', (event) => {
                const botao = event.target.closest('.favorito-btn');
                if (!botao) {
                    const play = event.target.closest('.acao-play');
                    if (play) {
                        const cardPlay = play.closest('.cartao-filme');
                        if (cardPlay?.dataset.detailUrl) {
                            window.location.href = cardPlay.dataset.detailUrl;
                        }
                        return;
                    }

                    const card = event.target.closest('.cartao-filme');
                    if (card?.dataset.detailUrl) {
                        window.location.href = card.dataset.detailUrl;
                    }
                    return;
                }

                const id = Number(botao.dataset.movieId);
                const favoritos = lerFavoritos();
                const detalhes = lerDetalhes();
                const indice = favoritos.indexOf(id);
                const card = botao.closest('.cartao-filme');
                const dadosCard = card ? extrairDadosDoCard(card) : null;

                if (indice >= 0) {
                    favoritos.splice(indice, 1);
                    delete detalhes[String(id)];
                } else {
                    favoritos.push(id);
                    if (dadosCard) {
                        detalhes[String(id)] = dadosCard;
                    }
                }

                salvarFavoritos(favoritos);
                salvarDetalhes(detalhes);
                atualizarBotoes();
                renderizarMinhaLista();
            });

            document.addEventListener('keydown', (event) => {
                if (event.key !== 'Enter') {
                    return;
                }

                const card = event.target.closest('.cartao-filme');
                if (!card?.dataset.detailUrl) {
                    return;
                }

                window.location.href = card.dataset.detailUrl;
            });

            sincronizarDetalhesVisiveis();
            atualizarBotoes();
            renderizarMinhaLista();

            const irParaResultadoBusca = () => {
                const secaoBusca = document.querySelector('#resultado-busca');
                if (!secaoBusca) {
                    return;
                }

                const primeiroCard = secaoBusca.querySelector('.cartao-filme');
                const destino = primeiroCard || secaoBusca;

                destino.scrollIntoView({
                    behavior: 'smooth',
                    block: 'center'
                });

                if (primeiroCard) {
                    primeiroCard.classList.add('cartao-encontrado');
                    window.setTimeout(() => {
                        primeiroCard.classList.remove('cartao-encontrado');
                    }, 2200);
                }
            };

            if (new URLSearchParams(window.location.search).get('q')) {
                window.setTimeout(irParaResultadoBusca, 250);
            }

            const hero = document.querySelector('.hero[data-hero-slides]');
            if (hero) {
                const slides = JSON.parse(hero.dataset.heroSlides || '[]');
                const fundos = [...hero.querySelectorAll('[data-hero-fundo]')];
                const indicadores = [...hero.querySelectorAll('[data-hero-indicador]')];
                const botaoAnterior = hero.querySelector('[data-hero-seta="anterior"]');
                const botaoProximo = hero.querySelector('[data-hero-seta="proximo"]');
                const titulo = document.querySelector('#hero-titulo');
                const meta = document.querySelector('#hero-meta');
                const texto = document.querySelector('#hero-texto');
                let indiceAtual = 0;
                let intervalo = null;

                const renderizarHero = (indice) => {
                    const slide = slides[indice];
                    if (!slide || !titulo || !meta || !texto) {
                        return;
                    }

                    indiceAtual = indice;
                    titulo.textContent = slide.title || '';
                    meta.innerHTML = '';

                    if (slide.year) {
                        const ano = document.createElement('span');
                        ano.textContent = slide.year;
                        meta.appendChild(ano);
                    }

                    if (slide.score) {
                        const score = document.createElement('span');
                        score.textContent = `Score ${slide.score}`;
                        meta.appendChild(score);
                    }

                    texto.textContent = slide.reason || '';

                    fundos.forEach((fundo, itemIndice) => {
                        fundo.classList.toggle('ativo', itemIndice === indice);
                    });

                    indicadores.forEach((indicador, itemIndice) => {
                        indicador.classList.toggle('ativo', itemIndice === indice);
                    });
                };

                const iniciarCarousel = () => {
                    if (slides.length <= 1) {
                        return;
                    }

                    intervalo = window.setInterval(() => {
                        const proximo = (indiceAtual + 1) % slides.length;
                        renderizarHero(proximo);
                    }, 4000);
                };

                const reiniciarCarousel = () => {
                    if (intervalo !== null) {
                        window.clearInterval(intervalo);
                    }
                    iniciarCarousel();
                };

                indicadores.forEach((indicador, indice) => {
                    indicador.addEventListener('click', () => {
                        renderizarHero(indice);
                        reiniciarCarousel();
                    });
                });

                botaoAnterior?.addEventListener('click', () => {
                    const anterior = (indiceAtual - 1 + slides.length) % slides.length;
                    renderizarHero(anterior);
                    reiniciarCarousel();
                });

                botaoProximo?.addEventListener('click', () => {
                    const proximo = (indiceAtual + 1) % slides.length;
                    renderizarHero(proximo);
                    reiniciarCarousel();
                });

                hero.addEventListener('mouseenter', () => {
                    if (intervalo !== null) {
                        window.clearInterval(intervalo);
                    }
                });

                hero.addEventListener('mouseleave', () => {
                    reiniciarCarousel();
                });

                iniciarCarousel();
            }
        })();
    </script>
</body>

</html>
