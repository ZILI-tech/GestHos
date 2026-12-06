<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Demandes de congé et de permission : l'employé remplit la demande pré-générée et l'envoie directement au
     * Directeur, qui l'accorde ou la refuse. Une permission urgente (aujourd'hui ou demain) arrive en alerte rouge.
     */
    public function up(): void
    {
        Schema::create('demandes_absence', function (Blueprint $table) {
            $table->id();
            $table->string('numero', 20)->unique();                    // ABS-2026-0001
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('type', 12);                                // conge | permission
            $table->string('nature', 30);
            $table->date('date_debut');
            $table->date('date_fin');
            $table->time('heure_debut')->nullable();                   // permission de quelques heures
            $table->time('heure_fin')->nullable();
            $table->decimal('nb_jours', 5, 1);
            $table->text('motif');
            $table->string('interim', 150)->nullable();                // qui assure le remplacement
            $table->string('contact', 60)->nullable();                 // joignable pendant l'absence
            $table->boolean('urgente')->default(false);
            $table->string('statut', 12)->default('en_attente');       // en_attente | approuvee | refusee | annulee
            $table->foreignId('decision_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decision_at')->nullable();
            $table->text('decision_commentaire')->nullable();
            $table->timestamp('annulee_at')->nullable();
            $table->timestamps();
            $table->index(['statut', 'urgente']);
            $table->index(['user_id', 'date_debut']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('demandes_absence');
    }
};
