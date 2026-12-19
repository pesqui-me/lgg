<?php

declare(strict_types=1);

namespace App\Modules\Organization\Data;

/**
 * Identité visible de l'entreprise (nom, logo, couleur), réglée dans l'application.
 */
final readonly class Brand
{
    /**
     * @param  array<string, string>  $palette  variables CSS --ng-brand* dérivées de la couleur
     * @param  array<string, string>  $nightPalette  les mêmes pour le thème nuit (site public)
     * @param  string|null  $logoDarkUrl  version claire du logo, pour les fonds sombres
     */
    public function __construct(
        public string $name,
        public ?string $logoUrl,
        public string $color,
        public array $palette,
        public string $contactEmail,
        public string $contactPhone,
        public array $nightPalette = [],
        public ?string $logoDarkUrl = null,
    ) {}

    /** Le logo à poser sur un fond sombre : sa version claire si elle existe, sinon le logo. */
    public function logoOnDark(): ?string
    {
        return $this->logoDarkUrl ?? $this->logoUrl;
    }

    /** Bloc CSS qui remplace la couleur de marque des thèmes clair et nuit. */
    public function css(): string
    {
        $css = ":root:not([data-theme='night']){".self::vars($this->palette).'}';

        return $this->nightPalette === [] ? $css : $css."[data-theme='night']{".self::vars($this->nightPalette).'}';
    }

    /**
     * @param  array<string, string>  $palette
     */
    private static function vars(array $palette): string
    {
        $vars = '';
        foreach ($palette as $name => $value) {
            $vars .= $name.':'.$value.';';
        }

        return $vars;
    }
}
