<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Le libellé d'une entrée du journal d'activité était limité à 255 caractères : une modification détaillée
     * (grille salariale avec diplômes, réglages…) faisait échouer l'enregistrement. Il passe en texte long.
     */
    public function up(): void
    {
        Schema::table('journal_activites', function (Blueprint $table) {
            $table->text('description')->change();
        });
    }

    public function down(): void
    {
        Schema::table('journal_activites', function (Blueprint $table) {
            $table->string('description')->change();
        });
    }
};
