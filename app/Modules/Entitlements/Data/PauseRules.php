<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Data;

/**
 * Les règles de pause d'une succursale, fixées par la direction : l'accueil et le gérant les
 * appliquent sans avoir à les connaître.
 */
final readonly class PauseRules
{
    public function __construct(
        /** Durée d'une pause, en jours, bornes comprises. */
        public int $min,
        public int $max,
        /** Une seule pause par mois civil et par client (sauf exception médicale). */
        public bool $onePerMonth,
        /** Le gérant peut accorder une pause médicale, certificat sur la fiche. */
        public bool $medical,
        public int $medicalMax,
        /** Le client demande sa pause depuis son téléphone (« Mon abonnement ») ; l'accueil valide. */
        public bool $phoneRequests = true,
    ) {}

    /**
     * Les mêmes règles avec une durée changée (réglages de la direction) : la valeur reste entre
     * 1 jour et la limite, et les autres suivent pour rester cohérentes (minimum ≤ maximum ≤
     * maximum médical) plutôt que de refuser le clic.
     *
     * @param  'min'|'max'|'medicalMax'  $field
     */
    public function adjusted(string $field, int $value, int $limit = 365): self
    {
        $value = max(1, min($limit, $value));

        return match ($field) {
            'min' => new self($value, max($this->max, $value), $this->onePerMonth, $this->medical, max($this->medicalMax, $this->max, $value), $this->phoneRequests),
            'max' => new self(min($this->min, $value), $value, $this->onePerMonth, $this->medical, max($this->medicalMax, $value), $this->phoneRequests),
            'medicalMax' => new self($this->min, $this->max, $this->onePerMonth, $this->medical, max($value, $this->max), $this->phoneRequests),
        };
    }

    public function switched(bool $onePerMonth, bool $medical, ?bool $phoneRequests = null): self
    {
        return new self($this->min, $this->max, $onePerMonth, $medical, $this->medicalMax, $phoneRequests ?? $this->phoneRequests);
    }

    /**
     * Les durées proposées d'un clic : la plus courte, des semaines, la plus longue.
     *
     * @return list<int>
     */
    public function lengths(bool $medical = false): array
    {
        $max = $medical ? $this->medicalMax : $this->max;
        $steps = $medical ? [$this->min, 14, 30, 45, 60, 90, $max] : [$this->min, 14, 21, $max];
        $lengths = array_values(array_unique(array_filter($steps, fn (int $n): bool => $n >= $this->min && $n <= $max)));
        sort($lengths);

        return $lengths;
    }
}
