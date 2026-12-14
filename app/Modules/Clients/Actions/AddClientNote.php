<?php

declare(strict_types=1);

namespace App\Modules\Clients\Actions;

use App\Modules\Clients\Enums\NoteAudience;
use App\Modules\Clients\Exceptions\ClientRefused;
use App\Modules\Clients\Models\ClientNote;
use App\Modules\Clients\Models\Person;
use Carbon\CarbonImmutable;

/**
 * Ajoute une note de l'équipe sur un client : pour toute l'équipe, les coachs ou la direction ;
 * « à savoir » (épinglée) ou rappel daté, qui devient « à savoir » le jour venu. Au plus
 * MAX_PINNED notes épinglées : au-delà, plus personne ne les lit.
 */
final readonly class AddClientNote
{
    public const int MAX_LENGTH = 1000;

    public const int MAX_PINNED = 3;

    /** Un rappel se fixe au plus un an à l'avance. */
    public const int MAX_REMINDER_DAYS = 366;

    public function handle(
        Person $person,
        string $body,
        bool $pinned = false,
        ?int $by = null,
        NoteAudience $audience = NoteAudience::Team,
        ?CarbonImmutable $remindOn = null,
    ): ClientNote {
        $body = trim((string) preg_replace("/[ \t]+/u", ' ', str_replace("\r\n", "\n", $body)));
        if ($body === '' || mb_strlen($body) > self::MAX_LENGTH) {
            throw ClientRefused::because('note_required');
        }
        if ($pinned && ClientNote::query()->where('person_id', $person->id)->pinned()->count() >= self::MAX_PINNED) {
            throw ClientRefused::because('too_many_pinned');
        }
        // La veille est tolérée : selon le fuseau de la succursale, « aujourd'hui » peut l'être encore.
        $today = CarbonImmutable::today();
        if ($remindOn !== null && ($remindOn->lt($today->subDay()) || $remindOn->gt($today->addDays(self::MAX_REMINDER_DAYS)))) {
            throw ClientRefused::because('reminder_invalid');
        }

        return ClientNote::query()->create([
            'person_id' => $person->id,
            'body' => $body,
            'pinned_at' => $pinned ? CarbonImmutable::now() : null,
            'audience' => $audience,
            'remind_on' => $remindOn?->toDateString(),
            'created_by' => $by,
        ]);
    }
}
