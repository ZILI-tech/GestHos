<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Blocs / secteurs de l'hôpital (Urgences, Cardiologie, Pédiatrie...) créés par le Super Admin.
        Schema::create('blocs', function (Blueprint $table) {
            $table->id();
            $table->string('nom');
            $table->string('code', 20)->unique();          // ex: URG, CAR, PED
            $table->string('type', 50)->default('general'); // urgences, cardiologie, pediatrie, maternite, chirurgie, medecine_generale...
            $table->string('description')->nullable();
            $table->unsignedInteger('capacite')->default(10); // nombre de patients simultanés
            $table->string('etage', 30)->nullable();
            $table->string('couleur', 20)->default('blue');
            $table->boolean('actif')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('blocs');
    }
};
