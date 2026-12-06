<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 1. Remise du dossier de sortie horodatée (remis_at, remis_par) : un dossier « guéri en suivi » remis au patient
 *    quitte la liste « Dossiers à remettre » et l'étape 6 de son parcours est validée. Il y revient seulement si le
 *    médecin requalifie le statut après la remise (nouvelle consultation de suivi).
 * 2. PIN du dossier chiffré en base (AES-256 avec la clé de l'application) : il reste affiché au patient et vérifié
 *    au secrétariat, mais n'est plus lisible dans la base ni dans une sauvegarde.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dossiers', function (Blueprint $table) {
            $table->timestamp('remis_at')->nullable()->after('closed_at');
            $table->foreignId('remis_par')->nullable()->after('remis_at')->constrained('users')->nullOnDelete();
        });

        // Remises déjà faites (journal) : le dossier ne doit plus apparaître « à remettre »
        $remises = DB::table('journal_activites')
            ->where(fn ($q) => $q->where('action', 'dossier.remis')
                ->orWhere(fn ($q) => $q->where('action', 'dossier.clos')->where('description', 'like', 'Dossier remis%')))
            ->whereNotNull('dossier_id')->orderBy('created_at')->get(['dossier_id', 'user_id', 'created_at']);
        foreach ($remises as $r) {
            DB::table('dossiers')->where('id', $r->dossier_id)->update(['remis_at' => $r->created_at, 'remis_par' => $r->user_id]);
        }

        // PIN : colonne assez longue pour la valeur chiffrée, puis chiffrement des PIN existants
        Schema::table('dossiers', function (Blueprint $table) {
            $table->text('pin')->change();
        });
        DB::table('dossiers')->select('id', 'pin')->orderBy('id')->chunkById(500, function ($dossiers) {
            foreach ($dossiers as $d) {
                if (preg_match('/^\d{1,8}$/', (string) $d->pin)) {
                    DB::table('dossiers')->where('id', $d->id)->update(['pin' => Crypt::encryptString((string) $d->pin)]);
                }
            }
        });
    }

    public function down(): void
    {
        DB::table('dossiers')->select('id', 'pin')->orderBy('id')->chunkById(500, function ($dossiers) {
            foreach ($dossiers as $d) {
                if (preg_match('/^\d{1,8}$/', (string) $d->pin)) {
                    continue;
                }
                try {
                    $pin = Crypt::decryptString((string) $d->pin);
                } catch (\Throwable) {
                    $pin = '0000';
                }
                DB::table('dossiers')->where('id', $d->id)->update(['pin' => $pin]);
            }
        });
        Schema::table('dossiers', function (Blueprint $table) {
            $table->string('pin', 6)->change();
        });

        Schema::table('dossiers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('remis_par');
            $table->dropColumn('remis_at');
        });
    }
};
