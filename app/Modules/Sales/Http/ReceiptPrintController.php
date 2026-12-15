<?php

declare(strict_types=1);

namespace App\Modules\Sales\Http;

use App\Modules\Sales\Actions\RecordReceiptPrint;
use App\Modules\Sales\Models\Sale;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Le navigateur va imprimer le reçu : on le note (original, puis duplicatas). */
final readonly class ReceiptPrintController
{
    public function __invoke(string $sale, RecordReceiptPrint $record): JsonResponse
    {
        abort_unless(Gate::allows('sales.view'), 403);
        $model = Sale::query()->where('public_id', $sale)->firstOrFail();
        $id = auth()->id();
        $print = $record->handle($model, is_int($id) ? $id : null);

        return response()->json(['duplicate' => $print->duplicate]);
    }
}
