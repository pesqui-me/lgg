<?php

declare(strict_types=1);

use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Data\NewBranch;
use App\Modules\Sales\Actions\SaveQuoteRule;
use App\Modules\Sales\Actions\SwitchCashAlert;
use App\Modules\Sales\Exceptions\SaleRefused;
use App\Modules\Sales\Livewire\SalesSettings;
use App\Modules\Sales\Queries\AlertGrid;
use App\Modules\Sales\Queries\QuoteRules;
use App\Support\Branches\BranchContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->withoutVite();
    Mail::fake();
    useLicence(['max_branches' => 2]);
    CarbonImmutable::setTestNow('2026-12-16 08:00:00');
    $this->branch = app(CreateBranch::class)->handle(new NewBranch('CAL', 'Club Démo Calavi', 'Africa/Porto-Novo'));
    $this->other = app(CreateBranch::class)->handle(new NewBranch('FID', 'Club Démo Fidjrossè', 'Africa/Porto-Novo'));
    $this->manager = app(InviteStaff::class)->handle(new NewStaff('Rachid Démo', 'gerant@example.test', Role::Manager, $this->branch->id));
    $this->director = app(InviteStaff::class)->handle(new NewStaff('Direction Démo', 'direction@example.test', Role::Director));
    app(BranchContext::class)->set($this->branch->id);
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

/**
 * Une ligne de la carte, pour les salles données.
 *
 * @param  list<int>  $branchIds
 * @return array<string, string>
 */
function alertRow(string $row, array $branchIds): array
{
    return collect(app(AlertGrid::class)->for($branchIds))->flatten(1)->firstWhere('row', $row)['state'];
}

describe('qui est prévenu des événements de caisse', function (): void {
    it('montre les 13 événements, par groupe, avec les rôles prévenus par défaut', function (): void {
        $grid = app(AlertGrid::class)->for([$this->branch->id]);

        expect(array_keys($grid))->toBe(['drawer', 'sales', 'tab', 'stock'])
            ->and(AlertGrid::rows())->toHaveCount(13)
            ->and(alertRow('cash_gap', [$this->branch->id]))->toBe(['reception' => 'off', 'manager' => 'on', 'director' => 'off'])
            ->and(alertRow('cash_gap_large', [$this->branch->id]))->toBe(['reception' => 'off', 'manager' => 'off', 'director' => 'on'])
            ->and(alertRow('sale_refunded', [$this->branch->id]))->toBe(['reception' => 'off', 'manager' => 'on', 'director' => 'on'])
            ->and(alertRow('cash_out_large', [$this->branch->id]))->toBe(['reception' => 'off', 'manager' => 'off', 'director' => 'on'])
            ->and(alertRow('tab_reminded', [$this->branch->id]))->toBe(['reception' => 'off', 'manager' => 'on', 'director' => 'off'])
            ->and(alertRow('stock_low', [$this->branch->id]))->toBe(['reception' => 'off', 'manager' => 'on', 'director' => 'off']);
    });

    it('allume ou coupe un rôle dans une salle, sans toucher à l\'autre', function (): void {
        $switch = app(SwitchCashAlert::class);
        $switch->handle([$this->branch->id], 'cash_left_open', 'reception', true, $this->director->id);

        expect(alertRow('cash_left_open', [$this->branch->id]))->toBe(['reception' => 'on', 'manager' => 'on', 'director' => 'off'])
            ->and(alertRow('cash_left_open', [$this->other->id]))->toBe(['reception' => 'off', 'manager' => 'on', 'director' => 'off'])
            // Les deux salles ensemble : à moitié.
            ->and(alertRow('cash_left_open', [$this->branch->id, $this->other->id])['reception'])->toBe('mixed');

        // Plus personne : la règle se coupe ; un rôle la rallume.
        $switch->handle([$this->branch->id], 'cash_left_open', 'reception', false, $this->director->id);
        $switch->handle([$this->branch->id], 'cash_left_open', 'manager', false, $this->director->id);
        expect(alertRow('cash_left_open', [$this->branch->id]))->toBe(['reception' => 'off', 'manager' => 'off', 'director' => 'off']);
        $switch->handle([$this->branch->id], 'cash_left_open', 'director', true, $this->director->id);
        expect(alertRow('cash_left_open', [$this->branch->id]))->toBe(['reception' => 'off', 'manager' => 'off', 'director' => 'on']);

        expect(fn () => $switch->handle([$this->branch->id], 'nothing', 'manager', true))->toThrow(SaleRefused::class)
            ->and(fn () => $switch->handle([$this->branch->id], 'cash_gap', 'coach', true))->toThrow(SaleRefused::class);
    });

    it('se règle d\'un clic dans Réglages › Caisse, pour une salle ou pour toutes', function (): void {
        $page = Livewire::actingAs($this->director)->test(SalesSettings::class)
            ->assertSee('Qui est prévenu')
            ->assertSee('13 événements de caisse')
            ->assertSee('Grosse sortie de caisse')
            ->call('pick', $this->branch->id)
            ->call('alert', 'discount_granted', 'manager')
            ->assertSet('notice', 'Gérant sera prévenu : Remise avec le code du gérant.');
        expect(alertRow('discount_granted', [$this->branch->id])['manager'])->toBe('on')
            ->and(alertRow('discount_granted', [$this->other->id])['manager'])->toBe('off');

        // Toutes les salles : la case mixte s'allume partout, puis se coupe partout.
        $page->call('pick', null)
            ->call('alert', 'discount_granted', 'manager');
        expect(alertRow('discount_granted', [$this->branch->id, $this->other->id])['manager'])->toBe('on');
        $page->call('alert', 'discount_granted', 'manager')
            ->assertSet('notice', 'Gérant ne sera plus prévenu : Remise avec le code du gérant.');
        expect(alertRow('discount_granted', [$this->branch->id, $this->other->id])['manager'])->toBe('off');

        $page->call('alert', 'nothing', 'manager')->assertNotFound();
    });
});

describe('les règles du pro-forma', function (): void {
    it('vaut 30 jours à prix garantis par défaut, et se règle par salle', function (): void {
        $rules = app(QuoteRules::class);
        $save = app(SaveQuoteRule::class);
        expect($rules->effective($this->branch->id))->toBe(['days' => 30, 'hold' => true]);

        $save->handle(null, 'days', 15, $this->director->id);
        $save->handle($this->branch->id, 'hold', false, $this->director->id);
        expect($rules->effective($this->branch->id))->toBe(['days' => 15, 'hold' => false])
            ->and($rules->effective($this->other->id))->toBe(['days' => 15, 'hold' => true])
            ->and($rules->own($this->branch->id))->toBe(['days' => null, 'hold' => false]);

        expect(fn () => $save->handle(null, 'days', 0))->toThrow(SaleRefused::class, 'de 1 à 180 jours')
            ->and(fn () => $save->handle(null, 'days', 181))->toThrow(SaleRefused::class);

        $save->forget($this->branch->id, $this->director->id);
        expect($rules->holdsPrices($this->branch->id))->toBeTrue();
    });

    it('se règle dans Réglages › Caisse', function (): void {
        Livewire::actingAs($this->director)->test(SalesSettings::class)
            ->assertSee('Garantir les prix du pro-forma')
            ->assertSee('Pendant 30 jours, la vente se fait aux prix du pro-forma')
            ->call('pickQuoteDays', 60)
            ->call('switchQuoteHold')
            ->assertSee('La vente se fait toujours aux prix du jour');
        expect(app(QuoteRules::class)->effective($this->branch->id))->toBe(['days' => 60, 'hold' => false]);
    });
});
