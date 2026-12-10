<?php

declare(strict_types=1);

namespace App\Modules\Clients\Queries;

use App\Modules\Clients\Models\Person;
use App\Modules\Clients\Support\Phone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Repère les fiches qui ressemblent à un client : même téléphone, même e-mail,
 * ou même nom et prénom avec la même date de naissance.
 */
final class DuplicateFinder
{
    /**
     * @return Collection<int, Person>
     */
    public function find(string $firstName, string $lastName, ?string $phone, ?string $email, ?string $birthDate = null, ?int $exceptId = null): Collection
    {
        $phoneKey = Phone::key($phone);
        $email = $email !== null && trim($email) !== '' ? mb_strtolower(trim($email)) : null;
        $first = mb_strtolower(trim($firstName));
        $last = mb_strtolower(trim($lastName));

        return Person::query()
            ->when($exceptId !== null, fn (Builder $q) => $q->whereKeyNot($exceptId))
            ->where(function (Builder $q) use ($phoneKey, $email, $first, $last, $birthDate): void {
                $q->whereRaw('1 = 0');
                if ($phoneKey !== null) {
                    $q->orWhere('phone_key', $phoneKey);
                }
                if ($email !== null) {
                    $q->orWhere('email', $email);
                }
                if ($first !== '' && $last !== '' && $birthDate !== null) {
                    $q->orWhere(fn (Builder $n) => $n
                        ->whereRaw('LOWER(first_name) = ?', [$first])
                        ->whereRaw('LOWER(last_name) = ?', [$last])
                        ->whereDate('birth_date', $birthDate));
                }
            })
            ->orderBy('id')
            ->limit(5)
            ->get();
    }
}
