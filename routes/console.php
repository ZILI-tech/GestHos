<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Rappels de rendez-vous : le jour J et 1 h avant (aussi déclenchés automatiquement pendant l'utilisation de l'appli)
Illuminate\Support\Facades\Schedule::command('gesthos:rappels-rdv')->everyFiveMinutes()->withoutOverlapping();
