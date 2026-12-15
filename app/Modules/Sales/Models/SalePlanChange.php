<?php

declare(strict_types=1);

namespace App\Modules\Sales\Models;

use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Changement de formule : l'avoir d'une vente, pris sur l'abonnement qu'elle remplace.
 *
 * @property int $id
 * @property int $sale_id
 * @property int|null $entitlement_id
 * @property string $offer_name
 * @property int $paid_minor
 * @property int $paid_days
 * @property int $credit_days
 * @property int $credit_minor
 * @property int|null $approved_by
 * @property CarbonImmutable $created_at
 * @property-read Sale $sale
 */
final class SalePlanChange extends Model
{
    protected $table = 'sale_plan_changes';

    protected $fillable = ['sale_id', 'entitlement_id', 'offer_name', 'paid_minor', 'paid_days', 'credit_days', 'credit_minor', 'approved_by'];

    /**
     * @return BelongsTo<Sale, $this>
     */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function credit(string $currency): Money
    {
        return Money::of($this->credit_minor, $currency);
    }

    public function paid(string $currency): Money
    {
        return Money::of($this->paid_minor, $currency);
    }

    /** L'avoir pour ces jours : prix payé ÷ jours achetés × jours rendus, arrondi vers le bas. */
    public static function creditFor(int $paidMinor, int $paidDays, int $creditDays): int
    {
        return $paidDays > 0 ? intdiv($paidMinor * $creditDays, $paidDays) : 0;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'paid_minor' => 'integer',
            'paid_days' => 'integer',
            'credit_days' => 'integer',
            'credit_minor' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
