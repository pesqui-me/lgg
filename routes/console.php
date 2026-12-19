<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schedule;

// Tâches planifiées : uniquement ce qui dépend vraiment du temps (rappels, résumés).
// Aucun cron pour « faire passer » un statut (règle 7).
// Sur l'hébergement, une seule tâche cron appelle « php artisan schedule:run » chaque minute.

// File d'attente (e-mails…) : hébergement mutualisé sans processus permanent.
Schedule::command('queue:work --stop-when-empty --max-time=50 --tries=3')
    ->everyMinute()
    ->withoutOverlapping();

Schedule::command('notifications:send-digests')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('notifications:escalate')->everyFifteenMinutes()->withoutOverlapping();

// Rappels automatiques aux clients (fins d'abonnement, de pause, carnets), entre 8 h et 20 h.
Schedule::command('entitlements:send-reminders')->everyFifteenMinutes()->withoutOverlapping();

// Rappel aux clients dont l'ardoise est ouverte depuis le délai de leur salle, entre 8 h et 20 h.
Schedule::command('sales:remind-tabs')->everyFifteenMinutes()->withoutOverlapping();
// Le soir, une caisse encore ouverte prévient le gérant (une fois ; rien ne se ferme tout seul).
Schedule::command('sales:remind-cash')->everyFifteenMinutes()->withoutOverlapping();
// L'argent gardé « en main » au-delà du délai de sa salle prévient la direction (une fois par jour).
Schedule::command('finance:remind-held')->hourly()->withoutOverlapping();
Schedule::command('finance:remind-bills')->hourly()->withoutOverlapping();
// Réservations du site dont le délai est passé sans paiement : le gérant est prévenu une fois.
Schedule::command('site:alert-reservations')->everyFifteenMinutes()->withoutOverlapping();

// Point du lundi au gérant et à la direction, à partir de 8 h (heure de chaque succursale).
Schedule::command('entitlements:weekly-report')->everyFifteenMinutes()->withoutOverlapping();

// Données personnelles laissées sans suite (pré-inscriptions de plus de 7 jours, selfies compris).
Schedule::command('clients:purge-pre-registrations')->hourly()->withoutOverlapping();
