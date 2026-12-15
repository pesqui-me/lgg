<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Actions;

use App\Modules\Inventory\Data\ReceiptInput;
use App\Modules\Inventory\Enums\MovementKind;
use App\Modules\Inventory\Exceptions\StockRefused;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Organization\Contracts\Branches;
use App\Support\Money\Money;
use Illuminate\Support\Str;
use Throwable;

/**
 * Entre une livraison en stock dans une salle (gérant) : la quantité reçue et son coût d'achat
 * à l'unité, qui nourrit le coût moyen et la marge. Rien n'est jamais réécrit : une erreur se
 * corrige à l'inventaire.
 */
final readonly class ReceiveStock
{
    public const int MAX_QUANTITY = 100_000;

    public const int MAX_SUPPLIER = 120;

    public function __construct(private Branches $branches) {}

    public function handle(ReceiptInput $input): StockMovement
    {
        if (! $this->branches->exists($input->branchId)) {
            throw StockRefused::because('branch', 'branch');
        }
        $product = Product::query()->where('public_id', $input->productId)->first();
        if ($product === null) {
            throw StockRefused::because('product_missing', 'product');
        }
        if ($input->quantity < 1 || $input->quantity > self::MAX_QUANTITY) {
            throw StockRefused::because('quantity', 'quantity');
        }
        $cost = $this->cost($input->unitCost, $product->currency);
        $supplier = Str::squish((string) $input->supplier);

        return StockMovement::query()->create([
            'branch_id' => $input->branchId,
            'product_id' => $product->id,
            'kind' => MovementKind::Receipt,
            'quantity' => $input->quantity,
            'unit_cost_minor' => $cost->amountMinor,
            'currency' => $product->currency,
            'supplier' => $supplier === '' ? null : mb_substr($supplier, 0, self::MAX_SUPPLIER),
            'created_by' => $input->by,
        ]);
    }

    private function cost(string $typed, string $currency): Money
    {
        $value = str_replace([' ', "\u{00A0}", "\u{202F}"], '', trim($typed));
        if ($value === '') {
            throw StockRefused::because('cost', 'cost');
        }
        try {
            $money = Money::fromDecimal($value, $currency);
        } catch (Throwable) {
            throw StockRefused::because('cost', 'cost');
        }
        if ($money->isNegative() || $money->amountMinor > SaveProduct::MAX_PRICE) {
            throw StockRefused::because('cost', 'cost');
        }

        return $money;
    }
}
