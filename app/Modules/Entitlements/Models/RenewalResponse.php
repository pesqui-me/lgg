<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Models;

use App\Modules\Entitlements\Enums\RenewalAnswer;
use App\Support\Branches\BelongsToBranch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * La réponse d'un client relancé, notée par l'accueil. Une seule est active par droit
 * (cleared_at vide) ; les anciennes restent pour l'historique et les chiffres du mois.
 *
 * @property int $id
 * @property int $entitlement_id
 * @property int $person_id
 * @property int $branch_id
 * @property RenewalAnswer $answer
 * @property string|null $detail
 * @property CarbonImmutable|null $follow_up_on
 * @property int|null $created_by
 * @property CarbonImmutable|null $cleared_at
 * @property int|null $cleared_by
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read Entitlement $entitlement
 */
final class RenewalResponse extends Model
{
    use BelongsToBranch;

    protected $table = 'renewal_answers';

    protected $fillable = ['entitlement_id', 'person_id', 'branch_id', 'answer', 'detail', 'follow_up_on', 'created_by'];

    /**
     * @return BelongsTo<Entitlement, $this>
     */
    public function entitlement(): BelongsTo
    {
        return $this->belongsTo(Entitlement::class)->withoutGlobalScope('branch');
    }

    /** « Va renouveler · cette semaine », « À rappeler · jeu. 17 déc. », « Ne renouvelle pas · prix ». */
    public function summary(string $locale): string
    {
        $detail = match (true) {
            $this->answer === RenewalAnswer::CallBack && $this->follow_up_on !== null => $this->follow_up_on->settings(['locale' => $locale])->isoFormat('ddd D MMM'),
            $this->detail !== null => self::inline($this->answer->detailLabel($this->detail), $locale),
            default => null,
        };

        return $detail === null ? $this->answer->label() : $this->answer->label().' · '.$detail;
    }

    /**
     * Une étiquette reprise dans une phrase : « Cette semaine » → « cette semaine ». L'allemand
     * garde ses majuscules (noms communs) ; le chinois n'en a pas.
     */
    public static function inline(string $label, string $locale): string
    {
        if (in_array($locale, ['de', 'zh'], true)) {
            return $label;
        }

        return mb_strtolower(mb_substr($label, 0, 1)).mb_substr($label, 1);
    }

    /**
     * Les réponses encore valables (ni modifiées ni retirées).
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('cleared_at');
    }

    protected function casts(): array
    {
        return [
            'answer' => RenewalAnswer::class,
            'follow_up_on' => 'immutable_date',
            'cleared_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
