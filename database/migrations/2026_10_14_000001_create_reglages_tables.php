<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tarifs et réglages gérés par le Directeur depuis l'application (page « Tarifs & réglages ») :
     * paramètres généraux, catalogue des examens et catégories d'hospitalisation (tarif par nuitée).
     */
    public function up(): void
    {
        // Paramètres généraux : une ligne par paramètre modifié ; sans ligne, la valeur du fichier .env / config s'applique
        Schema::create('parametres', function (Blueprint $table) {
            $table->id();
            $table->string('cle', 60)->unique();
            $table->text('valeur')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('examens_catalogue', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20);                       // laboratoire | radiologie
            $table->string('libelle', 150);
            $table->decimal('prix', 12, 2)->default(0);
            $table->boolean('actif')->default(true);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['type', 'libelle']);
        });

        Schema::create('categories_hospitalisation', function (Blueprint $table) {
            $table->id();
            $table->string('nom', 100)->unique();
            $table->decimal('tarif_nuitee', 12, 2);
            $table->string('description', 255)->nullable();
            $table->boolean('par_defaut')->default(false);
            $table->boolean('actif')->default(true);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('lits', function (Blueprint $table) {
            $table->foreignId('categorie_hospitalisation_id')->nullable()->after('chambre')
                ->constrained('categories_hospitalisation')->nullOnDelete();
        });

        // Reprise du catalogue d'examens jusqu'ici écrit dans le code (montants en FCFA)
        $catalogue = [
            'laboratoire' => [
                'NFS (Numération Formule Sanguine)' => 5000, 'Glycémie à jeun' => 2000, 'Goutte épaisse / Test paludisme' => 2500,
                'CRP' => 4000, 'Bilan rénal (créatinine, urée)' => 6000, 'Bilan hépatique' => 8000, 'Groupe sanguin + Rhésus' => 3000,
                'Sérologie VIH' => 3000, 'ECBU (analyse d\'urine)' => 5000, 'Test de grossesse (β-HCG)' => 3000,
            ],
            'radiologie' => [
                'Radiographie thorax' => 10000, 'Radiographie membre' => 8000, 'Échographie abdominale' => 15000,
                'Échographie obstétricale' => 15000, 'Scanner (TDM)' => 60000, 'ECG' => 7000,
            ],
        ];
        $maintenant = now();
        foreach ($catalogue as $type => $examens) {
            foreach ($examens as $libelle => $prix) {
                DB::table('examens_catalogue')->insert([
                    'type' => $type, 'libelle' => $libelle, 'prix' => $prix, 'actif' => true,
                    'created_at' => $maintenant, 'updated_at' => $maintenant,
                ]);
            }
        }

        // Catégorie par défaut : le tarif de nuitée utilisé jusqu'ici (GESTHOS_TARIF_NUITEE)
        DB::table('categories_hospitalisation')->insert([
            'nom' => 'Hospitalisation standard',
            'tarif_nuitee' => (int) config('gesthos.tarif_nuitee', 15000),
            'description' => 'Tarif appliqué aux lits sans catégorie particulière.',
            'par_defaut' => true, 'actif' => true,
            'created_at' => $maintenant, 'updated_at' => $maintenant,
        ]);
    }

    public function down(): void
    {
        Schema::table('lits', function (Blueprint $table) {
            $table->dropConstrainedForeignId('categorie_hospitalisation_id');
        });
        Schema::dropIfExists('categories_hospitalisation');
        Schema::dropIfExists('examens_catalogue');
        Schema::dropIfExists('parametres');
    }
};
