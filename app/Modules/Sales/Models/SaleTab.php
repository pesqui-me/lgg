<?php

declare(strict_types=1);

namespace App\Modules\Sales\Models;

use App\Support\Branches\BelongsToBranch;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * L'ardoise d'un client dans une salle : les produits pris sans payer, chacun dans une vente non
 * payée qui la porte. Ce qui reste dû se calcule à partir de ces ventes (rien n'est stocké) ; une
 * ardoise soldée reste telle quelle, la suivante s'ouvre au prochain produit.
 *
 * @property int $id
 * @property string $public_id
 * @property int $branch_id
 * @property int $person_id
 * @property string $currency
 * @property int|null $created_by
 * @property CarbonImmutable|null $reminded_at
 * @property CarbonImmutable|null $alerted_at
 * @property CarbonImmutable $created_at
 * @property-read Collection<int, Sale> $sales
 * @property-read Collection<int, SaleTabPayment> $payments
 */
final class SaleTab extends Model
{
    use BelongsToBranch;
    use HasUlids;

    public const UPDATED_AT = null;

    protected $table = 'sale_tabs';

    protected $fillable = ['branch_id', 'person_id', 'currency', 'created_by'];

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    /**
     * Les passages, du plus ancien au plus récent.
     *
     * @return HasMany<Sale, $this>
     */
    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class, 'tab_id')->orderBy('created_at')->orderBy('id');
    }

    /**
     * @return HasMany<SaleTabPayment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(SaleTabPayment::class, 'tab_id')->orderBy('id');
    }

    /**
     * Ce qui reste à régler : la somme des restes de ses ventes (articles retirés et règlements
     * déduits). Les ventes doivent être chargées avec leurs paiements et leurs retours.
     */
    public function due(): Money
    {
        return $this->sales->reduce(fn (Money $sum, Sale $sale): Money => $sum->plus($sale->balance()), Money::zero($this->currency));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'reminded_at' => 'immutable_datetime',
            'alerted_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }
}
