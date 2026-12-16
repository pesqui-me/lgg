<?php

declare(strict_types=1);

namespace App\Modules\Finance\Actions;

use App\Modules\Finance\Exceptions\FinanceRefused;
use App\Modules\Finance\Models\Expense;
use App\Modules\Finance\Support\ReceiptPhoto;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Ajoute le justificatif d'une dépense après coup (la facture arrive le lendemain). Un justificatif
 * déjà joint ne se remplace pas : il reste la trace. Qui voit la dépense dans sa salle peut le joindre.
 */
final readonly class AttachExpenseReceipt
{
    public function handle(string $publicId, string $photo): Expense
    {
        $expense = Expense::query()->where('public_id', $publicId)->first();
        if ($expense === null || $expense->fromDrawer()) {
            throw FinanceRefused::because('expense_missing');
        }
        if ($expense->photo_path !== null) {
            throw FinanceRefused::because('receipt_already');
        }
        $jpeg = ReceiptPhoto::jpeg($photo);
        $path = 'finance/receipts/'.$expense->occurred_on->format('Y/m').'/'.Str::random(40).'.jpg';
        Storage::disk(ReceiptPhoto::DISK)->put($path, $jpeg);
        $expense->forceFill(['photo_path' => $path, 'photo_added_at' => CarbonImmutable::now()])->save();

        return $expense;
    }
}
