<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Actions;

use App\Modules\Inventory\Data\ProductInput;
use App\Modules\Inventory\Exceptions\StockRefused;
use App\Modules\Inventory\Models\Product;
use App\Modules\Organization\Contracts\Settings;
use App\Support\Money\Money;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Crée ou modifie un produit du catalogue (direction). Le code PRD-0001 est généré à la création
 * et ne change plus ; le code-barres est facultatif mais unique ; le nom est saisi dans la langue
 * principale, les autres langues gardées.
 */
final readonly class SaveProduct
{
    public const int MAX_NAME = 80;

    /** 10 millions : au-delà, c'est une erreur de frappe. */
    public const int MAX_PRICE = 10_000_000;

    public const int MAX_THRESHOLD = 9999;

    public function __construct(private Settings $settings) {}

    public function handle(ProductInput $input, ?Product $product = null): Product
    {
        $name = Str::squish($input->name);
        if ($name === '' || mb_strlen($name) > self::MAX_NAME) {
            throw StockRefused::because('name_required', 'name');
        }
        $currency = $product !== null ? $product->currency : (string) $this->settings->get('organization.currency');
        $price = $this->price($input->price, $currency);
        if ($input->threshold < 0 || $input->threshold > self::MAX_THRESHOLD) {
            throw StockRefused::because('threshold', 'threshold');
        }
        $barcode = $this->barcode($input->barcode, $product);
        $this->ensureNameFree($name, $product);

        $locale = (string) config('app.locale');
        $attributes = [
            'name' => [$locale => $name] + ($product !== null ? $product->name->values : []),
            'category' => $input->category,
            'price_minor' => $price->amountMinor,
            'currency' => $currency,
            'low_stock_threshold' => $input->threshold,
            'barcode' => $barcode,
        ];

        if ($product !== null) {
            $product->fill($attributes)->save();

            return $product;
        }

        // Deux créations en même temps peuvent viser le même code : on réessaie avec le suivant.
        for ($attempt = 1; ; $attempt++) {
            try {
                return DB::transaction(fn (): Product => Product::query()->create(['code' => $this->nextCode()] + $attributes));
            } catch (UniqueConstraintViolationException $e) {
                if ($attempt >= 3) {
                    throw $e;
                }
            }
        }
    }

    /** PRD-0001, PRD-0002… y compris les produits archivés : un code ne sert qu'une fois. */
    private function nextCode(): string
    {
        $max = 0;
        foreach (Product::withTrashed()->where('code', 'like', 'PRD-%')->pluck('code') as $code) {
            $number = (int) substr((string) $code, 4);
            $max = max($max, $number);
        }

        return 'PRD-'.str_pad((string) ($max + 1), 4, '0', STR_PAD_LEFT);
    }

    private function price(string $typed, string $currency): Money
    {
        $value = str_replace([' ', "\u{00A0}", "\u{202F}"], '', trim($typed));
        try {
            $money = Money::fromDecimal($value, $currency);
        } catch (Throwable) {
            throw StockRefused::because('price', 'price');
        }
        if (! $money->isPositive() || $money->amountMinor > self::MAX_PRICE) {
            throw StockRefused::because('price', 'price');
        }

        return $money;
    }

    private function barcode(?string $typed, ?Product $product): ?string
    {
        $code = preg_replace('/\s+/u', '', (string) $typed) ?? '';
        if ($code === '') {
            return null;
        }
        if (preg_match('/^[A-Za-z0-9\-.]{4,64}$/', $code) !== 1) {
            throw StockRefused::because('barcode', 'barcode');
        }
        $other = Product::withTrashed()
            ->where('barcode', $code)
            ->when($product !== null, fn ($q) => $q->whereKeyNot($product?->id))
            ->first();
        if ($other !== null) {
            throw StockRefused::because('barcode_taken', 'barcode', ['name' => $other->name->in()]);
        }

        return $code;
    }

    private function ensureNameFree(string $name, ?Product $product): void
    {
        $wanted = mb_strtolower($name);
        foreach (Product::query()->when($product !== null, fn ($q) => $q->whereKeyNot($product?->id))->get(['id', 'name']) as $other) {
            if (mb_strtolower(Str::squish($other->name->in())) === $wanted) {
                throw StockRefused::because('name_taken', 'name', ['name' => $name]);
            }
        }
    }
}
