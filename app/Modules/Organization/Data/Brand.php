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
     */
    public function __construct(
        public string $name,
        public ?string $logoUrl,
        public string $color,
        public array $palette,
        public string $contactEmail,
        public string $contactPhone,
    ) {}

    /** Bloc CSS qui remplace la couleur de marque du thème clair. */
    public function css(): string
    {
        $vars = '';
        foreach ($this->palette as $name => $value) {
            $vars .= $name.':'.$value.';';
        }

        return ":root:not([data-theme='night']){".$vars.'}';
    }
}
