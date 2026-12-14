<?php

declare(strict_types=1);

namespace App\Support\Commands;

/**
 * Un geste sur le client trouvé par la barre de commande (« Vendre à Awa K. »).
 *
 * La route reçoit le code du client dans le paramètre $parameter.
 */
final readonly class ClientCommand
{
    /**
     * @param  string  $label  clé de traduction, reçoit :name
     * @param  list<string>  $abilities  capacités Gate, une seule suffit
     */
    public function __construct(
        public string $key,
        public string $label,
        public string $route,
        public string $icon,
        public string $parameter = 'client',
        public array $abilities = [],
        public ?string $shortcut = null,
        public int $order = 100,
    ) {}
}
