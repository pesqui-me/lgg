<?php

declare(strict_types=1);

namespace App\Modules\Access\Livewire;

use App\Modules\Access\Actions\RenewPairing;
use App\Modules\Access\Actions\SaveAccessPoint;
use App\Modules\Access\Actions\SetOpeningHours;
use App\Modules\Access\Actions\SwitchAccessPoint;
use App\Modules\Access\Actions\UpdateAccessRules;
use App\Modules\Access\Enums\PointDirection;
use App\Modules\Access\Enums\PointKind;
use App\Modules\Access\Exceptions\AccessRefused;
use App\Modules\Access\Models\AccessPoint;
use App\Modules\Access\Queries\AccessPoints;
use App\Modules\Access\Queries\AccessRules;
use App\Modules\Access\Queries\OpeningHours;
use App\Modules\Catalog\Contracts\Offers;
use App\Modules\Catalog\Data\OfferAccess;
use App\Modules\Catalog\Exceptions\InvalidOffer;
use App\Modules\Organization\Contracts\Branches;
use App\Modules\Organization\Data\BranchCard;
use App\Support\Branches\BranchContext;
use App\Support\I18n\Translate;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Réglages › Accès (direction) : pour chaque salle, ses horaires d'ouverture, si le 2e passage de
 * la carte note la sortie, après combien de temps un client sans sortie notée quitte « En salle »
 * et « laisser entrer quand même » ; pour chaque formule, ses heures d'accès et ses visites dans
 * une autre salle ; les points d'accès (bornes, tourniquets). Les interrupteurs s'enregistrent
 * aussitôt, horaires et formules au bouton.
 */
#[Layout('layouts::admin')]
final class AccessSettings extends Component
{
    private const string ABILITY = 'access.configure';

    public ?int $branchId = null;

    public string $notice = '';

    public string $error = '';

    /** @var array<int, array{open: bool, from: string, to: string}> horaires en cours de saisie, par jour ISO */
    public array $week = [];

    /** Formule dont on règle les heures d'accès et les visites (identifiant public), ou ''. */
    public string $editing = '';

    /** @var list<array{days: list<int>, from: string, to: string}> */
    public array $ranges = [];

    public int $visits = 0;

    public int $guests = 0;

    /** Nouveau point d'accès : nom, sorte (kiosk, turnstile) et sens (in, out, both). */
    public string $pointName = '';

    public string $pointKind = 'kiosk';

    public string $pointDirection = 'both';

    /** Places dans la salle, telles que tapées ('' ou 0 : pas de limite connue). */
    public string $places = '';

    public function mount(Branches $branches, BranchContext $context): void
    {
        abort_unless(Gate::allows(self::ABILITY), 403);
        $this->branchId = $this->branches($branches, $context)[0]->id ?? null;
        $this->loadWeek(app(OpeningHours::class));
        $this->loadPlaces();
    }

    public function pick(int $branchId, Branches $branches, BranchContext $context): void
    {
        abort_unless(Gate::allows(self::ABILITY), 403);
        $this->branchId = $this->branch($branchId, $branches, $context)->id;
        $this->reset('notice', 'error');
        $this->loadWeek(app(OpeningHours::class));
        $this->loadPlaces();
    }

    public function saveCapacity(UpdateAccessRules $update, Branches $branches, BranchContext $context): void
    {
        abort_unless(Gate::allows(self::ABILITY), 403);
        $branch = $this->branch((int) $this->branchId, $branches, $context);
        $typed = trim($this->places);
        $places = $typed === '' ? 0 : (preg_match('/^\d{1,5}$/', $typed) === 1 ? (int) $typed : -1);
        $this->save($branch, fn () => $update->handle($branch->id, by: self::actor(), capacity: $places));
    }

    private function loadPlaces(): void
    {
        $capacity = $this->branchId === null ? 0 : app(AccessRules::class)->capacity((int) $this->branchId);
        $this->places = $capacity === 0 ? '' : (string) $capacity;
    }

    public function saveHours(SetOpeningHours $set, Branches $branches, BranchContext $context): void
    {
        abort_unless(Gate::allows(self::ABILITY), 403);
        $branch = $this->branch((int) $this->branchId, $branches, $context);
        $week = [];
        foreach (range(1, 7) as $day) {
            $row = $this->week[$day] ?? [];
            $week[$day] = ['open' => (bool) ($row['open'] ?? false), 'from' => trim((string) ($row['from'] ?? '')), 'to' => trim((string) ($row['to'] ?? ''))];
        }
        $this->save($branch, fn () => $set->handle($branch->id, $week, self::actor()));
    }

    public function flipDay(int $day): void
    {
        abort_unless(Gate::allows(self::ABILITY), 403);
        if (isset($this->week[$day])) {
            $this->week[$day]['open'] = ! $this->week[$day]['open'];
        }
    }

    public function editOffer(string $publicId, Offers $offers): void
    {
        abort_unless(Gate::allows(self::ABILITY), 403);
        $offer = collect($offers->accessList())->firstWhere('offerPublicId', $publicId);
        abort_if(! $offer instanceof OfferAccess, 404);
        $this->reset('notice', 'error');
        $this->editing = $publicId;
        $this->ranges = $offer->slots;
        $this->visits = $offer->visitsElsewhere;
        $this->guests = $offer->guestsPerMonth;
    }

    public function cancelOffer(): void
    {
        $this->reset('editing', 'ranges', 'visits', 'guests', 'error');
    }

    public function addSlot(): void
    {
        if (count($this->ranges) < OfferAccess::MAX_SLOTS) {
            $this->ranges[] = ['days' => [1, 2, 3, 4, 5], 'from' => '06:00', 'to' => '16:00'];
        }
    }

    public function removeSlot(int $index): void
    {
        $slots = $this->ranges;
        unset($slots[$index]);
        $this->ranges = array_values($slots);
    }

    public function flipSlotDay(int $index, int $day): void
    {
        if (! isset($this->ranges[$index]) || $day < 1 || $day > 7) {
            return;
        }
        $days = $this->ranges[$index]['days'];
        $days = in_array($day, $days, true) ? array_values(array_diff($days, [$day])) : [...$days, $day];
        sort($days);
        $this->ranges[$index]['days'] = $days;
    }

    public function saveOffer(Offers $offers): void
    {
        abort_unless(Gate::allows(self::ABILITY), 403);
        $this->reset('notice', 'error');
        $slots = array_map(fn (array $slot): array => [
            'days' => array_map('intval', $slot['days']),
            'from' => trim($slot['from']),
            'to' => trim($slot['to']),
        ], $this->ranges);
        try {
            $saved = $offers->setAccess($this->editing, $slots, $this->visits, self::actor(), $this->guests);
        } catch (InvalidOffer $e) {
            $this->error = $e->getMessage();

            return;
        }
        $this->reset('editing', 'ranges', 'visits', 'guests');
        $this->notice = Translate::text('access::access.settings.offer_saved', ['offer' => $saved->name]);
    }

    public function flipExit(AccessRules $rules, UpdateAccessRules $update, Branches $branches, BranchContext $context): void
    {
        abort_unless(Gate::allows(self::ABILITY), 403);
        $branch = $this->branch((int) $this->branchId, $branches, $context);
        $this->save($branch, fn () => $update->handle($branch->id, exitOnRescan: ! $rules->exitOnRescan($branch->id), by: self::actor()));
    }

    public function stay(int $minutes, UpdateAccessRules $update, Branches $branches, BranchContext $context): void
    {
        abort_unless(Gate::allows(self::ABILITY), 403);
        $branch = $this->branch((int) $this->branchId, $branches, $context);
        $this->save($branch, fn () => $update->handle($branch->id, stayMinutes: $minutes, by: self::actor()));
    }

    public function flipLetIn(AccessRules $rules, UpdateAccessRules $update, Branches $branches, BranchContext $context): void
    {
        abort_unless(Gate::allows(self::ABILITY), 403);
        $branch = $this->branch((int) $this->branchId, $branches, $context);
        $this->save($branch, fn () => $update->handle($branch->id, by: self::actor(), letIn: ! $rules->letIn($branch->id)));
    }

    public function letInFree(int $times, UpdateAccessRules $update, Branches $branches, BranchContext $context): void
    {
        abort_unless(Gate::allows(self::ABILITY), 403);
        $branch = $this->branch((int) $this->branchId, $branches, $context);
        $this->save($branch, fn () => $update->handle($branch->id, by: self::actor(), letInFree: $times));
    }

    public function flipLiveQr(AccessRules $rules, UpdateAccessRules $update, Branches $branches, BranchContext $context): void
    {
        abort_unless(Gate::allows(self::ABILITY), 403);
        $branch = $this->branch((int) $this->branchId, $branches, $context);
        $this->save($branch, fn () => $update->handle($branch->id, by: self::actor(), liveQr: ! $rules->liveQr($branch->id)));
    }

    public function flipOfflineDesk(AccessRules $rules, UpdateAccessRules $update, Branches $branches, BranchContext $context): void
    {
        abort_unless(Gate::allows(self::ABILITY), 403);
        $branch = $this->branch((int) $this->branchId, $branches, $context);
        $this->save($branch, fn () => $update->handle($branch->id, by: self::actor(), offlineDesk: ! $rules->offlineDesk($branch->id)));
    }

    public function lentMinutes(int $minutes, UpdateAccessRules $update, Branches $branches, BranchContext $context): void
    {
        abort_unless(Gate::allows(self::ABILITY), 403);
        $branch = $this->branch((int) $this->branchId, $branches, $context);
        $this->save($branch, fn () => $update->handle($branch->id, by: self::actor(), lentMinutes: $minutes));
    }

    public function addPoint(SaveAccessPoint $save, Branches $branches, BranchContext $context): void
    {
        abort_unless(Gate::allows(self::ABILITY), 403);
        $branch = $this->branch((int) $this->branchId, $branches, $context);
        $kind = PointKind::tryFrom($this->pointKind) ?? PointKind::Kiosk;
        $direction = PointDirection::tryFrom($this->pointDirection) ?? PointDirection::Both;
        $this->save($branch, function () use ($save, $branch, $kind, $direction): void {
            $save->handle($branch->id, $this->pointName, $kind, $direction, self::actor());
            $this->reset('pointName', 'pointKind', 'pointDirection');
        });
    }

    public function renewPoint(string $publicId, RenewPairing $renew, Branches $branches, BranchContext $context): void
    {
        abort_unless(Gate::allows(self::ABILITY), 403);
        $branch = $this->branch((int) $this->branchId, $branches, $context);
        $point = $this->point($publicId, $branch->id);
        $this->save($branch, fn () => $renew->handle($point));
    }

    public function switchPoint(string $publicId, SwitchAccessPoint $switch, Branches $branches, BranchContext $context): void
    {
        abort_unless(Gate::allows(self::ABILITY), 403);
        $branch = $this->branch((int) $this->branchId, $branches, $context);
        $point = $this->point($publicId, $branch->id);
        $this->save($branch, fn () => $switch->handle($point, ! $point->isActive()));
    }

    public function render(AccessRules $rules, Branches $branches, BranchContext $context, Offers $offers): View
    {
        $list = $this->branches($branches, $context);
        $branch = collect($list)->firstWhere('id', $this->branchId) ?? ($list[0] ?? null);

        return view('access::livewire.settings', [
            'branches' => $list,
            'branch' => $branch,
            'exitOnRescan' => $branch instanceof BranchCard && $rules->exitOnRescan($branch->id),
            'stay' => $branch instanceof BranchCard ? $rules->stayMinutes($branch->id) : AccessRules::DEFAULT_STAY,
            'choices' => AccessRules::STAY_CHOICES,
            'letIn' => $branch instanceof BranchCard && $rules->letIn($branch->id),
            'letInFree' => $branch instanceof BranchCard ? $rules->letInFree($branch->id) : AccessRules::DEFAULT_LET_IN_FREE,
            'freeChoices' => AccessRules::LET_IN_FREE_CHOICES,
            'liveQr' => $branch instanceof BranchCard && $rules->liveQr($branch->id),
            'offlineDesk' => $branch instanceof BranchCard && $rules->offlineDesk($branch->id),
            'lent' => $branch instanceof BranchCard ? $rules->lentMinutes($branch->id) : AccessRules::DEFAULT_LENT,
            'lentChoices' => AccessRules::LENT_CHOICES,
            'offers' => $offers->accessList(),
            'points' => $branch instanceof BranchCard ? app(AccessPoints::class)->forBranch($branch->id) : [],
            'timezone' => $branch instanceof BranchCard ? $branch->timezone : (string) config('app.timezone'),
            'multi' => count($branches->directory()) > 1,
        ])->title(Translate::text('access::access.settings.title'));
    }

    private function point(string $publicId, int $branchId): AccessPoint
    {
        $point = app(AccessPoints::class)->find($publicId, $branchId);
        abort_if($point === null, 404);

        return $point;
    }

    private function loadWeek(OpeningHours $hours): void
    {
        $this->week = [];
        if ($this->branchId === null) {
            return;
        }
        foreach ($hours->week($this->branchId) as $day) {
            $this->week[$day['day']] = ['open' => $day['open'], 'from' => $day['from'], 'to' => $day['to']];
        }
    }

    private function save(BranchCard $branch, callable $change): void
    {
        $this->reset('notice', 'error');
        try {
            $change();
        } catch (AccessRefused $e) {
            $this->error = $e->getMessage();

            return;
        }
        $this->notice = Translate::text('access::access.settings.saved', ['branch' => $branch->name]);
    }

    private function branch(int $branchId, Branches $branches, BranchContext $context): BranchCard
    {
        $branch = collect($this->branches($branches, $context))->firstWhere('id', $branchId);
        abort_if(! $branch instanceof BranchCard, 404);

        return $branch;
    }

    /**
     * La succursale courante, ou toutes en vue consolidée.
     *
     * @return list<BranchCard>
     */
    private function branches(Branches $branches, BranchContext $context): array
    {
        $all = $branches->directory();
        if (! $context->isSet()) {
            return $all;
        }

        return array_values(array_filter($all, fn (BranchCard $b): bool => $b->id === $context->id()));
    }

    private static function actor(): ?int
    {
        $id = auth()->id();

        return is_int($id) ? $id : null;
    }
}
