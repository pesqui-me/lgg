<?php

declare(strict_types=1);

namespace App\Modules\Clients\Data;

/**
 * Un client tel que le garde le poste d'accueil pour scanner sans internet : ses codes de carte
 * et l'empreinte du jeton de sa carte sur téléphone (jamais le jeton lui-même).
 */
final readonly class RosterEntry
{
    /**
     * @param  list<string>  $codes  code NOGYM et ancien code repris, en majuscules
     * @param  string|null  $tokenHash  16 premiers caractères hexadécimaux du sha256 du jeton
     */
    public function __construct(
        public int $id,
        public string $name,
        public string $firstName,
        public array $codes,
        public ?string $tokenHash,
    ) {}
}
