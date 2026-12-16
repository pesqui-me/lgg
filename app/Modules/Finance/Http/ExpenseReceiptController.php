<?php

declare(strict_types=1);

namespace App\Modules\Finance\Http;

use App\Modules\Finance\Models\Expense;
use App\Modules\Finance\Models\ExpenseRequest;
use App\Modules\Finance\Support\ReceiptPhoto;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

/** Sert la photo du justificatif d'une dépense, à qui voit la trésorerie de sa salle. Jamais en public. */
final class ExpenseReceiptController
{
    public function __invoke(string $expense): Response
    {
        abort_unless(Gate::allows('finance.view'), 403);
        // Une dépense, ou une demande faite avant de payer.
        $row = Expense::query()->where('public_id', $expense)->first()
            ?? ExpenseRequest::query()->where('public_id', $expense)->first();
        abort_if($row === null || $row->photo_path === null, 404);
        $disk = Storage::disk(ReceiptPhoto::DISK);
        abort_unless($disk->exists($row->photo_path), 404);

        return response((string) $disk->get($row->photo_path), 200, [
            'Content-Type' => 'image/jpeg',
            'Content-Disposition' => 'inline',
            'Cache-Control' => 'private, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
