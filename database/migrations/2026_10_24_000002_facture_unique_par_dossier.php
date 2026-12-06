<?php

use App\Models\Facture;
use App\Services\FacturationService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Une seule facture par dossier, qui s'enrichit au fil des actes :
 * - facture_lignes.ajoutee_at : date d'ajout de chaque acte (lots horodatés) ;
 * - facture_evenements : historique de la facture (émission, nouveaux actes, paiements, assurance) avec la situation
 *   après chaque opération (total, payé, reste) ;
 * - paiements.total_facture_apres / reste_du_apres : situation figée au moment du paiement (reçu exact même si la
 *   facture s'enrichit ensuite).
 *
 * Rattrapage : les factures complémentaires déjà émises sont regroupées dans la première facture du dossier
 * (lignes et paiements déplacés, numéros de reçu conservés), puis l'historique de chaque facture est reconstitué.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('facture_lignes', function (Blueprint $table) {
            $table->timestamp('ajoutee_at')->nullable()->after('montant');
        });
        Schema::table('paiements', function (Blueprint $table) {
            $table->decimal('total_facture_apres', 12, 2)->nullable()->after('reference');
            $table->decimal('reste_du_apres', 12, 2)->nullable()->after('total_facture_apres');
        });
        Schema::create('facture_evenements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facture_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20); // emission, ajout, paiement, assurance, regroupement
            $table->string('libelle');
            $table->decimal('montant', 12, 2)->default(0);
            $table->decimal('total_apres', 12, 2);
            $table->decimal('part_assurance_apres', 12, 2)->default(0);
            $table->decimal('paye_apres', 12, 2)->default(0);
            $table->decimal('reste_du_apres', 12, 2)->default(0);
            $table->json('details')->nullable();
            $table->foreignId('paiement_id')->nullable()->constrained('paiements')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['facture_id', 'created_at']);
        });

        DB::table('facture_lignes')->whereNull('ajoutee_at')->update([
            'ajoutee_at' => DB::raw('(SELECT COALESCE(f.emise_at, f.created_at) FROM factures f WHERE f.id = facture_lignes.facture_id)'),
        ]);

        $service = app(FacturationService::class);

        // Regroupement des factures complémentaires dans la première facture du dossier
        $dossiers = DB::table('factures')->where('statut', '!=', 'annulee')->select('dossier_id')
            ->groupBy('dossier_id')->havingRaw('COUNT(*) > 1')->pluck('dossier_id');
        foreach ($dossiers as $dossierId) {
            $service->regrouperFactures((int) $dossierId);
        }

        // Historique de chaque facture et situation figée sur chaque reçu
        Facture::where('statut', '!=', 'annulee')->with('lignes')->orderBy('id')->each(function (Facture $f) use ($service) {
            $service->reconstituerHistorique($f);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('facture_evenements');
        Schema::table('paiements', function (Blueprint $table) {
            $table->dropColumn(['total_facture_apres', 'reste_du_apres']);
        });
        Schema::table('facture_lignes', function (Blueprint $table) {
            $table->dropColumn('ajoutee_at');
        });
    }
};
