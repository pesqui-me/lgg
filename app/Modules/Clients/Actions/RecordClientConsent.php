<?php

declare(strict_types=1);

namespace App\Modules\Clients\Actions;

use App\Modules\Clients\Enums\ConsentKind;
use App\Modules\Clients\Enums\ConsentSource;
use App\Modules\Clients\Models\ClientConsent;
use App\Modules\Clients\Models\Person;
use App\Modules\Clients\Queries\ClientConsents;
use Carbon\CarbonImmutable;

/**
 * Note un accord donné ou retiré, daté. Rien n'est écrit si la réponse déjà notée ne change pas :
 * l'historique ne garde que les changements. Une première réponse est toujours notée, même quand
 * elle confirme la valeur par défaut (un refus daté est aussi une preuve).
 */
final readonly class RecordClientConsent
{
    public function __construct(private ClientConsents $consents) {}

    public function handle(Person $person, ConsentKind $kind, bool $granted, ConsentSource $source, ?int $by = null, ?CarbonImmutable $at = null): ?ClientConsent
    {
        $current = $this->consents->current($person->id)[$kind->value];
        if ($current['recorded'] && $current['granted'] === $granted) {
            return null;
        }

        return ClientConsent::query()->create([
            'person_id' => $person->id,
            'kind' => $kind,
            'granted' => $granted,
            'source' => $source,
            'recorded_at' => $at ?? CarbonImmutable::now(),
            'recorded_by' => $by,
        ]);
    }
}
