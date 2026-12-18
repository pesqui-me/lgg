<?php

declare(strict_types=1);

namespace App\Modules\Access\Data;

/**
 * Ce que la borne affiche en grand pendant 4 secondes : la couleur (ok vert, warn orange, no
 * rouge), l'accroche, le prénom, une phrase, une précision et la photo du client.
 */
final readonly class KioskVerdict
{
    public function __construct(
        public string $tone,
        public string $kicker,
        public string $title,
        public string $line,
        public ?string $extra = null,
        public ?string $photo = null,
    ) {}

    /**
     * @return array{tone: string, kicker: string, title: string, line: string, extra: string|null, photo: string|null}
     */
    public function toArray(): array
    {
        return ['tone' => $this->tone, 'kicker' => $this->kicker, 'title' => $this->title, 'line' => $this->line, 'extra' => $this->extra, 'photo' => $this->photo];
    }
}
