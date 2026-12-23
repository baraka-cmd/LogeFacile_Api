<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| Console Routes
|--------------------------------------------------------------------------
|
| Ce fichier est utilisé pour définir vos commandes Artisan basées sur des
| closures. Vous pouvez également utiliser le Scheduler pour planifier
| l'exécution périodique de commandes.
|
*/

// ============================================
// COMMANDE INSPIRE (par défaut Laravel)
// ============================================
Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// ============================================
// SCHEDULER — TÂCHES PLANIFIÉES
// ============================================

// ============================================
// AUTRES TÂCHES À PLANIFIER (optionnel)
// ============================================

// --------------------------------------------------
// NETTOYAGE DES SESSIONS EXPIRÉES
// --------------------------------------------------
// Exécution : tous les jours à 3h du matin
// Supprime les anciens tokens Sanctum expirés
// --------------------------------------------------
Schedule::command('sanctum:prune-expired --hours=24')
    ->dailyAt('03:00')
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command('visits:send-reminders')
    ->everyMinute()
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command('notifications:dispatch-scheduled-campaigns')
    ->everyMinute()
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command('visits:expire')
    ->hourly()
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command('backups:dispatch-scheduled')
    ->everyMinute()
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command('backups:cleanup-expired')
    ->dailyAt('04:30')
    ->withoutOverlapping()
    ->onOneServer();

// --------------------------------------------------
// NETTOYAGE DES NOTIFICATIONS ANCIENNES
// --------------------------------------------------
// Exécution : tous les jours à 4h du matin
// Supprime les notifications lues de plus de 30 jours
// --------------------------------------------------
Schedule::call(function () {
    \Illuminate\Support\Facades\DB::table('notifications')
        ->whereNotNull('read_at')
        ->where('read_at', '<', now()->subDays(30))
        ->delete();
})->dailyAt('04:00')
  ->name('cleanup-old-notifications')
  ->withoutOverlapping();

// ============================================
// RÉSUMÉ DES COMMANDES PLANIFIÉES
// ============================================
//
// | Commande                          | Fréquence           | Rôle                          |
// |-----------------------------------|---------------------|-------------------------------|
// | sanctum:prune-expired             | Tous les jours 3h   | Nettoie les tokens expirés    |
// | visits:expire                     | Chaque heure        | Expire les demandes anciennes |
// | cleanup-old-notifications         | Tous les jours 4h   | Nettoie les vieilles notifs   |
//
// ⚠️ Pour voir les tâches planifiées : php artisan schedule:list
// ⚠️ Pour tester manuellement    : php artisan schedule:run
// ============================================
