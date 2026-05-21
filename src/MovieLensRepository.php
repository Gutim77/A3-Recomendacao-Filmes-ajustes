<?php

declare(strict_types=1);

final class MovieLensRepository
{
    private PDO $pdo;

    public function __construct(
        private readonly string $datasetPath,
        private readonly string $databasePath
    ) {
        $directory = dirname($this->databasePath);
        if (!is_dir($directory)) {
            mkdir($directory, 0777, true);
        }

        $this->pdo = new PDO('sqlite:' . $this->databasePath);
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

        $this->initializeDatabase();
    }

    public function getDatabasePath(): string
    {
        return $this->databasePath;
    }

    public function loadMovies(): array
    {
        $rows = $this->pdo->query(
            'SELECT movie_id, title, year, genres, imdb_id, tmdb_id FROM movies ORDER BY movie_id'
        )->fetchAll();

        $genreSet = [];
        $movies = [];

        foreach ($rows as $row) {
            $movieId = (int) $row['movie_id'];
            $genres = $this->parseGenres((string) $row['genres']);

            foreach ($genres as $genre) {
                $genreSet[$genre] = true;
            }

            $movies[$movieId] = [
                'movie_id' => $movieId,
                'title' => (string) $row['title'],
                'year' => $row['year'] !== null ? (int) $row['year'] : null,
                'genres' => $genres,
                'imdb_id' => $row['imdb_id'] !== null ? (string) $row['imdb_id'] : null,
                'tmdb_id' => $row['tmdb_id'] !== null ? (int) $row['tmdb_id'] : null,
            ];
        }

        $allGenres = array_keys($genreSet);
        sort($allGenres);

        foreach ($movies as $movieId => $movie) {
            $vector = array_fill_keys($allGenres, 0.0);
            foreach ($movie['genres'] as $genre) {
                $vector[$genre] = 1.0;
            }

            $movies[$movieId]['genre_vector'] = $vector;
        }

        return [
            'movies' => $movies,
            'genres' => $allGenres,
        ];
    }

    public function loadRatings(): array
    {
        $rows = $this->pdo->query(
            'SELECT user_id, movie_id, rating, timestamp FROM ratings ORDER BY user_id, movie_id'
        )->fetchAll();

        $ratings = [];
        foreach ($rows as $row) {
            $ratings[] = [
                'user_id' => (int) $row['user_id'],
                'movie_id' => (int) $row['movie_id'],
                'rating' => (float) $row['rating'],
                'timestamp' => (int) $row['timestamp'],
            ];
        }

        return $ratings;
    }

    public function getAppUserById(int $id): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT id, nome, email, profile_user_id, created_at
             FROM app_users
             WHERE id = :id
             LIMIT 1'
        );
        $statement->bindValue(':id', $id, PDO::PARAM_INT);
        $statement->execute();
        $row = $statement->fetch();

        return $row !== false ? $this->hydrateAppUser($row) : null;
    }

    public function getAppUserByEmail(string $email): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT id, nome, email, password_hash, profile_user_id, created_at
             FROM app_users
             WHERE email = :email
             LIMIT 1'
        );
        $statement->bindValue(':email', mb_strtolower(trim($email), 'UTF-8'), PDO::PARAM_STR);
        $statement->execute();
        $row = $statement->fetch();

        return $row !== false ? $this->hydrateAppUser($row) : null;
    }

    public function createAppUser(string $nome, string $email, string $passwordHash, int $profileUserId): array
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO app_users (nome, email, password_hash, profile_user_id, created_at)
             VALUES (:nome, :email, :password_hash, :profile_user_id, CURRENT_TIMESTAMP)'
        );
        $statement->execute([
            ':nome' => trim($nome),
            ':email' => mb_strtolower(trim($email), 'UTF-8'),
            ':password_hash' => $passwordHash,
            ':profile_user_id' => $profileUserId,
        ]);

        $userId = (int) $this->pdo->lastInsertId();
        $user = $this->getAppUserById($userId);
        if ($user === null) {
            throw new RuntimeException('Não foi possível carregar o usuário recém-criado.');
        }

        return $user;
    }

    public function getAppUserAiProfile(int $userId): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT user_id, profile_user_id, profile_name, explanation, selected_genres_json, detected_genres_json, onboarding_completed, updated_at
             FROM app_user_ai_profiles
             WHERE user_id = :user_id
             LIMIT 1'
        );
        $statement->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $statement->execute();
        $row = $statement->fetch();

        if ($row === false) {
            return null;
        }

        return [
            'user_id' => (int) $row['user_id'],
            'profile_user_id' => (int) $row['profile_user_id'],
            'profile_name' => (string) $row['profile_name'],
            'explanation' => (string) $row['explanation'],
            'selected_genres' => $this->decodeJsonArray((string) $row['selected_genres_json']),
            'detected_genres' => $this->decodeJsonArray((string) $row['detected_genres_json']),
            'onboarding_completed' => (int) $row['onboarding_completed'] === 1,
            'updated_at' => (string) $row['updated_at'],
        ];
    }

    public function saveAppUserAiProfile(int $userId, array $inference, bool $onboardingCompleted = false): void
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO app_user_ai_profiles (
                user_id, profile_user_id, profile_name, explanation, selected_genres_json, detected_genres_json, onboarding_completed, updated_at
             ) VALUES (
                :user_id, :profile_user_id, :profile_name, :explanation, :selected_genres_json, :detected_genres_json, :onboarding_completed, CURRENT_TIMESTAMP
             )
             ON CONFLICT(user_id) DO UPDATE SET
                profile_user_id = excluded.profile_user_id,
                profile_name = excluded.profile_name,
                explanation = excluded.explanation,
                selected_genres_json = excluded.selected_genres_json,
                detected_genres_json = excluded.detected_genres_json,
                onboarding_completed = excluded.onboarding_completed,
                updated_at = excluded.updated_at'
        );
        $statement->execute([
            ':user_id' => $userId,
            ':profile_user_id' => (int) ($inference['profile_user_id'] ?? 1),
            ':profile_name' => (string) (($inference['profile']['nome'] ?? '') ?: ('Perfil ' . (int) ($inference['profile_user_id'] ?? 1))),
            ':explanation' => (string) ($inference['explanation'] ?? ''),
            ':selected_genres_json' => json_encode(array_values($inference['favorite_genres'] ?? []), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            ':detected_genres_json' => json_encode(array_values($inference['detected_genres'] ?? []), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            ':onboarding_completed' => $onboardingCompleted ? 1 : 0,
        ]);
    }

    public function saveAppUserMovieRatings(int $userId, array $ratings): void
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO app_user_movie_ratings (user_id, movie_id, rating, created_at)
             VALUES (:user_id, :movie_id, :rating, CURRENT_TIMESTAMP)
             ON CONFLICT(user_id, movie_id) DO UPDATE SET
                rating = excluded.rating,
                created_at = excluded.created_at'
        );

        foreach ($ratings as $rating) {
            $statement->execute([
                ':user_id' => $userId,
                ':movie_id' => (int) $rating['movie_id'],
                ':rating' => (float) $rating['rating'],
            ]);
        }
    }

    public function updateAppUserProfileUserId(int $userId, int $profileUserId): void
    {
        $statement = $this->pdo->prepare(
            'UPDATE app_users
             SET profile_user_id = :profile_user_id
             WHERE id = :id'
        );
        $statement->execute([
            ':profile_user_id' => $profileUserId,
            ':id' => $userId,
        ]);
    }

    public function getAppUserMovieRatings(int $userId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT user_id, movie_id, rating, created_at
             FROM app_user_movie_ratings
             WHERE user_id = :user_id
             ORDER BY created_at DESC, movie_id ASC'
        );
        $statement->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $statement->execute();
        return $statement->fetchAll();
    }

    public function searchMovies(string $query, int $limit = 24): array
    {
        $statement = $this->pdo->prepare(
            'SELECT
                m.movie_id,
                m.title,
                m.year,
                m.genres,
                m.imdb_id,
                m.tmdb_id,
                COUNT(r.movie_id) AS total_avaliacoes,
                AVG(r.rating) AS media_nota
            FROM movies m
            LEFT JOIN ratings r ON r.movie_id = m.movie_id
            WHERE m.title LIKE :query
            GROUP BY m.movie_id
            ORDER BY total_avaliacoes DESC, media_nota DESC, m.title ASC
            LIMIT :limit'
        );
        $statement->bindValue(':query', '%' . $query . '%', PDO::PARAM_STR);
        $statement->bindValue(':limit', $limit, PDO::PARAM_INT);
        $statement->execute();

        return array_map(fn (array $row): array => $this->hydrateCatalogRow($row), $statement->fetchAll());
    }

    public function getPopularMovies(int $limit = 24): array
    {
        $statement = $this->pdo->prepare(
            'SELECT
                m.movie_id,
                m.title,
                m.year,
                m.genres,
                m.imdb_id,
                m.tmdb_id,
                COUNT(r.movie_id) AS total_avaliacoes,
                AVG(r.rating) AS media_nota
            FROM movies m
            LEFT JOIN ratings r ON r.movie_id = m.movie_id
            GROUP BY m.movie_id
            HAVING total_avaliacoes >= 20
            ORDER BY total_avaliacoes DESC, media_nota DESC, m.title ASC
            LIMIT :limit'
        );
        $statement->bindValue(':limit', $limit, PDO::PARAM_INT);
        $statement->execute();

        return array_map(fn (array $row): array => $this->hydrateCatalogRow($row), $statement->fetchAll());
    }

    public function getTopRatedMovies(int $limit = 24): array
    {
        $statement = $this->pdo->prepare(
            'SELECT
                m.movie_id,
                m.title,
                m.year,
                m.genres,
                m.imdb_id,
                m.tmdb_id,
                COUNT(r.movie_id) AS total_avaliacoes,
                AVG(r.rating) AS media_nota
            FROM movies m
            LEFT JOIN ratings r ON r.movie_id = m.movie_id
            GROUP BY m.movie_id
            HAVING total_avaliacoes >= 30
            ORDER BY media_nota DESC, total_avaliacoes DESC, m.title ASC
            LIMIT :limit'
        );
        $statement->bindValue(':limit', $limit, PDO::PARAM_INT);
        $statement->execute();

        return array_map(fn (array $row): array => $this->hydrateCatalogRow($row), $statement->fetchAll());
    }

    public function getRecentMovies(int $limit = 24): array
    {
        $statement = $this->pdo->prepare(
            'SELECT
                m.movie_id,
                m.title,
                m.year,
                m.genres,
                m.imdb_id,
                m.tmdb_id,
                COUNT(r.movie_id) AS total_avaliacoes,
                AVG(r.rating) AS media_nota
            FROM movies m
            LEFT JOIN ratings r ON r.movie_id = m.movie_id
            GROUP BY m.movie_id
            ORDER BY m.year DESC, total_avaliacoes DESC, m.title ASC
            LIMIT :limit'
        );
        $statement->bindValue(':limit', $limit, PDO::PARAM_INT);
        $statement->execute();

        return array_map(fn (array $row): array => $this->hydrateCatalogRow($row), $statement->fetchAll());
    }

    public function getPopularMoviesExcluding(array $excludedIds, int $limit = 24): array
    {
        if ($limit <= 0) {
            return [];
        }

        $excludedIds = array_values(array_unique(array_map('intval', $excludedIds)));
        $where = '';
        if ($excludedIds !== []) {
            $placeholders = [];
            foreach ($excludedIds as $index => $movieId) {
                $placeholders[] = ':excluded_' . $index;
            }
            $where = 'WHERE m.movie_id NOT IN (' . implode(', ', $placeholders) . ')';
        }

        $statement = $this->pdo->prepare(
            'SELECT
                m.movie_id,
                m.title,
                m.year,
                m.genres,
                m.imdb_id,
                m.tmdb_id,
                COUNT(r.movie_id) AS total_avaliacoes,
                AVG(r.rating) AS media_nota
            FROM movies m
            LEFT JOIN ratings r ON r.movie_id = m.movie_id
            ' . $where . '
            GROUP BY m.movie_id
            HAVING total_avaliacoes >= 5
            ORDER BY total_avaliacoes DESC, media_nota DESC, m.title ASC
            LIMIT :limit'
        );

        foreach ($excludedIds as $index => $movieId) {
            $statement->bindValue(':excluded_' . $index, $movieId, PDO::PARAM_INT);
        }
        $statement->bindValue(':limit', $limit, PDO::PARAM_INT);
        $statement->execute();

        return array_map(fn (array $row): array => $this->hydrateCatalogRow($row), $statement->fetchAll());
    }

    public function getMoviesByGenresExcluding(array $genres, array $excludedIds, int $limit = 12): array
    {
        if ($limit <= 0 || $genres === []) {
            return [];
        }

        $genres = array_values(array_unique(array_filter(array_map('strval', $genres))));
        $excludedIds = array_values(array_unique(array_map('intval', $excludedIds)));

        $genreParts = [];
        foreach ($genres as $index => $genre) {
            $genreParts[] = 'm.genres LIKE :genre_' . $index;
        }

        $excludedClause = '';
        if ($excludedIds !== []) {
            $placeholders = [];
            foreach ($excludedIds as $index => $movieId) {
                $placeholders[] = ':excluded_' . $index;
            }
            $excludedClause = 'AND m.movie_id NOT IN (' . implode(', ', $placeholders) . ')';
        }

        $statement = $this->pdo->prepare(
            'SELECT
                m.movie_id,
                m.title,
                m.year,
                m.genres,
                m.imdb_id,
                m.tmdb_id,
                COUNT(r.movie_id) AS total_avaliacoes,
                AVG(r.rating) AS media_nota
            FROM movies m
            LEFT JOIN ratings r ON r.movie_id = m.movie_id
            WHERE (' . implode(' OR ', $genreParts) . ')
            ' . $excludedClause . '
            GROUP BY m.movie_id
            ORDER BY total_avaliacoes DESC, media_nota DESC, m.year DESC, m.title ASC
            LIMIT :limit'
        );

        foreach ($genres as $index => $genre) {
            $statement->bindValue(':genre_' . $index, '%' . $genre . '%', PDO::PARAM_STR);
        }

        foreach ($excludedIds as $index => $movieId) {
            $statement->bindValue(':excluded_' . $index, $movieId, PDO::PARAM_INT);
        }

        $statement->bindValue(':limit', $limit, PDO::PARAM_INT);
        $statement->execute();

        return array_map(fn (array $row): array => $this->hydrateCatalogRow($row), $statement->fetchAll());
    }

    public function getMovieById(int $movieId): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT
                m.movie_id,
                m.title,
                m.year,
                m.genres,
                m.imdb_id,
                m.tmdb_id,
                COUNT(r.movie_id) AS total_avaliacoes,
                AVG(r.rating) AS media_nota
            FROM movies m
            LEFT JOIN ratings r ON r.movie_id = m.movie_id
            WHERE m.movie_id = :movie_id
            GROUP BY m.movie_id
            LIMIT 1'
        );
        $statement->bindValue(':movie_id', $movieId, PDO::PARAM_INT);
        $statement->execute();
        $row = $statement->fetch();

        return $row !== false ? $this->hydrateCatalogRow($row) : null;
    }

    public function getArtworkCache(int $movieId): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT movie_id, poster_url, backdrop_url, status, fetched_at
             FROM artwork_cache
             WHERE movie_id = :movie_id
             LIMIT 1'
        );
        $statement->bindValue(':movie_id', $movieId, PDO::PARAM_INT);
        $statement->execute();
        $row = $statement->fetch();

        return $row !== false ? $row : null;
    }

    public function getTrailerCache(int $movieId): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT movie_id, site, video_key, title, status, fetched_at
             FROM trailer_cache
             WHERE movie_id = :movie_id
             LIMIT 1'
        );
        $statement->bindValue(':movie_id', $movieId, PDO::PARAM_INT);
        $statement->execute();
        $row = $statement->fetch();

        return $row !== false ? $row : null;
    }

    public function saveArtworkCache(int $movieId, ?string $posterUrl, ?string $backdropUrl, string $status): void
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO artwork_cache (movie_id, poster_url, backdrop_url, status, fetched_at)
             VALUES (:movie_id, :poster_url, :backdrop_url, :status, CURRENT_TIMESTAMP)
             ON CONFLICT(movie_id) DO UPDATE SET
                poster_url = excluded.poster_url,
                backdrop_url = excluded.backdrop_url,
                status = excluded.status,
                fetched_at = excluded.fetched_at'
        );
        $statement->execute([
            ':movie_id' => $movieId,
            ':poster_url' => $posterUrl,
            ':backdrop_url' => $backdropUrl,
            ':status' => $status,
        ]);
    }

    public function saveTrailerCache(int $movieId, ?string $site, ?string $videoKey, ?string $title, string $status): void
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO trailer_cache (movie_id, site, video_key, title, status, fetched_at)
             VALUES (:movie_id, :site, :video_key, :title, :status, CURRENT_TIMESTAMP)
             ON CONFLICT(movie_id) DO UPDATE SET
                site = excluded.site,
                video_key = excluded.video_key,
                title = excluded.title,
                status = excluded.status,
                fetched_at = excluded.fetched_at'
        );
        $statement->execute([
            ':movie_id' => $movieId,
            ':site' => $site,
            ':video_key' => $videoKey,
            ':title' => $title,
            ':status' => $status,
        ]);
    }

    private function initializeDatabase(): void
    {
        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS movies (
                movie_id INTEGER PRIMARY KEY,
                title TEXT NOT NULL,
                year INTEGER NULL,
                genres TEXT NOT NULL,
                imdb_id TEXT NULL,
                tmdb_id INTEGER NULL
            )'
        );

        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS ratings (
                user_id INTEGER NOT NULL,
                movie_id INTEGER NOT NULL,
                rating REAL NOT NULL,
                timestamp INTEGER NOT NULL
            )'
        );

        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS artwork_cache (
                movie_id INTEGER PRIMARY KEY,
                poster_url TEXT NULL,
                backdrop_url TEXT NULL,
                status TEXT NOT NULL DEFAULT "pending",
                fetched_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )'
        );

        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS trailer_cache (
                movie_id INTEGER PRIMARY KEY,
                site TEXT NULL,
                video_key TEXT NULL,
                title TEXT NULL,
                status TEXT NOT NULL DEFAULT "pending",
                fetched_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )'
        );

        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS app_users (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                nome TEXT NOT NULL,
                email TEXT NOT NULL UNIQUE,
                password_hash TEXT NOT NULL,
                profile_user_id INTEGER NOT NULL,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )'
        );

        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS app_user_ai_profiles (
                user_id INTEGER PRIMARY KEY,
                profile_user_id INTEGER NOT NULL,
                profile_name TEXT NOT NULL,
                explanation TEXT NOT NULL,
                selected_genres_json TEXT NOT NULL,
                detected_genres_json TEXT NOT NULL,
                onboarding_completed INTEGER NOT NULL DEFAULT 0,
                updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )'
        );

        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS app_user_movie_ratings (
                user_id INTEGER NOT NULL,
                movie_id INTEGER NOT NULL,
                rating REAL NOT NULL,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (user_id, movie_id)
            )'
        );

        $this->pdo->exec('CREATE INDEX IF NOT EXISTS idx_ratings_user ON ratings (user_id)');
        $this->pdo->exec('CREATE INDEX IF NOT EXISTS idx_ratings_movie ON ratings (movie_id)');

        $count = (int) $this->pdo->query('SELECT COUNT(*) FROM movies')->fetchColumn();
        if ($count > 0) {
            return;
        }

        $this->importCsvs();
    }

    private function importCsvs(): void
    {
        $moviesCsv = $this->readCsv($this->datasetPath . '/movies.csv');
        $linksCsv = $this->readCsv($this->datasetPath . '/links.csv');
        $ratingsCsv = $this->readCsv($this->datasetPath . '/ratings.csv');

        $linksByMovie = [];
        foreach ($linksCsv as $row) {
            $linksByMovie[(int) $row['movieId']] = [
                'imdb_id' => $row['imdbId'] !== '' ? str_pad((string) $row['imdbId'], 7, '0', STR_PAD_LEFT) : null,
                'tmdb_id' => $row['tmdbId'] !== '' ? (int) $row['tmdbId'] : null,
            ];
        }

        $this->pdo->beginTransaction();

        $movieStmt = $this->pdo->prepare(
            'INSERT INTO movies (movie_id, title, year, genres, imdb_id, tmdb_id)
             VALUES (:movie_id, :title, :year, :genres, :imdb_id, :tmdb_id)'
        );

        foreach ($moviesCsv as $row) {
            $movieId = (int) $row['movieId'];
            $links = $linksByMovie[$movieId] ?? ['imdb_id' => null, 'tmdb_id' => null];

            $movieStmt->execute([
                ':movie_id' => $movieId,
                ':title' => $row['title'],
                ':year' => $this->extractYear($row['title']),
                ':genres' => $row['genres'],
                ':imdb_id' => $links['imdb_id'],
                ':tmdb_id' => $links['tmdb_id'],
            ]);
        }

        $ratingStmt = $this->pdo->prepare(
            'INSERT INTO ratings (user_id, movie_id, rating, timestamp)
             VALUES (:user_id, :movie_id, :rating, :timestamp)'
        );

        foreach ($ratingsCsv as $row) {
            $ratingStmt->execute([
                ':user_id' => (int) $row['userId'],
                ':movie_id' => (int) $row['movieId'],
                ':rating' => (float) $row['rating'],
                ':timestamp' => (int) $row['timestamp'],
            ]);
        }

        $this->pdo->commit();
    }

    private function hydrateCatalogRow(array $row): array
    {
        $genres = $this->parseGenres((string) $row['genres']);
        $title = (string) $row['title'];
        $year = $row['year'] !== null ? (int) $row['year'] : null;

        return [
            'movie_id' => (int) $row['movie_id'],
            'title' => $title,
            'year' => $year,
            'genres' => $genres,
            'genres_text' => implode(', ', $genres),
            'genres_pt' => GenreTranslator::translateMany($genres),
            'genres_text_pt' => implode(', ', GenreTranslator::translateMany($genres)),
            'imdb_id' => $row['imdb_id'] !== null ? (string) $row['imdb_id'] : null,
            'tmdb_id' => $row['tmdb_id'] !== null ? (int) $row['tmdb_id'] : null,
            'media_nota' => $row['media_nota'] !== null ? round((float) $row['media_nota'], 2) : null,
            'total_avaliacoes' => isset($row['total_avaliacoes']) ? (int) $row['total_avaliacoes'] : 0,
            'poster_url' => CoverArtGenerator::posterDataUrl($title, $year, $genres),
            'backdrop_url' => CoverArtGenerator::backdropDataUrl($title, $year, $genres),
        ];
    }

    private function parseGenres(string $rawGenres): array
    {
        if ($rawGenres === '(no genres listed)') {
            return [];
        }

        return array_values(
            array_filter(
                explode('|', $rawGenres),
                static fn (string $genre): bool => $genre !== ''
            )
        );
    }

    private function extractYear(string $title): ?int
    {
        if (preg_match('/\((\d{4})\)\s*$/', $title, $matches) !== 1) {
            return null;
        }

        return (int) $matches[1];
    }

    private function readCsv(string $path): array
    {
        if (!is_file($path)) {
            throw new RuntimeException("Arquivo CSV não encontrado: {$path}");
        }

        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new RuntimeException("Não foi possível abrir: {$path}");
        }

        $header = fgetcsv($handle);
        if ($header === false) {
            fclose($handle);
            return [];
        }

        $rows = [];
        while (($data = fgetcsv($handle)) !== false) {
            if ($data === [null] || $data === false) {
                continue;
            }

            $rows[] = array_combine($header, $data);
        }

        fclose($handle);

        return $rows;
    }

    private function hydrateAppUser(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'nome' => (string) $row['nome'],
            'email' => (string) $row['email'],
            'password_hash' => $row['password_hash'] ?? null,
            'profile_user_id' => (int) $row['profile_user_id'],
            'created_at' => (string) $row['created_at'],
        ];
    }

    private function decodeJsonArray(string $value): array
    {
        if ($value === '') {
            return [];
        }

        try {
            $decoded = json_decode($value, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return [];
        }

        return is_array($decoded) ? $decoded : [];
    }
}
