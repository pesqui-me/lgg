<?php

declare(strict_types=1);

namespace App\Modules\Clients\Queries;

use App\Modules\Clients\Actions\ChangeClientPhoto;
use App\Modules\Clients\Actions\IssueCardToken;
use App\Modules\Clients\Actions\RegisterClient;
use App\Modules\Clients\Contracts\Clients;
use App\Modules\Clients\Data\ClientCard;
use App\Modules\Clients\Data\ClientHint;
use App\Modules\Clients\Data\ClientInput;
use App\Modules\Clients\Data\ClientMatch;
use App\Modules\Clients\Data\ConventionBadge;
use App\Modules\Clients\Data\PreRegistrationCard;
use App\Modules\Clients\Data\RosterEntry;
use App\Modules\Clients\Enums\CardPass;
use App\Modules\Clients\Enums\DocumentKind;
use App\Modules\Clients\Models\ClientDocument;
use App\Modules\Clients\Models\Person;
use App\Modules\Clients\Models\PreRegistration;
use App\Modules\Clients\Support\ClientPhoto;
use App\Modules\Clients\Support\Phone;
use App\Modules\Clients\Support\WhatsApp;
use App\Modules\Organization\Contracts\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

final class ClientDirectory implements Clients
{
    /** Le lien d'une carte sur téléphone, avec le code vivant du QR du téléphone (?q=…). */
    private const string CARD_LINK = '#/carte/([a-z2-9]{26})/?(?:\\?q=([0-9a-z.]{1,40}))?$#i';

    public function __construct(
        private readonly DuplicateFinder $duplicates,
        private readonly RegisterClient $registerClient,
        private readonly PendingPreRegistrations $pending,
        private readonly ToKnowNotes $notes,
        private readonly ClientDocuments $documents,
        private readonly IssueCardToken $tokens,
        private readonly ClientIdentifier $identifier,
        private readonly Settings $settings,
    ) {}

    public function toKnow(int $personId): array
    {
        return array_values($this->notes->for($personId)->pluck('body')->all());
    }

    public function documentWarnings(int $personId): array
    {
        if (! Gate::allows('clients.manage')) {
            return [];
        }

        return array_column($this->documents->warnings($personId), 'text');
    }

    public function whatsApp(int $personId, string $message): ?string
    {
        $phone = Person::query()->whereKey($personId)->value('phone');

        return WhatsApp::link(is_string($phone) ? $phone : null, $message);
    }

    public function phoneLink(int $personId): ?string
    {
        $person = Person::query()->whereKey($personId)->whereNull('merged_into_id')->first();

        return $person === null ? null : route('clients.card.phone', $this->tokens->handle($person));
    }

    public function medicalCertificate(int $personId, CarbonImmutable $on): ?CarbonImmutable
    {
        $document = ClientDocument::query()->where('person_id', $personId)
            ->where('kind', DocumentKind::MedicalCertificate->value)
            ->where(fn (Builder $q) => $q->whereNull('expires_on')->orWhereDate('expires_on', '>=', $on->toDateString()))
            ->latest('created_at')->latest('id')
            ->first();

        return $document?->created_at;
    }

    public function lookalikes(?string $phone, ?string $email): array
    {
        return array_values($this->duplicates->find('', '', $phone, $email)
            ->map(fn (Person $p): ClientCard => self::card($p))->all());
    }

    public function register(ClientInput $input, ?int $by = null): ClientCard
    {
        return self::card($this->registerClient->handle($input, $by, confirmedNotDuplicate: true));
    }

    public function find(string $codeOrPublicId): ?ClientCard
    {
        $value = trim($codeOrPublicId);
        // Le QR code d'une carte (verso ou téléphone) contient le lien de la carte sur téléphone.
        if (preg_match(self::CARD_LINK, $value, $m) === 1) {
            return $this->follow(Person::withTrashed()->where('card_token', strtolower($m[1]))->first());
        }
        // Code NOGYM, identifiant public, ou ancien code repris d'un autre logiciel (cartes nogymv2).
        $person = Person::withTrashed()
            ->where(fn (Builder $q) => $q->where('code', mb_strtoupper($value))->orWhere('public_id', strtolower($value))->orWhere('legacy_code', mb_strtoupper($value)))
            ->orderByRaw('CASE WHEN legacy_code = ? THEN 1 ELSE 0 END', [mb_strtoupper($value)])
            ->first();

        return $this->follow($person);
    }

    public function cardPass(string $scanned): CardPass
    {
        if (preg_match(self::CARD_LINK, trim($scanned), $m) !== 1) {
            return CardPass::Fixed;
        }

        return app(LiveCardCodes::class)->pass($m[1], $m[2] ?? null);
    }

    public function photoJpeg(int $personId): ?string
    {
        $path = Person::query()->whereKey($personId)->value('photo_path');
        $disk = Storage::disk(ChangeClientPhoto::DISK);

        return is_string($path) && $disk->exists($path) ? $disk->get($path) : null;
    }

    public function roster(array $ids): array
    {
        $roster = [];
        foreach (array_chunk(array_values(array_unique($ids)), 500) as $chunk) {
            $people = Person::query()->whereIn('id', $chunk)->whereNull('merged_into_id')
                ->get();
            foreach ($people as $person) {
                $codes = array_values(array_filter([mb_strtoupper((string) $person->code), mb_strtoupper((string) $person->legacy_code)], fn (string $c): bool => $c !== ''));
                $token = is_string($person->card_token) && $person->card_token !== '' ? substr(hash('sha256', strtolower($person->card_token)), 0, 16) : null;
                $roster[$person->id] = new RosterEntry($person->id, $person->fullName(), (string) $person->first_name, $codes, $token);
            }
        }

        return $roster;
    }

    public function byCardToken(string $token): ?ClientCard
    {
        if (preg_match('/^[a-z2-9]{26}$/i', $token) !== 1) {
            return null;
        }

        return $this->follow(Person::withTrashed()->where('card_token', strtolower($token))->first());
    }

    public function findById(int $id): ?ClientCard
    {
        return $this->follow(Person::withTrashed()->find($id));
    }

    public function findMany(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $cards = [];
        foreach (Person::query()->with('convention')->whereIn('id', array_values(array_unique($ids)))->whereNull('merged_into_id')->get() as $person) {
            $cards[$person->id] = self::card($person);
        }

        return $cards;
    }

    public function phoneLabel(?string $phone): string
    {
        return Phone::display($phone, (string) $this->settings->get('clients.phone_prefix'));
    }

    public function search(string $term, int $limit = 10): array
    {
        return array_values(self::filter(Person::query()->with('convention'), $term)
            ->orderBy('last_name')->orderBy('first_name')
            ->limit($limit)->get()
            ->map(fn (Person $p): ClientCard => self::card($p))->all());
    }

    /**
     * @param  array<int|string, ClientHint>  $hints
     * @return array<int|string, ClientMatch>
     */
    public function identify(array $hints): array
    {
        return $this->identifier->identify($hints);
    }

    public function preRegistration(string $scanned): ?PreRegistrationCard
    {
        if (PreRegistration::codeFrom($scanned) === null) {
            return null;
        }
        $pre = $this->pending->byCode($scanned);

        return $pre === null ? null : $this->pending->card($pre);
    }

    /**
     * Recherche par code, nom (dans les deux ordres), téléphone ou e-mail.
     *
     * @param  Builder<Person>  $query
     * @return Builder<Person>
     */
    public static function filter(Builder $query, string $term): Builder
    {
        $term = trim($term);
        if ($term === '') {
            return $query;
        }
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], mb_strtolower($term)).'%';
        $phoneKey = Phone::key($term);

        return $query->where(function (Builder $q) use ($term, $like, $phoneKey): void {
            $q->where('code', mb_strtoupper($term))
                ->orWhere('legacy_code', mb_strtoupper($term))
                ->orWhereRaw("LOWER(CONCAT(first_name, ' ', last_name)) LIKE ?", [$like])
                ->orWhereRaw("LOWER(CONCAT(last_name, ' ', first_name)) LIKE ?", [$like])
                ->orWhereRaw('LOWER(email) LIKE ?', [$like]);
            if ($phoneKey !== null) {
                $q->orWhere('phone_key', 'like', '%'.$phoneKey);
            }
        });
    }

    public static function card(Person $person): ClientCard
    {
        return new ClientCard(
            $person->id, $person->public_id, (string) $person->code, $person->fullName(), $person->phone, $person->email,
            $person->home_branch_id, $person->created_at, ClientPhoto::url($person), self::badge($person), $person->first_name,
        );
    }

    /** Le badge de la convention du client, sauf si elle est terminée. */
    public static function badge(Person $person): ?ConventionBadge
    {
        $convention = $person->convention;

        return $convention === null || $convention->isArchived()
            ? null
            : new ConventionBadge($convention->name->in(), $convention->badge, $convention->color);
    }

    private function follow(?Person $person): ?ClientCard
    {
        for ($hops = 0; $person !== null && $person->merged_into_id !== null && $hops < 5; $hops++) {
            $person = Person::withTrashed()->find($person->merged_into_id);
        }

        return $person === null || $person->trashed() ? null : self::card($person);
    }
}
