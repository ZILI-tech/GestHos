<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Signatures électroniques manuscrites (tracées à l'écran) sur les documents : demande d'avance, de congé ou de
     * permission, bulletin de salaire, dossier de sortie, reçu de caisse. Une signature est définitive.
     * Chaque membre du personnel peut aussi mémoriser sa signature pour la réutiliser.
     */
    public function up(): void
    {
        Schema::create('signatures', function (Blueprint $table) {
            $table->id();
            $table->morphs('signable');
            $table->string('role', 20);                              // employe, comptable, directeur, medecin, patient…
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete(); // compte qui a recueilli la signature
            $table->string('signataire_nom', 150);
            $table->longText('image');                               // PNG (data URL)
            $table->string('empreinte', 64);                         // SHA-256 : document + signataire + image + horodatage
            $table->string('ip', 45)->nullable();
            $table->timestamp('signe_at')->useCurrent();
            $table->timestamps();
            $table->unique(['signable_type', 'signable_id', 'role']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->longText('signature_image')->nullable();
            $table->timestamp('signature_enregistree_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['signature_image', 'signature_enregistree_at']);
        });
        Schema::dropIfExists('signatures');
    }
};
