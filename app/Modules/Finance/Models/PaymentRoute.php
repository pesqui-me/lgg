<?php

declare(strict_types=1);

namespace App\Modules\Finance\Models;

use App\Modules\Finance\Enums\RoutedMethod;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Où arrive un moyen de paiement de la caisse : pour une salle, ou pour toutes (branch_id null).
 *
 * @property int $id
 * @property int|null $branch_id
 * @property RoutedMethod $method
 * @property int $account_id
 * @property int|null $updated_by
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read Account $account
 */
final class PaymentRoute extends Model
{
    protected $table = 'finance_payment_routes';

    protected $fillable = ['branch_id', 'method', 'account_id', 'updated_by'];

    /**
     * @return BelongsTo<Account, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    protected function casts(): array
    {
        return [
            'branch_id' => 'integer',
            'method' => RoutedMethod::class,
            'account_id' => 'integer',
            'updated_by' => 'integer',
        ];
    }
}
