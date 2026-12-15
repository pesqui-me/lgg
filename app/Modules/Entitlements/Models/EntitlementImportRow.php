<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Models;

use App\Modules\Entitlements\Enums\ImportRowOutcome;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Une ligne d'un fichier d'abonnements, telle que lue, et ce qu'elle est devenue.
 *
 * @property int $id
 * @property int $import_id
 * @property int $line
 * @property list<string> $cells
 * @property ImportRowOutcome $outcome
 * @property string|null $action
 * @property string|null $problem
 * @property string|null $detail
 * @property list<string>|null $warnings
 * @property list<int>|null $candidates
 * @property int|null $person_id
 * @property bool $chosen
 * @property int|null $entitlement_id
 * @property Entitlement|null $entitlement
 */
final class EntitlementImportRow extends Model
{
    public const string CREATE = 'create';

    public const string PAUSE = 'pause';

    public $timestamps = false;

    protected $table = 'entitlement_import_rows';

    protected $fillable = ['import_id', 'line', 'cells', 'outcome', 'action', 'problem', 'detail', 'warnings', 'candidates', 'person_id', 'chosen', 'entitlement_id'];

    /**
     * @return BelongsTo<Entitlement, $this>
     */
    public function entitlement(): BelongsTo
    {
        return $this->belongsTo(Entitlement::class)->withoutGlobalScope('branch');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'cells' => 'array',
            'outcome' => ImportRowOutcome::class,
            'warnings' => 'array',
            'candidates' => 'array',
            'chosen' => 'boolean',
        ];
    }
}
