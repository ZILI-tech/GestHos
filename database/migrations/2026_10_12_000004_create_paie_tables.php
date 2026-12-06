<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Gestion des salaires : grille salariale (fixée par le Directeur, consultée par le comptable),
     * historique horodaté des modifications, paie mensuelle (primes de garde, primes, retenues, avances),
     * avances sur salaire soumises au Directeur.
     */
    public function up(): void
    {
        // Dossier salarial de chaque employé — seul le Super Admin peut le modifier.
        Schema::create('profils_salariaux', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->decimal('salaire_base', 12, 2)->default(0);
            $table->decimal('prime_garde_unitaire', 12, 2)->default(0); // prime par jour de garde
            $table->boolean('inclus_paie')->default(true);
            // Paramètres utilisés par l'assistant IA de suggestion de salaire
            $table->string('niveau_etude', 20)->nullable();
            $table->text('diplomes')->nullable();
            $table->string('statut_emploi', 20)->default('cdi');
            $table->unsignedTinyInteger('annees_experience')->default(0);
            $table->date('date_embauche')->nullable();
            $table->string('responsabilite', 20)->default('aucune');
            $table->unsignedTinyInteger('temps_travail')->default(100); // en %
            $table->string('specialite')->nullable();
            // Versement
            $table->string('mode_versement', 20)->default('virement');
            $table->string('coordonnees_versement')->nullable(); // RIB, n° Mobile Money…
            $table->text('notes')->nullable();
            $table->foreignId('modifie_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Historique immuable des modifications de la grille salariale (horodatage serveur).
        Schema::create('historique_salaires', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('modifie_par')->nullable()->constrained('users')->nullOnDelete();
            $table->json('changements'); // champ => [ancienne valeur, nouvelle valeur]
            $table->string('motif')->nullable();
            $table->string('source', 20)->default('manuel'); // manuel, ia (suggestion appliquée)
            $table->timestamp('created_at')->useCurrent();
        });

        // Paie d'un mois : générée par le comptable, validée par le Directeur, annoncée par le comptable.
        Schema::create('periodes_paie', function (Blueprint $table) {
            $table->id();
            $table->date('mois')->unique(); // premier jour du mois
            $table->string('statut', 20)->default('brouillon'); // brouillon, soumise, validee, cloturee
            $table->foreignId('generee_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('generee_at')->nullable();
            $table->foreignId('soumise_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('soumise_at')->nullable();
            $table->foreignId('validee_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('validee_at')->nullable();
            $table->timestamp('cloturee_at')->nullable();
            $table->text('commentaire')->nullable(); // motif d'un renvoi pour correction
            $table->timestamps();
        });

        // Ligne de paie (bulletin) d'un employé pour un mois.
        Schema::create('bulletins_paie', function (Blueprint $table) {
            $table->id();
            $table->foreignId('periode_paie_id')->constrained('periodes_paie')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('fonction', 30)->nullable();
            $table->decimal('salaire_base', 12, 2)->default(0);
            $table->unsignedSmallInteger('jours_garde')->default(0);
            $table->decimal('prime_garde_unitaire', 12, 2)->default(0);
            $table->decimal('prime_garde', 12, 2)->default(0);
            $table->decimal('prime', 12, 2)->default(0);          // ajoutée par le Directeur
            $table->string('prime_motif')->nullable();
            $table->decimal('retenue', 12, 2)->default(0);        // soustraction décidée par le Directeur
            $table->string('retenue_motif')->nullable();
            $table->decimal('avances', 12, 2)->default(0);        // avances sur salaire accordées, défalquées
            $table->decimal('net_a_payer', 12, 2)->default(0);
            $table->date('date_disponibilite')->nullable();       // fixée par le Directeur (calendrier)
            $table->string('statut', 20)->default('calcule');     // calcule, valide, annonce
            $table->string('mode_versement', 20)->nullable();
            $table->foreignId('ajuste_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('ajuste_at')->nullable();
            $table->foreignId('annonce_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('annonce_at')->nullable();
            $table->timestamps();
            $table->unique(['periode_paie_id', 'user_id']);
        });

        // Avances sur salaire : demande transmise par le comptable, décision du Directeur, retenue sur la paie.
        Schema::create('avances_salaire', function (Blueprint $table) {
            $table->id();
            $table->string('numero', 30)->unique(); // AVS-2026-0001
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->decimal('montant', 12, 2);
            $table->text('motif')->nullable();
            $table->date('mois_retenue'); // mois de paie sur lequel l'avance est défalquée
            $table->decimal('salaire_reference', 12, 2)->default(0);
            $table->string('statut', 20)->default('en_attente'); // en_attente, approuvee, refusee, deduite
            $table->foreignId('demandee_par')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decision_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decision_at')->nullable();
            $table->text('decision_commentaire')->nullable();
            $table->foreignId('versee_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('versee_at')->nullable();
            $table->string('mode_versement', 20)->nullable();
            $table->foreignId('bulletin_paie_id')->nullable()->constrained('bulletins_paie')->nullOnDelete();
            $table->timestamps();
            $table->index(['user_id', 'statut']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('avances_salaire');
        Schema::dropIfExists('bulletins_paie');
        Schema::dropIfExists('periodes_paie');
        Schema::dropIfExists('historique_salaires');
        Schema::dropIfExists('profils_salariaux');
    }
};
