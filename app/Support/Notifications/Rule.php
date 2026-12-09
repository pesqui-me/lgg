<?php

declare(strict_types=1);

namespace App\Support\Notifications;

/**
 * Une règle de notification complète. Le code en fournit la valeur par défaut ;
 * l'organisation puis la succursale peuvent la surcharger (même code).
 */
final readonly class Rule
{
    /**
     * @param  list<Recipient>  $recipients
     * @param  list<Channel>  $channels
     */
    public function __construct(
        public string $code,
        public string $eventKey,
        public array $recipients,
        public array $channels,
        public Importance $importance = Importance::Info,
        public Timing $timing = Timing::Immediate,
        public ?Condition $condition = null,
        /** true = toutes les succursales ; false = seulement la succursale de l'événement. */
        public bool $allBranches = false,
        public ?int $groupMinutes = null,
        public ?int $escalateAfterHours = null,
        public ?string $escalateToRole = null,
        public bool $mandatory = false,
        public bool $active = true,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'event_key' => $this->eventKey,
            'recipients' => array_map(fn (Recipient $r): array => $r->toArray(), $this->recipients),
            'channels' => array_map(fn (Channel $c): string => $c->value, $this->channels),
            'importance' => $this->importance->value,
            'timing' => $this->timing->value,
            'condition' => $this->condition?->toArray(),
            'all_branches' => $this->allBranches,
            'group_minutes' => $this->groupMinutes,
            'escalate_after_hours' => $this->escalateAfterHours,
            'escalate_to_role' => $this->escalateToRole,
            'mandatory' => $this->mandatory,
            'active' => $this->active,
        ];
    }

    /**
     * Applique une surcharge stockée sur cette règle. Les champs absents ou invalides gardent
     * la valeur actuelle ; une règle obligatoire reste active et obligatoire.
     *
     * @param  array<mixed>  $data
     */
    public function with(array $data): self
    {
        $recipients = $this->recipients;
        if (is_array($data['recipients'] ?? null)) {
            $recipients = array_values(array_filter(array_map(
                fn (mixed $r): ?Recipient => is_array($r) ? Recipient::fromArray($r) : null,
                $data['recipients'],
            )));
        }

        $channels = $this->channels;
        if (is_array($data['channels'] ?? null)) {
            $channels = array_values(array_filter(array_map(
                fn (mixed $c): ?Channel => is_string($c) ? Channel::tryFrom($c) : null,
                $data['channels'],
            )));
        }

        $condition = $this->condition;
        if (array_key_exists('condition', $data)) {
            $condition = is_array($data['condition']) ? Condition::fromArray($data['condition']) : null;
        }

        return new self(
            code: $this->code,
            eventKey: $this->eventKey,
            recipients: $recipients,
            channels: $channels,
            importance: is_string($data['importance'] ?? null) ? (Importance::tryFrom($data['importance']) ?? $this->importance) : $this->importance,
            timing: is_string($data['timing'] ?? null) ? (Timing::tryFrom($data['timing']) ?? $this->timing) : $this->timing,
            condition: $condition,
            allBranches: is_bool($data['all_branches'] ?? null) ? $data['all_branches'] : $this->allBranches,
            groupMinutes: array_key_exists('group_minutes', $data) ? self::intOrNull($data['group_minutes']) : $this->groupMinutes,
            escalateAfterHours: array_key_exists('escalate_after_hours', $data) ? self::intOrNull($data['escalate_after_hours']) : $this->escalateAfterHours,
            escalateToRole: array_key_exists('escalate_to_role', $data) && (is_string($data['escalate_to_role']) || $data['escalate_to_role'] === null) ? $data['escalate_to_role'] : $this->escalateToRole,
            mandatory: $this->mandatory,
            active: $this->mandatory || (is_bool($data['active'] ?? null) ? $data['active'] : $this->active),
        );
    }

    private static function intOrNull(mixed $value): ?int
    {
        return is_int($value) && $value > 0 ? $value : null;
    }
}
