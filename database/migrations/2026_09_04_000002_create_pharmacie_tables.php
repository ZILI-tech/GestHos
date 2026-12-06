<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Référentiel des médicaments et stock central.
        Schema::create('medicament_stocks', function (Blueprint $table) {
            $table->id();
            $table->string('code_barre', 40)->nullable()->unique();
            $table->string('nom_molecule');
            $table->string('forme_dosage')->nullable();       // Comprimé 500mg, Sirop 100ml...
            $table->string('categorie', 60)->nullable();      // antalgique, antibiotique...
            $table->integer('qte_stock_centrale')->default(0);
            $table->integer('seuil_alerte_rupture')->default(10);
            $table->decimal('prix_unitaire', 12, 2)->default(0); // prix de vente facturé au patient
            $table->boolean('visibilite_medecin')->default(true);
            $table->timestamps();
        });

        // Lots (traçabilité, FEFO : premier périmé, premier sorti).
        Schema::create('medicament_lots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('medicament_stock_id')->constrained('medicament_stocks')->cascadeOnDelete();
            $table->string('numero_lot', 60);
            $table->integer('quantite_initiale')->default(0);
            $table->integer('quantite');
            $table->date('date_expiration');
            $table->decimal('prix_achat', 12, 2)->nullable();
            $table->string('fournisseur')->nullable();
            $table->timestamps();
            $table->index(['medicament_stock_id', 'date_expiration']);
        });

        // Ordonnances émises par les médecins, transmises automatiquement à la pharmacie.
        Schema::create('ordonnances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dossier_id')->constrained('dossiers')->cascadeOnDelete();
            $table->foreignId('medecin_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('statut', 20)->default('en_attente'); // en_attente, partielle, delivree, annulee
            $table->text('notes')->nullable();
            $table->foreignId('delivree_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('delivree_at')->nullable();
            $table->timestamps();
        });

        Schema::create('ordonnance_lignes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ordonnance_id')->constrained('ordonnances')->cascadeOnDelete();
            $table->foreignId('medicament_stock_id')->constrained('medicament_stocks')->restrictOnDelete();
            $table->unsignedInteger('quantite');
            $table->unsignedInteger('quantite_delivree')->default(0);
            $table->string('posologie')->nullable();
            $table->string('duree', 60)->nullable();
            $table->timestamps();
        });

        // Mouvements de stock (entrée, sortie, périmé, ajustement) avec lot et ordonnance d'origine.
        Schema::create('mouvements_stock', function (Blueprint $table) {
            $table->id();
            $table->foreignId('medicament_stock_id')->constrained('medicament_stocks')->cascadeOnDelete();
            $table->foreignId('medicament_lot_id')->nullable()->constrained('medicament_lots')->nullOnDelete();
            $table->foreignId('ordonnance_id')->nullable()->constrained('ordonnances')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type_mouvement', 20); // entree, sortie, perime, ajustement
            $table->integer('quantite');
            $table->string('motif')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mouvements_stock');
        Schema::dropIfExists('ordonnance_lignes');
        Schema::dropIfExists('ordonnances');
        Schema::dropIfExists('medicament_lots');
        Schema::dropIfExists('medicament_stocks');
    }
};
