<?php

declare(strict_types=1);

namespace App\Modules\Clients\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * Les données personnelles d'un client viennent d'être effacées. Les autres modules effacent ce
 * qu'ils gardent de lui (coordonnées d'une commande en ligne…), sans toucher aux ventes.
 */
final readonly class ClientErased implements ShouldDispatchAfterCommit
{
    public function __construct(
        public int $personId,
        public ?int $by = null,
    ) {}
}
