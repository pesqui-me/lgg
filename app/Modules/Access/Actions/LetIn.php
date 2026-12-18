<?php

declare(strict_types=1);

namespace App\Modules\Access\Actions;

use App\Modules\Access\Enums\PassageKind;
use App\Modules\Access\Events\ClientLetIn;
use App\Modules\Access\Exceptions\AccessRefused;
use App\Modules\Access\Models\Passage;
use App\Modules\Access\Queries\LetIns;
use App\Modules\Access\Queries\OpeningHours;
use App\Modules\Clients\Contracts\Clients;
use App\Modules\Identity\Contracts\StaffApprovals;
use App\Modules\Identity\Contracts\StaffDirectory;
use App\Modules\Organization\Contracts\Branches;
use App\Support\Access\LetInMotive;
use App\Support\Clients\EntrySource;
use App\Support\I18n\Translate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Route;

/**
 * « Laisser entrer quand même » un client refusé (abonnement fini hier, carnet vide…). Le motif
 * est obligatoire. Sans code, l'accueil le fait une fois par client et par mois (réglage de la
 * salle) ; au-delà, et toujours pour un accès bloqué, le gérant confirme avec son code. Le gérant
 * est prévenu, et le client reste « à régulariser » tant qu'il n'a pas de droit valable. Aucune
 * séance n'est comptée, aucun droit n'est créé.
 */
final readonly class LetIn
{
    public function __construct(
        private LetIns $letIns,
        private StaffApprovals $approvals,
        private Clients $clients,
        private Branches $branches,
        private StaffDirectory $staff,
        private OpeningHours $hours,
    ) {}

    public function handle(int $personId, int $branchId, string $verdict, LetInMotive $motive, ?string $note, EntrySource $source, ?int $by = null, ?int $approvedBy = null): Passage
    {
        $rule = $this->letIns->rule($personId, $branchId, $verdict, $by);
        if ($rule === null) {
            throw AccessRefused::because('let_in_off');
        }
        $note = $note === null ? '' : trim($note);
        if ($motive === LetInMotive::Other && mb_strlen($note) < 3) {
            throw AccessRefused::because('let_in_note');
        }
        if ($rule->needsCode && ($approvedBy === null || ! $this->approvals->allows($approvedBy, $branchId, 'access.let_in'))) {
            throw AccessRefused::because('let_in_code');
        }

        $passage = Passage::query()->withoutGlobalScope('branch')->create([
            'branch_id' => $branchId,
            'person_id' => $personId,
            'kind' => PassageKind::In,
            'reason' => Passage::LET_IN,
            'verdict' => $verdict,
            'motive' => $motive,
            'note' => $note === '' ? null : mb_substr($note, 0, 200),
            'source' => $source,
            'created_by' => $by,
            'approved_by' => $rule->needsCode ? $approvedBy : null,
            'happened_at' => CarbonImmutable::now(),
            'off_hours' => ! $this->hours->isOpen($branchId, CarbonImmutable::now()),
        ]);

        $client = $this->clients->findById($personId);
        $staff = $by === null ? '' : ($this->staff->names([$by])[$by] ?? '');
        event(new ClientLetIn(
            $branchId,
            $this->branches->names([$branchId])[$branchId] ?? '',
            $client->name ?? '',
            Translate::text('access::access.reasons.'.$verdict),
            $note !== '' ? $note : Translate::text('access::access.let_in.motives.'.$motive->value),
            $staff,
            Route::has('access.index') ? route('access.index', ['tab' => 'log', 'filter' => 'let_in']) : '',
        ));

        return $passage;
    }
}
