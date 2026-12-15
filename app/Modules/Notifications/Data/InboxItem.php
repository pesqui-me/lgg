<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Data;

use App\Support\Notifications\Importance;
use Carbon\CarbonImmutable;

/**
 * Une ligne de la cloche ou de la page des notifications, déjà rendue dans la langue de la personne.
 */
final readonly class InboxItem
{
    public function __construct(
        public string $id,
        public string $title,
        public string $body,
        public Importance $importance,
        public bool $isRead,
        public bool $isOpenAction,
        public CarbonImmutable $createdAt,
        /** Où traiter : un chemin de l'application (« /admin/clients/… »), donné par l'événement. */
        public ?string $link = null,
    ) {}
}
