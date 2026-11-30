<?php

declare(strict_types=1);

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// R105 : retards signalés chaque minute (cahier §7.6, scénario 18). Service « scheduler ».
Schedule::command('orders:flag-late')->everyMinute()->withoutOverlapping();
