<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * - sessions_caisse.alerte_vue_at / alerte_vue_par : caisse fermée avec moins d'espèces que le fond initial,
 *   alerte rouge (comptabilité + direction) jusqu'à ce qu'elle soit marquée comme traitée.
 * - bulletins_paie : bilan des gardes du mois (journées pointées, gardes atteignant le minimum d'heures fixé par le
 *   Directeur, heures, détail jour par jour) et gardes payées choisies par le Directeur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sessions_caisse', function (Blueprint $table) {
            $table->timestamp('alerte_vue_at')->nullable()->after('fermee_at');
            $table->foreignId('alerte_vue_par')->nullable()->after('alerte_vue_at')->constrained('users')->nullOnDelete();
        });
        Schema::table('bulletins_paie', function (Blueprint $table) {
            $table->unsignedSmallInteger('gardes_pointees')->default(0)->after('jours_garde');
            $table->unsignedSmallInteger('gardes_validees')->default(0)->after('gardes_pointees');
            $table->decimal('heures_garde', 7, 1)->default(0)->after('gardes_validees');
            $table->json('detail_gardes')->nullable()->after('heures_garde');
            $table->boolean('gardes_ajustees')->default(false)->after('detail_gardes');
        });
    }

    public function down(): void
    {
        Schema::table('bulletins_paie', function (Blueprint $table) {
            $table->dropColumn(['gardes_pointees', 'gardes_validees', 'heures_garde', 'detail_gardes', 'gardes_ajustees']);
        });
        Schema::table('sessions_caisse', function (Blueprint $table) {
            $table->dropConstrainedForeignId('alerte_vue_par');
            $table->dropColumn('alerte_vue_at');
        });
    }
};
