<?php

declare(strict_types=1);

use App\Modules\Licensing\Licence;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Data\NewBranch;
use App\Modules\Organization\Events\BranchCreated;
use App\Modules\Organization\Exceptions\CannotCreateBranch;
use App\Modules\Organization\Models\Branch;
use Illuminate\Support\Facades\Event;

beforeEach(fn () => useLicence(['max_branches' => 2]));

function newBranch(string $code = 'cal', string $timezone = 'Africa/Porto-Novo'): NewBranch
{
    return new NewBranch(code: $code, name: 'Club Démo '.$code, timezone: $timezone, city: 'Ville Démo');
}

it('crée une succursale et annonce sa création', function (): void {
    Event::fake([BranchCreated::class]);

    $branch = app(CreateBranch::class)->handle(newBranch(' cal '), createdBy: 7);

    expect($branch->code)->toBe('CAL')
        ->and($branch->public_id)->toHaveLength(26)
        ->and(Branch::query()->count())->toBe(1);

    Event::assertDispatched(
        BranchCreated::class,
        fn (BranchCreated $e): bool => $e->branchId === $branch->id && $e->code === 'CAL' && $e->createdBy === 7,
    );
});

it('refuse un code déjà pris, même par une succursale archivée', function (): void {
    app(CreateBranch::class)->handle(newBranch('CAL'))->delete();

    app(CreateBranch::class)->handle(newBranch('cal'));
})->throws(CannotCreateBranch::class);

it('refuse un fuseau horaire inconnu', function (): void {
    app(CreateBranch::class)->handle(newBranch(timezone: 'Afrique/Calavi'));
})->throws(CannotCreateBranch::class);

it('respecte le nombre de succursales de la licence', function (): void {
    app(CreateBranch::class)->handle(newBranch('A'));
    app(CreateBranch::class)->handle(newBranch('B'));

    expect(fn () => app(CreateBranch::class)->handle(newBranch('C')))
        ->toThrow(CannotCreateBranch::class);

    expect(Branch::query()->count())->toBe(2);
});

it('n\'autorise qu\'une succursale sans licence valide', function (): void {
    app()->forgetInstance(Licence::class);
    config(['licensing.key' => null]);

    app(CreateBranch::class)->handle(newBranch('A'));

    expect(fn () => app(CreateBranch::class)->handle(newBranch('B')))
        ->toThrow(CannotCreateBranch::class);
});
