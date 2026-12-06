<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tiers-payant saisi à la caisse : nom de l'assurance et part prise en charge,
     * exprimée soit en pourcentage, soit en montant fixe.
     */
    public function up(): void
    {
        Schema::table('factures', function (Blueprint $table) {
            // null = reprise automatique du profil du patient ; 'taux' ou 'montant' = saisi à la caisse
            $table->string('assurance_mode', 10)->nullable()->after('numero_assurance');
            $table->decimal('assurance_montant_fixe', 12, 2)->nullable()->after('assurance_mode');
            $table->foreignId('assurance_saisie_par')->nullable()->after('assurance_montant_fixe')->constrained('users')->nullOnDelete();
            $table->timestamp('assurance_saisie_at')->nullable()->after('assurance_saisie_par');
        });
    }

    public function down(): void
    {
        Schema::table('factures', function (Blueprint $table) {
            $table->dropConstrainedForeignId('assurance_saisie_par');
            $table->dropColumn(['assurance_mode', 'assurance_montant_fixe', 'assurance_saisie_at']);
        });
    }
};
