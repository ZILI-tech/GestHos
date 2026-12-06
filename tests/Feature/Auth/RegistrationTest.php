<?php

namespace Tests\Feature\Auth;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_screen_can_be_rendered(): void
    {
        $this->get('/register')->assertStatus(200);
    }

    public function test_new_patients_can_register_and_are_sent_to_symptom_declaration(): void
    {
        $response = $this->post('/register', [
            'name' => 'Test Patient',
            'email' => 'test@example.com',
            'telephone' => '+228 90 00 00 00',
            'date_naissance' => '1990-05-05',
            'sexe' => 'F',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('patient.symptomes.create'));
        $this->assertSame(Role::Patient->value, User::where('email', 'test@example.com')->value('role'));
    }
}
