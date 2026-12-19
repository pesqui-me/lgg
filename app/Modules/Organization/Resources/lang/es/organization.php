<?php

declare(strict_types=1);

return [
    'scopes' => [
        'organization' => 'organización',
        'branch' => 'sucursal',
        'person' => 'persona',
    ],
    'settings' => [
        'inherited_from' => 'Heredado de: :scope',
        'default' => 'Valor predeterminado',
        'reset' => 'Volver al valor heredado',
    ],
    'errors' => [
        'setting_unknown' => 'El ajuste «:key» no existe.',
        'setting_value' => 'El valor introducido para «:key» no es válido.',
        'setting_scope' => 'El ajuste «:key» no se puede cambiar a nivel de :scope.',
        'setting_scope_id' => 'Indique la :scope correspondiente.',
        'branch_code_taken' => 'El código «:code» ya lo usa otra sucursal.',
        'branch_timezone' => 'La zona horaria «:timezone» es desconocida.',
        'branch_licence_limit' => 'Su licencia permite :max sucursal(es). Contacte con el editor para añadir más.',
    ],
    'profile' => [
        'nav_description' => 'Nombre, logotipo, color y datos de contacto de la empresa.',
        'title' => 'Organización',
        'intro' => 'La identidad de su empresa: aparece en la aplicación, en los correos y, más adelante, en el sitio público.',
        'nav' => 'Organización',
        'logo' => 'Logotipo',
        'logo_add' => 'Añadir un logotipo',
        'logo_replace' => 'Reemplazar el logotipo',
        'logo_remove' => 'Quitar el logotipo',
        'logo_hint' => 'PNG, JPG o WebP, 1 MB como máximo. Se recomienda fondo transparente.',
        'logo_light' => 'Sobre fondo claro',
        'logo_dark' => 'Sobre fondo oscuro',
        'logo_dark_hint' => 'Versión clara del logo, para el sitio público y el quiosco. Sin ella, se usa el logo de al lado.',
        'uploading' => 'Subiendo…',
        'identity' => 'Identidad y ajustes',
        'name' => 'Nombre de la empresa',
        'color' => 'Color de la marca',
        'preview' => 'Vista previa',
        'contact_email' => 'Correo de contacto',
        'contact_phone' => 'Teléfono de contacto',
        'currency' => 'Moneda',
        'currency_hint' => 'Código de 3 letras, p. ej. XOF, EUR.',
        'timezone' => 'Zona horaria',
        'locale' => 'Idioma predeterminado',
        'save' => 'Guardar',
        'saved' => 'Guardado.',
    ],
    'locales' => [
        'fr' => 'Français',
        'en' => 'English',
        'zh' => '中文（简体）',
        'de' => 'Deutsch',
        'es' => 'Español',
    ],
];
