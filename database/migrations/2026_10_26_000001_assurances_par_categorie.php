<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Assurances par catégorie d'actes :
     * - le Directeur enregistre les mutuelles et leur taux par catégorie (consultations, hospitalisation, analyses,
     *   imagerie, médicaments) ;
     * - le pharmacien indique les médicaments jamais remboursés et ceux qu'une mutuelle ne rembourse pas ;
     * - chaque ligne de facture porte sa propre part d'assurance (un nouvel acte a sa part, calculée à son ajout).
     *
     * Les factures existantes sont reprises : leur part d'assurance est répartie sur leurs lignes, au franc près,
     * sans changer aucun total ni aucun reste dû.
     */
    public function up(): void
    {
        Schema::create('mutuelles', function (Blueprint $table) {
            $table->id();
            $table->string('nom', 100)->unique();
            $table->string('description', 255)->nullable();
            foreach (['consultation', 'hospitalisation', 'laboratoire', 'imagerie', 'medicament'] as $categorie) {
                $table->unsignedTinyInteger('taux_'.$categorie)->default(0); // % pris en charge (0 = non couvert)
            }
            $table->boolean('actif')->default(true);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Médicaments qu'une mutuelle ne rembourse pas (saisis par le pharmacien)
        Schema::create('mutuelle_medicament_exclus', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mutuelle_id')->constrained('mutuelles')->cascadeOnDelete();
            $table->foreignId('medicament_stock_id')->constrained('medicament_stocks')->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['mutuelle_id', 'medicament_stock_id'], 'mutuelle_medicament_unique');
        });

        Schema::table('medicament_stocks', function (Blueprint $table) {
            $table->boolean('remboursable')->default(true)->after('visibilite_medecin');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('mutuelle_id')->nullable()->after('taux_couverture')->constrained('mutuelles')->nullOnDelete();
        });

        Schema::table('factures', function (Blueprint $table) {
            $table->foreignId('mutuelle_id')->nullable()->after('numero_assurance')->constrained('mutuelles')->nullOnDelete();
            $table->json('assurance_taux')->nullable()->after('assurance_montant_fixe'); // taux par catégorie (mode « categories »)
        });

        Schema::table('facture_lignes', function (Blueprint $table) {
            $table->string('categorie', 20)->nullable()->after('type');
            $table->unsignedBigInteger('medicament_id')->nullable()->after('categorie');
            $table->unsignedTinyInteger('taux_assurance')->nullable()->after('montant');
            $table->decimal('part_assurance', 12, 2)->default(0)->after('taux_assurance');
        });

        $this->reprendreLignes();
    }

    /** Catégorie, médicament et part d'assurance des lignes existantes. */
    protected function reprendreLignes(): void
    {
        DB::table('facture_lignes')->whereIn('type', ['consultation', 'suivi', 'acte'])->update(['categorie' => 'consultation']);
        DB::table('facture_lignes')->where('type', 'hospitalisation')->update(['categorie' => 'hospitalisation']);
        DB::table('facture_lignes')->where('type', 'medicament')->update(['categorie' => 'medicament']);
        DB::table('facture_lignes')->where('type', 'examen')->where('libelle', 'like', '%(Imagerie / Radiologie)')->update(['categorie' => 'imagerie']);
        DB::table('facture_lignes')->where('type', 'examen')->whereNull('categorie')->update(['categorie' => 'laboratoire']);
        DB::table('facture_lignes')->whereNull('categorie')->update(['categorie' => 'consultation']);

        // Médicament de chaque ligne, retrouvé par son libellé (« molécule — forme »), quand il est unique
        $parLibelle = [];
        foreach (DB::table('medicament_stocks')->select('id', 'nom_molecule', 'forme_dosage')->get() as $m) {
            $libelle = $m->nom_molecule.($m->forme_dosage ? ' — '.$m->forme_dosage : '');
            $parLibelle[$libelle] = isset($parLibelle[$libelle]) ? false : $m->id;
        }
        foreach (DB::table('facture_lignes')->where('type', 'medicament')->select('id', 'libelle')->get() as $l) {
            if (! empty($parLibelle[$l->libelle])) {
                DB::table('facture_lignes')->where('id', $l->id)->update(['medicament_id' => $parLibelle[$l->libelle]]);
            }
        }

        // Part d'assurance de la facture répartie sur ses lignes (somme identique au franc près)
        $factures = DB::table('factures')->where('statut', '!=', 'annulee')->whereNotNull('assurance_nom')->where('assurance_nom', '!=', '')
            ->select('id', 'assurance_mode', 'taux_couverture', 'part_assurance')->get();
        foreach ($factures as $f) {
            $lignes = DB::table('facture_lignes')->where('facture_id', $f->id)->orderBy('ajoutee_at')->orderBy('id')->get(['id', 'montant']);
            $cible = (float) $f->part_assurance;
            $montant = $f->assurance_mode === 'montant';
            $taux = (int) $f->taux_couverture;
            $parts = [];
            $restant = $cible;
            foreach ($lignes as $l) {
                if ($montant) {
                    $parts[$l->id] = min($restant, (float) $l->montant);
                    $restant -= $parts[$l->id];
                } else {
                    $parts[$l->id] = round((float) $l->montant * $taux / 100, 0, PHP_ROUND_HALF_UP);
                }
            }
            // Écart d'arrondi : ajusté franc par franc sur les plus grosses lignes
            $ecart = $cible - array_sum($parts);
            $ordre = $lignes->sortByDesc(fn ($l) => (float) $l->montant)->values();
            for ($tour = 0; abs($ecart) >= 0.5 && $tour < 1000 && $ordre->isNotEmpty(); $tour++) {
                $l = $ordre[$tour % $ordre->count()];
                $pas = $ecart > 0 ? min(1, $ecart) : max(-1, $ecart);
                $nouvelle = $parts[$l->id] + $pas;
                if ($nouvelle >= 0 && $nouvelle <= (float) $l->montant) {
                    $parts[$l->id] = $nouvelle;
                    $ecart -= $pas;
                }
            }
            foreach ($lignes as $l) {
                DB::table('facture_lignes')->where('id', $l->id)->update([
                    'part_assurance' => $parts[$l->id],
                    'taux_assurance' => $montant ? null : $taux,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('facture_lignes', function (Blueprint $table) {
            $table->dropColumn(['categorie', 'medicament_id', 'taux_assurance', 'part_assurance']);
        });
        Schema::table('factures', function (Blueprint $table) {
            $table->dropConstrainedForeignId('mutuelle_id');
            $table->dropColumn('assurance_taux');
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('mutuelle_id');
        });
        Schema::table('medicament_stocks', function (Blueprint $table) {
            $table->dropColumn('remboursable');
        });
        Schema::dropIfExists('mutuelle_medicament_exclus');
        Schema::dropIfExists('mutuelles');
    }
};
