<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Data;

use App\Modules\Entitlements\Enums\RenewalAnswer;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Entitlements\Models\EntitlementPause;
use App\Modules\Entitlements\Models\RenewalResponse;
use Carbon\CarbonImmutable;

/**
 * La semaine d'une succursale (lundi au dimanche, jours locaux) : les droits arrivés à leur fin
 * et ce qu'ils sont devenus à ce jour, ce que les clients pas renouvelés ont répondu, les pauses
 * et les gestes de l'équipe. Tout se recalcule : un client qui renouvelle en retard passe dans
 * « renouvelés ».
 */
final readonly class WeekFigures
{
    /**
     * @param  list<EndingRight>  $ending
     * @param  array<int, RenewalResponse>  $answers  réponse en cours, par droit pas renouvelé
     * @param  list<array{right: Entitlement, pause: EntitlementPause}>  $pauses
     * @param  list<WeekGesture>  $gestures  les plus récents d'abord
     */
    public function __construct(
        public int $branchId,
        public CarbonImmutable $from,
        public CarbonImmutable $to,
        public array $ending,
        public array $answers,
        public array $pauses,
        public array $gestures,
    ) {}

    public function due(): int
    {
        return count($this->ending);
    }

    public function renewed(): int
    {
        return count($this->ending) - count($this->lost());
    }

    /** Pourcentage arrondi ; 0 sans droit arrivé à sa fin. */
    public function rate(): int
    {
        return $this->due() === 0 ? 0 : (int) round($this->renewed() / $this->due() * 100);
    }

    /**
     * Les droits pas renouvelés à ce jour, du plus ancien au plus récent.
     *
     * @return list<EndingRight>
     */
    public function lost(): array
    {
        return array_values(array_filter($this->ending, fn (EndingRight $r): bool => ! $r->renewed));
    }

    /**
     * Ce qu'ont répondu les clients pas renouvelés : va renouveler, à rappeler, ne renouvelle
     * pas, ou rien de noté.
     *
     * @return array{will_renew: int, call_back: int, not_renewing: int, none: int}
     */
    public function answerCounts(): array
    {
        $counts = ['will_renew' => 0, 'call_back' => 0, 'not_renewing' => 0, 'none' => 0];
        foreach ($this->lost() as $right) {
            $answer = $this->answers[$right->entitlementId] ?? null;
            $counts[$answer === null ? 'none' : $answer->answer->value]++;
        }

        return $counts;
    }

    /**
     * Les motifs de ceux qui ne renouvellent pas, du plus fréquent au plus rare.
     *
     * @return array<string, int>
     */
    public function reasons(): array
    {
        $reasons = [];
        foreach ($this->lost() as $right) {
            $answer = $this->answers[$right->entitlementId] ?? null;
            if ($answer !== null && $answer->answer === RenewalAnswer::NotRenewing && $answer->detail !== null) {
                $reasons[$answer->detail] = ($reasons[$answer->detail] ?? 0) + 1;
            }
        }
        arsort($reasons);

        return $reasons;
    }

    /** Clients en pause un jour au moins de la semaine. */
    public function paused(): int
    {
        return count(array_unique(array_map(fn (array $p): int => $p['right']->person_id, $this->pauses)));
    }

    /** Rien à dire : aucun droit arrivé à sa fin, aucune pause, aucun geste. */
    public function isQuiet(): bool
    {
        return $this->ending === [] && $this->pauses === [] && $this->gestures === [];
    }
}
