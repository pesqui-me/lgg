<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Data;

final readonly class RenderedMessage
{
    public function __construct(
        public string $title,
        public string $body,
    ) {}
}
