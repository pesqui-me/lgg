<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Data;

/** Le texte d'un rappel automatique, dans la langue du message. */
final readonly class ReminderContent
{
    /**
     * @param  list<string>  $lines
     */
    public function __construct(
        public string $subject,
        public string $greeting,
        public array $lines,
        public ?string $button,
        public ?string $url,
        public string $sign,
        public string $club,
        public string $note,
    ) {}
}
