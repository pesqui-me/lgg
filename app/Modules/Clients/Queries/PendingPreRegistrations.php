<?php

declare(strict_types=1);

namespace App\Modules\Clients\Queries;

use App\Modules\Clients\Data\PreRegistrationCard;
use App\Modules\Clients\Models\PreRegistration;
use App\Modules\Clients\Support\Phone;
use Illuminate\Support\Collection;

/**
 * Les pré-inscriptions encore valables de la succursale courante, pour l'accueil : les plus
 * récentes, celle d'un code scanné, celle d'un numéro tapé.
 */
final readonly class PendingPreRegistrations
{
    /**
     * @return Collection<int, PreRegistration>
     */
    public function recent(int $limit = 5): Collection
    {
        return PreRegistration::query()->valid()->latest('updated_at')->limit($limit)->get();
    }

    public function count(): int
    {
        return PreRegistration::query()->valid()->count();
    }

    /**
     * Pré-inscriptions en attente par succursale (celles que le contexte laisse voir).
     *
     * @return array<int, int>
     */
    public function perBranch(): array
    {
        return PreRegistration::query()->valid()
            ->selectRaw('branch_id, count(*) as aggregate')
            ->groupBy('branch_id')
            ->pluck('aggregate', 'branch_id')
            ->map(fn (mixed $count): int => (int) $count)
            ->all();
    }

    public function byCode(string $scannedOrCode): ?PreRegistration
    {
        $code = PreRegistration::codeFrom($scannedOrCode)
            ?? (preg_match('/^['.PreRegistration::ALPHABET.']{6}$/', mb_strtoupper(trim($scannedOrCode))) === 1 ? mb_strtoupper(trim($scannedOrCode)) : null);

        return $code === null ? null : PreRegistration::query()->valid()->where('code', $code)->first();
    }

    public function byPhone(?string $phone): ?PreRegistration
    {
        $key = Phone::key($phone);

        return $key === null ? null : PreRegistration::query()->valid()->where('phone_key', $key)->latest('updated_at')->first();
    }

    public function card(PreRegistration $pre): PreRegistrationCard
    {
        return new PreRegistrationCard(
            $pre->code,
            $pre->fullName(),
            $pre->photo_path === null ? null : route('clients.pre.photo', ['pre' => $pre->public_id, 'v' => $pre->updated_at->getTimestamp()]),
            $pre->created_at,
            $pre->expires_at,
            route('clients.create', ['pre' => $pre->code]),
        );
    }
}
