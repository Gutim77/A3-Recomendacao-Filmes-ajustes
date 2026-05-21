<?php

declare(strict_types=1);

final class GenreTranslator
{
    private const MAP = [
        'Action' => 'Ação',
        'Adventure' => 'Aventura',
        'Animation' => 'Animação',
        'Children' => 'Infantil',
        'Comedy' => 'Comédia',
        'Crime' => 'Crime',
        'Documentary' => 'Documentário',
        'Drama' => 'Drama',
        'Fantasy' => 'Fantasia',
        'Film-Noir' => 'Film-Noir',
        'Horror' => 'Terror',
        'IMAX' => 'IMAX',
        'Musical' => 'Musical',
        'Mystery' => 'Mistério',
        'Romance' => 'Romance',
        'Sci-Fi' => 'Ficção Científica',
        'Thriller' => 'Suspense',
        'War' => 'Guerra',
        'Western' => 'Faroeste',
    ];

    public static function all(): array
    {
        return self::MAP;
    }

    public static function translate(string $genre): string
    {
        return self::MAP[$genre] ?? $genre;
    }

    public static function translateMany(array $genres): array
    {
        return array_map([self::class, 'translate'], $genres);
    }
}
