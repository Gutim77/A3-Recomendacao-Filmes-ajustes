<?php

declare(strict_types=1);

final class ProfileCatalog
{
    public static function all(): array
    {
        return [
            1 => [
                'id' => 1,
                'nome' => 'Clássicos e Fantasia',
                'descricao' => 'Animação, musical e filmes com clima nostálgico.',
            ],
            2 => [
                'id' => 2,
                'nome' => 'Romance e Ficção',
                'descricao' => 'Romance, sci-fi, comédia e aventura leve.',
            ],
            3 => [
                'id' => 3,
                'nome' => 'Ação e Suspense',
                'descricao' => 'Horror, thriller, ação e ficção científica.',
            ],
            4 => [
                'id' => 4,
                'nome' => 'Infantil e Crime',
                'descricao' => 'Fantasia, infantil, musical e toques de mistério.',
            ],
        ];
    }

    public static function get(int $id): ?array
    {
        $profiles = self::all();
        return $profiles[$id] ?? null;
    }
}
