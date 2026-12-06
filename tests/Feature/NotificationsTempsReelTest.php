<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\NotificationInterne;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Notifications sonores : le navigateur interroge le flux JSON pour détecter les nouvelles notifications.
 */
class NotificationsTempsReelTest extends TestCase
{
    use RefreshDatabase;

    public function test_le_flux_renvoie_les_notifications_non_lues(): void
    {
        $user = User::factory()->medecin()->create();
        $user->notify(new NotificationInterne('Nouveau patient orienté', 'Kossi attend une prise en charge.', '/medecin', 'danger'));

        $this->actingAs($user)->getJson(route('notifications.flux'))->assertOk()
            ->assertJsonPath('non_lues', 1)
            ->assertJsonPath('recentes.0.titre', 'Nouveau patient orienté')
            ->assertJsonPath('recentes.0.niveau', 'danger')
            ->assertJsonStructure(['non_lues', 'recentes' => [['id', 'titre', 'message', 'url', 'niveau', 'ts']]]);

        // Une fois lue, elle ne déclenche plus d'alerte
        $user->unreadNotifications->markAsRead();
        $this->actingAs($user)->getJson(route('notifications.flux'))->assertJsonPath('non_lues', 0)->assertJsonCount(0, 'recentes');
    }

    public function test_l_en_tete_charge_le_composant_sonore(): void
    {
        $user = User::factory()->caissier()->create();
        $this->actingAs($user)->get(route('caisse.dashboard'))->assertOk()
            ->assertSee('notificationsLive', false)->assertSee('notifications\/flux', false)->assertSee('basculerSon()', false);
    }

    public function test_le_flux_exige_une_connexion(): void
    {
        $this->getJson(route('notifications.flux'))->assertUnauthorized();
    }
}
