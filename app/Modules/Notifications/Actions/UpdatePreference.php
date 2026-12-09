<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Actions;

use App\Modules\Notifications\Exceptions\InvalidRule;
use App\Modules\Notifications\Models\NotificationPreference;
use App\Support\Notifications\Channel;
use App\Support\Notifications\NotificationCatalog;

/**
 * Choix d'une personne pour une règle : ses canaux, ou la couper. Une règle obligatoire
 * ne se coupe pas.
 */
final readonly class UpdatePreference
{
    public function __construct(private NotificationCatalog $catalog) {}

    /**
     * @param  list<Channel>|null  $channels  null = canaux de la règle
     */
    public function handle(int $staffId, string $ruleCode, ?array $channels, bool $muted = false): NotificationPreference
    {
        $rule = $this->catalog->rule($ruleCode) ?? throw InvalidRule::unknown($ruleCode);
        if ($rule->mandatory && ($muted || $channels !== null)) {
            throw InvalidRule::mandatory($ruleCode);
        }

        return NotificationPreference::query()->updateOrCreate(
            ['staff_id' => $staffId, 'rule_code' => $ruleCode],
            [
                'channels' => $channels === null ? null : array_values(array_map(fn (Channel $c): string => $c->value, $channels)),
                'is_muted' => $muted,
            ],
        );
    }
}
