<?php

declare(strict_types=1);

namespace App\Modules\Sales\Models;

use App\Modules\Sales\Enums\EmecefMode;
use App\Modules\Sales\Enums\NormalizationStatus;
use App\Support\Branches\BelongsToBranch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Un passage d'une facture par l'e-MECeF, en ajout seul : ce que la DGI a rendu (code, QR code,
 * compteurs, NIM) ou l'erreur. Le dernier passage d'une facture dit où elle en est.
 *
 * @property int $id
 * @property int $invoice_id
 * @property int $branch_id
 * @property NormalizationStatus $status
 * @property EmecefMode $mode
 * @property string|null $uid
 * @property string|null $code
 * @property string|null $qr_code
 * @property string|null $counters
 * @property string|null $nim
 * @property string|null $certified_at
 * @property int|null $total_minor
 * @property string|null $error_code
 * @property string|null $error_text
 * @property CarbonImmutable $created_at
 */
final class InvoiceNormalization extends Model
{
    use BelongsToBranch;

    public const UPDATED_AT = null;

    protected $table = 'sale_invoice_normalizations';

    protected $fillable = ['invoice_id', 'branch_id', 'status', 'mode', 'uid', 'code', 'qr_code', 'counters', 'nim', 'certified_at', 'total_minor', 'error_code', 'error_text'];

    protected static function booted(): void
    {
        self::updating(fn (): never => throw new LogicException('Un passage par l\'e-MECeF ne change plus : on en ajoute un autre.'));
        self::deleting(fn (): never => throw new LogicException('Un passage par l\'e-MECeF ne change plus : on en ajoute un autre.'));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'invoice_id' => 'integer',
            'branch_id' => 'integer',
            'status' => NormalizationStatus::class,
            'mode' => EmecefMode::class,
            'total_minor' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }
}
