<?php

declare(strict_types=1);

namespace App\Modules\Site\Data;

/**
 * Une image prête à afficher : l'URL la plus grande et le jeu de largeurs pour srcset.
 */
final readonly class SiteImageView
{
    /**
     * @param  array<int, string>  $urls  largeur => URL, de la plus grande à la plus petite
     */
    public function __construct(
        public array $urls,
        public int $width,
        public int $height,
    ) {}

    public function url(): string
    {
        return $this->urls[array_key_first($this->urls)] ?? '';
    }

    public function smallest(): string
    {
        return $this->urls[array_key_last($this->urls)] ?? '';
    }

    public function srcset(): string
    {
        return collect($this->urls)->map(fn (string $url, int $w): string => $url.' '.$w.'w')->implode(', ');
    }
}
