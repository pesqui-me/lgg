<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Models\Staff;

/**
 * Donne un badge d'équipe à une personne (EQ- suivi de 8 caractères sans 0, O, 1, I ni L, faciles
 * à lire). Avec $renew, l'ancien badge (perdu, photographié) ne passe plus.
 */
final readonly class IssueStaffBadge
{
    public const string PREFIX = 'EQ-';

    private const string ALPHABET = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    public function handle(Staff $staff, bool $renew = false): string
    {
        if (! $renew && is_string($staff->badge_code) && $staff->badge_code !== '') {
            return $staff->badge_code;
        }
        do {
            $code = self::PREFIX;
            for ($i = 0; $i < 8; $i++) {
                $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
        } while (Staff::query()->where('badge_code', $code)->exists());

        $staff->forceFill(['badge_code' => $code])->save();

        return $code;
    }

    /** Un code lu au scan ressemble-t-il à un badge d'équipe ? */
    public static function looksLike(string $scanned): bool
    {
        return preg_match('/^EQ-[2-9A-HJKMNP-Z]{8}$/', mb_strtoupper(trim($scanned))) === 1;
    }
}
