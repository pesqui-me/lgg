<?php

declare(strict_types=1);

namespace App\Modules\Shell\Livewire;

use App\Modules\Identity\Contracts\StaffApprovals;
use App\Modules\Identity\Exceptions\StationRefused;
use App\Modules\Organization\Contracts\Branches;
use App\Modules\Shell\Data\ScanCard;
use App\Modules\Shell\Enums\ScanResult;
use App\Modules\Shell\Queries\ScanLookup;
use App\Support\Access\LetInMotive;
use App\Support\Access\PassageExit;
use App\Support\Access\Passages;
use App\Support\Branches\BranchContext;
use App\Support\Clients\AccessAlerts;
use App\Support\Clients\ClientEntries;
use App\Support\Clients\ClientEntry;
use App\Support\Clients\EntrySource;
use App\Support\I18n\Translate;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Livewire\Component;

/**
 * Le scan, partout : une carte passée à la douchette (sur n'importe quel écran) ou devant la
 * caméra ouvre la fiche du client en moins d'une seconde, avec un son différent selon le verdict.
 * Un client autorisé est noté entré (la séance d'un carnet est comptée), annulable 15 minutes.
 * Sur l'accueil du comptoir, la fiche est posée dans la page ; ailleurs, elle flotte en haut à
 * droite sans bloquer l'écran. Les derniers scans de la session restent visibles.
 */
final class Scan extends Component
{
    /** Scans gardés dans la session. */
    public const int KEEP = 5;

    /** Sur l'accueil, la dernière fiche reste affichée tant qu'elle a moins de 15 minutes. */
    public const int INLINE_SECONDS = 900;

    private const string SESSION = 'shell.scans';

    public bool $inline = false;

    /** Code de la fiche affichée ('' = aucune). */
    public string $code = '';

    /** Le gérant a été prévenu pour cette fiche (client bloqué à l'accueil). */
    public string $alerted = '';

    /** « Laisser entrer » ouvert pour cette fiche ('' = fermé) : motif, mot libre, code du gérant. */
    public string $letting = '';

    public string $motive = '';

    public string $letNote = '';

    public string $approverId = '';

    public string $approverPin = '';

    public string $letError = '';

    /** Le code du membre pour qui le formulaire « Entrer avec un invité » est ouvert. */
    public string $inviting = '';

    public string $guestFirst = '';

    public string $guestLast = '';

    public string $guestPhone = '';

    public string $guestError = '';

    /**
     * Le dernier badge d'équipe passé : qui, arrivée ou départ, à quelle heure ([] = aucun).
     *
     * @var array{name?: string, arriving?: bool, time?: string, since?: string, repeat?: bool}
     */
    public array $team = [];

    public function mount(): void
    {
        $last = self::history()[0] ?? null;
        if ($this->inline && $last !== null && now()->getTimestamp() - $last['at'] < self::INLINE_SECONDS) {
            $this->code = $last['code'];
        }
    }

    /**
     * Un code lu par la douchette ou la caméra ; rend le verdict pour le son. Un client qui peut
     * entrer est noté entré (une séance comptée pour un carnet), si l'on est dans une succursale.
     */
    public function scan(string $code, ScanLookup $lookup): string
    {
        abort_unless(Gate::allows('clients.view'), 403);

        // Un badge d'équipe : arrivée ou départ, rien à voir avec les clients.
        $this->team = [];
        $branchId = app(BranchContext::class)->id();
        if ($branchId !== null && app()->bound(Passages::class)) {
            $staff = app(Passages::class)->staffPass($code, $branchId, EntrySource::Scan, self::actor());
            if ($staff !== null) {
                $zone = app(Branches::class)->timezone($branchId) ?? (string) config('app.timezone');
                $this->code = '';
                $this->team = [
                    'name' => $staff->name,
                    'arriving' => $staff->arriving,
                    'time' => $staff->at->setTimezone($zone)->format('H:i'),
                    'since' => $staff->since?->setTimezone($zone)->format('H:i') ?? '',
                    'repeat' => $staff->repeat,
                ];

                return ScanResult::Allowed->value;
            }
        }

        $card = $lookup->lookup($code);
        if ($card->code === '') {
            return 'unknown';
        }

        $this->alerted = '';
        $this->resetLetIn();
        $this->resetGuest();
        // Un client déjà en salle qui repasse sa carte : c'est sa sortie (si la salle le veut).
        // Un QR périmé (capture d'écran) ne note pas non plus de sortie.
        $exit = $card->personId === null || $card->verdict === ScanLookup::QR_EXPIRED ? null : $this->exitIfInside($card->personId);
        if ($exit !== null) {
            $card = $lookup->exited($card, $exit);
            $this->remember($card, null, exit: $exit->id);
            $this->dispatch('entry-changed');

            return $card->result->value;
        }

        $entry = null;
        if ($card->result === ScanResult::Allowed && $card->personId !== null) {
            $entry = $this->enter($card->personId, false);
            if ($entry !== null) {
                $card = $lookup->lookup($code, $entry);
            }
        }
        if ($entry === null && $card->result !== ScanResult::Allowed) {
            $this->noteRefusal($card);
        }

        $this->remember($card, $entry);

        return $card->result->value;
    }

    /** Une séance comptée par erreur : rendue tant que l'accueil le peut (15 minutes). */
    public function undoEntry(ScanLookup $lookup): void
    {
        abort_unless(Gate::allows('entitlements.enter') && app()->bound(ClientEntries::class), 403);
        $history = self::history();
        $entryId = $history[0]['entry'] ?? null;
        if ($entryId === null || ($history[0]['code'] ?? null) !== $this->code) {
            return;
        }

        try {
            $entry = app(ClientEntries::class)->undo($entryId, self::actor());
        } catch (DomainException) {
            // Délai passé ou déjà annulée : la fiche se redessine avec l'état réel.
            return;
        }
        // La ligne de l'historique dit désormais « Séance rendue », pas « 1 séance comptée ».
        $this->remember($lookup->lookup($this->code, $entry), $entry, replace: true);
        $this->dispatch('entry-changed');
    }

    /** Une sortie notée par erreur : le client est de nouveau en salle. */
    public function undoExit(ScanLookup $lookup): void
    {
        abort_unless(Gate::allows('entitlements.enter') && app()->bound(Passages::class), 403);
        $history = self::history();
        $exitId = $history[0]['exit'] ?? null;
        if ($exitId === null || ($history[0]['code'] ?? null) !== $this->code) {
            return;
        }

        try {
            $exit = app(Passages::class)->cancelExit($exitId, self::actor());
        } catch (DomainException) {
            return;
        }
        $this->remember($lookup->exited($lookup->lookup($this->code), $exit), null, replace: true, exit: $exit->id);
        $this->dispatch('entry-changed');
    }

    /** « Laisser entrer » sur la fiche d'un client refusé : le choix du motif s'ouvre. */
    public function openLetIn(): void
    {
        abort_unless(Gate::allows('access.view') && Gate::allows('entitlements.enter'), 403);
        $this->resetLetIn();
        $this->letting = $this->code;
    }

    public function closeLetIn(): void
    {
        $this->resetLetIn();
    }

    public function pickMotive(string $motive): void
    {
        $this->motive = LetInMotive::tryFrom($motive) === null ? '' : $motive;
        $this->letError = '';
    }

    /** Laisse entrer : motif obligatoire, code du gérant quand la salle le demande. */
    public function confirmLetIn(ScanLookup $lookup, StaffApprovals $approvals): void
    {
        abort_unless(Gate::allows('access.view') && Gate::allows('entitlements.enter') && app()->bound(Passages::class), 403);
        $branchId = app(BranchContext::class)->id();
        $card = $this->letting === '' || $this->letting !== $this->code ? null : $lookup->lookup($this->code);
        if ($branchId === null || $card === null || $card->personId === null || $card->result !== ScanResult::Refused) {
            $this->resetLetIn();

            return;
        }
        $this->letError = '';
        $motive = LetInMotive::tryFrom($this->motive);
        if ($motive === null) {
            $this->letError = Translate::text('shell::shell.scan.let_in.pick_motive');

            return;
        }
        $rule = $lookup->letInRule($card->personId, (string) $card->verdict);
        if ($rule === null) {
            $this->resetLetIn();

            return;
        }
        $approvedBy = null;
        if ($rule->needsCode) {
            $approvedBy = (int) $this->approverId;
            if (! array_key_exists($approvedBy, $approvals->approvers($branchId, 'access.let_in'))) {
                $this->letError = Translate::text('shell::shell.scan.let_in.pick_manager');

                return;
            }
            try {
                $approvals->approve($approvedBy, $this->approverPin, $branchId, 'access.let_in');
            } catch (StationRefused $e) {
                $this->letError = $e->getMessage();
                $this->approverPin = '';

                return;
            }
        }

        try {
            $let = app(Passages::class)->letIn($card->personId, $branchId, (string) $card->verdict, $motive, $this->letNote, EntrySource::Scan, self::actor(), $approvedBy);
        } catch (DomainException $e) {
            $this->letError = $e->getMessage();

            return;
        }
        $this->resetLetIn();
        $this->remember($lookup->letIn($card, $let), null, replace: true, let: $let->id);
        $this->dispatch('entry-changed');
    }

    /** Laissé entrer par erreur : annulé pendant 15 minutes par l'accueil. */
    public function undoLetIn(ScanLookup $lookup): void
    {
        abort_unless(Gate::allows('entitlements.enter') && app()->bound(Passages::class), 403);
        $history = self::history();
        $letId = $history[0]['let'] ?? null;
        if ($letId === null || ($history[0]['code'] ?? null) !== $this->code) {
            return;
        }
        $current = app(Passages::class)->findLetIn($letId);
        if ($current === null || ! $current->undoable()) {
            return;
        }

        try {
            $let = app(Passages::class)->cancelLetIn($letId, self::actor());
        } catch (DomainException) {
            return;
        }
        $this->remember($lookup->letIn($lookup->lookup($this->code), $let), null, replace: true, let: $let->id);
        $this->dispatch('entry-changed');
    }

    /** « Entrer avec un invité » sur la fiche d'un membre entré : nom et téléphone de l'invité. */
    public function openGuest(): void
    {
        abort_unless(Gate::allows('access.view') && Gate::allows('entitlements.enter'), 403);
        $this->resetGuest();
        $this->inviting = $this->code;
    }

    public function closeGuest(): void
    {
        $this->resetGuest();
    }

    public function confirmGuest(ScanLookup $lookup): void
    {
        abort_unless(Gate::allows('access.view') && Gate::allows('entitlements.enter') && app()->bound(Passages::class), 403);
        $branchId = app(BranchContext::class)->id();
        $history = self::history();
        $current = ($history[0]['code'] ?? null) === $this->code ? $history[0] : null;
        $entry = $current !== null && $current['entry'] !== null && app()->bound(ClientEntries::class) ? app(ClientEntries::class)->find($current['entry']) : null;
        $card = $this->inviting === '' || $this->inviting !== $this->code ? null : $lookup->lookup($this->code, $entry);
        if ($branchId === null || $card === null || $card->personId === null || $card->result !== ScanResult::Allowed) {
            $this->resetGuest();

            return;
        }

        try {
            $guest = app(Passages::class)->admitGuest($card->personId, $branchId, $this->guestFirst, $this->guestLast, $this->guestPhone, EntrySource::Scan, self::actor());
        } catch (DomainException $e) {
            $this->guestError = $e->getMessage();

            return;
        }
        $this->resetGuest();
        $this->remember($lookup->guest($card, $guest), $entry, replace: true, guest: $guest->id);
        $this->dispatch('entry-changed');
    }

    /** Invité noté par erreur : annulé pendant 15 minutes par l'accueil. */
    public function undoGuest(ScanLookup $lookup): void
    {
        abort_unless(Gate::allows('entitlements.enter') && app()->bound(Passages::class), 403);
        $history = self::history();
        $guestId = $history[0]['guest'] ?? null;
        if ($guestId === null || ($history[0]['code'] ?? null) !== $this->code) {
            return;
        }
        $current = app(Passages::class)->findGuest($guestId);
        if ($current === null || ! $current->undoable()) {
            return;
        }

        try {
            $guest = app(Passages::class)->cancelGuest($guestId, self::actor());
        } catch (DomainException) {
            return;
        }
        $entryId = $history[0]['entry'];
        $entry = $entryId !== null && app()->bound(ClientEntries::class) ? app(ClientEntries::class)->find($entryId) : null;
        $this->remember($lookup->guest($lookup->lookup($this->code, $entry), $guest), $entry, replace: true, guest: $guest->id);
        $this->dispatch('entry-changed');
    }

    /** Client en pause qui revient plus tôt : la pause s'arrête aujourd'hui et il entre. */
    public function resumeAndEnter(ScanLookup $lookup): void
    {
        abort_unless(Gate::allows('entitlements.pause'), 403);
        $card = $this->code === '' ? null : $lookup->lookup($this->code);
        if ($card?->personId === null) {
            return;
        }
        $entry = $this->enter($card->personId, true);
        if ($entry !== null) {
            $this->remember($lookup->lookup($this->code, $entry), $entry, replace: true);
        }
    }

    /** Client bloqué à l'accueil : le gérant reçoit une notification, l'accueil le voit sur la fiche. */
    public function alertManager(ScanLookup $lookup): void
    {
        abort_unless(Gate::allows('clients.view') && app()->bound(AccessAlerts::class), 403);
        $branchId = app(BranchContext::class)->id();
        $card = $this->code === '' ? null : $lookup->lookup($this->code);
        if ($branchId === null || $card?->personId === null) {
            return;
        }
        app(AccessAlerts::class)->blockedAtDesk($card->personId, $branchId, self::actor());
        $this->alerted = $this->code;
    }

    public function close(): void
    {
        $this->code = '';
    }

    public function render(ScanLookup $lookup): View
    {
        $history = self::history();
        $current = $this->code !== '' && ($history[0]['code'] ?? null) === $this->code;
        $entryId = $current ? ($history[0]['entry'] ?? null) : null;
        $entry = $entryId !== null && app()->bound(ClientEntries::class) ? app(ClientEntries::class)->find($entryId) : null;
        if ($entry !== null && $history[0]['repeat']) {
            $entry = $entry->asRepeat();
        }

        $exitId = $current ? ($history[0]['exit'] ?? null) : null;
        $exit = $exitId !== null && app()->bound(Passages::class) ? app(Passages::class)->findExit($exitId) : null;

        $letId = $current ? ($history[0]['let'] ?? null) : null;
        $let = $letId !== null && app()->bound(Passages::class) ? app(Passages::class)->findLetIn($letId) : null;

        $card = $this->code === '' ? null : $lookup->lookup($this->code, $entry);
        if ($card !== null && $exit !== null) {
            $card = $lookup->exited($card, $exit);
        }
        if ($card !== null && $let !== null) {
            $card = $lookup->letIn($card, $let);
        }
        $guestId = $current ? ($history[0]['guest'] ?? null) : null;
        $guest = $guestId !== null && app()->bound(Passages::class) ? app(Passages::class)->findGuest($guestId) : null;
        if ($card !== null && $guest !== null) {
            $card = $lookup->guest($card, $guest);
        }
        // Le formulaire « Entrer avec un invité ».
        $guestForm = null;
        if ($card !== null && $guest === null && $this->inviting === $this->code && $card->result === ScanResult::Allowed && $card->personId !== null) {
            $rule = $lookup->guestRule($card->personId);
            if ($rule !== null) {
                $guestForm = [
                    'rule' => $rule,
                    'first' => explode(' ', (string) $card->name)[0],
                    'month' => CarbonImmutable::now()->settings(['locale' => app()->getLocale()])->isoFormat('MMMM'),
                ];
            }
        }
        // Le formulaire « Laisser entrer » : le motif, et le code du gérant quand il le faut.
        $letIn = null;
        if ($card !== null && $this->letting === $this->code && $card->result === ScanResult::Refused && $card->personId !== null) {
            $rule = $lookup->letInRule($card->personId, (string) $card->verdict);
            $branchId = app(BranchContext::class)->id();
            if ($rule !== null && $branchId !== null) {
                $letIn = [
                    'rule' => $rule,
                    'first' => explode(' ', (string) $card->name)[0],
                    'approvers' => $rule->needsCode ? app(StaffApprovals::class)->approvers($branchId, 'access.let_in') : [],
                    'month' => CarbonImmutable::now()->settings(['locale' => app()->getLocale()])->isoFormat('MMMM'),
                    'last' => $rule->lastOn?->setTimezone(app(Branches::class)->timezone($branchId) ?? (string) config('app.timezone'))->format('d/m') ?? '',
                ];
            }
        }
        if ($card !== null && $this->alerted === $this->code && $card->result === ScanResult::Refused) {
            $card = $card->alerted(Translate::text('shell::shell.scan.entry.info.manager_alerted'));
        }

        return view('shell::livewire.scan', [
            'card' => $card,
            'at' => $current ? $history[0]['at'] : null,
            // Les lignes au-dessus de la fiche : les scans d'avant celui qui est affiché.
            'earlier' => $this->inline && $current ? array_slice($history, 1, 2) : [],
            'letIn' => $letIn,
            'guestForm' => $guestForm,
            'offline' => $this->offlineDesk(),
        ]);
    }

    /**
     * Le poste d'accueil qui continue sans internet (réglage de la salle) : où prendre la liste du
     * jour et où envoyer les passages au retour du réseau ; null ailleurs.
     *
     * @return array{list: string, sync: string, branch: int, csrf: string|null, tz: string}|null
     */
    private function offlineDesk(): ?array
    {
        $branchId = app(BranchContext::class)->id();
        if (! $this->inline || $branchId === null || ! app()->bound(Passages::class) || ! Route::has('access.desk.list')
            || ! Gate::allows('entitlements.enter') || ! app(Passages::class)->offlineDesk($branchId)) {
            return null;
        }

        return ['list' => route('access.desk.list'), 'sync' => route('access.desk.sync'), 'branch' => $branchId, 'csrf' => csrf_token(), 'tz' => app(Branches::class)->timezone($branchId) ?? (string) config('app.timezone')];
    }

    private function enter(int $personId, bool $resume): ?ClientEntry
    {
        $branchId = app(BranchContext::class)->id();
        if ($branchId === null || ! Gate::allows('entitlements.enter') || ! app()->bound(ClientEntries::class)) {
            return null;
        }

        try {
            $entry = app(ClientEntries::class)->enter($personId, $branchId, EntrySource::Scan, self::actor(), $resume);
        } catch (DomainException) {
            return null;
        }
        $this->dispatch('entry-changed');

        return $entry;
    }

    private function exitIfInside(int $personId): ?PassageExit
    {
        $branchId = app(BranchContext::class)->id();
        if ($branchId === null || ! Gate::allows('entitlements.enter') || ! app()->bound(Passages::class)) {
            return null;
        }

        try {
            return app(Passages::class)->exitIfInside($personId, $branchId, EntrySource::Scan, self::actor());
        } catch (DomainException) {
            return null;
        }
    }

    /** Refus, carte inconnue ou pré-inscription : noté au journal des passages de la salle. */
    private function noteRefusal(ScanCard $card): void
    {
        $branchId = app(BranchContext::class)->id();
        if ($branchId === null || ! app()->bound(Passages::class)) {
            return;
        }
        $reason = match ($card->result) {
            ScanResult::Unknown => 'unknown',
            ScanResult::Pending => 'pre_registration',
            default => $card->verdict ?? 'none',
        };
        app(Passages::class)->refused($card->result === ScanResult::Refused ? $card->personId : null, $card->code, $branchId, $reason, EntrySource::Scan, self::actor());
    }

    private function resetGuest(): void
    {
        $this->reset('inviting', 'guestFirst', 'guestLast', 'guestPhone', 'guestError');
    }

    private function resetLetIn(): void
    {
        $this->reset('letting', 'motive', 'letNote', 'approverId', 'approverPin', 'letError');
    }

    private function remember(ScanCard $card, ?ClientEntry $entry, bool $replace = false, ?string $exit = null, ?string $let = null, ?string $guest = null): void
    {
        $history = self::history();
        // Repris après une pause : la ligne du refus est remplacée par celle de l'entrée.
        if ($replace && ($history[0]['code'] ?? null) === $card->code) {
            array_shift($history);
        }
        array_unshift($history, [
            'code' => $card->code,
            'name' => $card->name,
            'headline' => $card->headline,
            'result' => $card->result->value,
            'at' => now()->getTimestamp(),
            'entry' => $entry?->id,
            'repeat' => $entry !== null && $entry->repeat,
            'exit' => $exit,
            'let' => $let,
            'guest' => $guest,
        ]);
        session()->put(self::SESSION, array_slice($history, 0, self::KEEP));
        $this->code = $card->code;
    }

    private static function actor(): ?int
    {
        $id = auth()->id();

        return is_int($id) ? $id : null;
    }

    /**
     * @return list<array{code: string, name: string|null, headline: string, result: string, at: int, entry: string|null, repeat: bool, exit: string|null, let: string|null, guest: string|null}>
     */
    private static function history(): array
    {
        $stored = session()->get(self::SESSION, []);
        $history = [];
        foreach (is_array($stored) ? $stored : [] as $entry) {
            if (is_array($entry) && is_string($entry['code'] ?? null) && is_string($entry['headline'] ?? null)
                && is_string($entry['result'] ?? null) && is_int($entry['at'] ?? null)) {
                $history[] = [
                    'code' => $entry['code'],
                    'name' => is_string($entry['name'] ?? null) ? $entry['name'] : null,
                    'headline' => $entry['headline'],
                    'result' => $entry['result'],
                    'at' => $entry['at'],
                    'entry' => is_string($entry['entry'] ?? null) ? $entry['entry'] : null,
                    'repeat' => ($entry['repeat'] ?? false) === true,
                    'exit' => is_string($entry['exit'] ?? null) ? $entry['exit'] : null,
                    'let' => is_string($entry['let'] ?? null) ? $entry['let'] : null,
                    'guest' => is_string($entry['guest'] ?? null) ? $entry['guest'] : null,
                ];
            }
        }

        return $history;
    }
}
