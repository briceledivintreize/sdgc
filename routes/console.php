<?php

declare(strict_types=1);

use App\Modules\Operations\Health\HealthCheck;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// R105 : retards signalés chaque minute (cahier §7.6, scénario 18). Service « scheduler ».
Schedule::command('orders:flag-late')->everyMinute()->withoutOverlapping();

// docs/14 : battement de l'ordonnanceur (R178), santé (R179), sauvegarde quotidienne (R172)
// et restauration de contrôle hebdomadaire (R175). Heures en UTC.
Schedule::call(fn () => Cache::put(HealthCheck::HEARTBEAT_KEY, now('UTC')->toIso8601String(), 3600))
    ->everyMinute()->name('operations:heartbeat');
Schedule::command('sgdc:health --alert')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('sgdc:backup:run')->dailyAt('02:30')->withoutOverlapping(180)->onOneServer();
Schedule::command('sgdc:backup:verify')->weeklyOn(0, '04:00')->withoutOverlapping(180)->onOneServer();

// docs/15 R188 : conservation des données personnelles (décision D7), chaque jour.
Schedule::command('sgdc:data:retention')->dailyAt('03:30')->withoutOverlapping(60)->onOneServer();
