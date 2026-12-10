<?php

declare(strict_types=1);

namespace App\Modules\Payments\Data;

use App\Modules\Payments\Enums\Provider;

/**
 * Où en est un fournisseur dans cette installation (écran de réglages).
 */
final readonly class ProviderState
{
    public function __construct(
        public Provider $provider,
        public bool $enabled,
        public bool $configured,
        public bool $sandbox,
        public string $webhookUrl,
    ) {}

    public function isUsable(): bool
    {
        return $this->enabled && $this->configured;
    }
}
