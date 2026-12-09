<?php

declare(strict_types=1);

use App\Support\Branches\BelongsToBranch;
use App\Support\Branches\BranchContext;
use App\Support\Branches\OutsideCurrentBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

final class BranchScopedDemo extends Model
{
    use BelongsToBranch;

    protected $table = 'branch_scoped_demos';

    protected $guarded = [];
}

beforeEach(function (): void {
    Schema::create('branch_scoped_demos', function (Blueprint $table): void {
        $table->id();
        $table->unsignedBigInteger('branch_id');
        $table->string('label');
        $table->timestamps();
    });

    BranchScopedDemo::query()->insert([
        ['branch_id' => 1, 'label' => 'Calavi'],
        ['branch_id' => 2, 'label' => 'Fidjrossè'],
    ]);
});

it('un gérant ne voit que sa succursale', function (): void {
    app(BranchContext::class)->set(1);

    expect(BranchScopedDemo::query()->pluck('label')->all())->toBe(['Calavi']);
});

it('la vue consolidée voit toutes les succursales, puis rétablit le contexte', function (): void {
    $context = app(BranchContext::class);
    $context->set(1);

    $all = $context->consolidated(fn () => BranchScopedDemo::query()->count());

    expect($all)->toBe(2)
        ->and($context->id())->toBe(1)
        ->and(BranchScopedDemo::query()->count())->toBe(1);
});

it('remplit la succursale courante à la création', function (): void {
    app(BranchContext::class)->set(2);

    expect(BranchScopedDemo::query()->create(['label' => 'Nouveau'])->branch_id)->toBe(2);
});

it('refuse d\'écrire pour une autre succursale', function (): void {
    app(BranchContext::class)->set(1);

    BranchScopedDemo::query()->create(['branch_id' => 2, 'label' => 'Intrus']);
})->throws(OutsideCurrentBranch::class);
