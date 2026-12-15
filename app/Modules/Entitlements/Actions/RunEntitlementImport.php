<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Actions;

use App\Modules\Catalog\Contracts\Offers;
use App\Modules\Catalog\Data\OfferSummary;
use App\Modules\Entitlements\Data\ImportedRight;
use App\Modules\Entitlements\Enums\ImportRowOutcome;
use App\Modules\Entitlements\Exceptions\EntitlementRefused;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Entitlements\Models\EntitlementImport;
use App\Modules\Entitlements\Models\EntitlementImportRow;
use App\Modules\Entitlements\Support\ImportLine;
use App\Support\Branches\BranchContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Reprend les lignes vérifiées, par paquets : le navigateur rappelle cette étape jusqu'à la fin
 * (barre de progression, pas de délai dépassé sur un hébergement mutualisé) ; un import
 * interrompu reprend là où il s'était arrêté. Chaque ligne est revérifiée au moment de la créer :
 * un abonnement vendu entre-temps au comptoir pour les mêmes dates n'est pas repris en double.
 */
final readonly class RunEntitlementImport
{
    public const int CHUNK = 200;

    public function __construct(
        private ImportEntitlement $import,
        private Offers $offers,
        private BranchContext $context,
    ) {}

    /**
     * @return array{done: int, total: int, finished: bool}
     */
    public function handle(EntitlementImport $import, ?int $by = null, int $limit = self::CHUNK): array
    {
        return $this->context->consolidated(function () use ($import, $by, $limit): array {
            if ($import->finished_at === null) {
                if ($import->started_at === null) {
                    $import->forceFill(['started_at' => CarbonImmutable::now()])->save();
                }
                $rows = $import->rows()->where('outcome', ImportRowOutcome::Ready->value)->orderBy('id')->limit(max(1, $limit))->get();
                if ($rows->isNotEmpty()) {
                    $catalog = [];
                    foreach ($this->offers->forBranch($import->branch_id, (string) config('app.locale')) as $summary) {
                        $catalog[$summary->publicId] = $summary;
                    }
                    DB::transaction(function () use ($rows, $import, $catalog, $by): void {
                        foreach ($rows as $row) {
                            $this->process($import, $row, $catalog, $by);
                        }
                    });
                }
                if (! $import->rows()->where('outcome', ImportRowOutcome::Ready->value)->exists()) {
                    $import->forceFill(['finished_at' => CarbonImmutable::now()])->save();
                }
            }

            // Les lignes prêtes au départ gardent leur action, quoi qu'il leur arrive pendant l'import.
            $total = $import->rows()->whereNotNull('action')->count();
            $left = $import->rows()->where('outcome', ImportRowOutcome::Ready->value)->count();

            return ['done' => $total - $left, 'total' => $total, 'finished' => $import->finished_at !== null];
        });
    }

    /**
     * @param  array<string, OfferSummary>  $catalog
     */
    private function process(EntitlementImport $import, EntitlementImportRow $row, array $catalog, ?int $by): void
    {
        $line = ImportLine::read($row->cells, $import->mapping);
        $offer = $catalog[$import->offers[ImportLine::offerKey($line->offer)] ?? ''] ?? null;
        if ($row->person_id === null || $offer === null || ! $line->startsOn instanceof CarbonImmutable) {
            $row->forceFill(['outcome' => ImportRowOutcome::Error, 'problem' => $offer === null ? 'offer_unmapped' : 'client_not_found'])->save();

            return;
        }
        $pause = $line->pausedFrom instanceof CarbonImmutable && $line->resumesOn instanceof CarbonImmutable ? [$line->pausedFrom, $line->resumesOn->subDay()] : null;

        if ($row->action === EntitlementImportRow::PAUSE && $row->entitlement_id !== null && $pause !== null) {
            $target = Entitlement::query()->withoutGlobalScope('branch')->find($row->entitlement_id);
            try {
                if ($target === null) {
                    throw EntitlementRefused::because('import_pause_taken');
                }
                $this->import->addPause($target, $pause[0], $pause[1], $line->pauseReason, $by);
            } catch (EntitlementRefused) {
                $row->forceFill(['outcome' => ImportRowOutcome::Ignored, 'problem' => 'already_now'])->save();

                return;
            }
            $row->forceFill(['outcome' => ImportRowOutcome::Imported])->save();

            return;
        }

        // Revérifié maintenant : le même abonnement a pu être vendu ou repris depuis la vérification.
        $twin = Entitlement::query()->withoutGlobalScope('branch')
            ->where('person_id', $row->person_id)->whereNull('cancelled_at')
            ->whereDate('starts_on', $line->startsOn->toDateString())
            ->where('offer_code', $offer->code)
            ->first();
        if ($twin !== null) {
            $row->forceFill(['outcome' => ImportRowOutcome::Ignored, 'problem' => 'already_now', 'detail' => mb_substr($twin->offer_name, 0, 190), 'entitlement_id' => $twin->id])->save();

            return;
        }

        $right = $this->import->handle(new ImportedRight(
            personId: $row->person_id,
            branchId: $import->branch_id,
            offer: $offer,
            label: $line->offer,
            startsOn: $line->startsOn,
            endsOn: $line->endsOn instanceof CarbonImmutable ? $line->endsOn : null,
            sessions: is_int($line->sessions) ? $line->sessions : null,
            pauseFrom: $pause[0] ?? null,
            pauseTo: $pause[1] ?? null,
            pauseReason: $line->pauseReason,
            sourceRef: mb_substr($import->public_id.':'.$row->line, 0, 64),
        ), $by);
        $row->forceFill(['outcome' => ImportRowOutcome::Imported, 'entitlement_id' => $right->id])->save();
    }
}
