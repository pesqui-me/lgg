<?php

declare(strict_types=1);

namespace App\Modules\Clients\Queries;

use App\Modules\Clients\Data\ClientCard;
use App\Support\Clients\ClientStatuses;
use App\Support\Commands\CommandResult;
use App\Support\Commands\CommandSource;
use App\Support\Ui\Initials;
use Illuminate\Support\Facades\Gate;

/**
 * Les clients pour la barre de commande : par nom, téléphone, e-mail ou code, avec leur statut
 * d'accès dans la succursale regardée (« actif, 23 jours », « expiré le 30 nov. »).
 */
final readonly class ClientCommands implements CommandSource
{
    public function __construct(private ClientDirectory $directory) {}

    public function search(string $term, ?int $branchId, int $limit): array
    {
        if (! Gate::allows('clients.view') || mb_strlen($term) < 2) {
            return [];
        }

        $cards = $this->directory->search($term, $limit);
        if ($cards === []) {
            return [];
        }

        $statuses = app()->bound(ClientStatuses::class)
            ? app(ClientStatuses::class)->for(array_map(fn (ClientCard $c): int => $c->id, $cards), $branchId)
            : [];

        return array_map(function (ClientCard $card) use ($statuses): CommandResult {
            $status = $statuses[$card->id] ?? null;

            return new CommandResult(
                'clients::clients.command.group',
                10,
                $card->name,
                $card->code.($status === null ? '' : ' · '.$status->label),
                route('clients.show', $card->publicId),
                'user',
                $status->tone ?? 'neutral',
                Initials::of($card->name),
                $card->code,
            );
        }, $cards);
    }
}
