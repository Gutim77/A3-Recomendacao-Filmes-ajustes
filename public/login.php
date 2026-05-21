<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

$projectRoot = dirname(__DIR__);
$datasetPath = $projectRoot . '/data/raw/ml-latest-small';
$databasePath = $projectRoot . '/data/app.sqlite';

$repository = new MovieLensRepository($datasetPath, $databasePath);
$auth = new AuthService($repository);

if ($auth->currentUser() !== null) {
    header('Location: index.php');
    exit;
}

$erro = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim((string) ($_POST['email'] ?? ''));
    $senha = (string) ($_POST['senha'] ?? '');

    if ($email === '' || $senha === '') {
        $erro = 'Preencha e-mail e senha para entrar.';
    } else {
        $user = $auth->login($email, $senha);
        if ($user !== null) {
            header('Location: index.php');
            exit;
        }
        $erro = 'E-mail ou senha inválidos.';
    }
}

function h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Entrar | CineMax</title>
    <style>
        :root {
            --bg: #090909;
            --painel: rgba(15, 15, 15, 0.88);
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
                linear-gradient(180deg, rgba(0,0,0,0.46), rgba(0,0,0,0.82)),
                radial-gradient(circle at top right, rgba(229, 9, 20, 0.22), transparent 26%),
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
            width: min(100%, 430px);
            background: var(--painel);
            border: 1px solid var(--linha);
            border-radius: 28px;
            padding: 28px;
            box-shadow: 0 28px 70px rgba(0,0,0,0.4);
        }
        h1 {
            margin: 0 0 10px;
            font-size: 2rem;
        }
        p {
            margin: 0 0 20px;
            color: var(--texto-fraco);
            line-height: 1.6;
        }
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
        button {
            width: 100%;
            margin-top: 18px;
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
            margin: 0 0 16px;
            padding: 12px 14px;
            border-radius: 14px;
            background: rgba(229, 9, 20, 0.15);
            border: 1px solid rgba(229, 9, 20, 0.35);
            color: #ffd8db;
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
    </style>
</head>
<body>
    <div class="logo">CINEMAX</div>
    <main class="card">
        <h1>Entrar</h1>
        <p>Acesse sua conta para ver recomendações personalizadas, trailer e filmes parecidos.</p>

        <?php if ($erro !== ''): ?>
            <div class="erro"><?= h($erro) ?></div>
        <?php endif; ?>

        <form method="post">
            <label for="email">E-mail</label>
            <input id="email" name="email" type="email" value="<?= h($email) ?>" required>

            <label for="senha">Senha</label>
            <input id="senha" name="senha" type="password" required>

            <button type="submit">Entrar no CineMax</button>
        </form>

        <div class="rodape">
            Não tem cadastro? <a href="cadastro.php">Criar conta</a>
        </div>
    </main>
</body>
</html>
