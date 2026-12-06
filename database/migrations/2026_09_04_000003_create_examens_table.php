<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Demandes d'examens (laboratoire / imagerie) transmises automatiquement au plateau technique.
        Schema::create('demandes_examens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dossier_id')->constrained('dossiers')->cascadeOnDelete();
            $table->foreignId('medecin_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type', 20)->default('laboratoire'); // laboratoire, radiologie
            $table->string('libelle');                          // NFS, Glycémie, Radio thorax...
            $table->text('details')->nullable();
            $table->string('priorite', 20)->default('normale'); // normale, urgente
            $table->string('statut', 20)->default('en_attente'); // en_attente, en_cours, publiee, annulee
            $table->decimal('prix', 12, 2)->default(0);
            $table->text('resultat')->nullable();
            $table->text('interpretation')->nullable();
            $table->string('fichier_path')->nullable();          // compte-rendu / image DICOM exportée
            $table->foreignId('laborantin_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('prise_en_charge_at')->nullable();
            $table->timestamp('publiee_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('demandes_examens');
    }
};
