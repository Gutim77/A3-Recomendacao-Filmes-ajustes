<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

$projectRoot = dirname(__DIR__);
$datasetPath = $projectRoot . '/data/raw/ml-latest-small';
$databasePath = $projectRoot . '/data/app.sqlite';
$analysisPath = $projectRoot . '/data/processed/analysis.json';

$repository = new MovieLensRepository($datasetPath, $databasePath);
$auth = new AuthService($repository);
$profiler = new PreferenceProfiler($analysisPath);
$movieOptions = array_slice($repository->getPopularMovies(18), 0, 12);

if ($auth->currentUser() !== null) {
    header('Location: index.php');
    exit;
}

$erro = '';
$nome = '';
$email = '';
$selectedMovieIds = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nome = trim((string) ($_POST['nome'] ?? ''));
    $email = trim((string) ($_POST['email'] ?? ''));
    $senha = (string) ($_POST['senha'] ?? '');
    $confirmarSenha = (string) ($_POST['confirmar_senha'] ?? '');
    $selectedMovieIds = array_values(array_unique(array_map(
        'intval',
        is_array($_POST['filmes'] ?? null) ? $_POST['filmes'] : []
    )));

    if ($nome === '' || $email === '' || $senha === '' || $confirmarSenha === '') {
        $erro = 'Preencha todos os campos do cadastro.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $erro = 'Digite um e-mail válido.';
    } elseif ($senha !== $confirmarSenha) {
        $erro = 'As senhas não conferem.';
    } elseif (strlen($senha) < 4) {
        $erro = 'A senha precisa ter pelo menos 4 caracteres.';
    } elseif (count($selectedMovieIds) < 3) {
        $erro = 'Selecione pelo menos 3 filmes para a IA identificar seu perfil.';
    } elseif ($repository->getAppUserByEmail($email) !== null) {
        $erro = 'Já existe uma conta com esse e-mail.';
    } else {
        $favoriteGenres = [];
        $ratedMovies = [];

        foreach ($selectedMovieIds as $movieId) {
            $movie = $repository->getMovieById($movieId);
            if ($movie === null) {
                continue;
            }

            foreach ($movie['genres'] ?? [] as $genre) {
                $favoriteGenres[$genre] = true;
            }

            $ratedMovies[] = [
                'movie_id' => $movieId,
                'genres' => $movie['genres'] ?? [],
                'rating' => 5,
            ];
        }

        if (count($favoriteGenres) < 2 || $ratedMovies === []) {
            $erro = 'A IA não conseguiu ler os filmes escolhidos. Tente selecionar outros títulos.';
        } else {
            $inference = $profiler->inferProfile(array_keys($favoriteGenres), $ratedMovies);
            $user = $auth->register($nome, $email, $senha, (int) $inference['profile_user_id']);
            $repository->saveAppUserAiProfile((int) $user['id'], $inference, false);
            $_SESSION['cinemax_ai_flash'] = $inference;
            header('Location: avaliar.php');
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
    <title>Cadastro | CineMax</title>
    <style>
        :root {
            --bg: #090909;
            --painel: rgba(15, 15, 15, 0.9);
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
                linear-gradient(180deg, rgba(0,0,0,0.42), rgba(0,0,0,0.84)),
                radial-gradient(circle at top right, rgba(229, 9, 20, 0.24), transparent 24%),
                linear-gradient(135deg, #171717, #070707 65%);
            display: grid;
            place-items: center;
            padding: 24px;
        }
        .logo {
            position: fixed;
            top: 26px;
            left: 28px;
            font-size: 2rem;
            font-weight: 900;
            letter-spacing: 0.08em;
            color: var(--vermelho);
        }
        .card {
            width: min(100%, 720px);
            background: var(--painel);
            border: 1px solid var(--linha);
            border-radius: 28px;
            padding: 28px;
            box-shadow: 0 28px 70px rgba(0,0,0,0.4);
        }
        h1 { margin: 0 0 10px; font-size: 2rem; }
        p { margin: 0 0 20px; color: var(--texto-fraco); line-height: 1.6; }
        .grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 16px;
        }
        .campo-cheio { grid-column: 1 / -1; }
        label {
            display: block;
            margin: 14px 0 8px;
            font-weight: 700;
        }
        input {
            width: 100%;
            border: 1px solid var(--linha);
            background: rgba(255,255,255,0.06);
            color: var(--texto);
            border-radius: 16px;
            padding: 14px 16px;
            font: inherit;
        }
        .movies-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 12px;
            margin-top: 8px;
        }
        .movie-option {
            display: block;
            border: 1px solid var(--linha);
            border-radius: 18px;
            overflow: hidden;
            background: rgba(255,255,255,0.04);
            cursor: pointer;
        }
        .movie-option img {
            width: 100%;
            aspect-ratio: 16 / 10;
            object-fit: cover;
            display: block;
            background: #121212;
        }
        .movie-option-body {
            padding: 14px;
        }
        .movie-option input {
            width: auto;
            margin-right: 8px;
        }
        .movie-option strong {
            display: block;
            margin-bottom: 6px;
        }
        .dica-ia {
            margin-top: 8px;
            color: #ffd3d6;
            font-size: 0.94rem;
        }
        .movie-meta {
            color: var(--texto-fraco);
            font-size: 0.92rem;
            line-height: 1.5;
        }
        .erro {
            margin: 0 0 16px;
            padding: 12px 14px;
            border-radius: 14px;
            background: rgba(229, 9, 20, 0.15);
            border: 1px solid rgba(229, 9, 20, 0.35);
            color: #ffd8db;
        }
        button {
            width: 100%;
            margin-top: 22px;
            border: 0;
            border-radius: 16px;
            padding: 14px 16px;
            font: inherit;
            font-weight: 800;
            cursor: pointer;
            background: linear-gradient(135deg, var(--vermelho), #b1060f);
            color: #fff;
        }
        .rodape {
            margin-top: 18px;
            color: var(--texto-fraco);
            text-align: center;
        }
        .rodape a {
            color: #fff;
            font-weight: 700;
            text-decoration: none;
        }
        @media (max-width: 700px) {
            .grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <div class="logo">CINEMAX</div>
    <main class="card">
        <h1>Criar conta</h1>
        <p>Cadastre seu acesso e escolha alguns filmes que você gosta. A IA vai analisar esses títulos, descobrir seus gêneros mais fortes e montar seu perfil automaticamente.</p>

        <?php if ($erro !== ''): ?>
            <div class="erro"><?= h($erro) ?></div>
        <?php endif; ?>

        <form method="post">
            <div class="grid">
                <div>
                    <label for="nome">Nome</label>
                    <input id="nome" name="nome" type="text" value="<?= h($nome) ?>" required>
                </div>
                <div>
                    <label for="email">E-mail</label>
                    <input id="email" name="email" type="email" value="<?= h($email) ?>" required>
                </div>
                <div>
                    <label for="senha">Senha</label>
                    <input id="senha" name="senha" type="password" required>
                </div>
                <div>
                    <label for="confirmar_senha">Confirmar senha</label>
                    <input id="confirmar_senha" name="confirmar_senha" type="password" required>
                </div>
                <div class="campo-cheio">
                    <label>Quais filmes você mais gosta?</label>
                    <p class="dica-ia">Selecione pelo menos 3 filmes. A IA vai ler os gêneros dos títulos escolhidos e detectar automaticamente seu perfil.</p>
                    <div class="movies-grid">
                        <?php foreach ($movieOptions as $movie): ?>
                            <?php $movieId = (int) $movie['movie_id']; ?>
                            <label class="movie-option">
                                <img src="<?= h(artworkUrl($movieId, 'backdrop')) ?>" alt="Banner de <?= h((string) $movie['title']) ?>">
                                <div class="movie-option-body">
                                    <div>
                                        <input type="checkbox" name="filmes[]" value="<?= $movieId ?>" <?= in_array($movieId, $selectedMovieIds, true) ? 'checked' : '' ?>>
                                        <strong><?= h((string) $movie['title']) ?></strong>
                                    </div>
                                    <div class="movie-meta"><?= h((string) ($movie['genres_text_pt'] ?? '')) ?></div>
                                </div>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <button type="submit">Criar conta e deixar a IA descobrir meu perfil</button>
        </form>

        <div class="rodape">
            Já tem conta? <a href="login.php">Entrar agora</a>
        </div>
    </main>
</body>
</html>
