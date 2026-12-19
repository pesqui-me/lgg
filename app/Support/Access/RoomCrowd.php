<?php

declare(strict_types=1);

namespace App\Support\Access;

/**
 * L'affluence d'une salle pour le public, sans aucun chiffre de personnes : « calme », « comme
 * d'habitude » ou « du monde » maintenant, et la courbe habituelle du jour (0 à 100 par heure).
 *
 * @phpstan-type Hour array{h: int, level: int, now: bool}
 */
final readonly class RoomCrowd
{
    public const string CALM = 'calm';

    public const string USUAL = 'usual';

    public const string BUSY = 'busy';

    /**
     * @param  list<array{h: int, level: int, now: bool}>  $hours
     */
    public function __construct(
        public string $now,
        public array $hours,
        public ?int $busiest,
        public int $weekday,
    ) {}
}
