<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\CimCodeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Module 7 — codification CIM-11 : recherche par mot dans le référentiel.
 */
class CimRechercheTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CimCodeSeeder::class);
    }

    public function test_un_mot_courant_trouve_le_code_officiel(): void
    {
        $medecin = User::factory()->medecin()->create();

        $r = $this->actingAs($medecin)->getJson(route('cim.recherche', ['q' => 'palu']))->assertOk();
        $codes = collect($r->json())->pluck('code');
        $this->assertTrue($codes->contains('1F40'), 'Le paludisme à P. falciparum doit remonter pour « palu ».');
        $this->assertTrue($codes->contains('1F45'));

        // Recherche insensible aux accents et à la casse, plusieurs mots
        $r = $this->actingAs($medecin)->getJson(route('cim.recherche', ['q' => 'FIEVRE typh']))->assertOk();
        $this->assertSame('1A07', $r->json()[0]['code']);

        // Recherche par code : le code exact arrive en premier
        $r = $this->actingAs($medecin)->getJson(route('cim.recherche', ['q' => 'BA00']))->assertOk();
        $this->assertSame('BA00', $r->json()[0]['code']);
        $this->assertSame('Hypertension artérielle essentielle', $r->json()[0]['libelle']);

        // Acronyme usuel via les mots-clés
        $r = $this->actingAs($medecin)->getJson(route('cim.recherche', ['q' => 'hta']))->assertOk();
        $this->assertTrue(collect($r->json())->pluck('code')->contains('BA00'));
    }

    public function test_la_recherche_est_bornee_et_reservee_au_corps_medical(): void
    {
        $medecin = User::factory()->medecin()->create();
        $this->actingAs($medecin)->getJson(route('cim.recherche', ['q' => 'a']))->assertOk()->assertExactJson([]);
        $this->assertLessThanOrEqual(12, count($this->actingAs($medecin)->getJson(route('cim.recherche', ['q' => 'e']))->json()));

        $patient = User::factory()->patient()->create();
        $this->actingAs($patient)->getJson(route('cim.recherche', ['q' => 'palu']))->assertForbidden();

        $caissier = User::factory()->caissier()->create();
        $this->actingAs($caissier)->getJson(route('cim.recherche', ['q' => 'palu']))->assertForbidden();

        $admin = User::factory()->superAdmin()->create();
        $this->actingAs($admin)->getJson(route('cim.recherche', ['q' => 'palu']))->assertOk();
    }
}
