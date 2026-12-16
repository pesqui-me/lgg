<?php

declare(strict_types=1);

namespace App\Modules\Sales\Enums;

/** Le serveur e-MECeF : celui d'essai de la DGI, ou le vrai. */
enum EmecefMode: string
{
    case Test = 'test';
    case Production = 'production';

    public function url(): string
    {
        return (string) config('services.emecef.urls.'.$this->value);
    }
}
