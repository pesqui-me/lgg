<?php

declare(strict_types=1);

namespace App\Modules\Shell\Data;

/**
 * Un groupe de la barre de commande (« Clients », « Actions », « Aller à »).
 */
final readonly class CommandGroup
{
    /**
     * @param  list<CommandItem>  $items
     */
    public function __construct(
        public string $label,
        public array $items,
    ) {}
}
