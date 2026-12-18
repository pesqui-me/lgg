<?php

declare(strict_types=1);

namespace App\Modules\Access\Models;

use App\Modules\Access\Enums\PassageKind;
use App\Support\Access\LetInMotive;
use App\Support\Branches\BelongsToBranch;
use App\Support\Clients\EntrySource;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Une ligne du journal des passages : entrée, sortie, refus ou carte inconnue. Rien n'est effacé :
 * une entrée annulée ou une sortie notée par erreur garde qui l'a annulée et quand.
 *
 * @property int $id
 * @property string $public_id
 * @property int $branch_id
 * @property int|null $person_id
 * @property PassageKind $kind
 * @property string|null $code
 * @property string|null $reason
 * @property bool $off_hours passé en dehors des horaires d'ouverture
 * @property string|null $verdict
 * @property LetInMotive|null $motive
 * @property string|null $note
 * @property int|null $approved_by
 * @property string|null $entry_id
 * @property int|null $in_id
 * @property EntrySource $source
 * @property int|null $created_by
 * @property CarbonImmutable $happened_at
 * @property int|null $lent_from_id
 * @property int|null $point_id
 * @property string|null $offline_id identifiant donné par le poste hors ligne
 * @property CarbonImmutable|null $synced_at arrivée au serveur d'un passage hors ligne
 * @property CarbonImmutable|null $cancelled_at
 * @property int|null $cancelled_by
 * @property-read Passage|null $entrance
 */
final class Passage extends Model
{
    use BelongsToBranch;
    use HasUlids;

    /** reason d'une entrée accordée sans droit. */
    public const string LET_IN = 'let_in';

    /** reason d'une entrée vérifiée hors ligne que le serveur refuse au retour du réseau : à vérifier. */
    public const string OFFLINE_CHECK = 'offline_check';

    public $timestamps = false;

    protected $table = 'access_passages';

    protected $fillable = ['branch_id', 'person_id', 'kind', 'code', 'reason', 'entry_id', 'in_id', 'source', 'created_by', 'happened_at', 'verdict', 'motive', 'note', 'approved_by', 'off_hours', 'lent_from_id', 'point_id', 'offline_id', 'synced_at'];

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    /**
     * Pour une sortie : l'entrée qu'elle termine.
     *
     * @return BelongsTo<Passage, $this>
     */
    public function entrance(): BelongsTo
    {
        return $this->belongsTo(self::class, 'in_id')->withoutGlobalScope('branch');
    }

    /**
     * L'entrée de la même carte dans une autre salle, juste avant (carte prêtée ?).
     *
     * @return BelongsTo<self, $this>
     */
    public function lentFrom(): BelongsTo
    {
        return $this->belongsTo(self::class, 'lent_from_id')->withoutGlobalScope('branch');
    }

    /**
     * Le point d'accès du passage (borne, tourniquet) ; aucun : le poste d'accueil.
     *
     * @return BelongsTo<AccessPoint, $this>
     */
    public function point(): BelongsTo
    {
        return $this->belongsTo(AccessPoint::class, 'point_id')->withoutGlobalScope('branch');
    }

    /**
     * Pour une entrée : ses sorties (une seule valable ; les autres annulées).
     *
     * @return HasMany<Passage, $this>
     */
    public function exits(): HasMany
    {
        return $this->hasMany(self::class, 'in_id')->withoutGlobalScope('branch');
    }

    /** Une entrée accordée sans droit d'accès (« Laisser entrer quand même »). */
    public function isLetIn(): bool
    {
        return $this->kind === PassageKind::In && $this->reason === self::LET_IN;
    }

    public function isCancelled(): bool
    {
        return $this->cancelled_at !== null;
    }

    protected function casts(): array
    {
        return [
            'branch_id' => 'integer',
            'person_id' => 'integer',
            'kind' => PassageKind::class,
            'in_id' => 'integer',
            'source' => EntrySource::class,
            'created_by' => 'integer',
            'motive' => LetInMotive::class,
            'approved_by' => 'integer',
            'off_hours' => 'boolean',
            'happened_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
            'synced_at' => 'immutable_datetime',
            'cancelled_by' => 'integer',
        ];
    }
}
