<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Journal d'activité immuable (Module 7) : horodatage serveur, bloc, patient, médecin, statut.
        // Aucune mise à jour ni suppression n'est autorisée par le modèle.
        Schema::create('journal_activites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bloc_id')->nullable()->constrained('blocs')->nullOnDelete();
            $table->foreignId('dossier_id')->nullable()->constrained('dossiers')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 60)->index();       // dossier.cree, dossier.oriente, statut.qualifie, ordonnance.emise...
            $table->string('description');
            $table->string('patient_nom')->nullable();   // copie figée de l'identité au moment de l'événement
            $table->string('medecin_nom')->nullable();
            $table->string('statut_patient', 30)->nullable();
            $table->json('meta')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        // Suivi de garde du personnel (Module 8) : arrivée, départ, tâches.
        Schema::create('gardes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('bloc_id')->nullable()->constrained('blocs')->nullOnDelete();
            $table->timestamp('arrivee_at');
            $table->timestamp('depart_at')->nullable();
            $table->text('taches')->nullable();
            $table->timestamps();
        });

        // Notifications in-app (Laravel database notifications) : bloc notifié, patient informé...
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('gardes');
        Schema::dropIfExists('journal_activites');
    }
};
