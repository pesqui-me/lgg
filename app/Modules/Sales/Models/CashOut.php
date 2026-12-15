<?php

declare(strict_types=1);

namespace App\Modules\Sales\Models;

use App\Modules\Sales\Enums\CashOutCategory;
use App\Support\Branches\BelongsToBranch;
use App\Support\I18n\TranslatableCast;
use App\Support\I18n\TranslatableText;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Une sortie d'argent du tiroir (taxi-moto, produit d'entretien…), en ajout seul.
 *
 * @property int $id
 * @property string $public_id
 * @property int $cash_session_id
 * @property int $branch_id
 * @property CashOutCategory $category
 * @property TranslatableText $category_label Le nom d'une catégorie ajoutée par la direction (vide pour celles de NOGYM).
 * @property string $reason
 * @property int $amount_minor
 * @property string $currency
 * @property string|null $photo_path
 * @property int|null $approved_by
 * @property int|null $created_by
 * @property CarbonImmutable $created_at
 * @property-read CashSession $session
 */
final class CashOut extends Model
{
    use BelongsToBranch;
    use HasUlids;

    public const UPDATED_AT = null;

    protected $table = 'cash_outs';

    protected $fillable = ['cash_session_id', 'branch_id', 'category', 'category_label', 'reason', 'amount_minor', 'currency', 'photo_path', 'approved_by', 'created_by'];

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    /**
     * @return BelongsTo<CashSession, $this>
     */
    public function session(): BelongsTo
    {
        return $this->belongsTo(CashSession::class, 'cash_session_id');
    }

    /** La catégorie telle qu'elle était au moment de la sortie. */
    public function categoryLabel(?string $locale = null): string
    {
        return $this->category_label->isEmpty() ? $this->category->label($locale) : $this->category_label->in($locale);
    }

    public function categoryIcon(): string
    {
        return $this->category_label->isEmpty() ? $this->category->icon() : 'tag';
    }

    public function amount(): Money
    {
        return Money::of($this->amount_minor, $this->currency);
    }

    protected static function booted(): void
    {
        self::updating(fn (): never => throw new LogicException('Les sorties de caisse sont en ajout seul.'));
        self::deleting(fn (): never => throw new LogicException('Les sorties de caisse sont en ajout seul.'));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['category' => CashOutCategory::class, 'category_label' => TranslatableCast::class, 'amount_minor' => 'integer', 'created_at' => 'immutable_datetime'];
    }
}
