<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Page d'accueil publique : présentation de GestHos, accès patient / professionnel et coordonnées de contact
 * (config/gesthos.php › contact).
 */
class AccueilTest extends TestCase
{
    use RefreshDatabase;

    public function test_la_page_d_accueil_affiche_les_coordonnees_et_les_acces(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('tchakalaz@gmail.com')
            ->assertSee('(+228) 92 69 79 70')
            ->assertSee('(+228) 97 36 58 70')
            ->assertSee('tel:+22892697970', false)
            ->assertSee('tel:+22897365870', false)
            ->assertSee('https://wa.me/22892697970?text=', false)
            ->assertSee('mailto:tchakalaz@gmail.com', false)
            ->assertSee(route('login'), false)
            ->assertSee(route('hopital.login'), false)
            ->assertSee(route('register'), false)
            ->assertSee('images/accueil/medecin.webp', false)
            ->assertSee('Demander une démonstration');
    }

    public function test_les_coordonnees_suivent_la_configuration(): void
    {
        config(['gesthos.contact' => [
            'email' => 'contact@clinique.tg',
            'telephones' => ['(+228) 90 00 00 01'],
            'whatsapp' => '+228 90 00 00 01',
        ]]);

        $this->get('/')
            ->assertOk()
            ->assertSee('contact@clinique.tg')
            ->assertSee('tel:+22890000001', false)
            ->assertSee('https://wa.me/22890000001?text=', false)
            ->assertDontSee('tchakalaz@gmail.com');
    }

    public function test_un_utilisateur_connecte_retrouve_son_espace(): void
    {
        $patient = User::factory()->create();

        $this->actingAs($patient)->get('/')
            ->assertOk()
            ->assertSee('Accéder à mon espace')
            ->assertSee(route($patient->dashboardRoute()), false);
    }
}
