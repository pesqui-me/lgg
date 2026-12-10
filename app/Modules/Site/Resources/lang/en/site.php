<?php

declare(strict_types=1);

return [
    'nav' => [
        'label' => 'Main navigation',
        'clubs' => 'Our clubs',
        'offers' => 'Offers',
        'contact' => 'Contact',
        'language' => 'Language',
    ],
    'defaults' => [
        'hero_title' => 'Train. Move. Live.',
        'hero_subtitle' => 'Well-equipped clubs, coaches on hand and simple memberships. Pick your club and start today.',
        'about' => 'We welcome every level, from your first workout to competition prep. Our teams support you at every session.',
    ],
    'home' => [
        'cta_offers' => 'See offers',
        'cta_clubs' => 'Find a club',
        'clubs_title' => 'Our clubs',
        'no_club' => 'Our clubs are coming soon.',
        'see_club' => 'Offers and info',
        'offers_title' => 'Our offers',
        'offers_from' => 'Prices at :club. Each club sets its own prices.',
        'no_offer' => 'Offers will be online soon.',
        'all_offers' => 'All offers',
        'about_title' => 'What is :brand?',
    ],
    'offer' => [
        'buy' => 'Buy',
        'all_clubs' => 'Access to all our clubs',
        'one_club' => 'Access to :club',
    ],
    'club' => [
        'offers_title' => 'Offers at this club',
        'buy_at_desk' => 'Online payment is coming soon: sign up at the club\'s front desk.',
    ],
    'purchase' => [
        'title' => 'Buy',
        'your_details' => 'Your details',
        'details_hint' => 'We use them to send your receipt and welcome you at the club.',
        'name' => 'Full name',
        'email' => 'Email',
        'phone' => 'Phone',
        'phone_hint' => 'Your Mobile Money number if you pay with Mobile Money.',
        'continue' => 'Pay :amount',
        'wait' => 'One moment…',
    ],
    'order' => [
        'title' => 'Your order',
        'paid' => 'Payment confirmed',
        'thanks' => 'Thank you, :name!',
        'code_label' => 'Your order code',
        'next' => 'Show this code at the :club front desk to activate your access.',
        'email_sent' => 'A receipt was sent to :email.',
        'pending' => 'Payment pending',
        'pending_title' => 'Waiting for confirmation',
        'pending_hint' => 'If you have just paid, confirmation arrives in a few moments: refresh the page. Otherwise you can resume the payment.',
        'pay' => 'Resume payment',
        'offer' => 'Offer',
        'club' => 'Club',
        'amount' => 'Amount',
    ],
    'receipt' => [
        'subject' => ':brand — your receipt :code',
        'title' => 'Thank you, :name!',
        'intro' => 'Your payment to :brand is confirmed.',
        'button' => 'View my order',
    ],
    'footer' => [
        'tagline' => 'Sport, together.',
        'powered' => 'Powered by NOGYM',
    ],
    'studio' => [
        'nav' => 'Website studio',
        'title' => 'Website studio',
        'intro' => 'The home page texts, in each language. An empty field uses the default text.',
        'view' => 'View website',
        'saved' => 'Texts saved.',
        'save' => 'Save',
        'default_hint' => 'Default: “:text”',
        'fields' => [
            'hero_title' => 'Main title',
            'hero_subtitle' => 'Subtitle',
            'about' => 'About',
        ],
    ],
    'errors' => [
        'offer_unavailable' => 'This offer is no longer sold at this club.',
        'payment_unavailable' => 'Online payment is not available right now. You can sign up at the club\'s front desk.',
        'too_many' => 'Too many attempts. Try again in an hour or contact the club.',
    ],
];
