<?php

declare(strict_types=1);

namespace App\Modules\Shell\Livewire;

use App\Modules\Shell\Data\ScanCard;
use App\Modules\Shell\Enums\ScanResult;
use App\Modules\Shell\Queries\ScanLookup;
use App\Support\Access\PassageExit;
use App\Support\Access\Passages;
use App\Support\Branches\BranchContext;
use App\Support\Clients\AccessAlerts;
use App\Support\Clients\ClientEntries;
use App\Support\Clients\ClientEntry;
use App\Support\Clients\EntrySource;
use App\Support\I18n\Translate;
use DomainException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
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

        $card = $lookup->lookup($code);
        if ($card->code === '') {
            return 'unknown';
        }

        $this->alerted = '';
        // Un client déjà en salle qui repasse sa carte : c'est sa sortie (si la salle le veut).
        $exit = $card->personId === null ? null : $this->exitIfInside($card->personId);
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

        $card = $this->code === '' ? null : $lookup->lookup($this->code, $entry);
        if ($card !== null && $exit !== null) {
            $card = $lookup->exited($card, $exit);
        }
        if ($card !== null && $this->alerted === $this->code && $card->result === ScanResult::Refused) {
            $card = $card->alerted(Translate::text('shell::shell.scan.entry.info.manager_alerted'));
        }

        return view('shell::livewire.scan', [
            'card' => $card,
            'at' => $current ? $history[0]['at'] : null,
            // Les lignes au-dessus de la fiche : les scans d'avant celui qui est affiché.
            'earlier' => $this->inline && $current ? array_slice($history, 1, 2) : [],
        ]);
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

    private function remember(ScanCard $card, ?ClientEntry $entry, bool $replace = false, ?string $exit = null): void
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
     * @return list<array{code: string, name: string|null, headline: string, result: string, at: int, entry: string|null, repeat: bool, exit: string|null}>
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
                ];
            }
        }

        return $history;
    }
}
