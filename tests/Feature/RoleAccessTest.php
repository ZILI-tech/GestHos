<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Bloc;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Architecture des accès et des rôles (cahier des charges §2).
 */
class RoleAccessTest extends TestCase
{
    use RefreshDatabase;

    public static function rolesEtDashboards(): array
    {
        return [
            ['patient', 'patient.dashboard'],
            ['secretaire', 'secretariat.dashboard'],
            ['medecin', 'medecin.dashboard'],
            ['pharmacien', 'pharmacie.dashboard'],
            ['laborantin', 'labo.dashboard'],
            ['caissier', 'caisse.dashboard'],
            ['comptable', 'compta.dashboard'],
            ['superAdmin', 'admin.dashboard'],
        ];
    }

    #[DataProvider('rolesEtDashboards')]
    public function test_chaque_role_atterrit_sur_sa_propre_page(string $factoryState, string $routeAttendue): void
    {
        $bloc = Bloc::create(['nom' => 'Urgences', 'code' => 'URG', 'type' => 'urgences', 'capacite' => 10]);
        $user = User::factory()->{$factoryState}()->create(['bloc_id' => $factoryState === 'medecin' ? $bloc->id : null]);

        $this->actingAs($user)->get('/dashboard')->assertRedirect(route($routeAttendue));
        $this->actingAs($user)->get(route($routeAttendue))->assertOk();
    }

    public function test_le_personnel_se_connecte_via_le_portail_intranet_avec_son_code_unique(): void
    {
        $medecin = User::factory()->medecin()->create(['email' => 'doc@gesthos.tg', 'code_unique_acces' => 'MED-ABC123', 'password' => 'secret-123']);

        // Sans code : refusé
        $this->post(route('hopital.login.store'), ['email' => 'doc@gesthos.tg', 'code_unique_acces' => 'MED-FAUX00', 'password' => 'secret-123'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        // Avec le bon code (insensible à la casse)
        $this->post(route('hopital.login.store'), ['email' => 'doc@gesthos.tg', 'code_unique_acces' => 'med-abc123', 'password' => 'secret-123'])
            ->assertRedirect(route('medecin.dashboard'));
        $this->assertAuthenticatedAs($medecin);
    }

    public function test_le_personnel_est_refuse_sur_le_portail_patient(): void
    {
        User::factory()->pharmacien()->create(['email' => 'pha@gesthos.tg', 'password' => 'secret-123']);

        $this->post(route('login'), ['email' => 'pha@gesthos.tg', 'password' => 'secret-123'])
            ->assertRedirect(route('hopital.login'));
        $this->assertGuest();
    }

    public function test_un_patient_ne_peut_pas_entrer_dans_les_espaces_professionnels(): void
    {
        $patient = User::factory()->patient()->create();

        foreach (['secretariat.dashboard', 'medecin.dashboard', 'pharmacie.dashboard', 'labo.dashboard', 'caisse.dashboard', 'compta.dashboard', 'admin.dashboard'] as $route) {
            $this->actingAs($patient)->get(route($route))->assertForbidden();
        }
    }

    public function test_un_medecin_ne_peut_pas_entrer_dans_la_caisse_ni_la_direction(): void
    {
        $medecin = User::factory()->medecin()->create();

        $this->actingAs($medecin)->get(route('caisse.dashboard'))->assertForbidden();
        $this->actingAs($medecin)->get(route('admin.dashboard'))->assertForbidden();
        $this->actingAs($medecin)->get(route('admin.personnel.index'))->assertForbidden();
    }

    public function test_le_super_admin_supervise_tous_les_espaces_professionnels(): void
    {
        $admin = User::factory()->superAdmin()->create();

        foreach (['secretariat.dashboard', 'medecin.dashboard', 'pharmacie.dashboard', 'labo.dashboard', 'caisse.dashboard', 'compta.dashboard'] as $route) {
            $this->actingAs($admin)->get(route($route))->assertOk();
        }
        $this->actingAs($admin)->get(route('patient.dashboard'))->assertForbidden();
    }

    public function test_seul_le_super_admin_cree_le_personnel_avec_un_code_unique(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $bloc = Bloc::create(['nom' => 'Pédiatrie', 'code' => 'PED', 'type' => 'pediatrie', 'capacite' => 10]);

        $this->actingAs($admin)->post(route('admin.personnel.store'), [
            'name' => 'Dr Nouveau', 'email' => 'nouveau@gesthos.tg', 'role' => 'medecin', 'bloc_id' => $bloc->id,
        ])->assertRedirect(route('admin.personnel.index'))->assertSessionHas('identifiants');

        $u = User::where('email', 'nouveau@gesthos.tg')->firstOrFail();
        $this->assertSame(Role::Medecin, $u->roleEnum());
        $this->assertMatchesRegularExpression('/^MED-[A-Z0-9]{6}$/', $u->code_unique_acces);

        // Un médecin sans bloc est refusé
        $this->actingAs($admin)->post(route('admin.personnel.store'), ['name' => 'X', 'email' => 'x@gesthos.tg', 'role' => 'medecin'])->assertSessionHasErrors('bloc_id');

        // L'auto-inscription publique crée toujours un patient, jamais un membre du personnel
        auth()->logout();
        $this->post(route('register'), ['name' => 'Hacker', 'email' => 'h@example.com', 'password' => 'password-123', 'password_confirmation' => 'password-123', 'role' => 'superadmin']);
        $this->assertSame(Role::Patient->value, User::where('email', 'h@example.com')->value('role'));
    }

    public function test_un_compte_desactive_ne_peut_plus_se_connecter(): void
    {
        User::factory()->caissier()->create(['email' => 'c@gesthos.tg', 'code_unique_acces' => 'CAI-ZZZ999', 'password' => 'secret-123', 'actif' => false]);

        $this->post(route('hopital.login.store'), ['email' => 'c@gesthos.tg', 'code_unique_acces' => 'CAI-ZZZ999', 'password' => 'secret-123'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }
}
