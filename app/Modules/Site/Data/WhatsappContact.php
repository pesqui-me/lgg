<?php

declare(strict_types=1);

namespace App\Modules\Site\Data;

/**
 * Le WhatsApp d'un club sur le site : son nom, le numéro tel que saisi et le lien qui ouvre la
 * conversation.
 */
final readonly class WhatsappContact
{
    public function __construct(
        public int $branchId,
        public string $club,
        public string $number,
        public string $url,
    ) {}
}
