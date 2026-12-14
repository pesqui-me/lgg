<?php

declare(strict_types=1);

namespace App\Support\Clients;

/**
 * Le registre des sources du journal de la fiche client, rempli par chaque module au démarrage,
 * comme le menu. Une source n'est lue que par qui a sa permission.
 */
final class ClientJournal
{
    /** @var array<string, array{source: class-string<JournalSource>, permission: string, icon: string}> par filtre */
    private array $sources = [];

    /**
     * @param  string  $kind  le filtre (notes, rights, sales, visits, record)
     * @param  class-string<JournalSource>  $source
     */
    public function add(string $kind, string $source, string $permission, string $icon): void
    {
        $this->sources[$kind] = ['source' => $source, 'permission' => $permission, 'icon' => $icon];
    }

    /**
     * @return array<string, array{source: class-string<JournalSource>, permission: string, icon: string}>
     */
    public function all(): array
    {
        return $this->sources;
    }
}
