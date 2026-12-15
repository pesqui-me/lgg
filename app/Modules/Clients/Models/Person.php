<?php

declare(strict_types=1);

namespace App\Modules\Clients\Models;

use App\Modules\Clients\Enums\ClientSource;
use App\Modules\Clients\Enums\Gender;
use App\Support\I18n\Translate;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Un client de l'organisation. Une seule fiche et un seul code, valables dans toutes les succursales.
 *
 * @property int $id
 * @property string $public_id
 * @property string|null $code
 * @property string|null $card_token Lien de la carte sur téléphone (/carte/{jeton}), donné à la première carte
 * @property CarbonImmutable|null $card_renewed_at « Nouveau lien » : l'ancien ne marche plus depuis
 * @property int|null $card_renewed_by
 * @property string|null $legacy_code Code d'un ancien logiciel (nogymv2 : 13 chiffres), reconnu au scan
 * @property string $first_name
 * @property string $last_name
 * @property string|null $phone
 * @property string|null $phone_key
 * @property string|null $email
 * @property CarbonImmutable|null $birth_date
 * @property Gender|null $gender
 * @property string|null $photo_path
 * @property CarbonImmutable|null $photo_at
 * @property string|null $emergency_name
 * @property string|null $emergency_phone
 * @property int|null $referrer_id
 * @property ClientSource|null $source
 * @property int|null $convention_id
 * @property string|null $convention_ref
 * @property Convention|null $convention
 * @property Collection<int, Tag> $tags
 * @property int|null $home_branch_id
 * @property string|null $notes Ancien champ libre, plus écrit : les notes vivent dans client_notes.
 * @property int|null $merged_into_id
 * @property CarbonImmutable|null $erased_at Données personnelles effacées à la demande du client
 * @property int|null $erased_by
 * @property int|null $created_by
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property CarbonImmutable|null $deleted_at
 */
final class Person extends Model
{
    use HasUlids;
    use SoftDeletes;

    protected $table = 'people';

    protected $fillable = [
        'code', 'first_name', 'last_name', 'phone', 'phone_key', 'email', 'birth_date', 'gender',
        'home_branch_id', 'notes', 'merged_into_id', 'created_by',
        'emergency_name', 'emergency_phone', 'referrer_id', 'source',
    ];

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    /**
     * @return BelongsTo<Convention, $this>
     */
    public function convention(): BelongsTo
    {
        return $this->belongsTo(Convention::class);
    }

    /**
     * @return BelongsToMany<Tag, $this>
     */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'client_person_tag', 'person_id', 'tag_id');
    }

    public function fullName(): string
    {
        // Après un effacement, les ventes et le journal parlent encore de cette fiche.
        if ($this->isErased()) {
            return Translate::text('clients::clients.erase.name');
        }

        return trim($this->first_name.' '.$this->last_name);
    }

    public function isErased(): bool
    {
        return $this->erased_at !== null;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'birth_date' => 'immutable_date',
            'gender' => Gender::class,
            'photo_at' => 'immutable_datetime',
            'source' => ClientSource::class,
            'erased_at' => 'immutable_datetime',
            'card_renewed_at' => 'immutable_datetime',
        ];
    }
}
