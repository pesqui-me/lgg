<?php

declare(strict_types=1);

namespace App\Modules\Clients\Http\Controllers;

use App\Modules\Clients\Models\Person;
use App\Modules\Clients\Queries\ClientRecord;
use App\Modules\Clients\Support\ClientToday;
use App\Modules\Identity\Contracts\StaffDirectory;
use App\Modules\Organization\Contracts\Branding;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;

/**
 * Le dossier complet d'un client, à imprimer ou à enregistrer en PDF pour le lui remettre.
 * Réservé à la direction, comme l'export.
 */
final class ClientRecordController
{
    public function __invoke(string $client, ClientRecord $record, Branding $branding, ClientToday $today, StaffDirectory $staff): View
    {
        abort_unless(Gate::allows('clients.export'), 403);
        $person = Person::withTrashed()->with('convention')->where('public_id', $client)->whereNull('merged_into_id')->firstOrFail();
        $id = auth()->id();

        return view('clients::record.page', $record->for($person) + [
            'brand' => $branding->current(),
            'generated' => CarbonImmutable::now()->setTimezone($today->zone())->settings(['locale' => app()->getLocale()])->isoFormat('D MMMM YYYY · HH:mm'),
            'by' => is_int($id) ? ($staff->names([$id])[$id] ?? null) : null,
        ]);
    }
}
