<?php

declare(strict_types=1);

return [
    'nav' => 'Clientes',
    'list' => [
        'title' => 'Clientes',
        'intro' => 'Una sola ficha por cliente, válida en todas las sedes.',
        'new' => 'Nuevo cliente',
        'search' => 'Buscar',
        'search_hint' => 'Código, nombre, teléfono o e-mail',
        'show_archived' => 'Ver fichas archivadas',
        'empty' => 'Aún no hay clientes.',
        'no_match' => 'Ningún cliente coincide con la búsqueda.',
    ],
    'form' => [
        'new' => 'Nuevo cliente',
        'identity' => 'Identidad y contacto',
        'create' => 'Crear ficha',
        'save' => 'Guardar',
        'created' => 'Ficha creada. Código de cliente: :code',
        'saved' => 'Ficha guardada.',
        'since' => 'Cliente desde el :date',
        'contact_hint' => 'Se necesita un teléfono o un e-mail para encontrar y avisar al cliente.',
        'archive' => 'Archivar ficha',
        'archive_confirm' => '¿Archivar esta ficha? Seguirá visible y podrá restaurarse.',
        'archived' => 'Ficha archivada.',
        'archived_badge' => 'Archivada',
        'restore' => 'Restaurar ficha',
    ],
    'fields' => [
        'first_name' => 'Nombre',
        'last_name' => 'Apellido',
        'phone' => 'Teléfono',
        'email' => 'E-mail',
        'birth_date' => 'Fecha de nacimiento',
        'gender' => 'Género',
        'not_said' => 'Sin precisar',
        'home_branch' => 'Sede de inscripción',
        'notes' => 'Notas internas',
    ],
    'genders' => [
        'f' => 'Mujer',
        'm' => 'Hombre',
        'x' => 'Otro',
    ],
    'duplicates' => [
        'title' => 'Este cliente quizá ya existe. Revise estas fichas antes de crear una nueva:',
        'create_anyway' => 'No es la misma persona, crear igualmente',
    ],
    'merge' => [
        'title' => 'Fusionar un duplicado',
        'intro' => 'Si este cliente tiene una segunda ficha, introduzca su código: sus datos que faltan se copian aquí y se archiva. Se conserva el código :code.',
        'code' => 'Código de la ficha duplicada',
        'action' => 'Fusionar',
        'confirm' => '¿Fusionar este duplicado en esta ficha? No se puede deshacer.',
        'done' => 'Ficha :code fusionada en esta.',
    ],
    'errors' => [
        'name_required' => 'Nombre y apellido son obligatorios.',
        'email_invalid' => 'Este e-mail no es válido.',
        'contact_required' => 'Indique al menos un teléfono o un e-mail.',
        'unknown_branch' => 'Esta sede no existe.',
        'merged' => 'Esta ficha se fusionó en otra.',
        'merge_same' => 'Una ficha no puede fusionarse consigo misma.',
        'merge_archived' => 'Ambas fichas deben estar activas.',
        'not_found' => 'No hay ficha activa con este código.',
    ],
    'home' => [
        'figure_new' => 'Clientes nuevos',
    ],
    'command' => [
        'group' => 'Clientes',
        'new' => 'Nuevo cliente',
        'new_named' => 'Nuevo cliente «:term»',
        'keywords' => 'cliente, socio, inscribir, añadir, crear',
    ],
];
