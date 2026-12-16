<?php

declare(strict_types=1);

namespace App\Modules\Finance\Models;

use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Un relevé : le solde lu sur le téléphone ou le relevé bancaire, et celui de NOGYM au même moment.
 *
 * @property int $id
 * @property int $account_id
 * @property int $balance_minor
 * @property int $expected_minor
 * @property string $currency
 * @property string|null $settled
 * @property string|null $note
 * @property int|null $created_by
 * @property CarbonImmutable $created_at
 */
final class Statement extends Model
{
    public const UPDATED_AT = null;

    public const string FEE = 'fee';

    public const string ADJUST = 'adjust';

    protected $table = 'finance_statements';

    protected $fillable = ['account_id', 'balance_minor', 'expected_minor', 'currency', 'settled', 'note', 'created_by'];

    public function gap(): Money
    {
        return Money::of($this->balance_minor - $this->expected_minor, $this->currency);
    }

    protected function casts(): array
    {
        return [
            'account_id' => 'integer',
            'balance_minor' => 'integer',
            'expected_minor' => 'integer',
            'created_by' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }
}
