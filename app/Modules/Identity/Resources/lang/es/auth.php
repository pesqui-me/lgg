<?php

declare(strict_types=1);

return [
    'login' => [
        'title' => 'Iniciar sesión',
        'email' => 'Correo electrónico',
        'password' => 'Contraseña',
        'remember' => 'Mantener la sesión',
        'submit' => 'Iniciar sesión',
        'failed' => 'Correo o contraseña incorrectos.',
        'suspended' => 'Esta cuenta está suspendida. Contacte con su responsable.',
        'throttled' => 'Demasiados intentos. Vuelva a intentarlo en :seconds segundos.',
    ],
    'invitation' => [
        'title' => 'Elegir su contraseña',
        'intro' => 'Bienvenido :name. Elija una contraseña para activar su cuenta.',
        'password' => 'Nueva contraseña',
        'password_confirmation' => 'Confirmar contraseña',
        'submit' => 'Activar mi cuenta',
        'invalid' => 'Este enlace ya no es válido. Pida una nueva invitación.',
        'mail_subject' => 'Su acceso a :app',
        'mail_body' => 'Hola :name, se ha creado una cuenta para usted en :app. Elija su contraseña con este enlace, válido 7 días:',
        'mail_button' => 'Elegir mi contraseña',
    ],
    'branch' => [
        'label' => 'Sucursal',
        'all' => 'Todas las sucursales',
    ],
    'forgot' => [
        'link' => '¿Olvidó su contraseña?',
        'title' => 'Contraseña olvidada',
        'intro' => 'Indique su correo electrónico: recibirá un enlace para elegir una nueva contraseña.',
        'submit' => 'Enviar el enlace',
        'sent' => 'Si existe una cuenta con esta dirección, se acaba de enviar un enlace. Revise también el correo no deseado.',
        'back' => 'Volver al inicio de sesión',
    ],
    'reset' => [
        'title' => 'Nueva contraseña',
        'intro' => 'Hola :name. Elija su nueva contraseña.',
        'submit' => 'Guardar la contraseña',
        'mail_subject' => 'Nueva contraseña para :app',
        'mail_body' => 'Hola :name, pidió cambiar su contraseña en :app. Elíjala con este enlace, válido 7 días. Si no pidió nada, ignore este correo.',
        'mail_button' => 'Elegir una nueva contraseña',
    ],
];
