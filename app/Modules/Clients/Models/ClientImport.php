<?php

declare(strict_types=1);

namespace App\Modules\Clients\Models;

use App\Modules\Clients\Enums\DuplicateMode;
use App\Modules\Clients\Enums\ImportField;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Un fichier de clients en cours d'import (ou importé, gardé 30 jours pour son rapport).
 *
 * @property int $id
 * @property string $public_id
 * @property int|null $branch_id
 * @property string $file_name
 * @property list<string> $headers
 * @property int $header_line
 * @property array<string, int> $mapping Champ (ImportField) → numéro de colonne, à partir de 0
 * @property DuplicateMode $duplicates
 * @property bool $replace_photos
 * @property CarbonImmutable|null $started_at
 * @property CarbonImmutable|null $finished_at
 * @property int|null $created_by
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class ClientImport extends Model
{
    use HasUlids;

    /** Jours pendant lesquels le rapport (et donc les lignes) reste disponible. */
    public const int KEEP_DAYS = 30;

    protected $table = 'client_imports';

    protected $fillable = ['branch_id', 'file_name', 'headers', 'header_line', 'mapping', 'duplicates', 'replace_photos', 'started_at', 'finished_at', 'created_by'];

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    /**
     * @return HasMany<ClientImportRow, $this>
     */
    public function rows(): HasMany
    {
        return $this->hasMany(ClientImportRow::class, 'import_id');
    }

    /** Colonne du fichier qui remplit ce champ, ou null. */
    public function column(ImportField $field): ?int
    {
        $column = $this->mapping[$field->value] ?? null;

        return is_int($column) ? $column : null;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'headers' => 'array',
            'mapping' => 'array',
            'duplicates' => DuplicateMode::class,
            'replace_photos' => 'boolean',
            'started_at' => 'immutable_datetime',
            'finished_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
