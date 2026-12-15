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

// Données personnelles laissées sans suite (pré-inscriptions de plus de 7 jours, selfies compris).
Schedule::command('clients:purge-pre-registrations')->hourly()->withoutOverlapping();
