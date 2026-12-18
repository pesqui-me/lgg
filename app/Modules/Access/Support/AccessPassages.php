<?php

declare(strict_types=1);

namespace App\Modules\Access\Support;

use App\Modules\Access\Actions\CancelExit;
use App\Modules\Access\Actions\CancelLetIn;
use App\Modules\Access\Actions\ExitOnRescan;
use App\Modules\Access\Actions\LetIn;
use App\Modules\Access\Actions\RecordRefusal;
use App\Modules\Access\Enums\PassageKind;
use App\Modules\Access\Exceptions\AccessRefused;
use App\Modules\Access\Models\Passage;
use App\Modules\Access\Queries\LetIns;
use App\Support\Access\LetInMotive;
use App\Support\Access\LetInRule;
use App\Support\Access\PassageExit;
use App\Support\Access\PassageLetIn;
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
        private LetIns $letIns,
        private LetIn $letIn,
        private CancelLetIn $cancelLetIn,
    ) {}

    public function letInRule(int $personId, int $branchId, string $verdict, ?int $by = null): ?LetInRule
    {
        return $this->letIns->rule($personId, $branchId, $verdict, $by);
    }

    public function letIn(int $personId, int $branchId, string $verdict, LetInMotive $motive, ?string $note, EntrySource $source, ?int $by = null, ?int $approvedBy = null): PassageLetIn
    {
        return self::letInView($this->letIn->handle($personId, $branchId, $verdict, $motive, $note, $source, $by, $approvedBy));
    }

    public function findLetIn(string $passageId): ?PassageLetIn
    {
        $passage = Passage::query()->withoutGlobalScope('branch')->where('public_id', $passageId)->where('reason', Passage::LET_IN)->first();

        return $passage === null ? null : self::letInView($passage);
    }

    public function cancelLetIn(string $passageId, ?int $by = null): PassageLetIn
    {
        // Avec la portée de succursale : un passage d'une autre salle ne s'annule pas d'ici.
        $passage = Passage::query()->where('public_id', $passageId)->where('reason', Passage::LET_IN)->first();
        if ($passage === null) {
            throw AccessRefused::because('not_a_let_in');
        }

        return self::letInView($this->cancelLetIn->handle($passage, $by));
    }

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

    private static function letInView(Passage $passage): PassageLetIn
    {
        return new PassageLetIn($passage->public_id, (int) $passage->person_id, $passage->happened_at,
            $passage->motive ?? LetInMotive::Other, $passage->note, $passage->cancelled_at);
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
