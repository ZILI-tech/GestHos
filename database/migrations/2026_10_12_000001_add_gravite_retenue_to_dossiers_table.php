<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Gravité retenue par un humain (secrétariat) : elle prime sur l'estimation du moteur de triage,
     * qui reste affichée à titre de conseil.
     */
    public function up(): void
    {
        Schema::table('dossiers', function (Blueprint $table) {
            $table->string('gravite_retenue', 20)->nullable()->after('gravite_ia');
        });

        // Jusqu'ici, l'orientation écrasait gravite_ia avec la gravité choisie par le secrétariat :
        // pour les dossiers déjà orientés, cette valeur est donc la gravité retenue.
        DB::table('dossiers')->whereNotNull('oriented_at')->whereNotNull('gravite_ia')
            ->update(['gravite_retenue' => DB::raw('gravite_ia')]);

        // Admissions directes non encore orientées : la gravité choisie à l'accueil est la gravité retenue.
        DB::table('dossiers')->whereNull('oriented_at')->whereIn('mode_admission', ['direct', 'urgence'])
            ->whereNotNull('gravite_declaree')
            ->update(['gravite_retenue' => DB::raw('gravite_declaree')]);
    }

    public function down(): void
    {
        Schema::table('dossiers', function (Blueprint $table) {
            $table->dropColumn('gravite_retenue');
        });
    }
};
