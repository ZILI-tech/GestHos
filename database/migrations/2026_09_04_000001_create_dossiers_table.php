<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Dossier patient unique = une prise en charge complète (du pré-enregistrement à la clôture).
        Schema::create('dossiers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained('users')->cascadeOnDelete();

            // Code d'accès unique (QR Code) + PIN présentés au secrétariat.
            $table->string('code_acces', 20)->unique();
            $table->string('pin', 6);

            $table->string('statut', 30)->default('pre_enregistre')->index(); // App\Enums\StatutDossier
            $table->string('mode_admission', 20)->default('en_ligne');       // en_ligne, direct, urgence
            $table->string('motif_admission')->nullable();
            $table->string('accompagnant')->nullable();

            // Triage : gravité déclarée par le patient, gravité évaluée par le moteur IA, bloc suggéré.
            $table->string('gravite_declaree', 20)->nullable();
            $table->string('gravite_ia', 20)->nullable();
            $table->unsignedTinyInteger('score_ia')->nullable();
            $table->foreignId('bloc_suggere_id')->nullable()->constrained('blocs')->nullOnDelete();
            $table->text('justification_ia')->nullable();

            // Orientation et prise en charge
            $table->foreignId('bloc_id')->nullable()->constrained('blocs')->nullOnDelete();
            $table->foreignId('medecin_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('secretaire_id')->nullable()->constrained('users')->nullOnDelete();

            // Contenu médical
            $table->text('observations')->nullable();
            $table->text('diagnostic')->nullable();
            $table->string('code_cim', 20)->nullable();     // Codification CIM-11
            $table->string('libelle_cim')->nullable();
            $table->text('compte_rendu')->nullable();
            $table->dateTime('prochain_rdv')->nullable();
            $table->text('consignes_sortie')->nullable();

            // Horodatage du parcours
            $table->timestamp('admitted_at')->nullable();
            $table->timestamp('oriented_at')->nullable();
            $table->timestamp('taken_at')->nullable();
            $table->timestamp('statut_medical_at')->nullable();
            $table->timestamp('closed_at')->nullable();

            $table->timestamps();
        });

        // Symptômes déclarés (un dossier peut en regrouper plusieurs, saisis ou dictés).
        Schema::create('symptomes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dossier_id')->constrained('dossiers')->cascadeOnDelete();
            $table->text('description');
            $table->date('date_apparition')->nullable();
            $table->string('gravite', 20)->default('moyenne');
            $table->string('source', 20)->default('clavier'); // clavier, dictee, secretariat
            $table->timestamps();
        });

        // Carnet de soins infirmiers : constantes vitales et administrations.
        Schema::create('constantes_vitales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dossier_id')->constrained('dossiers')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedSmallInteger('tension_systolique')->nullable();
            $table->unsignedSmallInteger('tension_diastolique')->nullable();
            $table->decimal('temperature', 4, 1)->nullable();
            $table->unsignedSmallInteger('pouls')->nullable();
            $table->decimal('glycemie', 5, 2)->nullable();
            $table->unsignedTinyInteger('saturation')->nullable();
            $table->decimal('poids', 5, 1)->nullable();
            $table->text('note')->nullable();
            $table->timestamps();
        });

        // Lits par bloc (Module 4 - ADT).
        Schema::create('lits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bloc_id')->constrained('blocs')->cascadeOnDelete();
            $table->string('numero', 20);
            $table->string('chambre', 20)->nullable();
            $table->string('statut', 20)->default('libre'); // libre, occupe, desinfection, maintenance
            $table->foreignId('dossier_id')->nullable()->constrained('dossiers')->nullOnDelete();
            $table->timestamp('occupe_depuis')->nullable();
            $table->timestamps();
            $table->unique(['bloc_id', 'numero']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lits');
        Schema::dropIfExists('constantes_vitales');
        Schema::dropIfExists('symptomes');
        Schema::dropIfExists('dossiers');
    }
};
