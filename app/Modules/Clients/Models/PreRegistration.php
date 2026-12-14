<?php

declare(strict_types=1);

namespace App\Modules\Clients\Models;

use App\Support\Branches\BelongsToBranch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Une pré-inscription faite sur le téléphone du client, en attente de l'accueil (7 jours).
 *
 * @property int $id
 * @property string $public_id
 * @property int $branch_id
 * @property string $code
 * @property string $first_name
 * @property string $last_name
 * @property string $phone
 * @property string $phone_key
 * @property CarbonImmutable|null $birth_date
 * @property bool $whatsapp_offers
 * @property string|null $photo_path
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class PreRegistration extends Model
{
    use BelongsToBranch;
    use HasUlids;

    /** Ce qui précède le code dans le QR code, pour que le scan la reconnaisse. */
    public const string QR_PREFIX = 'PRE-';

    /** Sans 0, O, 1, I ni L : un code qui se lit sans hésiter. */
    public const string ALPHABET = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    protected $table = 'pre_registrations';

    protected $fillable = ['branch_id', 'code', 'first_name', 'last_name', 'phone', 'phone_key', 'birth_date', 'whatsapp_offers', 'expires_at'];

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    public function fullName(): string
    {
        return trim($this->first_name.' '.$this->last_name);
    }

    /** Le code lu à la douchette ou à la caméra : « PRE-7K4QMX », « pre7k4qmx »… ou null. */
    public static function codeFrom(string $scanned): ?string
    {
        $clean = mb_strtoupper((string) preg_replace('/[\s-]+/', '', $scanned));
        $prefix = str_replace('-', '', self::QR_PREFIX);
        if (! str_starts_with($clean, $prefix)) {
            return null;
        }
        $code = substr($clean, strlen($prefix));

        return preg_match('/^['.self::ALPHABET.']{6}$/', $code) === 1 ? $code : null;
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeValid(Builder $query): Builder
    {
        return $query->where('expires_at', '>', CarbonImmutable::now());
    }

    protected function casts(): array
    {
        return [
            'birth_date' => 'immutable_date',
            'whatsapp_offers' => 'boolean',
            'expires_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
