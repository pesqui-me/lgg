<?php

declare(strict_types=1);

namespace App\Modules\Access\Actions;

use App\Modules\Access\Exceptions\AccessRefused;
use App\Modules\Access\Models\OpeningHour;
use App\Modules\Access\Queries\OpeningHours;
use Illuminate\Support\Facades\DB;

/**
 * Les horaires d'ouverture d'une salle (Réglages › Accès, direction), pour les sept jours.
 * Hors de ces heures une carte reste acceptée : le passage est seulement marqué « hors horaires ».
 * Les jours fériés passent par la fermeture exceptionnelle.
 */
final readonly class SetOpeningHours
{
    /**
     * @param  array<int, array{open: bool, from: string, to: string}>  $week  par jour ISO (1 = lundi)
     *
     * @throws AccessRefused
     */
    public function handle(int $branchId, array $week, ?int $by = null): void
    {
        $rows = [];
        foreach (range(1, 7) as $day) {
            $entry = $week[$day] ?? null;
            if ($entry === null) {
                throw AccessRefused::because('hours_missing');
            }
            if (! self::time($entry['from']) || ! self::time($entry['to'])
                || OpeningHours::minutes($entry['from']) >= OpeningHours::minutes($entry['to'])) {
                throw AccessRefused::because('hours_invalid');
            }
            $rows[$day] = $entry;
        }

        DB::transaction(function () use ($branchId, $rows, $by): void {
            foreach ($rows as $day => $entry) {
                OpeningHour::query()->withoutGlobalScope('branch')->updateOrCreate(
                    ['branch_id' => $branchId, 'weekday' => $day],
                    ['is_open' => $entry['open'], 'opens' => $entry['from'], 'closes' => $entry['to'], 'updated_by' => $by],
                );
            }
        });
    }

    private static function time(string $value): bool
    {
        if (preg_match('/^([01]\d|2[0-4]):([0-5]\d)$/', $value, $m) !== 1) {
            return false;
        }

        return (int) $m[1] < 24 || $m[2] === '00';
    }
}
