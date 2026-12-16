<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Models;

use App\Modules\Inventory\Enums\ProductCategory;
use App\Support\I18n\TranslatableCast;
use App\Support\I18n\TranslatableText;
use App\Support\Money\Money;
use App\Support\Money\MoneyCast;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Un produit vendu au comptoir (eau, barre, shaker…). Le catalogue est celui de l'organisation,
 * tenu par la direction ; le stock, lui, est propre à chaque salle (StockMovement).
 *
 * @property int $id
 * @property string $public_id
 * @property string $code
 * @property string|null $barcode
 * @property TranslatableText $name
 * @property ProductCategory $category
 * @property int $price_minor
 * @property string $currency
 * @property Money $price
 * @property int $low_stock_threshold
 * @property string|null $photo_path
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property CarbonImmutable|null $deleted_at
 */
final class Product extends Model
{
    use HasUlids;
    use SoftDeletes;

    protected $table = 'products';

    protected $fillable = ['code', 'barcode', 'name', 'category', 'price_minor', 'currency', 'low_stock_threshold', 'photo_path'];

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    /** L'adresse de la photo pour l'équipe ; elle change avec la photo (pas de cache périmé). */
    public function photoUrl(): ?string
    {
        return $this->photo_path !== null
            ? route('inventory.photo', ['product' => $this->public_id, 'v' => substr(md5($this->photo_path), 0, 8)])
            : null;
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    protected function casts(): array
    {
        return [
            'name' => TranslatableCast::class,
            'category' => ProductCategory::class,
            'price_minor' => 'integer',
            'price' => MoneyCast::class.':price_minor,currency',
            'low_stock_threshold' => 'integer',
            'deleted_at' => 'immutable_datetime',
        ];
    }
}
