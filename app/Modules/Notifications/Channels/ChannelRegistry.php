<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Channels;

use App\Support\Notifications\Channel;

/**
 * Canaux disponibles sur cette installation. L'in-app n'a pas de pilote : la notification
 * enregistrée est déjà le message.
 */
final class ChannelRegistry
{
    /** @var array<string, ChannelDriver> */
    private array $drivers = [];

    public function register(ChannelDriver $driver): void
    {
        $this->drivers[$driver->channel()->value] = $driver;
    }

    public function driver(Channel $channel): ?ChannelDriver
    {
        return $this->drivers[$channel->value] ?? null;
    }
}
