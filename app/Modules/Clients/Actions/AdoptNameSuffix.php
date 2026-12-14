<?php

declare(strict_types=1);

namespace App\Modules\Clients\Actions;

use App\Modules\Clients\Models\Convention;
use App\Modules\Clients\Models\Person;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Remplace l'ancienne habitude d'ajouter l'abréviation de la convention au nom (« Dossou (MJ) ») :
 * les fiches ainsi marquées rejoignent la convention et retrouvent leur vrai nom. Une fiche déjà
 * rattachée à une autre convention n'est pas touchée.
 */
final readonly class AdoptNameSuffix
{
    /**
     * Les fiches dont le prénom ou le nom finit par « (BADGE) ».
     *
     * @return Collection<int, Person>
     */
    public function candidates(Convention $convention): Collection
    {
        // Le filtre SQL dégrossit (un « % » ou un « _ » du badge élargit seulement la recherche) ;
        // strip() décide au caractère près.
        $like = '%('.mb_strtolower($convention->badge).'%';

        return Person::query()
            ->whereNull('merged_into_id')
            ->where(fn ($q) => $q->whereNull('convention_id')->orWhere('convention_id', $convention->id))
            ->where(fn ($q) => $q->whereRaw('lower(last_name) like ?', [$like])->orWhereRaw('lower(first_name) like ?', [$like]))
            ->get()
            ->filter(fn (Person $p): bool => self::strip($p->last_name, $convention->badge) !== $p->last_name
                || self::strip($p->first_name, $convention->badge) !== $p->first_name)
            ->values();
    }

    public function handle(Convention $convention): int
    {
        return DB::transaction(function () use ($convention): int {
            $people = $this->candidates($convention);
            foreach ($people as $person) {
                $person->forceFill([
                    'first_name' => self::strip($person->first_name, $convention->badge),
                    'last_name' => self::strip($person->last_name, $convention->badge),
                    'convention_id' => $convention->id,
                ])->save();
            }

            return $people->count();
        });
    }

    public static function strip(string $name, string $badge): string
    {
        $stripped = trim((string) preg_replace('/\s*\(\s*'.preg_quote($badge, '/').'\s*\)\s*$/iu', '', $name));

        return $stripped === '' ? $name : $stripped;
    }
}
