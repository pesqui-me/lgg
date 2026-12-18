<?php

declare(strict_types=1);

namespace App\Modules\Access\Actions;

use App\Modules\Access\Enums\PassageKind;
use App\Modules\Access\Exceptions\AccessRefused;
use App\Modules\Access\Models\Guest;
use App\Modules\Access\Models\Passage;
use App\Modules\Access\Queries\Guests;
use App\Modules\Access\Queries\OpeningHours;
use App\Modules\Clients\Contracts\Clients;
use App\Modules\Clients\Data\ClientInput;
use App\Modules\Clients\Enums\ClientSource;
use App\Support\Clients\ClientAccess;
use App\Support\Clients\EntrySource;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Le membre entre avec un invité. Sa formule doit en inclure et il lui en reste ce mois-ci ;
 * sinon l'accueil vend une séance à l'invité. L'invité est retrouvé par son téléphone, ou une
 * fiche client est créée (« Amené par » le membre) pour le relancer ensuite. Son entrée est un
 * passage du journal, sans droit décompté.
 */
final readonly class AdmitGuest
{
    public const string REASON = 'guest';

    public function __construct(
        private ClientAccess $access,
        private Guests $guests,
        private Clients $clients,
        private OpeningHours $hours,
    ) {}

    public function handle(int $memberId, int $branchId, string $firstName, string $lastName, string $phone, EntrySource $source, ?int $by = null): Guest
    {
        $check = $this->access->for([$memberId], $branchId)[$memberId] ?? null;
        if ($check === null || ! $check->verdict->allowed() || $check->guests === 0) {
            throw AccessRefused::because('guests_none');
        }
        $firstName = trim($firstName);
        $lastName = trim($lastName);
        $phone = trim($phone);
        if (mb_strlen($firstName) < 2) {
            throw AccessRefused::because('guest_name');
        }
        if (preg_match_all('/\d/', $phone) < 8) {
            throw AccessRefused::because('guest_phone');
        }

        return DB::transaction(function () use ($memberId, $branchId, $firstName, $lastName, $phone, $source, $by, $check): Guest {
            // Verrou sur le membre : deux invités au même instant ne prennent pas le dernier.
            Guest::query()->withoutGlobalScope('branch')->where('member_id', $memberId)->lockForUpdate()->get(['id']);
            if ($this->guests->rule($memberId, $branchId, $check->guests)->left() === 0) {
                throw AccessRefused::because('guests_used', ['count' => $check->guests]);
            }
            $known = array_values(array_filter($this->clients->lookalikes($phone, null), fn ($c): bool => $c->id !== $memberId));
            $guest = $known[0] ?? $this->clients->register(new ClientInput(
                $firstName,
                $lastName,
                $phone,
                homeBranchId: $branchId,
                referrerId: $memberId,
                source: ClientSource::Friend,
            ), $by);
            $now = CarbonImmutable::now();
            $passage = Passage::query()->withoutGlobalScope('branch')->create([
                'branch_id' => $branchId,
                'person_id' => $guest->id,
                'kind' => PassageKind::In,
                'reason' => self::REASON,
                'source' => $source,
                'created_by' => $by,
                'happened_at' => $now,
                'off_hours' => ! $this->hours->isOpen($branchId, $now),
            ]);

            return Guest::query()->withoutGlobalScope('branch')->create([
                'branch_id' => $branchId,
                'member_id' => $memberId,
                'guest_id' => $guest->id,
                'passage_id' => $passage->id,
                'created_by' => $by,
                'happened_at' => $now,
            ]);
        });
    }
}
