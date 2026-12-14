<?php

declare(strict_types=1);

namespace App\Modules\Clients\Actions;

use App\Modules\Clients\Exceptions\ClientRefused;
use App\Modules\Clients\Models\ClientNote;
use App\Modules\Clients\Models\Person;
use Carbon\CarbonImmutable;

/**
 * Ajoute une note de l'équipe sur un client, « à savoir » ou non. Au plus MAX_PINNED notes « à
 * savoir » : au-delà, plus personne ne les lit.
 */
final readonly class AddClientNote
{
    public const int MAX_LENGTH = 1000;

    public const int MAX_PINNED = 3;

    public function handle(Person $person, string $body, bool $pinned = false, ?int $by = null): ClientNote
    {
        $body = trim((string) preg_replace("/[ \t]+/u", ' ', str_replace("\r\n", "\n", $body)));
        if ($body === '' || mb_strlen($body) > self::MAX_LENGTH) {
            throw ClientRefused::because('note_required');
        }
        if ($pinned && ClientNote::query()->where('person_id', $person->id)->pinned()->count() >= self::MAX_PINNED) {
            throw ClientRefused::because('too_many_pinned');
        }

        return ClientNote::query()->create([
            'person_id' => $person->id,
            'body' => $body,
            'pinned_at' => $pinned ? CarbonImmutable::now() : null,
            'created_by' => $by,
        ]);
    }
}
