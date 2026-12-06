<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Référentiel CIM-11 (OMS) : recherche par code, libellé ou mots-clés en français.
        Schema::create('cim_codes', function (Blueprint $table) {
            $table->id();
            $table->string('code', 12)->unique();
            $table->string('libelle');
            $table->string('chapitre', 120)->nullable();
            $table->text('mots_cles')->nullable(); // synonymes et termes courants, séparés par des virgules
            $table->boolean('actif')->default(true);
            $table->timestamps();
            $table->index('chapitre');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cim_codes');
    }
};
