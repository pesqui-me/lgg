<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Data;

use App\Support\Notifications\Channel;

/**
 * Une règle telle qu'une personne la voit dans ses réglages : les canaux prévus par la règle,
 * ceux qu'elle a gardés, et si elle l'a coupée.
 */
final readonly class PreferenceRow
{
    /**
     * @param  list<Channel>  $available
     * @param  list<Channel>  $chosen
     */
    public function __construct(
        public string $code,
        public string $label,
        public array $available,
        public array $chosen,
        public bool $muted,
        public bool $mandatory,
    ) {}

    public function receives(Channel $channel): bool
    {
        return ! $this->muted && in_array($channel, $this->chosen, true);
    }
}
