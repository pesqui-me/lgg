<?php

declare(strict_types=1);

namespace App\Modules\Access\Actions;

use App\Modules\Access\Data\KioskVerdict;
use App\Modules\Access\Enums\PointDirection;
use App\Modules\Access\Models\AccessPoint;
use App\Modules\Access\Models\Passage;
use App\Modules\Access\Queries\AccessRules;
use App\Modules\Access\Queries\Room;
use App\Modules\Clients\Contracts\Clients;
use App\Modules\Clients\Data\ClientCard;
use App\Modules\Clients\Enums\CardPass;
use App\Modules\Identity\Contracts\StaffDirectory;
use App\Modules\Organization\Contracts\Branches;
use App\Support\Clients\AccessCheck;
use App\Support\Clients\AccessVerdict;
use App\Support\Clients\ClientAccess;
use App\Support\Clients\ClientEntries;
use App\Support\Clients\ClientEntry;
use App\Support\Clients\EntrySource;
use App\Support\I18n\Translate;
use Carbon\CarbonImmutable;
use DomainException;

/**
 * Une carte devant la caméra de la borne : même règle qu'à l'accueil (droit d'accès, horaires,
 * QR vivant, sortie au 2e passage), sans personne pour « laisser entrer ». Tout est noté au
 * journal avec le nom de la borne. La réponse dit au client, en grand, ce qui se passe.
 */
final readonly class PassAtKiosk
{
    /** Assez pour le lien d'une carte sur téléphone (QR vivant compris). */
    public const int MAX_LENGTH = 160;

    public function __construct(
        private Clients $clients,
        private ClientAccess $access,
        private ClientEntries $entries,
        private AccessRules $rules,
        private Room $room,
        private ExitOnRescan $exitOnRescan,
        private RecordExit $exit,
        private RecordRefusal $refusal,
        private Branches $branches,
        private StaffDirectory $staff,
        private RecordStaffPassage $staffPassage,
    ) {}

    public function handle(AccessPoint $point, string $raw): KioskVerdict
    {
        $branchId = $point->branch_id;
        $point->forceFill(['last_seen_at' => CarbonImmutable::now()])->save();
        $code = mb_strtoupper(trim(mb_substr($raw, 0, self::MAX_LENGTH)));
        // Un badge d'équipe : arrivée ou départ, noté avec le nom de la borne.
        $staffId = $code === '' ? null : $this->staff->byBadge($code, $branchId);
        if ($staffId !== null) {
            $pass = $this->staffPassage->handle($staffId, $branchId, EntrySource::Kiosk, pointId: $point->id);
            $time = $pass->at->setTimezone($this->room->timezone($branchId))->format('H:i');

            return new KioskVerdict('ok', $this->t('team.kicker'), $pass->name, $this->t($pass->arriving ? 'team.in' : 'team.out', ['time' => $time]));
        }
        $client = $code === '' ? null : ($this->clients->find($code) ?? $this->clients->find((string) preg_replace('/[\s-]+/', '', $code)));
        if ($client === null) {
            $this->tag($this->refusal->handle(null, $code, $branchId, 'unknown', EntrySource::Kiosk), $point);

            return new KioskVerdict('no', $this->t('unknown.kicker'), $this->t('unknown.title'), $this->t('unknown.line'));
        }
        $photo = $this->photo($client);
        if ($this->rules->liveQr($branchId) && $this->clients->cardPass($code) === CardPass::Expired) {
            $this->tag($this->refusal->handle($client->id, $code, $branchId, 'qr_expired', EntrySource::Kiosk), $point);

            return $this->refused($client, 'qr_expired', [], $photo);
        }

        // Sortie : une borne de sortie la note toujours ; une borne d'entrée et de sortie suit la salle.
        $exit = match ($point->direction) {
            PointDirection::Out => $this->room->entranceOf($client->id, $branchId) === null ? null : $this->exit->handle($client->id, $branchId, EntrySource::Kiosk),
            PointDirection::Both => $this->exitOnRescan->handle($client->id, $branchId, EntrySource::Kiosk),
            PointDirection::In => null,
        };
        if ($exit !== null || $point->direction === PointDirection::Out) {
            $this->tag($exit, $point);
            $stayed = $exit?->entrance === null ? null : self::duration($exit->entrance->happened_at, $exit->happened_at);

            return new KioskVerdict('ok', $this->t('bye.kicker'), $this->name($client), $stayed === null ? $this->t('bye.line') : $this->t('bye.stayed', ['duration' => $stayed]), photo: $photo);
        }

        $check = $this->access->for([$client->id], $branchId)[$client->id] ?? null;
        if ($check === null || $check->verdict !== AccessVerdict::Allowed) {
            $verdict = $check === null ? AccessVerdict::None->value : $check->verdict->value;
            $this->tag($this->refusal->handle($client->id, $code, $branchId, $verdict, EntrySource::Kiosk), $point);

            return $this->refused($client, $verdict, $check === null ? [] : $this->facts($check, $branchId), $photo, $check?->verdict === AccessVerdict::OffHours ? 'warn' : 'no');
        }

        try {
            $entry = $this->entries->enter($client->id, $branchId, EntrySource::Kiosk);
        } catch (DomainException) {
            $this->tag($this->refusal->handle($client->id, $code, $branchId, AccessVerdict::None->value, EntrySource::Kiosk), $point);

            return $this->refused($client, AccessVerdict::None->value, [], $photo);
        }
        if (! $entry->repeat) {
            Passage::query()->withoutGlobalScope('branch')->where('entry_id', $entry->id)->update(['point_id' => $point->id]);
        }

        return $this->welcome($client, $check, $entry, $photo, $this->room->timezone($branchId));
    }

    private function welcome(ClientCard $client, AccessCheck $check, ClientEntry $entry, ?string $photo, string $timezone): KioskVerdict
    {
        $title = $this->name($client).' !';
        if ($entry->repeat) {
            return new KioskVerdict('ok', $this->t('ok.kicker'), $title, $this->t('ok.repeat', ['time' => $entry->enteredAt->setTimezone($timezone)->format('H:i')]), photo: $photo);
        }
        if ($entry->counted) {
            $left = (int) $entry->sessionsLeft;

            return new KioskVerdict('ok', $this->t('ok.kicker'), $title, $this->t('ok.session'), trans_choice('access::access.kiosk.ok.left', $left, ['count' => $left]), $photo);
        }
        $soon = $check->daysLeft !== null && $check->daysLeft <= 3 && $check->thenUntil === null;
        $until = $check->endsOn === null ? null : $check->endsOn->settings(['locale' => app()->getLocale()])->isoFormat('D MMMM');

        return new KioskVerdict(
            'ok',
            $this->t('ok.kicker'),
            $title,
            $soon ? trans_choice('access::access.kiosk.ok.ending', (int) $check->daysLeft, ['count' => (int) $check->daysLeft]) : ($until === null ? $this->t('ok.line') : $this->t('ok.until', ['offer' => (string) $check->offerName, 'date' => $until])),
            $soon ? $this->t('ok.renew') : null,
            $photo,
        );
    }

    /**
     * @param  array<string, string>  $facts
     */
    private function refused(ClientCard $client, string $verdict, array $facts, ?string $photo, string $tone = 'no'): KioskVerdict
    {
        return new KioskVerdict(
            $tone,
            $tone === 'warn' ? $this->t('no.kicker_hours') : $this->t('no.kicker'),
            $this->name($client).',',
            $this->t('no.'.$verdict, $facts),
            $this->t('no.desk'),
            $photo,
        );
    }

    /**
     * @return array<string, string>
     */
    private function facts(AccessCheck $check, int $branchId): array
    {
        $day = fn (?CarbonImmutable $d): string => $d === null ? '' : $d->settings(['locale' => app()->getLocale()])->isoFormat('D MMMM');

        return [
            'offer' => (string) $check->offerName,
            'hours' => (string) $check->hours,
            'branch' => (string) $check->elsewhere,
            'ended' => $day($check->endsOn),
            'starts' => $day($check->startsOn),
            'paused' => $day($check->pausedUntil),
            'here' => $this->branches->names([$branchId])[$branchId] ?? '',
        ];
    }

    private function tag(?Passage $passage, AccessPoint $point): void
    {
        $passage?->forceFill(['point_id' => $point->id])->save();
    }

    private function photo(ClientCard $client): ?string
    {
        $jpeg = $client->photoUrl === null ? null : $this->clients->photoJpeg($client->id);

        return $jpeg === null ? null : 'data:image/jpeg;base64,'.base64_encode($jpeg);
    }

    private function name(ClientCard $client): string
    {
        return $client->firstName !== '' ? $client->firstName : $client->name;
    }

    private static function duration(CarbonImmutable $from, CarbonImmutable $to): string
    {
        $minutes = max(1, (int) $from->diffInMinutes($to));

        return $minutes < 60
            ? Translate::text('access::access.duration.minutes', ['m' => $minutes])
            : Translate::text('access::access.duration.hours', ['h' => intdiv($minutes, 60), 'm' => str_pad((string) ($minutes % 60), 2, '0', STR_PAD_LEFT)]);
    }

    /**
     * @param  array<string, string|int>  $replace
     */
    private function t(string $key, array $replace = []): string
    {
        return Translate::text('access::access.kiosk.'.$key, $replace);
    }
}
