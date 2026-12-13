<?php

declare(strict_types=1);

return [
    'providers' => [
        'fedapay' => 'Mobile Money y tarjeta bancaria',
        'kkiapay' => 'Mobile Money, tarjeta bancaria y monedero KkiaPay',
    ],
    'status' => [
        'succeeded' => 'Pagado',
        'pending' => 'Pendiente',
        'expired' => 'No completado',
    ],
    'checkout' => [
        'title' => 'Pago',
        'choose' => '¿Cómo desea pagar?',
        'pay_with' => 'Pagar con',
        'redirecting' => 'Abriendo el pago…',
        'paid' => '¡Pago recibido, gracias!',
        'paid_hint' => 'Su pago mediante :provider está confirmado.',
        'continue' => 'Continuar',
        'back' => 'Volver',
        'expired' => 'Esta solicitud de pago ha caducado. Empiece de nuevo desde el sitio web.',
        'not_confirmed' => 'Su pago aún no está confirmado. Si ya pagó, la confirmación llegará en breve; si no, puede intentarlo de nuevo.',
        'unavailable' => 'El pago en línea no está disponible por el momento.',
    ],
    'settings' => [
        'nav_description' => 'Medios de pago en línea ofrecidos a los clientes.',
        'nav' => 'Pago en línea',
        'title' => 'Pago en línea',
        'intro' => 'Active los medios de pago ofrecidos a sus clientes en el sitio web. Si hay varios activos, el cliente elige.',
        'providers' => 'Proveedores',
        'keys_ok' => 'Claves configuradas',
        'keys_missing' => 'Faltan las claves en el servidor',
        'sandbox' => 'Modo de prueba',
        'live' => 'Modo real',
        'currency_unsupported' => ':currency no aceptada',
        'webhook' => 'Dirección de notificación que debe declarar en el proveedor',
        'keys_hint' => 'Las claves de cada proveedor se introducen en el servidor (archivo .env), nunca en la aplicación.',
        'save' => 'Guardar',
        'saved' => 'Ajustes guardados.',
        'test' => 'Hacer un pago de prueba',
        'test_description' => 'Pago de prueba',
        'not_licensed' => 'Su licencia aún no incluye el pago en línea. Contacte con el editor para activarlo.',
        'recent' => 'Últimos pagos',
        'none' => 'Aún no hay pagos.',
    ],
    'errors' => [
        'amount' => 'El importe debe ser positivo.',
        'no_provider' => 'No hay ningún medio de pago en línea activo.',
        'closed' => 'Esta solicitud de pago ya no se puede pagar.',
        'provider_unavailable' => ':provider no está disponible.',
        'gateway' => ':provider no responde en este momento. Inténtelo de nuevo en un instante.',
    ],
];
