<?php

declare(strict_types=1);

return [
    'nav' => [
        'label' => 'Navegación principal',
        'clubs' => 'Nuestros clubes',
        'offers' => 'Ofertas',
        'contact' => 'Contacto',
        'language' => 'Idioma',
    ],
    'defaults' => [
        'hero_title' => 'Entrena. Muévete. Vive.',
        'hero_subtitle' => 'Clubes bien equipados, entrenadores presentes y abonos sencillos. Elija su club y empiece hoy.',
        'about' => 'Acogemos todos los niveles, del primer entrenamiento a la preparación para competir. Nuestros equipos le acompañan en cada sesión.',
    ],
    'home' => [
        'cta_offers' => 'Ver ofertas',
        'cta_clubs' => 'Encontrar un club',
        'clubs_title' => 'Nuestros clubes',
        'no_club' => 'Nuestros clubes llegarán pronto.',
        'see_club' => 'Ofertas e información',
        'offers_title' => 'Nuestras ofertas',
        'offers_from' => 'Precios en :club. Cada club fija sus precios.',
        'no_offer' => 'Las ofertas estarán pronto en línea.',
        'all_offers' => 'Todas las ofertas',
        'about_title' => '¿Qué es :brand?',
    ],
    'offer' => [
        'buy' => 'Comprar',
        'all_clubs' => 'Acceso a todos nuestros clubes',
        'one_club' => 'Acceso a :club',
    ],
    'club' => [
        'offers_title' => 'Ofertas de este club',
        'buy_at_desk' => 'El pago en línea llegará pronto: inscríbase en la recepción del club.',
    ],
    'purchase' => [
        'title' => 'Comprar',
        'your_details' => 'Sus datos',
        'details_hint' => 'Sirven para enviarle el recibo y recibirle en el club.',
        'name' => 'Nombre y apellidos',
        'email' => 'Correo electrónico',
        'phone' => 'Teléfono',
        'phone_hint' => 'Su número Mobile Money si paga con Mobile Money.',
        'continue' => 'Pagar :amount',
        'wait' => 'Un momento…',
    ],
    'order' => [
        'title' => 'Su pedido',
        'paid' => 'Pago confirmado',
        'thanks' => '¡Gracias, :name!',
        'code_label' => 'Su código de pedido',
        'next' => 'Muestre este código en la recepción de :club para activar su acceso.',
        'email_sent' => 'Se envió un recibo a :email.',
        'pending' => 'Pago pendiente',
        'pending_title' => 'Esperamos la confirmación',
        'pending_hint' => 'Si acaba de pagar, la confirmación llegará en unos instantes: recargue la página. Si no, puede retomar el pago.',
        'pay' => 'Retomar el pago',
        'offer' => 'Oferta',
        'club' => 'Club',
        'amount' => 'Importe',
    ],
    'receipt' => [
        'subject' => ':brand — su recibo :code',
        'title' => '¡Gracias, :name!',
        'intro' => 'Su pago a :brand está confirmado.',
        'button' => 'Ver mi pedido',
    ],
    'footer' => [
        'tagline' => 'El deporte, juntos.',
        'powered' => 'Funciona con NOGYM',
    ],
    'studio' => [
        'nav' => 'Estudio del sitio',
        'title' => 'Estudio del sitio',
        'intro' => 'Los textos de la página de inicio en cada idioma. Un campo vacío usa el texto por defecto.',
        'view' => 'Ver el sitio',
        'saved' => 'Textos guardados.',
        'save' => 'Guardar',
        'default_hint' => 'Por defecto: «:text»',
        'fields' => [
            'hero_title' => 'Título principal',
            'hero_subtitle' => 'Subtítulo',
            'about' => 'Acerca de',
        ],
    ],
    'errors' => [
        'offer_unavailable' => 'Esta oferta ya no se vende en este club.',
        'payment_unavailable' => 'El pago en línea no está disponible ahora. Puede inscribirse en la recepción del club.',
        'too_many' => 'Demasiados intentos. Inténtelo dentro de una hora o contacte con el club.',
    ],
];
