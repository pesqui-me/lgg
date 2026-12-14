<?php

declare(strict_types=1);

namespace App\Modules\Clients\Models;

use App\Modules\Clients\Enums\ImportOutcome;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Une ligne d'un fichier importé, telle que lue, et ce qu'elle est devenue.
 *
 * @property int $id
 * @property int $import_id
 * @property int $line
 * @property list<string> $cells
 * @property ImportOutcome $outcome
 * @property string|null $problem
 * @property string|null $detail
 * @property list<string>|null $warnings
 * @property int|null $person_id
 * @property Person|null $person
 */
final class ClientImportRow extends Model
{
    public $timestamps = false;

    protected $table = 'client_import_rows';

    protected $fillable = ['import_id', 'line', 'cells', 'outcome', 'problem', 'detail', 'warnings', 'person_id'];

    /**
     * @return BelongsTo<Person, $this>
     */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class)->withTrashed();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'cells' => 'array',
            'outcome' => ImportOutcome::class,
            'warnings' => 'array',
        ];
    }
}
