<?php

declare(strict_types=1);

use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Clients\Actions\RegisterClient;
use App\Modules\Clients\Data\ClientInput;
use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Actions\SetStationPin;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Notifications\Models\StaffNotification;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Data\NewBranch;
use App\Modules\Sales\Actions\RecordSale;
use App\Modules\Sales\Actions\SaveDiscountLimit;
use App\Modules\Sales\Data\NewSale;
use App\Modules\Sales\Data\PaymentInput;
use App\Modules\Sales\Data\SaleLineInput;
use App\Modules\Sales\Enums\PaymentMethod;
use App\Modules\Sales\Exceptions\SaleRefused;
use App\Modules\Sales\Livewire\SaleDesk;
use App\Modules\Sales\Livewire\SalesSettings;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Queries\DiscountLimits;
use App\Support\Branches\BranchContext;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->withoutVite();
    Mail::fake();
    useLicence(['max_branches' => 2]);
    CarbonImmutable::setTestNow('2026-12-10 10:00:00');
    $this->branch = app(CreateBranch::class)->handle(new NewBranch('CAL', 'Club Démo Calavi', 'Africa/Porto-Novo'));
    $this->other = app(CreateBranch::class)->handle(new NewBranch('FID', 'Club Démo Fidjrossè', 'Africa/Porto-Novo'));
    $this->monthly = offerOnSale('Mensuel', OfferKind::Membership, [$this->branch->id => '20000', $this->other->id => '20000'], 1, DurationUnit::Month);
    $this->person = app(RegisterClient::class)->handle(new ClientInput('Koffi', 'Démo', '+229 01 97 00 00 41'));
    $this->manager = app(InviteStaff::class)->handle(new NewStaff('Rachid Démo', 'gerant@example.test', Role::Manager, $this->branch->id));
    $this->reception = app(InviteStaff::class)->handle(new NewStaff('Aïcha Démo', 'accueil@example.test', Role::Reception, $this->branch->id));
    $this->desk2 = app(InviteStaff::class)->handle(new NewStaff('Bio Démo', 'accueil2@example.test', Role::Reception, $this->branch->id));
    $this->coach = app(InviteStaff::class)->handle(new NewStaff('Ulrich Démo', 'coach@example.test', Role::Coach, $this->branch->id));
    $this->farCoach = app(InviteStaff::class)->handle(new NewStaff('Mireille Démo', 'coach2@example.test', Role::Coach, $this->other->id));
    $this->director = app(InviteStaff::class)->handle(new NewStaff('Direction Démo', 'direction@example.test', Role::Director));
    openDrawer($this->manager->id, $this->branch->id);
    openDrawer($this->reception->id, $this->branch->id);
    app(SetStationPin::class)->handle($this->manager, '2580');
    app(SetStationPin::class)->handle($this->desk2, '1357');
    app(BranchContext::class)->set($this->branch->id);
});

afterEach(function (): void {
    RateLimiter::clear('identity:approval-pin:'.test()->manager->id);
    CarbonImmutable::setTestNow();
});

function discountSale(object $test, int $percent, ?int $by, ?int $approvedBy = null, ?int $broughtBy = null, string $reason = 'Client fidèle'): Sale
{
    $discount = intdiv(20000 * $percent, 100);

    return app(RecordSale::class)->handle(new NewSale(
        $test->person->id,
        $test->branch->id,
        [new SaleLineInput($test->monthly->public_id, CarbonImmutable::parse('2026-12-10'))],
        [new PaymentInput(PaymentMethod::Cash, 20000 - $discount)],
        $discount,
        $percent > 0 ? $reason : null,
        discountApprovedBy: $approvedBy,
        broughtBy: $broughtBy,
    ), $by);
}

function discountMoney(int $amount): string
{
    return Money::of($amount, 'XOF')->format('fr');
}

describe('la remise à la caisse', function (): void {
    it('laisse l\'accueil accorder jusqu\'à sa part, sans code', function (): void {
        $sale = discountSale($this, 10, $this->reception->id);

        expect($sale->discount_minor)->toBe(2000)
            ->and($sale->discount_reason)->toBe('Client fidèle')
            ->and($sale->discount_approved_by)->toBeNull();
        // Dans sa part, personne n'est prévenu.
        expect(StaffNotification::query()->where('rule_code', 'sales.discount_granted.direction')->count())->toBe(0);
    });

    it('demande le code du gérant au-delà, jusqu\'au plafond', function (): void {
        expect(fn () => discountSale($this, 15, $this->reception->id))
            ->toThrow(SaleRefused::class, "Au-delà de 10\u{202F}%, la remise demande le code du gérant.")
            // Un collègue de l'accueil ne peut pas l'accorder.
            ->and(fn () => discountSale($this, 15, $this->reception->id, $this->desk2->id))
            ->toThrow(SaleRefused::class, 'la remise demande le code du gérant');

        $sale = discountSale($this, 15, $this->reception->id, $this->manager->id);
        expect($sale->discount_minor)->toBe(3000)->and($sale->discount_approved_by)->toBe($this->manager->id);
        // La direction voit la remise accordée par le code du gérant.
        expect(StaffNotification::query()->where('rule_code', 'sales.discount_granted.direction')->sole())
            ->staff_id->toBe($this->director->id)
            ->data->toMatchArray(['reference' => $sale->reference('CAL'), 'percent' => 15, 'discount_minor' => 3000, 'approver' => 'Rachid Démo', 'reason' => 'Client fidèle']);

        // Le gérant qui vend lui-même n'a pas de code à taper.
        expect(discountSale($this, 20, $this->manager->id)->discount_approved_by)->toBe($this->manager->id);

        // Au-delà du plafond, même le gérant ne peut pas.
        expect(fn () => discountSale($this, 25, $this->manager->id))
            ->toThrow(SaleRefused::class, 'La remise dépasse 20 % du sous-total.');
    });

    it('suit les réglages de la salle', function (): void {
        app(SaveDiscountLimit::class)->handle($this->branch->id, 'free', 0);

        expect(fn () => discountSale($this, 5, $this->reception->id))
            ->toThrow(SaleRefused::class, "Au-delà de 0\u{202F}%, la remise demande le code du gérant.");
        // Les autres salles gardent la valeur de toutes les salles.
        expect(app(DiscountLimits::class)->free($this->other->id))->toBe(10);
    });

    it('note le coach qui a amené le client, seulement un coach de la salle', function (): void {
        $sale = discountSale($this, 0, $this->reception->id, broughtBy: $this->coach->id);
        expect($sale->brought_by)->toBe($this->coach->id);

        expect(fn () => discountSale($this, 0, $this->reception->id, broughtBy: $this->farCoach->id))
            ->toThrow(SaleRefused::class, 'Ce coach ne travaille pas dans cette salle.')
            ->and(fn () => discountSale($this, 0, $this->reception->id, broughtBy: $this->desk2->id))
            ->toThrow(SaleRefused::class, 'Ce coach ne travaille pas dans cette salle.');

        $this->actingAs($this->reception)->get(route('sales.show', $sale->public_id))->assertOk()
            ->assertSee('amené par Ulrich Démo, coach');
    });
});

describe('la caisse', function (): void {
    it('propose les remises d\'un geste et le code du gérant au-delà de la part de l\'accueil', function (): void {
        $desk = Livewire::actingAs($this->reception)->test(SaleDesk::class, ['clientRef' => $this->person->code])
            ->call('pickOffer', $this->monthly->offer->public_id)
            ->call('pickDuration', $this->monthly->public_id)
            ->assertSee('Ajouter une remise')
            ->call('toggleDiscount')
            ->assertSee("Jusqu'à 10\u{202F}%, vous l'accordez sans code. Au-delà et jusqu'à 20\u{202F}%, le gérant tape son code ici.")
            ->assertSeeHtmlInOrder(['pickDiscount(5)', 'pickDiscount(10)', 'pickDiscount(15)', 'pickDiscount(20)'])
            ->call('pickDiscount', 15)
            ->assertSee("Remise de 15\u{202F}% : code du gérant")
            ->assertSee('Rachid Démo')
            ->assertDontSee('Bio Démo')
            ->call('pickReason', 'goodwill')
            ->assertSet('discountReason', 'Geste commercial')
            ->assertSee('Encaisser '.discountMoney(17000));

        $desk->call('save')->assertSet('error', "Au-delà de 10\u{202F}%, la remise demande le code du gérant.");
        $desk->set('discountApproverId', (string) $this->manager->id)->set('discountPin', '1111')->call('approveDiscount')
            ->assertSee('Code incorrect. Essais restants : 4.')
            ->set('discountPin', '2580')->call('approveDiscount')
            ->assertSet('error', '')
            ->assertSee('Accordée par Rachid Démo à 11:00');

        // Une remise plus forte que celle accordée redemande le code.
        $desk->call('pickDiscount', 20)->assertSee("Remise de 20\u{202F}% : code du gérant")
            ->call('pickDiscount', 15)->assertSee('Accordée par Rachid Démo à 11:00');

        $desk->call('save')->assertSet('error', '');
        $sale = Sale::query()->latest('id')->firstOrFail();
        expect($sale->discount_minor)->toBe(3000)
            ->and($sale->discount_reason)->toBe('Geste commercial')
            ->and($sale->discount_approved_by)->toBe($this->manager->id)
            ->and($sale->created_by)->toBe($this->reception->id);

        $this->actingAs($this->reception)->get(route('sales.show', $sale->public_id))->assertOk()
            ->assertSeeText('Geste commercial · accordée par Rachid Démo');
    });

    it('écrit un autre motif, et ne demande rien au gérant', function (): void {
        Livewire::actingAs($this->manager)->test(SaleDesk::class, ['clientRef' => $this->person->code])
            ->call('pickOffer', $this->monthly->offer->public_id)
            ->call('pickDuration', $this->monthly->public_id)
            ->call('toggleDiscount')
            ->assertSee("Jusqu'à 20\u{202F}%, avec un motif.")
            ->call('pickDiscount', 20)
            ->assertDontSee('code du gérant')
            ->call('pickReason', 'other')
            ->assertSet('discountReason', '')
            ->set('discountReason', 'Ancien champion du club')
            ->call('save')
            ->assertSet('error', '');

        expect(Sale::query()->latest('id')->value('discount_reason'))->toBe('Ancien champion du club');
    });

    it('note le coach choisi sous « Amené par »', function (): void {
        Livewire::actingAs($this->reception)->test(SaleDesk::class, ['clientRef' => $this->person->code])
            ->call('pickOffer', $this->monthly->offer->public_id)
            ->call('pickDuration', $this->monthly->public_id)
            ->assertSee('Amené par')
            ->assertSee('Ulrich Démo')
            ->assertDontSee('Mireille Démo')
            ->call('pickCoach', (string) $this->coach->id)
            ->assertSet('broughtBy', (string) $this->coach->id)
            ->call('save')
            ->assertSet('error', '')
            ->call('newSale')
            ->assertSet('broughtBy', '');

        expect(Sale::query()->latest('id')->value('brought_by'))->toBe($this->coach->id);
    });
});

describe('Réglages › Caisse › Remises', function (): void {
    it('garde la part de l\'accueil sous le plafond', function (): void {
        $save = app(SaveDiscountLimit::class);
        $limits = app(DiscountLimits::class);

        expect($limits->effective(null))->toBe(['free' => 10, 'max' => 20])
            ->and($limits->steps($this->branch->id))->toBe([5, 10, 15, 20]);

        $save->handle(null, 'max', 30);
        $save->handle(null, 'free', 15);
        expect($limits->effective($this->branch->id))->toBe(['free' => 15, 'max' => 30])
            ->and($limits->steps($this->branch->id))->toBe([5, 10, 15, 20, 25, 30]);

        expect(fn () => $save->handle(null, 'free', 50))->toThrow(SaleRefused::class, "L'accueil ne peut pas accorder plus que le plafond (30\u{202F}%).")
            ->and(fn () => $save->handle($this->branch->id, 'max', 10))->toThrow(SaleRefused::class, "Plus bas que ce que l'accueil accorde sans code (15\u{202F}%)")
            ->and(fn () => $save->handle(null, 'max', 0))->toThrow(SaleRefused::class, 'Choisissez un pourcentage entre 1 et 100.');

        // Une salle plus stricte, puis qui reprend les valeurs de toutes les salles.
        $save->handle($this->branch->id, 'free', 5);
        $save->handle($this->branch->id, 'max', 12);
        expect($limits->own($this->branch->id))->toBe(['free' => 5, 'max' => 12])
            ->and($limits->steps($this->branch->id))->toBe([5, 10, 12])
            ->and($limits->effective($this->other->id))->toBe(['free' => 15, 'max' => 30]);
        $save->forget($this->branch->id);
        expect($limits->own($this->branch->id))->toBe(['free' => null, 'max' => null]);
    });

    it('se règle d\'un geste dans la page de la direction', function (): void {
        Livewire::actingAs($this->director)->test(SalesSettings::class)
            ->assertSee('Remises')
            ->assertSee("L'accueil accorde sans code jusqu'à")
            ->call('pickDiscountLimit', 'free', 15)
            ->assertSet('notice', 'Enregistré')
            ->call('pickDiscountLimit', 'max', 10)
            ->assertSet('errorField', 'max')
            ->assertSee("Plus bas que ce que l'accueil accorde sans code (15\u{202F}%) : baissez d'abord la part de l'accueil.")
            ->call('pick', $this->branch->id)
            ->call('pickDiscountLimit', 'free', 0)
            ->assertSee('Comme toutes les salles')
            ->assertSee('Reprendre les réglages de toutes les salles')
            ->call('forget')
            ->assertSet('notice', 'La salle reprend les réglages de toutes les salles.');

        expect(app(DiscountLimits::class)->free($this->branch->id))->toBe(15);
    });
});
