<?php

declare(strict_types=1);

namespace App\Modules\Clients\Actions;

use App\Modules\Clients\Enums\CardMethod;
use App\Modules\Clients\Exceptions\ClientRefused;
use App\Modules\Clients\Models\CardDelivery;
use App\Modules\Clients\Models\Person;
use Illuminate\Support\Facades\DB;

/**
 * Note qu'une ou plusieurs cartes ont été imprimées ou envoyées. Sur une planche A4, chaque carte
 * prend l'emplacement suivant, à partir de celui choisi, et une nouvelle planche repart de 1.
 */
final readonly class RecordCardDelivery
{
    public const int SLOTS = 10;

    public function __construct(
        private IssueCardToken $tokens,
    ) {}

    /**
     * @param  list<Person>  $people  dans l'ordre d'impression
     * @return list<CardDelivery>
     */
    public function handle(array $people, CardMethod $method, ?int $branchId = null, ?int $by = null, int $startSlot = 1): array
    {
        if ($people === []) {
            return [];
        }
        if ($startSlot < 1 || $startSlot > self::SLOTS) {
            throw ClientRefused::because('card_slot');
        }
        foreach ($people as $person) {
            if ($person->merged_into_id !== null || $person->trashed()) {
                throw ClientRefused::because('card_unavailable');
            }
        }

        return DB::transaction(function () use ($people, $method, $branchId, $by, $startSlot): array {
            $deliveries = [];
            foreach ($people as $k => $person) {
                $this->tokens->handle($person);
                $deliveries[] = CardDelivery::query()->create([
                    'person_id' => $person->id,
                    'branch_id' => $branchId,
                    'method' => $method,
                    'slot' => $method === CardMethod::Sheet ? ($startSlot - 1 + $k) % self::SLOTS + 1 : null,
                    'created_by' => $by,
                ]);
            }

            return $deliveries;
        });
    }
}
