<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Sur MySQL 5.7 et MariaDB < 10.10 (réglage explicit_defaults_for_timestamp=OFF), la première colonne TIMESTAMP
     * non nulle d'une table reçoit implicitement ON UPDATE CURRENT_TIMESTAMP : l'heure d'arrivée d'une garde (qui sert
     * au calcul des primes de garde) ou d'ouverture d'une session de caisse était remplacée par l'heure de la
     * modification suivante (départ, clôture). Un défaut explicite supprime cette mise à jour automatique.
     * Sur MySQL 8 et MariaDB ≥ 10.10, seul le défaut est ajouté (sans effet pour l'application).
     */
    public function up(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        Schema::table('gardes', function (Blueprint $table) {
            $table->timestamp('arrivee_at')->useCurrent()->change();
        });

        Schema::table('sessions_caisse', function (Blueprint $table) {
            $table->timestamp('ouverte_at')->useCurrent()->change();
        });
    }

    public function down(): void
    {
        // Rien à défaire : le défaut explicite est sans inconvénient.
    }
};
