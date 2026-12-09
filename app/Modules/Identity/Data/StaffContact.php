<?php

declare(strict_types=1);

namespace App\Modules\Identity\Data;

final readonly class StaffContact
{
    public function __construct(
        public int $id,
        public string $name,
        public string $email,
        public ?string $locale,
        public bool $suspended,
    ) {}
}
