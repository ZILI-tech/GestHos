<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Vente au comptoir de la pharmacie (médicaments sans ordonnance, à un patient ou à toute autre personne).
 *
 * Le pharmacien prépare la vente (sortie de stock FEFO), la caisse l'encaisse sur une facture « comptoir »
 * (sans dossier patient), puis le pharmacien remet les médicaments. Une vente non payée peut être annulée :
 * les quantités reviennent dans leurs lots d'origine.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Une facture de vente au comptoir n'est rattachée à aucun dossier patient
        Schema::table('factures', function (Blueprint $table) {
            $table->dropForeign(['dossier_id']);
        });
        Schema::table('factures', function (Blueprint $table) {
            $table->unsignedBigInteger('dossier_id')->nullable()->change();
            $table->foreign('dossier_id')->references('id')->on('dossiers')->cascadeOnDelete();
        });

        Schema::create('ventes_comptoir', function (Blueprint $table) {
            $table->id();
            $table->string('numero', 30)->unique(); // VTE-2026-000001
            $table->foreignId('facture_id')->nullable()->constrained('factures')->nullOnDelete();
            $table->foreignId('pharmacien_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('client_nom');
            $table->string('client_telephone', 30)->nullable();
            $table->string('allergies', 500)->nullable();
            $table->json('alertes_allergie')->nullable();
            $table->decimal('total', 12, 2)->default(0);
            $table->string('statut', 20)->default('a_payer'); // a_payer, payee, remise, annulee
            $table->timestamp('payee_at')->nullable();
            $table->timestamp('remise_at')->nullable();
            $table->foreignId('remise_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('annulee_at')->nullable();
            $table->foreignId('annulee_par')->nullable()->constrained('users')->nullOnDelete();
            $table->string('motif_annulation')->nullable();
            $table->timestamps();
        });

        Schema::table('mouvements_stock', function (Blueprint $table) {
            $table->foreignId('vente_comptoir_id')->nullable()->after('ordonnance_id')->constrained('ventes_comptoir')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('mouvements_stock', function (Blueprint $table) {
            $table->dropConstrainedForeignId('vente_comptoir_id');
        });
        Schema::dropIfExists('ventes_comptoir');

        // Les factures de comptoir n'ont pas de dossier : elles disparaissent avec la fonctionnalité
        \Illuminate\Support\Facades\DB::table('factures')->whereNull('dossier_id')->delete();
        Schema::table('factures', function (Blueprint $table) {
            $table->dropForeign(['dossier_id']);
        });
        Schema::table('factures', function (Blueprint $table) {
            $table->unsignedBigInteger('dossier_id')->nullable(false)->change();
            $table->foreign('dossier_id')->references('id')->on('dossiers')->cascadeOnDelete();
        });
    }
};
