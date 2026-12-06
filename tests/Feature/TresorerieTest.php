<?php

namespace Tests\Feature;

use App\Enums\StatutDossier;
use App\Models\AvanceSalaire;
use App\Models\BulletinPaie;
use App\Models\Dossier;
use App\Models\Facture;
use App\Models\Paiement;
use App\Models\PeriodePaie;
use App\Models\SessionCaisse;
use App\Models\User;
use App\Services\TresorerieService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Comptabilité : solde de chaque moyen de paiement (espèces, Mobile Money, carte bancaire…).
 */
class TresorerieTest extends TestCase
{
    use RefreshDatabase;

    public function test_solde_par_moyen_de_paiement(): void
    {
        $caissier = User::factory()->caissier()->create();
        $employe = User::factory()->secretaire()->create();
        $d = Dossier::create(['patient_id' => User::factory()->patient()->create()->id, 'code_acces' => 'PAT-TRES01', 'pin' => '1234', 'statut' => StatutDossier::Clos]);
        $f = Facture::create(['numero' => 'FAC-2026-000001', 'dossier_id' => $d->id, 'total' => 100000, 'reste_a_charge' => 100000, 'statut' => 'partielle', 'emise_at' => now()]);
        $s = SessionCaisse::create(['caissier_id' => $caissier->id, 'ouverte_at' => now()]);
        foreach ([['especes', 30000], ['especes', 20000], ['mobile_money', 15000], ['carte', 12000]] as $i => [$mode, $montant]) {
            Paiement::create(['numero_recu' => 'REC-2026-00000'.$i, 'facture_id' => $f->id, 'session_caisse_id' => $s->id, 'caissier_id' => $caissier->id, 'montant' => $montant, 'mode' => $mode]);
        }

        // Décaissements : un salaire annoncé en Mobile Money et une avance versée en espèces
        $p = PeriodePaie::create(['mois' => now()->startOfMonth()->toDateString(), 'statut' => 'validee']);
        BulletinPaie::create(['periode_paie_id' => $p->id, 'user_id' => $employe->id, 'salaire_base' => 40000, 'net_a_payer' => 40000, 'statut' => 'annonce', 'mode_versement' => 'mobile_money', 'annonce_at' => now()]);
        AvanceSalaire::create(['numero' => 'AVS-2026-0001', 'user_id' => $employe->id, 'montant' => 10000, 'mois_retenue' => now()->startOfMonth(), 'statut' => 'approuvee', 'versee_at' => now(), 'mode_versement' => 'especes']);

        $t = app(TresorerieService::class)->soldesParMode(now()->startOfMonth(), now()->endOfMonth());

        $this->assertEquals(50000, $t['especes']['entrees']);
        $this->assertEquals(10000, $t['especes']['avances']);
        $this->assertEquals(40000, $t['especes']['solde']);
        $this->assertEquals(-25000, $t['mobile_money']['solde']);   // 15 000 − 40 000
        $this->assertEquals(12000, $t['carte']['solde']);
        $this->assertArrayNotHasKey('cheque', $t, 'Un moyen sans aucun mouvement n\'est pas affiché (hors principaux).');

        $this->actingAs(User::factory()->comptable()->create())->get(route('compta.dashboard'))->assertOk()
            ->assertSee('Solde par moyen de paiement')->assertSee('Espèces')->assertSee('Mobile Money')->assertSee('Carte bancaire')
            ->assertSee('40 000')->assertSee('12 000');
    }
}
