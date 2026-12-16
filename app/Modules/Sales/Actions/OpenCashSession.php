<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Modules\Identity\Contracts\StaffDirectory;
use App\Modules\Sales\Events\CashFloatDiffers;
use App\Modules\Sales\Exceptions\SaleRefused;
use App\Modules\Sales\Models\CashSession;
use App\Modules\Sales\Queries\CashDrawers;
use App\Modules\Sales\Queries\CashRules;
use App\Support\Money\Money;
use Illuminate\Support\Facades\DB;

/**
 * Ouvre la caisse d'un poste d'accueil (ou, hors poste, celle de la personne) avec le fond trouvé
 * dans le tiroir. Le fond laissé à la fermeture précédente est proposé ; un fond différent est
 * signalé au gérant. Une caisse déjà ouverte ici est rendue telle quelle.
 */
final readonly class OpenCashSession
{
    public function __construct(
        private CashDrawers $drawers,
        private CashRules $rules,
        private StaffDirectory $staff,
    ) {}

    public function handle(int $branchId, ?int $stationId, int $staffId, int $floatMinor): CashSession
    {
        if ($floatMinor < 0 || $floatMinor > 100_000_000) {
            throw SaleRefused::because('drawer_float_invalid');
        }
        $currency = $this->rules->currency();

        return DB::transaction(function () use ($branchId, $stationId, $staffId, $floatMinor, $currency): CashSession {
            $open = $this->drawers->open($branchId, $stationId, $staffId);
            if ($open !== null) {
                return $open;
            }
            $last = $this->drawers->lastClosing($branchId, $stationId, $staffId);
            $session = CashSession::query()->create([
                'branch_id' => $branchId,
                'station_id' => $stationId,
                'staff_id' => $staffId,
                'float_minor' => $floatMinor,
                'proposed_minor' => $last?->left_minor,
                'currency' => $currency,
            ]);

            if ($last !== null && $last->left_minor !== $floatMinor) {
                $locale = (string) config('app.locale');
                CashFloatDiffers::dispatch(
                    $branchId,
                    $this->staff->names([$staffId])[$staffId] ?? '',
                    Money::of($floatMinor, $currency)->format($locale),
                    Money::of($last->left_minor, $currency)->format($locale),
                    $floatMinor - $last->left_minor,
                    route('drawer.index', [], false),
                    $staffId,
                );
            }

            return $session;
        });
    }
}
