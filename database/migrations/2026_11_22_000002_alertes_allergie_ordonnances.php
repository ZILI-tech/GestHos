<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Contrôle des allergies par famille de médicaments : quand le médecin maintient une prescription malgré une alerte
 * (allergie déclarée par le patient), l'ordonnance garde les alertes, qui les a confirmées et quand. La pharmacie
 * les voit avant de délivrer.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ordonnances', function (Blueprint $table) {
            $table->json('allergie_alertes')->nullable()->after('notes');
            $table->foreignId('allergie_confirmee_par')->nullable()->after('allergie_alertes')->constrained('users')->nullOnDelete();
            $table->timestamp('allergie_confirmee_at')->nullable()->after('allergie_confirmee_par');
        });
    }

    public function down(): void
    {
        Schema::table('ordonnances', function (Blueprint $table) {
            $table->dropConstrainedForeignId('allergie_confirmee_par');
            $table->dropColumn(['allergie_alertes', 'allergie_confirmee_at']);
        });
    }
};
