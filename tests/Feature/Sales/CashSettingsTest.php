<?php

declare(strict_types=1);

use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Data\NewBranch;
use App\Modules\Sales\Actions\ChangeOutCategories;
use App\Modules\Sales\Actions\CloseCashSession;
use App\Modules\Sales\Actions\RecordCashOut;
use App\Modules\Sales\Actions\RemindOpenCashSessions;
use App\Modules\Sales\Actions\SaveCashRule;
use App\Modules\Sales\Data\CashCount;
use App\Modules\Sales\Data\CashOutInput;
use App\Modules\Sales\Data\OutCategory;
use App\Modules\Sales\Enums\CashOutCategory;
use App\Modules\Sales\Exceptions\SaleRefused;
use App\Modules\Sales\Livewire\CashDrawerPage;
use App\Modules\Sales\Livewire\SalesSettings;
use App\Modules\Sales\Models\CashOut;
use App\Modules\Sales\Queries\CashRules;
use App\Modules\Sales\Queries\OutCategories;
use App\Support\Branches\BranchContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->withoutVite();
    Mail::fake();
    Storage::fake('local');
    useLicence(['max_branches' => 2]);
    // Mardi 15 décembre, 9 h 42 à Calavi.
    CarbonImmutable::setTestNow('2026-12-15 08:42:00');
    $this->branch = app(CreateBranch::class)->handle(new NewBranch('CAL', 'Club Démo Calavi', 'Africa/Porto-Novo'));
    $this->other = app(CreateBranch::class)->handle(new NewBranch('FID', 'Club Démo Fidjrossè', 'Africa/Porto-Novo'));
    $this->manager = app(InviteStaff::class)->handle(new NewStaff('Rachid Démo', 'gerant@example.test', Role::Manager, $this->branch->id));
    $this->reception = app(InviteStaff::class)->handle(new NewStaff('Aïcha Démo', 'accueil@example.test', Role::Reception, $this->branch->id));
    $this->director = app(InviteStaff::class)->handle(new NewStaff('Direction Démo', 'direction@example.test', Role::Director));
    app(BranchContext::class)->set($this->branch->id);
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

/** @param  list<OutCategory>  $list
 * @return list<string> */
function outKeys(array $list): array
{
    return array_map(fn (OutCategory $c): string => $c->key, $list);
}

describe('les règles de la journée de caisse', function (): void {
    it('se règlent pour toutes les salles, puis une salle peut faire autrement', function (): void {
        $rules = app(CashRules::class);
        $save = app(SaveCashRule::class);
        expect($rules->effective($this->branch->id))->toBe(['out' => 5000, 'gap' => 500, 'direction' => 5000, 'hour' => 23])
            ->and($rules->own(null))->toBe(['out' => null, 'gap' => null, 'direction' => null, 'hour' => null]);

        $save->handle(null, 'out', 10000, $this->director->id);
        $save->handle(null, 'gap', 1000, $this->director->id);
        $save->handle($this->branch->id, 'hour', 22, $this->director->id);
        $save->handle($this->branch->id, 'gap', 0, $this->director->id);
        expect($rules->effective($this->branch->id))->toBe(['out' => 10000, 'gap' => 0, 'direction' => 5000, 'hour' => 22])
            ->and($rules->effective($this->other->id))->toBe(['out' => 10000, 'gap' => 1000, 'direction' => 5000, 'hour' => 23])
            ->and($rules->own($this->branch->id))->toBe(['out' => null, 'gap' => 0, 'direction' => null, 'hour' => 22])
            ->and($rules->inherited($this->branch->id))->toBe(['out' => 10000, 'gap' => 1000, 'direction' => 5000, 'hour' => 23]);

        $save->handle($this->branch->id, 'hour', null, $this->director->id);
        expect($rules->remindHour($this->branch->id))->toBe(23);

        $save->forget($this->branch->id, $this->director->id);
        expect($rules->own($this->branch->id))->toBe(['out' => null, 'gap' => null, 'direction' => null, 'hour' => null]);
    });

    it('refuse une valeur hors limites et une direction prévenue en dessous de l\'écart toléré', function (): void {
        $save = app(SaveCashRule::class);

        expect(fn () => $save->handle(null, 'hour', 11))->toThrow(SaleRefused::class, __('sales::sales.errors.cash_rule_invalid'))
            ->and(fn () => $save->handle(null, 'hour', 25))->toThrow(SaleRefused::class)
            ->and(fn () => $save->handle(null, 'out', -1))->toThrow(SaleRefused::class)
            ->and(fn () => $save->handle(null, 'gap', 10000))->toThrow(SaleRefused::class, "L'écart toléré ne peut pas dépasser celui qui prévient la direction.")
            ->and(fn () => $save->handle(null, 'direction', 200))->toThrow(SaleRefused::class, "La direction est prévenue au-delà de l'écart toléré, pas en dessous.");

        // Une salle qui tolère 2 000 F ne peut pas revenir à une direction à 1 000 F, même par « Comme toutes les salles ».
        $save->handle(null, 'direction', 1000);
        $save->handle($this->branch->id, 'direction', 2000);
        $save->handle($this->branch->id, 'gap', 2000);
        expect(fn () => $save->handle($this->branch->id, 'direction', null))->toThrow(SaleRefused::class)
            ->and(app(CashRules::class)->effective($this->branch->id))->toMatchArray(['gap' => 2000, 'direction' => 2000]);
    });

    it('s\'appliquent à la salle : code du gérant, explication de l\'écart, heure du rappel', function (): void {
        $save = app(SaveCashRule::class);
        $save->handle($this->branch->id, 'out', 2000);
        $save->handle($this->branch->id, 'gap', 0);
        $save->handle($this->branch->id, 'hour', 22);

        $here = openDrawer($this->reception->id, $this->branch->id, 10000);
        expect(fn () => app(RecordCashOut::class)->handle($here, new CashOutInput(3000, CashOutCategory::Transport, 'Taxi-moto'), $this->reception->id))
            ->toThrow(SaleRefused::class, __('sales::sales.errors.drawer_out_code'));
        expect(fn () => app(CloseCashSession::class)->handle($here, new CashCount(countedMinor: 9900, coins: null, leftMinor: 0), $this->reception->id))
            ->toThrow(SaleRefused::class, __('sales::sales.errors.drawer_gap_reason'));

        // L'autre salle garde les valeurs de toutes les salles.
        app(BranchContext::class)->set($this->other->id);
        $there = openDrawer($this->manager->id, $this->other->id, 10000);
        $out = app(RecordCashOut::class)->handle($there, new CashOutInput(3000, CashOutCategory::Transport, 'Taxi-moto'), $this->manager->id);
        expect($out->amount_minor)->toBe(3000);

        // 22 h 05 à Calavi : la caisse de Calavi est rappelée, pas celle de Fidjrossè (23 h).
        expect(app(RemindOpenCashSessions::class)->handle(CarbonImmutable::parse('2026-12-15 21:05:00')))->toBe(1);
    });
});

describe('les catégories de sortie', function (): void {
    it('se retirent, s\'ajoutent avant « Autre » et se remettent', function (): void {
        $categories = app(OutCategories::class);
        $change = app(ChangeOutCategories::class);
        expect(outKeys($categories->forBranch($this->branch->id)))->toBe(['transport', 'upkeep', 'supplies', 'small_purchase', 'staff_advance', 'other']);

        $change->remove(null, 'staff_advance', $this->director->id);
        $fuel = $change->add(null, '  Carburant   du groupe ', 'fr', $this->director->id);
        expect($fuel->isCustom())->toBeTrue()
            ->and($fuel->label('fr'))->toBe('Carburant du groupe')
            ->and($fuel->label('en'))->toBe('Carburant du groupe')
            ->and(outKeys($categories->forBranch($this->branch->id)))->toBe(['transport', 'upkeep', 'supplies', 'small_purchase', $fuel->key, 'other'])
            ->and(OutCategories::removed($categories->effective(null)))->toBe([CashOutCategory::StaffAdvance]);

        // Taper le nom d'une catégorie de NOGYM retirée la remet.
        $back = $change->add(null, 'avance au personnel', 'fr');
        expect($back->builtIn)->toBe(CashOutCategory::StaffAdvance)
            ->and(outKeys($categories->effective(null))[5])->toBe('staff_advance');

        expect(fn () => $change->add(null, 'CARBURANT DU GROUPE', 'fr'))->toThrow(SaleRefused::class, '« Carburant du groupe » est déjà dans la liste.')
            ->and(fn () => $change->add(null, 'Transport', 'fr'))->toThrow(SaleRefused::class)
            ->and(fn () => $change->add(null, 'x', 'fr'))->toThrow(SaleRefused::class, 'Donnez un nom de 2 à 40 caractères.')
            ->and(fn () => $change->remove(null, 'other'))->toThrow(SaleRefused::class, '« Autre » reste toujours proposée.');
    });

    it('ne dépassent pas douze et une liste revenue à l\'identique suit à nouveau toutes les salles', function (): void {
        $categories = app(OutCategories::class);
        $change = app(ChangeOutCategories::class);
        foreach (['Eau', 'Glace', 'Gaz', 'Ampoules', 'Clés', 'Photocopies'] as $name) {
            $change->add(null, $name, 'fr');
        }
        expect($categories->effective(null))->toHaveCount(12)
            ->and(fn () => $change->add(null, 'Piles', 'fr'))->toThrow(SaleRefused::class, 'Pas plus de 12 catégories : retirez-en une d\'abord.');

        // Une salle part de la liste de toutes les salles ; la retirer puis la remettre la refait suivre.
        $change->remove($this->branch->id, 'transport');
        expect($categories->own($this->branch->id))->toHaveCount(11)
            ->and($categories->forBranch($this->other->id))->toHaveCount(12);
        $change->restore($this->branch->id, CashOutCategory::Transport);
        expect($categories->own($this->branch->id))->not->toBeNull();
        $change->forget($this->branch->id);
        expect($categories->own($this->branch->id))->toBeNull();

        // Toutes les salles revenues à la liste de NOGYM : plus rien n'est gardé.
        foreach ($categories->effective(null) as $category) {
            if ($category->isCustom()) {
                $change->remove(null, $category->key);
            }
        }
        expect($categories->own(null))->toBeNull();
    });

    it('enregistre une liste donnée seulement avec « Autre » en dernier et sans doublon', function (): void {
        $change = app(ChangeOutCategories::class);
        $transport = OutCategory::builtIn(CashOutCategory::Transport);
        $other = OutCategory::builtIn(CashOutCategory::Other);

        expect(fn () => $change->handle(null, [$other, $transport]))->toThrow(SaleRefused::class, '« Autre » reste toujours proposée.')
            ->and(fn () => $change->handle(null, [$transport, $transport, $other]))->toThrow(SaleRefused::class)
            ->and(fn () => $change->handle(null, [...array_fill(0, 12, $transport), $other]))->toThrow(SaleRefused::class, 'Pas plus de 12 catégories : retirez-en une d\'abord.');

        $change->handle($this->branch->id, [$transport, $other], $this->director->id);
        expect(outKeys(app(OutCategories::class)->forBranch($this->branch->id)))->toBe(['transport', 'other']);
    });

    it('lit un réglage abîmé comme la liste de NOGYM et remet « Autre » en dernier', function (): void {
        expect(outKeys(OutCategories::parse('pas du json')))->toBe(outKeys(OutCategories::defaults()))
            ->and(outKeys(OutCategories::parse('[{"key":"other"},{"key":"upkeep"},{"key":"upkeep"},{"key":"cbad"},{"key":"cabcdef12","name":{"fr":"Eau"}}]')))
            ->toBe(['upkeep', 'cabcdef12', 'other']);
    });

    it('sont proposées à l\'accueil et une sortie garde le nom de sa catégorie', function (): void {
        $fuel = app(ChangeOutCategories::class)->add(null, 'Carburant du groupe', 'fr');
        app(ChangeOutCategories::class)->remove($this->branch->id, 'transport');
        $session = openDrawer($this->reception->id, $this->branch->id, 10000);

        Livewire::actingAs($this->reception)->test(CashDrawerPage::class)
            ->call('openOut')
            ->assertSet('outCategory', 'upkeep')
            ->assertSee('Carburant du groupe')
            ->assertDontSee('Transport')
            ->call('pickCategory', 'transport')
            ->assertSet('outCategory', 'upkeep')
            ->call('pickCategory', $fuel->key)
            ->set('outAmount', '2 500')
            ->set('outReason', 'Bidon de 5 litres')
            ->call('saveOut')
            ->assertHasNoErrors()
            ->assertSee('Carburant du groupe');

        $out = CashOut::query()->where('cash_session_id', $session->id)->firstOrFail();
        expect($out->category)->toBe(CashOutCategory::Other)
            ->and($out->categoryLabel('fr'))->toBe('Carburant du groupe')
            ->and($out->categoryIcon())->toBe('tag');

        // La catégorie retirée ensuite : la sortie garde son nom.
        app(ChangeOutCategories::class)->remove(null, $fuel->key);
        Livewire::actingAs($this->reception)->test(CashDrawerPage::class)->assertSee('Carburant du groupe');
    });
});

describe('l\'écran Réglages › Caisse', function (): void {
    it('règle la journée de caisse d\'un geste pour la direction', function (): void {
        Livewire::actingAs($this->director)->test(SalesSettings::class)
            ->assertSee('Journée de caisse')
            ->assertSee('Sortie de caisse : code du gérant au-delà de')
            ->assertSee('Billets et pièces proposés au comptage : franc CFA (BCEAO).')
            ->call('pickCashRule', 'out', 10000)
            ->assertSet('notice', 'Enregistré')
            ->call('pickCashRule', 'direction', 2000)
            ->call('pickCashRule', 'gap', 5000)
            ->assertSet('errorField', 'cash_gap')
            ->assertSee("L'écart toléré ne peut pas dépasser celui qui prévient la direction.")
            ->call('pickCashRule', 'hour', 24)
            ->assertSee('minuit')
            ->call('pick', $this->branch->id)
            ->call('pickCashRule', 'hour', 22)
            ->assertSee('Comme toutes les salles')
            ->assertSee('Reprendre les réglages de toutes les salles')
            ->call('inheritCashRule', 'hour')
            ->assertSet('notice', 'Enregistré');

        expect(app(CashRules::class)->effective($this->branch->id))->toBe(['out' => 10000, 'gap' => 500, 'direction' => 2000, 'hour' => 24])
            ->and(app(CashRules::class)->own($this->branch->id)['hour'])->toBeNull();
    });

    it('ajoute, retire et remet une catégorie de sortie', function (): void {
        Livewire::actingAs($this->director)->test(SalesSettings::class)
            ->assertSee('Catégories de sortie')
            ->assertSee('Avance au personnel')
            ->call('removeCategory', 'staff_advance')
            ->assertSee('Remettre :')
            ->call('openCategory')
            ->assertSet('addingCategory', true)
            ->set('newCategory', 'Glace')
            ->call('addCategory')
            ->assertSet('addingCategory', false)
            ->assertSee('Glace')
            ->call('openCategory')
            ->set('newCategory', 'glace')
            ->call('addCategory')
            ->assertSet('errorField', 'category')
            ->assertSee('« Glace » est déjà dans la liste.')
            ->call('closeCategory')
            ->call('restoreCategory', 'staff_advance')
            ->assertDontSee('Remettre :')
            ->call('removeCategory', 'other')
            ->assertSee('« Autre » reste toujours proposée.')
            ->call('pick', $this->branch->id)
            ->call('removeCategory', 'transport')
            ->assertSee('Reprendre les réglages de toutes les salles')
            ->call('forget');

        expect(outKeys(app(OutCategories::class)->forBranch($this->branch->id)))->toContain('transport', 'staff_advance')
            ->and(collect(app(OutCategories::class)->forBranch($this->branch->id))->map(fn (OutCategory $c): string => $c->label('fr'))->all())->toContain('Glace');
    });

    it('reste fermé à l\'accueil et au gérant', function (): void {
        Livewire::actingAs($this->reception)->test(SalesSettings::class)->assertForbidden();
        Livewire::actingAs($this->manager)->test(SalesSettings::class)->assertForbidden();
    });
});
