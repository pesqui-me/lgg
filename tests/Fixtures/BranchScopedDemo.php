<?php

declare(strict_types=1);

namespace Tests\Fixtures;

use App\Support\Branches\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;

/**
 * Modèle de test pour le cloisonnement par succursale (table créée par le test).
 */
final class BranchScopedDemo extends Model
{
    use BelongsToBranch;

    protected $table = 'branch_scoped_demos';

    protected $guarded = [];
}
