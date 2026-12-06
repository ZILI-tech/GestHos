<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');

            // Rôle applicatif (voir App\Enums\Role). Un patient s'inscrit librement,
            // le personnel est créé exclusivement par le Super Admin.
            $table->string('role', 30)->default('patient')->index();

            // Code unique d'accès (badge / matricule) exigé sur le portail intranet.
            $table->string('code_unique_acces', 30)->nullable()->unique();

            // Bloc de rattachement (médecins principalement, optionnel pour les autres).
            $table->foreignId('bloc_id')->nullable()->constrained('blocs')->nullOnDelete();

            // Identité et coordonnées (surtout pour les patients)
            $table->string('telephone', 30)->nullable();
            $table->date('date_naissance')->nullable();
            $table->string('sexe', 1)->nullable(); // M / F
            $table->string('adresse')->nullable();
            $table->string('piece_identite', 60)->nullable();
            $table->string('groupe_sanguin', 5)->nullable();
            $table->text('allergies')->nullable();
            $table->text('antecedents')->nullable();

            // Affiliation assurance (tiers-payant)
            $table->string('assurance_nom')->nullable();
            $table->string('numero_assurance', 60)->nullable();
            $table->unsignedTinyInteger('taux_couverture')->default(0); // % pris en charge

            $table->boolean('actif')->default(true);
            $table->timestamp('derniere_connexion_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('users');
    }
};
