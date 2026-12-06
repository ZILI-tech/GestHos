<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Rendez-vous de suivi : chaque RDV du dossier est conservé (prévu, honoré, manqué, reprogrammé, annulé).
 * Un RDV manqué peut être reprogrammé 2 fois ; à la 3e absence le suivi s'arrête et le dossier peut être clos.
 * Le dossier garde dans prochain_rdv la date du RDV en cours (rappels, affichages existants).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rendez_vous', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dossier_id')->constrained()->cascadeOnDelete();
            $table->foreignId('medecin_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('date_prevue');
            $table->string('statut', 15)->default('prevu'); // prevu, honore, manque, reprogramme, annule
            $table->unsignedTinyInteger('reprogrammation')->default(0); // 0 = RDV d'origine, 1 et 2 = reprogrammations après absence
            $table->foreignId('precedent_id')->nullable()->constrained('rendez_vous')->nullOnDelete();
            $table->timestamp('honore_at')->nullable();
            $table->foreignId('honore_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('manque_at')->nullable();
            $table->timestamp('communique_at')->nullable();
            $table->foreignId('communique_par')->nullable()->constrained('users')->nullOnDelete();
            $table->string('communique_mode', 15)->nullable(); // telephone, appli
            $table->foreignId('cree_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['statut', 'date_prevue']);
        });

        // Rendez-vous déjà fixés sur les dossiers
        $now = now();
        DB::table('dossiers')->whereNotNull('prochain_rdv')->orderBy('id')->each(function ($d) use ($now) {
            DB::table('rendez_vous')->insert([
                'dossier_id' => $d->id, 'medecin_id' => $d->medecin_id, 'date_prevue' => $d->prochain_rdv,
                'statut' => 'prevu', 'reprogrammation' => 0, 'created_at' => $now, 'updated_at' => $now,
            ]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rendez_vous');
    }
};
