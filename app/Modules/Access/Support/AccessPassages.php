<?php

declare(strict_types=1);

namespace App\Modules\Access\Support;

use App\Modules\Access\Actions\CancelExit;
use App\Modules\Access\Actions\ExitOnRescan;
use App\Modules\Access\Actions\RecordRefusal;
use App\Modules\Access\Enums\PassageKind;
use App\Modules\Access\Exceptions\AccessRefused;
use App\Modules\Access\Models\Passage;
use App\Support\Access\PassageExit;
use App\Support\Access\Passages;
use App\Support\Clients\EntrySource;

/**
 * Le journal des passages pour l'accueil (scan), sans exposer ses tables.
 */
final readonly class AccessPassages implements Passages
{
    public function __construct(
        private ExitOnRescan $exitOnRescan,
        private RecordRefusal $refusal,
        private CancelExit $cancelExit,
    ) {}

    public function exitIfInside(int $personId, int $branchId, EntrySource $source, ?int $by = null): ?PassageExit
    {
        $exit = $this->exitOnRescan->handle($personId, $branchId, $source, $by);

        return $exit === null ? null : self::present($exit);
    }

    public function refused(?int $personId, string $code, int $branchId, string $reason, EntrySource $source, ?int $by = null): void
    {
        $this->refusal->handle($personId, $code, $branchId, $reason, $source, $by);
    }

    public function findExit(string $exitId): ?PassageExit
    {
        $exit = self::exit($exitId);

        return $exit === null ? null : self::present($exit);
    }

    public function cancelExit(string $exitId, ?int $by = null): PassageExit
    {
        // Avec la portée de succursale : une sortie d'une autre salle ne s'annule pas d'ici.
        $exit = Passage::query()->where('public_id', $exitId)->where('kind', PassageKind::Out->value)->first();
        if ($exit === null) {
            throw AccessRefused::because('not_an_exit');
        }

        return self::present($this->cancelExit->handle($exit, $by));
    }

    private static function exit(string $exitId): ?Passage
    {
        return Passage::query()->withoutGlobalScope('branch')->with('entrance')
            ->where('public_id', $exitId)->where('kind', PassageKind::Out->value)->first();
    }

    private static function present(Passage $exit): PassageExit
    {
        $exit->loadMissing('entrance');

        return new PassageExit(
            $exit->public_id,
            (int) $exit->person_id,
            $exit->entrance->happened_at ?? $exit->happened_at,
            $exit->happened_at,
            $exit->cancelled_at,
        );
    }
}
