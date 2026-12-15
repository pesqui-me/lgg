<?php

declare(strict_types=1);

namespace App\Modules\Clients\Data;

/**
 * Les fiches qui correspondent à une ligne, et comment on les a trouvées. Aucune : le client n'a
 * pas encore de fiche ; plusieurs : l'équipe choisit.
 */
final readonly class ClientMatch
{
    public const string CODE = 'code';

    public const string PHONE = 'phone';

    public const string NAME = 'name';

    public const string NONE = 'none';

    /**
     * @param  list<int>  $ids
     */
    public function __construct(
        public array $ids,
        public string $how,
    ) {}

    public function single(): ?int
    {
        return count($this->ids) === 1 ? $this->ids[0] : null;
    }
}
