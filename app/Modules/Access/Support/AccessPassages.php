<?php

declare(strict_types=1);

namespace App\Modules\Access\Support;

use App\Modules\Access\Actions\AdmitGuest;
use App\Modules\Access\Actions\CancelExit;
use App\Modules\Access\Actions\CancelGuest;
use App\Modules\Access\Actions\CancelLetIn;
use App\Modules\Access\Actions\ExitOnRescan;
use App\Modules\Access\Actions\LetIn;
use App\Modules\Access\Actions\RecordRefusal;
use App\Modules\Access\Actions\RecordStaffPassage;
use App\Modules\Access\Enums\PassageKind;
use App\Modules\Access\Exceptions\AccessRefused;
use App\Modules\Access\Models\Guest;
use App\Modules\Access\Models\Passage;
use App\Modules\Access\Queries\AccessRules;
use App\Modules\Access\Queries\Guests;
use App\Modules\Access\Queries\LetIns;
use App\Modules\Access\Queries\Room;
use App\Modules\Clients\Contracts\Clients;
use App\Modules\Identity\Contracts\StaffDirectory;
use App\Modules\Organization\Contracts\Branches;
use App\Support\Access\GuestRule;
use App\Support\Access\LetInMotive;
use App\Support\Access\LetInRule;
use App\Support\Access\PassageExit;
use App\Support\Access\PassageGuest;
use App\Support\Access\PassageLent;
use App\Support\Access\PassageLetIn;
use App\Support\Access\Passages;
use App\Support\Access\PassageStaff;
use App\Support\Clients\ClientAccess;
use App\Support\Clients\EntrySource;
use Carbon\CarbonImmutable;

/**
 * Le journal des passages pour l'accueil (scan), sans exposer ses tables.
 */
final readonly class AccessPassages implements Passages
{
    public function __construct(
        private ExitOnRescan $exitOnRescan,
        private RecordRefusal $refusal,
        private CancelExit $cancelExit,
        private LetIns $letIns,
        private LetIn $letIn,
        private CancelLetIn $cancelLetIn,
        private Guests $guests,
        private AdmitGuest $admitGuest,
        private CancelGuest $cancelGuest,
        private ClientAccess $access,
        private Clients $clients,
        private AccessRules $rules,
        private Room $room,
        private Branches $branches,
        private StaffDirectory $staff,
        private RecordStaffPassage $staffPassage,
    ) {}

    public function staffPass(string $scanned, int $branchId, EntrySource $source, ?int $by = null): ?PassageStaff
    {
        $staffId = $this->staff->byBadge($scanned, $branchId);

        return $staffId === null ? null : $this->staffPassage->handle($staffId, $branchId, $source, $by);
    }

    public function liveQr(int $branchId): bool
    {
        return $this->rules->liveQr($branchId);
    }

    public function offlineDesk(int $branchId): bool
    {
        return $this->rules->offlineDesk($branchId);
    }

    public function lentCard(int $personId, int $branchId): ?PassageLent
    {
        $now = CarbonImmutable::now();
        $in = Passage::query()->withoutGlobalScope('branch')->with('lentFrom')
            ->where('person_id', $personId)
            ->where('branch_id', $branchId)
            ->where('kind', PassageKind::In->value)
            ->whereNull('cancelled_at')
            ->where('happened_at', '>=', $now->subMinutes(AccessRules::REPEAT_MINUTES))
            ->orderByDesc('happened_at')->orderByDesc('id')
            ->first();
        $other = $in?->lentFrom;
        if ($in === null || $other === null) {
            return null;
        }

        return new PassageLent(
            $this->branches->names([$other->branch_id])[$other->branch_id] ?? '',
            $other->happened_at->setTimezone($this->room->timezone($other->branch_id)),
            max(1, (int) $other->happened_at->diffInMinutes($in->happened_at)),
        );
    }

    public function guestRule(int $memberId, int $branchId, int $allowed): GuestRule
    {
        return $this->guests->rule($memberId, $branchId, $allowed);
    }

    public function admitGuest(int $memberId, int $branchId, string $firstName, string $lastName, string $phone, EntrySource $source, ?int $by = null): PassageGuest
    {
        return $this->guestView($this->admitGuest->handle($memberId, $branchId, $firstName, $lastName, $phone, $source, $by));
    }

    public function findGuest(string $guestId): ?PassageGuest
    {
        $guest = Guest::query()->withoutGlobalScope('branch')->where('public_id', $guestId)->first();

        return $guest === null ? null : $this->guestView($guest);
    }

    public function cancelGuest(string $guestId, ?int $by = null): PassageGuest
    {
        // Avec la portée de succursale : un invité d'une autre salle ne s'annule pas d'ici.
        $guest = Guest::query()->where('public_id', $guestId)->first();
        if ($guest === null) {
            throw AccessRefused::because('not_a_guest');
        }

        return $this->guestView($this->cancelGuest->handle($guest, $by));
    }

    /** Le combientième invité du mois il était, au moment de sa venue. */
    private function guestView(Guest $guest): PassageGuest
    {
        $allowed = $this->access->for([$guest->member_id], $guest->branch_id)[$guest->member_id]->guests ?? 0;
        $number = Guest::query()->withoutGlobalScope('branch')
            ->where('member_id', $guest->member_id)
            ->whereNull('cancelled_at')
            ->where('happened_at', '>=', $guest->happened_at->startOfMonth())
            ->where('id', '<=', $guest->id)
            ->count();

        return new PassageGuest(
            $guest->public_id,
            $guest->member_id,
            $guest->guest_id,
            $this->clients->findById($guest->guest_id)->name ?? '',
            max(1, $number),
            max($allowed, $number),
            $guest->happened_at,
            $guest->cancelled_at,
        );
    }

    public function letInRule(int $personId, int $branchId, string $verdict, ?int $by = null): ?LetInRule
    {
        return $this->letIns->rule($personId, $branchId, $verdict, $by);
    }

    public function letIn(int $personId, int $branchId, string $verdict, LetInMotive $motive, ?string $note, EntrySource $source, ?int $by = null, ?int $approvedBy = null): PassageLetIn
    {
        return self::letInView($this->letIn->handle($personId, $branchId, $verdict, $motive, $note, $source, $by, $approvedBy));
    }

    public function findLetIn(string $passageId): ?PassageLetIn
    {
        $passage = Passage::query()->withoutGlobalScope('branch')->where('public_id', $passageId)->where('reason', Passage::LET_IN)->first();

        return $passage === null ? null : self::letInView($passage);
    }

    public function cancelLetIn(string $passageId, ?int $by = null): PassageLetIn
    {
        // Avec la portée de succursale : un passage d'une autre salle ne s'annule pas d'ici.
        $passage = Passage::query()->where('public_id', $passageId)->where('reason', Passage::LET_IN)->first();
        if ($passage === null) {
            throw AccessRefused::because('not_a_let_in');
        }

        return self::letInView($this->cancelLetIn->handle($passage, $by));
    }

    public function exitIfInside(int $personId, int $branchId, EntrySource $source, ?int $by = null): ?PassageExit
    {
        $exit = $this->exitOnRescan->handle($personId, $branchId, $source, $by);

        return $exit === null ? null : self::present($exit);
    }

    public function refused(?int $personId, string $code, int $branchId, string $reason, EntrySource $source, ?int $by = null): void
    {
        $this->refusal->handle($personId, $code, $branchId, $reason, $source, $by);
    }

    public function findExit(string $exitId): ?PassageExit
    {
        $exit = self::exit($exitId);

        return $exit === null ? null : self::present($exit);
    }

    public function cancelExit(string $exitId, ?int $by = null): PassageExit
    {
        // Avec la portée de succursale : une sortie d'une autre salle ne s'annule pas d'ici.
        $exit = Passage::query()->where('public_id', $exitId)->where('kind', PassageKind::Out->value)->first();
        if ($exit === null) {
            throw AccessRefused::because('not_an_exit');
        }

        return self::present($this->cancelExit->handle($exit, $by));
    }

    private static function exit(string $exitId): ?Passage
    {
        return Passage::query()->withoutGlobalScope('branch')->with('entrance')
            ->where('public_id', $exitId)->where('kind', PassageKind::Out->value)->first();
    }

    private static function letInView(Passage $passage): PassageLetIn
    {
        return new PassageLetIn($passage->public_id, (int) $passage->person_id, $passage->happened_at,
            $passage->motive ?? LetInMotive::Other, $passage->note, $passage->cancelled_at);
    }

    private static function present(Passage $exit): PassageExit
    {
        $exit->loadMissing('entrance');

        return new PassageExit(
            $exit->public_id,
            (int) $exit->person_id,
            $exit->entrance->happened_at ?? $exit->happened_at,
            $exit->happened_at,
            $exit->cancelled_at,
        );
    }
}
