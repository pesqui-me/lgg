<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Models;

use App\Modules\Entitlements\Enums\ImportColumn;
use App\Support\Branches\BelongsToBranch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Un fichier d'abonnements repris d'un autre logiciel, en cours d'import (ou importé, gardé
 * 30 jours pour son rapport).
 *
 * @property int $id
 * @property string $public_id
 * @property int $branch_id
 * @property string $file_name
 * @property list<string> $headers
 * @property int $header_line
 * @property array<string, int> $mapping Champ (ImportColumn) → numéro de colonne, à partir de 0
 * @property array<string, string> $offers Formule simplifiée → public_id de la durée, ou « skip »
 * @property CarbonImmutable|null $started_at
 * @property CarbonImmutable|null $finished_at
 * @property int|null $created_by
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class EntitlementImport extends Model
{
    use BelongsToBranch;
    use HasUlids;

    /** Jours pendant lesquels le rapport (et donc les lignes) reste disponible. */
    public const int KEEP_DAYS = 30;

    /** Formule du fichier que l'on ne reprend pas. */
    public const string SKIP = 'skip';

    protected $table = 'entitlement_imports';

    protected $fillable = ['branch_id', 'file_name', 'headers', 'header_line', 'mapping', 'offers', 'started_at', 'finished_at', 'created_by'];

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
     * @return HasMany<EntitlementImportRow, $this>
     */
    public function rows(): HasMany
    {
        return $this->hasMany(EntitlementImportRow::class, 'import_id');
    }

    /** Colonne du fichier qui remplit ce champ, ou null. */
    public function column(ImportColumn $field): ?int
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
            'offers' => 'array',
            'started_at' => 'immutable_datetime',
            'finished_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
