<?php

declare(strict_types=1);

namespace App\Support\Navigation;

use Closure;

/**
 * Une entrée de navigation déclarée par un module.
 *
 * Les libellés sont des clés de traduction ; l'entrée est visible si l'utilisateur a au moins
 * une des capacités (aucune capacité = visible par tout le personnel connecté).
 */
final readonly class NavItem
{
    /**
     * @param  list<string>  $abilities  capacités Gate, une seule suffit
     * @param  string|null  $activeRoutes  motif des routes qui allument l'entrée (défaut : la route seule)
     * @param  (Closure(): ?int)|null  $badge  compteur à afficher (null ou 0 = rien)
     */
    public function __construct(
        public string $key,
        public string $label,
        public string $route,
        public string $icon,
        public array $abilities = [],
        public NavSection $section = NavSection::Main,
        public int $order = 100,
        public ?string $activeRoutes = null,
        public ?string $description = null,
        public ?Closure $badge = null,
    ) {}

    public function activePattern(): string
    {
        return $this->activeRoutes ?? $this->route;
    }
}
