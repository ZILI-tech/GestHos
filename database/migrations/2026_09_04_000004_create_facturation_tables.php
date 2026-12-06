<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Sessions de caisse : ouverture / fermeture par agent, réconciliation journalière.
        Schema::create('sessions_caisse', function (Blueprint $table) {
            $table->id();
            $table->foreignId('caissier_id')->constrained('users')->cascadeOnDelete();
            $table->string('statut', 20)->default('ouverte'); // ouverte, fermee
            $table->decimal('fond_initial', 12, 2)->default(0);
            $table->decimal('total_encaisse', 12, 2)->default(0);
            $table->decimal('montant_compte', 12, 2)->nullable(); // espèces comptées à la fermeture
            $table->decimal('ecart', 12, 2)->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('ouverte_at');
            $table->timestamp('fermee_at')->nullable();
            $table->timestamps();
        });

        // Facture unifiée d'un dossier : consultation, médicaments, examens, hospitalisation.
        Schema::create('factures', function (Blueprint $table) {
            $table->id();
            $table->string('numero', 30)->unique(); // FAC-2026-000001
            $table->foreignId('dossier_id')->constrained('dossiers')->cascadeOnDelete();
            $table->foreignId('emise_par')->nullable()->constrained('users')->nullOnDelete();
            $table->decimal('total', 12, 2)->default(0);
            $table->unsignedTinyInteger('taux_couverture')->default(0);
            $table->decimal('part_assurance', 12, 2)->default(0);
            $table->decimal('reste_a_charge', 12, 2)->default(0);
            $table->decimal('montant_paye', 12, 2)->default(0);
            $table->string('statut', 20)->default('emise'); // emise, partielle, payee, annulee
            $table->string('assurance_nom')->nullable();
            $table->string('numero_assurance', 60)->nullable();
            $table->timestamp('emise_at')->nullable();
            $table->timestamp('payee_at')->nullable();
            $table->timestamps();
        });

        Schema::create('facture_lignes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facture_id')->constrained('factures')->cascadeOnDelete();
            $table->string('type', 30); // consultation, medicament, examen, hospitalisation, acte
            $table->string('libelle');
            $table->unsignedInteger('quantite')->default(1);
            $table->decimal('prix_unitaire', 12, 2)->default(0);
            $table->decimal('montant', 12, 2)->default(0);
            $table->timestamps();
        });

        // Paiements multi-modes rattachés à une session de caisse.
        Schema::create('paiements', function (Blueprint $table) {
            $table->id();
            $table->string('numero_recu', 30)->unique(); // REC-2026-000001
            $table->foreignId('facture_id')->constrained('factures')->cascadeOnDelete();
            $table->foreignId('session_caisse_id')->nullable()->constrained('sessions_caisse')->nullOnDelete();
            $table->foreignId('caissier_id')->nullable()->constrained('users')->nullOnDelete();
            $table->decimal('montant', 12, 2);
            $table->string('mode', 20); // especes, carte, mobile_money, cheque, virement
            $table->string('reference', 80)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('paiements');
        Schema::dropIfExists('facture_lignes');
        Schema::dropIfExists('factures');
        Schema::dropIfExists('sessions_caisse');
    }
};
