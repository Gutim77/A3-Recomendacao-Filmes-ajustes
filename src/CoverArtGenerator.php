<?php

declare(strict_types=1);

final class CoverArtGenerator
{
    public static function posterDataUrl(string $title, ?int $year, array $genres = []): string
    {
        return 'data:image/svg+xml;base64,' . base64_encode(self::posterSvg($title, $year, $genres));
    }

    public static function posterSvg(string $title, ?int $year, array $genres = []): string
    {
        [$primary, $secondary] = self::paletteFor($title);
        $displayTitle = self::wrapTitle($title, 18, 3);
        $genreLine = implode(' • ', array_slice($genres, 0, 3));
        $yearLabel = $year !== null ? (string) $year : 'Catálogo';

        return <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" width="320" height="480" viewBox="0 0 320 480">
  <defs>
    <linearGradient id="bg" x1="0" y1="0" x2="1" y2="1">
      <stop offset="0%" stop-color="{$primary}"/>
      <stop offset="100%" stop-color="{$secondary}"/>
    </linearGradient>
    <linearGradient id="shadow" x1="0" y1="0" x2="0" y2="1">
      <stop offset="0%" stop-color="rgba(0,0,0,0.02)"/>
      <stop offset="100%" stop-color="rgba(0,0,0,0.75)"/>
    </linearGradient>
  </defs>
  <rect width="320" height="480" rx="20" fill="url(#bg)"/>
  <circle cx="260" cy="78" r="78" fill="rgba(255,255,255,0.08)"/>
  <circle cx="70" cy="420" r="110" fill="rgba(0,0,0,0.14)"/>
  <rect x="20" y="20" width="280" height="440" rx="18" fill="none" stroke="rgba(255,255,255,0.15)"/>
  <rect x="0" y="270" width="320" height="210" fill="url(#shadow)"/>
  <text x="28" y="54" font-size="20" font-family="Arial, Helvetica, sans-serif" fill="#fca5a5" font-weight="700">CINEMAX</text>
  <text x="28" y="334" font-size="32" font-family="Arial, Helvetica, sans-serif" fill="#ffffff" font-weight="800">{$displayTitle}</text>
  <text x="28" y="432" font-size="16" font-family="Arial, Helvetica, sans-serif" fill="#fde68a">{$yearLabel}</text>
  <text x="28" y="454" font-size="13" font-family="Arial, Helvetica, sans-serif" fill="#e5e7eb">{$genreLine}</text>
</svg>
SVG;
    }

    public static function backdropDataUrl(string $title, ?int $year, array $genres = []): string
    {
        return 'data:image/svg+xml;base64,' . base64_encode(self::backdropSvg($title, $year, $genres));
    }

    public static function backdropSvg(string $title, ?int $year, array $genres = []): string
    {
        [$primary, $secondary] = self::paletteFor($title . '_backdrop');
        $displayTitle = self::wrapTitle($title, 28, 2);
        $genreLine = implode(' • ', array_slice($genres, 0, 4));
        $yearLabel = $year !== null ? (string) $year : 'Catálogo';

        return <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" width="1280" height="720" viewBox="0 0 1280 720">
  <defs>
    <linearGradient id="bg" x1="0" y1="0" x2="1" y2="0">
      <stop offset="0%" stop-color="#050505"/>
      <stop offset="45%" stop-color="{$primary}"/>
      <stop offset="100%" stop-color="{$secondary}"/>
    </linearGradient>
    <linearGradient id="fade" x1="0" y1="0" x2="1" y2="0">
      <stop offset="0%" stop-color="rgba(0,0,0,0.88)"/>
      <stop offset="100%" stop-color="rgba(0,0,0,0.10)"/>
    </linearGradient>
  </defs>
  <rect width="1280" height="720" fill="url(#bg)"/>
  <circle cx="980" cy="180" r="180" fill="rgba(255,255,255,0.08)"/>
  <circle cx="1120" cy="620" r="240" fill="rgba(0,0,0,0.20)"/>
  <rect width="960" height="720" fill="url(#fade)"/>
  <text x="74" y="96" font-size="28" font-family="Arial, Helvetica, sans-serif" fill="#ef4444" font-weight="700">CINEMAX</text>
  <text x="74" y="300" font-size="74" font-family="Arial, Helvetica, sans-serif" fill="#ffffff" font-weight="900">{$displayTitle}</text>
  <text x="80" y="432" font-size="26" font-family="Arial, Helvetica, sans-serif" fill="#fca5a5">{$yearLabel}</text>
  <text x="80" y="474" font-size="24" font-family="Arial, Helvetica, sans-serif" fill="#e5e7eb">{$genreLine}</text>
</svg>
SVG;
    }

    private static function paletteFor(string $seed): array
    {
        $palettes = [
            ['#7f1d1d', '#111827'],
            ['#b91c1c', '#1f2937'],
            ['#991b1b', '#0f172a'],
            ['#dc2626', '#111111'],
            ['#7c2d12', '#1e293b'],
            ['#9f1239', '#111827'],
        ];

        $index = abs(crc32($seed)) % count($palettes);
        return $palettes[$index];
    }

    private static function wrapTitle(string $title, int $lineLength, int $maxLines): string
    {
        $cleanTitle = preg_replace('/\s*\(\d{4}\)\s*$/', '', $title) ?? $title;
        $words = preg_split('/\s+/', trim($cleanTitle)) ?: [$cleanTitle];

        $wrapped = wordwrap($cleanTitle, $lineLength, "\n", true);
        $lines = explode("\n", $wrapped);
        if (count($lines) > $maxLines) {
            $lines = array_slice($lines, 0, $maxLines);
            $lastIndex = count($lines) - 1;
            $lines[$lastIndex] = rtrim(mb_substr($lines[$lastIndex], 0, max(0, $lineLength - 1))) . '…';
        }
        $escapedLines = array_map(
            static function (string $line): string {
                $line = str_replace('&', '&amp;', $line);
                $line = str_replace('<', '&lt;', $line);
                return str_replace('>', '&gt;', $line);
            },
            $lines
        );

        $tspans = [];
        foreach ($escapedLines as $index => $line) {
            $dy = $index === 0 ? '0' : '1.1em';
            $tspans[] = '<tspan dy="' . $dy . '">' . $line . '</tspan>';
        }

        return implode('', $tspans);
    }
}
