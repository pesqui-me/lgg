<?php

declare(strict_types=1);

namespace App\Modules\Organization\Enums;

enum SettingType: string
{
    case String = 'string';
    case Integer = 'integer';
    case Boolean = 'boolean';
    /** Heure locale « HH:MM » (ex. heure du résumé du soir). */
    case Time = 'time';
    /** Fuseau IANA (ex. Africa/Porto-Novo). */
    case Timezone = 'timezone';
    /** Code ISO 4217 (ex. XOF). */
    case Currency = 'currency';
    /** Une des langues de config('app.supported_locales'). */
    case Locale = 'locale';
    /** Couleur « #rrggbb ». */
    case Color = 'color';
    /** Adresse e-mail. */
    case Email = 'email';
}
