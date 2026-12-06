<?php

namespace App\Console\Commands;

use App\Services\RappelRendezVousService;
use Illuminate\Console\Command;

class RappelsRendezVous extends Command
{
    protected $signature = 'gesthos:rappels-rdv';

    protected $description = 'Envoie les rappels de rendez-vous (jour J et 1 h avant) au médecin et au patient';

    public function handle(RappelRendezVousService $service): int
    {
        $n = $service->envoyer();
        $this->info($n.' rappel(s) envoyé(s).');

        return self::SUCCESS;
    }
}
