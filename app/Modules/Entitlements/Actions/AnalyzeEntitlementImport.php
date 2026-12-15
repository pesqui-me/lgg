<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Actions;

use App\Modules\Catalog\Contracts\Offers;
use App\Modules\Catalog\Data\OfferSummary;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Clients\Contracts\Clients;
use App\Modules\Clients\Data\ClientHint;
use App\Modules\Entitlements\Enums\EntitlementSource;
use App\Modules\Entitlements\Enums\ImportRowOutcome;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Entitlements\Models\EntitlementImport;
use App\Modules\Entitlements\Models\EntitlementImportRow;
use App\Modules\Entitlements\Support\ImportLine;
use App\Modules\Entitlements\Support\ImportOffers;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Vérifie chaque ligne d'un fichier d'abonnements, sans rien créer : la fiche du client
 * (retrouvée par code, téléphone ou nom ; plusieurs homonymes : à départager), la formule NOGYM
 * qui correspond, les dates, la pause. Une ligne déjà dans NOGYM, déjà finie, en double dans le
 * fichier ou d'une formule écartée est laissée de côté. Relancée à chaque changement (colonnes,
 * formules, homonyme choisi) ; les lignes déjà reprises ne bougent plus.
 */
final readonly class AnalyzeEntitlementImport
{
    public function __construct(
        private Clients $clients,
        private Offers $offers,
        private BranchToday $today,
    ) {}

    /**
     * @param  array<string, int>|null  $mapping
     * @param  array<string, string>|null  $offers
     */
    public function handle(EntitlementImport $import, ?array $mapping = null, ?array $offers = null): void
    {
        if ($mapping !== null) {
            $import->mapping = $mapping;
        }
        if ($offers !== null) {
            $import->offers = $offers;
        }

        $rows = $import->rows()->where('outcome', '!=', ImportRowOutcome::Imported->value)->orderBy('id')->get();
        $lines = $rows->mapWithKeys(fn (EntitlementImportRow $row): array => [$row->id => ImportLine::read($row->cells, $import->mapping)])->all();
        $catalog = $this->offers->forBranch($import->branch_id, (string) config('app.locale'));
        $byId = [];
        foreach ($catalog as $summary) {
            $byId[$summary->publicId] = $summary;
        }
        // Une formule choisie qui n'est plus en vente ici redevient à choisir.
        $kept = array_filter($import->offers, fn (string $choice): bool => $choice === EntitlementImport::SKIP || isset($byId[$choice]));
        $import->offers = $this->guessOffers($kept, $lines, $catalog);
        $import->save();

        $matches = $this->clients->identify(array_map(fn (ImportLine $l): ClientHint => new ClientHint($l->code, $l->phone, $l->name), $lines));
        $people = [];
        foreach ($rows as $row) {
            foreach ($matches[$row->id]->ids ?? [] as $id) {
                $people[$id] = true;
            }
        }
        $held = Entitlement::query()->withoutGlobalScope('branch')->with('pauses')
            ->whereIn('person_id', array_keys($people))->whereNull('cancelled_at')
            ->get()->groupBy('person_id')->all();
        $today = $this->today->handle($import->branch_id);

        DB::transaction(function () use ($rows, $lines, $matches, $import, $byId, $held, $today): void {
            $seen = [];
            foreach ($rows as $row) {
                $line = $lines[$row->id];
                $verdict = $this->verdict($row, $line, $matches[$row->id]->ids ?? [], $import, $byId, $held, $today);
                // La même ligne deux fois dans le fichier : la première seulement.
                if ($verdict['outcome'] === ImportRowOutcome::Ready && $verdict['person_id'] !== null && $line->startsOn instanceof CarbonImmutable) {
                    $key = $verdict['person_id'].'|'.$line->startsOn->toDateString().'|'.ImportLine::offerKey($line->offer);
                    if (isset($seen[$key])) {
                        $verdict = ['outcome' => ImportRowOutcome::Ignored, 'problem' => 'duplicate_in_file', 'detail' => (string) $seen[$key], 'action' => null, 'warnings' => []] + $verdict;
                    } else {
                        $seen[$key] = $row->line;
                    }
                }
                $row->forceFill([
                    'outcome' => $verdict['outcome'],
                    'action' => $verdict['action'] ?? null,
                    'problem' => $verdict['problem'] ?? null,
                    'detail' => isset($verdict['detail']) ? mb_substr($verdict['detail'], 0, 190) : null,
                    'warnings' => ($verdict['warnings'] ?? []) === [] ? null : $verdict['warnings'],
                    'candidates' => ($verdict['candidates'] ?? []) === [] ? null : $verdict['candidates'],
                    'person_id' => $verdict['person_id'],
                    'chosen' => $verdict['chosen'] ?? false,
                    'entitlement_id' => $verdict['entitlement_id'] ?? null,
                ])->save();
            }
        });
    }

    /**
     * @param  list<int>  $found
     * @param  array<string, OfferSummary>  $byId
     * @param  array<int|string, Collection<int, Entitlement>>  $held
     * @return array{outcome: ImportRowOutcome, person_id: int|null, action?: string, problem?: string, detail?: string, warnings?: list<string>, candidates?: list<int>, chosen?: bool, entitlement_id?: int}
     */
    private function verdict(EntitlementImportRow $row, ImportLine $line, array $found, EntitlementImport $import, array $byId, array $held, CarbonImmutable $today): array
    {
        $error = fn (string $problem, string $detail = ''): array => ['outcome' => ImportRowOutcome::Error, 'person_id' => null, 'problem' => $problem] + ($detail === '' ? [] : ['detail' => $detail]);
        $aside = fn (string $problem, ?int $person, string $detail = ''): array => ['outcome' => ImportRowOutcome::Ignored, 'person_id' => $person, 'problem' => $problem] + ($detail === '' ? [] : ['detail' => $detail]);

        if (! $line->knowsWho()) {
            return $error('who_missing');
        }
        if ($line->offer === '') {
            return $error('offer_missing');
        }
        if ($line->closed) {
            return $aside('closed', null);
        }

        $chosen = $import->offers[ImportLine::offerKey($line->offer)] ?? null;
        if ($chosen === EntitlementImport::SKIP) {
            return $aside('offer_skipped', null, $line->offer);
        }
        $offer = $chosen === null ? null : ($byId[$chosen] ?? null);
        if ($offer === null) {
            return $error('offer_unmapped', $line->offer);
        }
        $isPass = $offer->kind === OfferKind::Pass;

        if ($line->startsOn === null) {
            return $error('start_missing');
        }
        if ($line->startsOn === false) {
            return $error('start_unreadable');
        }
        if ($line->endsOn === false) {
            return $error('end_unreadable');
        }
        if ($line->endsOn === null && ! $isPass) {
            return $error('end_missing');
        }
        if ($line->endsOn instanceof CarbonImmutable && $line->endsOn->lt($line->startsOn)) {
            return $error('end_before_start');
        }
        if ($isPass && ($line->sessions === null || $line->sessions === false || $line->sessions < 1)) {
            return $error($line->sessions === 0 ? 'sessions_none' : 'sessions_missing');
        }

        $pause = null;
        $warnings = [];
        if ($line->pausedFrom === false || $line->resumesOn === false || ($line->hasPause() && ! ($line->pausedFrom instanceof CarbonImmutable && $line->resumesOn instanceof CarbonImmutable))) {
            return $error('pause_unreadable');
        }
        if ($line->pausedFrom instanceof CarbonImmutable && $line->resumesOn instanceof CarbonImmutable) {
            // « Reprise le 15 » : la pause va jusqu'au 14 inclus.
            $last = $line->resumesOn->subDay();
            if ($last->lt($line->pausedFrom)) {
                return $error('pause_unreadable');
            }
            if ($line->pausedFrom->lt($line->startsOn) || ($line->endsOn instanceof CarbonImmutable && $last->gt($line->endsOn))) {
                return $error('pause_outside');
            }
            $pause = [$line->pausedFrom, $last];
        } elseif ($line->pausedFlag) {
            $warnings[] = 'paused_no_dates';
        }

        if ($line->endsOn instanceof CarbonImmutable && $line->endsOn->lt($today)) {
            return $aside('ended', null, $line->endsOn->toDateString());
        }

        // La fiche : retrouvée, ou choisie parmi les homonymes (le choix tient tant qu'elle en fait partie).
        $person = null;
        $isChosen = false;
        if ($row->chosen && $row->person_id !== null && in_array($row->person_id, $found, true)) {
            $person = $row->person_id;
            $isChosen = true;
        } elseif (count($found) === 1) {
            $person = $found[0];
        } elseif ($found === []) {
            return $error('client_not_found');
        } else {
            return ['outcome' => ImportRowOutcome::Choose, 'person_id' => null, 'candidates' => array_slice($found, 0, 8)];
        }

        $rights = $held[$person] ?? new Collection;
        $same = $rights->first(fn (Entitlement $e): bool => $e->starts_on->isSameDay($line->startsOn) && ($e->offer_code === $offer->code || ($line->endsOn instanceof CarbonImmutable && $e->endsOn()?->isSameDay($line->endsOn))));
        if ($same !== null) {
            // L'export des pauses après celui des abonnements : la pause rejoint l'abonnement déjà repris.
            if ($pause !== null && $same->source === EntitlementSource::Import && $same->pauses->isEmpty()) {
                return ['outcome' => ImportRowOutcome::Ready, 'person_id' => $person, 'action' => EntitlementImportRow::PAUSE, 'entitlement_id' => $same->id, 'chosen' => $isChosen, 'warnings' => $warnings];
            }

            return $aside('already', $person, $same->offer_name);
        }

        $end = $line->endsOn instanceof CarbonImmutable ? $line->endsOn : null;
        $overlaps = $rights->contains(function (Entitlement $e) use ($line, $end): bool {
            $theirEnd = $e->endsOn();

            return ($end === null || $e->starts_on->lte($end)) && ($theirEnd === null || $theirEnd->gte($line->startsOn));
        });
        if ($overlaps) {
            $warnings[] = 'overlap';
        }

        return ['outcome' => ImportRowOutcome::Ready, 'person_id' => $person, 'action' => EntitlementImportRow::CREATE, 'chosen' => $isChosen, 'warnings' => $warnings];
    }

    /**
     * Les formules du fichier encore sans correspondance reçoivent la plus probable ; un choix
     * déjà fait (ou « ne pas reprendre ») est gardé.
     *
     * @param  array<string, string>  $current
     * @param  array<int, ImportLine>  $lines
     * @param  list<OfferSummary>  $catalog
     * @return array<string, string>
     */
    private function guessOffers(array $current, array $lines, array $catalog): array
    {
        $labels = [];
        $lengths = [];
        foreach ($lines as $line) {
            $key = ImportLine::offerKey($line->offer);
            if ($key === '') {
                continue;
            }
            $labels[$key] ??= $line->offer;
            if ($line->startsOn instanceof CarbonImmutable && $line->endsOn instanceof CarbonImmutable) {
                // La fin d'un abonnement en pause comprend la pause : sa durée vendue est sans elle.
                $paused = $line->pausedFrom instanceof CarbonImmutable && $line->resumesOn instanceof CarbonImmutable
                    ? max(0, (int) $line->pausedFrom->diffInDays($line->resumesOn)) : 0;
                if (! $line->hasPause() || $paused > 0) {
                    $lengths[$key][] = (int) $line->startsOn->diffInDays($line->endsOn) - $paused;
                }
            }
        }
        foreach ($labels as $key => $label) {
            if (isset($current[$key])) {
                continue;
            }
            $days = null;
            if (isset($lengths[$key])) {
                sort($lengths[$key]);
                $days = $lengths[$key][intdiv(count($lengths[$key]), 2)];
            }
            $guess = ImportOffers::guess($label, $catalog, $days);
            if ($guess !== null) {
                $current[$key] = $guess;
            }
        }

        return $current;
    }
}
