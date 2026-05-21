<?php

declare(strict_types=1);

final class AuthService
{
    private const SESSION_KEY = 'cinemax_app_user_id';

    public function __construct(
        private readonly MovieLensRepository $repository
    ) {
    }

    public function currentUser(): ?array
    {
        $userId = isset($_SESSION[self::SESSION_KEY]) ? (int) $_SESSION[self::SESSION_KEY] : 0;
        if ($userId <= 0) {
            return null;
        }

        $user = $this->repository->getAppUserById($userId);
        if ($user === null) {
            unset($_SESSION[self::SESSION_KEY]);
            return null;
        }

        return $user;
    }

    public function requireUser(): array
    {
        $user = $this->currentUser();
        if ($user !== null) {
            return $user;
        }

        header('Location: login.php');
        exit;
    }

    public function login(string $email, string $password): ?array
    {
        $user = $this->repository->getAppUserByEmail($email);
        if ($user === null || empty($user['password_hash'])) {
            return null;
        }

        if (!password_verify($password, (string) $user['password_hash'])) {
            return null;
        }

        $_SESSION[self::SESSION_KEY] = (int) $user['id'];

        return $this->currentUser();
    }

    public function register(string $nome, string $email, string $password, int $profileUserId): array
    {
        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        if ($passwordHash === false) {
            throw new RuntimeException('Não foi possível proteger a senha.');
        }

        $user = $this->repository->createAppUser($nome, $email, $passwordHash, $profileUserId);
        $_SESSION[self::SESSION_KEY] = (int) $user['id'];

        return $user;
    }

    public function logout(): void
    {
        unset($_SESSION[self::SESSION_KEY]);
    }
}
