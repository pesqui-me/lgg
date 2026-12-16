<?php

declare(strict_types=1);

namespace App\Modules\Sales\Models;

use App\Modules\Sales\Enums\EmecefMode;
use App\Modules\Sales\Enums\EmecefTaxGroup;
use App\Support\Branches\BelongsToBranch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Le compte e-MECeF d'une salle : l'IFU de l'entreprise, le jeton donné par la DGI (chiffré), le
 * serveur (essai ou production) et le groupe de taxe des ventes. Coupé tant que la direction ne
 * l'allume pas.
 *
 * @property int $id
 * @property int $branch_id
 * @property bool $enabled
 * @property EmecefMode $mode
 * @property string $ifu
 * @property string $token
 * @property EmecefTaxGroup $tax_group
 * @property string|null $nim
 * @property CarbonImmutable|null $checked_at
 * @property int|null $updated_by
 */
final class EmecefAccount extends Model
{
    use BelongsToBranch;

    protected $table = 'emecef_accounts';

    protected $fillable = ['branch_id', 'enabled', 'mode', 'ifu', 'token', 'tax_group', 'nim', 'checked_at', 'updated_by'];

    protected $hidden = ['token'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'branch_id' => 'integer',
            'enabled' => 'boolean',
            'mode' => EmecefMode::class,
            'token' => 'encrypted',
            'tax_group' => EmecefTaxGroup::class,
            'checked_at' => 'immutable_datetime',
            'updated_by' => 'integer',
        ];
    }
}
