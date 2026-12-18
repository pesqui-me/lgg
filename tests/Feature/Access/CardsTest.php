<?php

declare(strict_types=1);

use App\Modules\Access\Actions\FlagLentCard;
use App\Modules\Access\Actions\UpdateAccessRules;
use App\Modules\Access\Events\CardLent;
use App\Modules\Access\Livewire\AccessSettings;
use App\Modules\Access\Livewire\RoomPage;
use App\Modules\Access\Models\Passage;
use App\Modules\Access\Queries\AccessRules;
use App\Modules\Catalog\Actions\SetOfferAccess;
use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Catalog\Models\Offer;
use App\Modules\Clients\Actions\IssueCardToken;
use App\Modules\Clients\Actions\RegisterClient;
use App\Modules\Clients\Contracts\Clients;
use App\Modules\Clients\Data\ClientInput;
use App\Modules\Clients\Enums\CardPass;
use App\Modules\Clients\Models\Person;
use App\Modules\Clients\Queries\LiveCardCodes;
use App\Modules\Entitlements\Actions\GrantEntitlement;
use App\Modules\Entitlements\Data\GrantInput;
use App\Modules\Entitlements\Models\EntitlementEntry;
use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Data\NewBranch;
use App\Modules\Shell\Livewire\Scan;
use App\Support\Branches\BranchContext;
use App\Support\Clients\ClientEntries;
use App\Support\Clients\EntrySource;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->withoutVite();
    useLicence(['max_branches' => 3]);
    app()->setLocale('fr');
    // Vendredi 18 décembre 2026, 10 h 42 à Porto-Novo.
    CarbonImmutable::setTestNow('2026-12-18 09:42:00');
    $this->cal = app(CreateBranch::class)->handle(new NewBranch('CAL', 'Club Démo Calavi', 'Africa/Porto-Novo'))->id;
    $this->fid = app(CreateBranch::class)->handle(new NewBranch('FID', 'Club Démo Fidjrossè', 'Africa/Porto-Novo'))->id;
    $this->monthly = offerOnSale('Mensuel', OfferKind::Membership, [$this->cal => '15000', $this->fid => '15000'], 1, DurationUnit::Month);
    $this->reception = app(InviteStaff::class)->handle(new NewStaff('Aïcha Démo', 'accueil@example.test', Role::Reception, $this->cal));
    $this->desk = app(InviteStaff::class)->handle(new NewStaff('Paul Démo', 'accueil2@example.test', Role::Reception, $this->fid));
    $this->director = app(InviteStaff::class)->handle(new NewStaff('Direction Démo', 'direction@example.test', Role::Director));
    // Deux visites par mois dans l'autre salle : la même carte peut y entrer.
    app(SetOfferAccess::class)->handle(Offer::query()->findOrFail($this->monthly->offer_id), [], 2, $this->director->id);
    app(BranchContext::class)->set($this->cal);
    $this->rose = app(RegisterClient::class)->handle(new ClientInput('Rose', 'Démo', '+229 01 97 00 08 41'));
    app(GrantEntitlement::class)->handle(new GrantInput($this->rose->id, $this->monthly->public_id, $this->cal, CarbonImmutable::parse('2026-12-10')));
    $this->token = app(IssueCardToken::class)->handle(Person::query()->findOrFail($this->rose->id));
    $this->link = route('clients.card.phone', $this->token);
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
    app(BranchContext::class)->set(null);
});

function liveLink(string $link, string $token, CarbonImmutable $at): string
{
    return app(LiveCardCodes::class)->url($link, $token, LiveCardCodes::window($at));
}

function enterAt(int $personId, int $branchId): void
{
    $context = app(BranchContext::class);
    $current = $context->id();
    $context->set($branchId);
    app(ClientEntries::class)->enter($personId, $branchId, EntrySource::Scan, null);
    $context->set($current);
}

describe('QR vivant de la carte sur téléphone', function (): void {
    it('reconnaît le code du moment, refuse un code vieux ou retouché', function (): void {
        $codes = app(LiveCardCodes::class);
        $clients = app(Clients::class);
        $now = CarbonImmutable::now();
        $live = liveLink($this->link, $this->token, $now);

        expect($clients->find(mb_strtoupper($live))?->id)->toBe($this->rose->id)
            ->and($clients->cardPass(mb_strtoupper($live)))->toBe(CardPass::Live)
            ->and($clients->cardPass(liveLink($this->link, $this->token, $now->subSeconds(60))))->toBe(CardPass::Live)
            ->and($clients->cardPass(liveLink($this->link, $this->token, $now->subMinutes(2))))->toBe(CardPass::Expired)
            ->and($clients->cardPass($this->link.'?q='.LiveCardCodes::window($now).'.00000000'))->toBe(CardPass::Expired)
            ->and($clients->cardPass($this->link))->toBe(CardPass::Fixed)
            ->and($clients->cardPass($this->rose->code))->toBe(CardPass::Fixed)
            ->and($codes->pass($this->token, null))->toBe(CardPass::Fixed);
    });

    it('la page du téléphone reçoit les codes des 6 prochaines heures, sans code-barres', function (): void {
        $page = $this->get($this->link)->assertOk()
            ->assertSee('id="ng-live"', false)
            ->assertSee('une capture d\'écran ne passe pas')
            ->assertSee('data-ng-live-left="Nouveau code dans :s s"', false);
        preg_match('#<script type="application/json" id="ng-live">(.+?)</script>#', (string) $page->getContent(), $m);
        $live = json_decode($m[1], true);
        expect($live['url'])->toBe($this->link)
            ->and($live['period'])->toBe(30)
            ->and(count($live['sigs']))->toBe(722)
            ->and($live['sigs'][1])->toBe(app(LiveCardCodes::class)->sign($this->token, LiveCardCodes::window(CarbonImmutable::now())));
        $page->assertDontSee('shape-rendering="crispEdges"', false);
    });

    it('au scan : un QR périmé est refusé et noté, le QR du moment fait entrer', function (): void {
        $old = liveLink($this->link, $this->token, CarbonImmutable::now()->subMinutes(10));
        Livewire::actingAs($this->reception)->test(Scan::class)
            ->call('scan', $old)
            ->assertReturned('refused')
            ->assertSee('QR périmé : capture d\'écran ?')
            ->assertSee('Rose Démo')
            ->assertDontSee('Laisser entrer');
        expect(Passage::query()->sole()->reason)->toBe('qr_expired')
            ->and(EntitlementEntry::query()->count())->toBe(0);

        Livewire::actingAs($this->reception)->test(Scan::class)
            ->call('scan', liveLink($this->link, $this->token, CarbonImmutable::now()))
            ->assertReturned('allowed');
        expect(EntitlementEntry::query()->count())->toBe(1);
    });

    it('une salle qui coupe le réglage laisse passer un vieux QR', function (): void {
        app(UpdateAccessRules::class)->handle($this->cal, liveQr: false);
        Livewire::actingAs($this->reception)->test(Scan::class)
            ->call('scan', liveLink($this->link, $this->token, CarbonImmutable::now()->subHour()))
            ->assertReturned('allowed');
    });
});

describe('carte prêtée', function (): void {
    it('signale une entrée dans une autre salle moins de 30 minutes après, sans bloquer', function (): void {
        Event::fake([CardLent::class]);
        enterAt($this->rose->id, $this->cal);
        CarbonImmutable::setTestNow('2026-12-18 09:54:00');
        app(BranchContext::class)->set($this->fid);

        Livewire::actingAs($this->desk)->test(Scan::class)
            ->call('scan', $this->rose->code)
            ->assertReturned('allowed')
            ->assertSee('Carte passée à Club Démo Calavi à 10:42, il y a 12 min : carte prêtée ?');

        $in = Passage::query()->withoutGlobalScope('branch')->where('branch_id', $this->fid)->sole();
        expect($in->lent_from_id)->not->toBeNull();
        Event::assertDispatched(CardLent::class, fn (CardLent $e): bool => $e->branchId === $this->fid && $e->other === 'Club Démo Calavi' && $e->minutes === '12' && $e->client === 'Rose Démo');

        Livewire::actingAs($this->desk)->test(RoomPage::class)
            ->call('show', 'log')->call('narrow', 'lent')
            ->assertSee('Carte prêtée ?')
            ->assertSee('Même carte à Club Démo Calavi à 10:42 (12 min avant)');
    });

    it('signale aussi un client encore en salle ailleurs, pas un client sorti ni un réglage coupé', function (): void {
        Event::fake([CardLent::class]);
        enterAt($this->rose->id, $this->cal);
        // 50 minutes après, toujours « en salle » à Calavi (2 h).
        CarbonImmutable::setTestNow('2026-12-18 10:32:00');
        enterAt($this->rose->id, $this->fid);
        Event::assertDispatchedTimes(CardLent::class, 1);

        // Réglage coupé à Fidjrossè : plus rien.
        app(UpdateAccessRules::class)->handle($this->fid, lentMinutes: 0);
        $passage = Passage::query()->withoutGlobalScope('branch')->where('branch_id', $this->fid)->sole();
        $passage->forceFill(['lent_from_id' => null])->save();
        expect(app(FlagLentCard::class)->handle($passage))->toBeNull();

        // Sorti de Calavi : le passage d'après n'est pas signalé.
        app(UpdateAccessRules::class)->handle($this->fid, lentMinutes: 30);
        CarbonImmutable::setTestNow('2026-12-18 13:00:00');
        enterAt($this->rose->id, $this->cal);
        Event::assertDispatchedTimes(CardLent::class, 1);
    });

    it('se règle par salle dans Réglages › Accès', function (): void {
        Livewire::actingAs($this->director)->test(AccessSettings::class)
            ->assertSee('Carte sur téléphone et carte prêtée')
            ->call('flipLiveQr')
            ->call('lentMinutes', 60);
        $rules = app(AccessRules::class);
        expect($rules->liveQr($this->cal))->toBeFalse()
            ->and($rules->lentMinutes($this->cal))->toBe(60)
            ->and(fn () => app(UpdateAccessRules::class)->handle($this->cal, lentMinutes: 500))->toThrow(DomainException::class);
    });
});
