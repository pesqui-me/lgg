<?php

declare(strict_types=1);

use App\Modules\Catalog\Actions\CreateOffer;
use App\Modules\Catalog\Actions\SetOfferPrice;
use App\Modules\Catalog\Data\OfferInput;
use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Clients\Actions\RegisterClient;
use App\Modules\Clients\Data\ClientInput;
use App\Modules\Clients\Models\Person;
use App\Modules\Entitlements\Enums\EntitlementSource;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Data\NewBranch;
use App\Modules\Site\Actions\ActivateOrder;
use App\Modules\Site\Exceptions\OrderRefused;
use App\Modules\Site\Livewire\OrderList;
use App\Modules\Site\Models\SiteOrder;
use App\Support\Branches\BranchContext;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->withoutVite();
    useLicence(['max_branches' => 2]);
    CarbonImmutable::setTestNow('2026-12-10 10:00:00');
    $this->branch = app(CreateBranch::class)->handle(new NewBranch('CAL', 'Club Démo Calavi', 'Africa/Porto-Novo'));
    $this->offer = app(CreateOffer::class)->handle(new OfferInput('MENSUEL', ['fr' => 'Mensuel'], OfferKind::Membership, 1, DurationUnit::Month));
    app(SetOfferPrice::class)->handle($this->offer, $this->branch->id, '15000');
    $this->order = SiteOrder::query()->create([
        'code' => 'ABC234', 'branch_id' => $this->branch->id, 'offer_public_id' => $this->offer->public_id, 'offer_code' => 'MENSUEL',
        'offer_name' => 'Mensuel', 'amount' => Money::of(15000, 'XOF'), 'customer_name' => 'Kossi Exemple Démo',
        'customer_email' => 'kossi@example.test', 'customer_phone' => '+229 01 66 00 00 09', 'locale' => 'fr', 'paid_at' => now(),
    ]);
});

afterEach(fn () => CarbonImmutable::setTestNow());

it('crée la fiche à partir de la commande et ouvre le droit d\'accès en ligne', function (): void {
    $order = app(ActivateOrder::class)->handle($this->order, null, CarbonImmutable::parse('2026-12-12'));

    $person = Person::query()->findOrFail($order->person_id);
    $entitlement = Entitlement::query()->findOrFail($order->entitlement_id);
    expect($person->first_name)->toBe('Kossi')
        ->and($person->last_name)->toBe('Exemple Démo')
        ->and($person->email)->toBe('kossi@example.test')
        ->and($person->home_branch_id)->toBe($this->branch->id)
        ->and($entitlement->source)->toBe(EntitlementSource::Online)
        ->and($entitlement->source_ref)->toBe('ABC234')
        ->and($entitlement->starts_on->toDateString())->toBe('2026-12-12')
        ->and($order->handled_at)->not->toBeNull();

    expect(fn () => app(ActivateOrder::class)->handle($order, null, CarbonImmutable::parse('2026-12-12')))
        ->toThrow(OrderRefused::class);
});

it('refuse une commande non payée', function (): void {
    $this->order->forceFill(['paid_at' => null])->save();
    app(ActivateOrder::class)->handle($this->order, null, CarbonImmutable::parse('2026-12-10'));
})->throws(OrderRefused::class);

it('propose la fiche existante au même téléphone et l\'utilise à l\'accueil', function (): void {
    $existing = app(RegisterClient::class)->handle(new ClientInput('Kossi', 'Exemple', '01 66 00 00 09'));
    $reception = app(InviteStaff::class)->handle(new NewStaff('Accueil Démo', 'accueil@example.test', Role::Reception, $this->branch->id));
    app(BranchContext::class)->set($this->branch->id);

    Livewire::actingAs($reception)->test(OrderList::class)
        ->call('openActivation', $this->order->public_id)
        ->assertSet('clientChoice', $existing->public_id)
        ->assertSee($existing->code)
        ->assertSee('Créer une fiche pour Kossi Exemple Démo')
        ->call('activate')
        ->assertSet('activating', null)
        ->set('filter', 'handled')
        ->assertSee('Accès activé');

    $order = $this->order->refresh();
    expect($order->person_id)->toBe($existing->id)
        ->and($order->handled_by)->toBe($reception->id)
        ->and(Person::query()->count())->toBe(1)
        ->and(Entitlement::query()->where('person_id', $existing->id)->count())->toBe(1);
});
