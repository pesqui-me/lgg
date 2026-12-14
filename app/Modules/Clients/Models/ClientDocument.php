<?php

declare(strict_types=1);

namespace App\Modules\Clients\Models;

use App\Modules\Clients\Enums\DocumentKind;
use App\Modules\Clients\Enums\DocumentState;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Une pièce jointe d'un client : carte étudiant, pièce d'identité, certificat médical, contrat…
 * Le fichier est sur le disque privé et ne se lit qu'à travers l'application. Son état (valide,
 * expire bientôt, expirée) se calcule chaque jour depuis sa date d'expiration.
 *
 * @property int $id
 * @property string $public_id
 * @property int $person_id
 * @property DocumentKind $kind
 * @property string|null $label
 * @property CarbonImmutable|null $expires_on
 * @property string|null $path
 * @property string $mime
 * @property int $size
 * @property int|null $created_by
 * @property int|null $deleted_by
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property CarbonImmutable|null $deleted_at
 */
final class ClientDocument extends Model
{
    use HasUlids;
    use SoftDeletes;

    /** « Expire bientôt » dans le bloc Documents : le mois qui vient. */
    public const int EXPIRING_DAYS = 30;

    protected $table = 'client_documents';

    protected $fillable = ['person_id', 'kind', 'label', 'expires_on', 'path', 'mime', 'size', 'created_by'];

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

    public function isPdf(): bool
    {
        return $this->mime === 'application/pdf';
    }

    public function stateOn(CarbonImmutable $today): DocumentState
    {
        return match (true) {
            $this->expires_on === null => DocumentState::Undated,
            $this->expires_on->lt($today) => DocumentState::Expired,
            $this->expires_on->lte($today->addDays(self::EXPIRING_DAYS)) => DocumentState::Expiring,
            default => DocumentState::Valid,
        };
    }

    /** Jours avant l'expiration (négatif une fois passée), ou null sans date. */
    public function daysLeft(CarbonImmutable $today): ?int
    {
        return $this->expires_on === null ? null : (int) $today->diffInDays($this->expires_on, false);
    }

    protected function casts(): array
    {
        return [
            'kind' => DocumentKind::class,
            'expires_on' => 'immutable_date',
            'size' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
            'deleted_at' => 'immutable_datetime',
        ];
    }
}
