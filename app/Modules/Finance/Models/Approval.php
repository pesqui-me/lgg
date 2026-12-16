<?php

declare(strict_types=1);

namespace App\Modules\Finance\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * La réponse à une dépense payée puis à valider, ou à une demande faite avant de payer. Une seule par
 * sujet, jamais modifiée.
 *
 * @property int $id
 * @property string $subject_type
 * @property int $subject_id
 * @property string $decision
 * @property string|null $note
 * @property int|null $decided_by
 * @property CarbonImmutable $created_at
 */
final class Approval extends Model
{
    public const string EXPENSE = 'expense';

    public const string REQUEST = 'request';

    public const string YES = 'yes';

    public const string NO = 'no';

    public const string WITHDRAWN = 'withdrawn';

    public const UPDATED_AT = null;

    protected $table = 'finance_approvals';

    protected $fillable = ['subject_type', 'subject_id', 'decision', 'note', 'decided_by'];

    protected static function booted(): void
    {
        self::updating(fn (): never => throw new LogicException('Une réponse ne se modifie pas.'));
        self::deleting(fn (): never => throw new LogicException('Une réponse ne s\'efface pas.'));
    }

    protected function casts(): array
    {
        return [
            'subject_id' => 'integer',
            'decided_by' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }
}
