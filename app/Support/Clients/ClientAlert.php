<?php

declare(strict_types=1);

namespace App\Support\Clients;

/**
 * Un bandeau en tête de fiche client, apporté par un autre module : « Reste à payer : 5 000 F »,
 * avec son geste (« Encaisser »). Le ton suit les jetons du design (warning, danger, info).
 */
final readonly class ClientAlert
{
    public function __construct(
        public string $tone,
        public string $icon,
        public string $title,
        public ?string $detail = null,
        public ?string $actionLabel = null,
        public ?string $actionUrl = null,
    ) {}
}
