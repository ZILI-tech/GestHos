<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\Bloc;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Comptes de démonstration. Mot de passe commun : password123
 * Le personnel se connecte sur /hopital/login avec e-mail + code unique + mot de passe.
 */
class UserSeeder extends Seeder
{
    public function run(): void
    {
        $bloc = fn (string $code) => Bloc::where('code', $code)->value('id');

        $comptes = [
            // Direction (compte historique conservé : chef@gesthos.tg / CHEF-4WZEZJ)
            ['name' => 'Directeur GestHos', 'email' => 'chef@gesthos.tg', 'role' => Role::SuperAdmin, 'code' => 'CHEF-4WZEZJ', 'bloc' => null, 'telephone' => '+228 90 00 00 01'],
            // Secrétariat
            ['name' => 'Afi Mensah', 'email' => 'secretariat@gesthos.tg', 'role' => Role::Secretaire, 'code' => 'SEC-A1B2C3', 'bloc' => null, 'telephone' => '+228 90 00 00 02'],
            // Médecins (un par bloc principal)
            ['name' => 'Kossi Kadi', 'email' => 'medecin@gesthos.tg', 'role' => Role::Medecin, 'code' => 'MED-4WZEZJ', 'bloc' => $bloc('URG'), 'telephone' => '+228 90 00 00 03'],
            ['name' => 'Ama Lawson', 'email' => 'lawson@gesthos.tg', 'role' => Role::Medecin, 'code' => 'MED-LAW001', 'bloc' => $bloc('MED'), 'telephone' => '+228 90 00 00 04'],
            ['name' => 'Yao Agbodjan', 'email' => 'agbodjan@gesthos.tg', 'role' => Role::Medecin, 'code' => 'MED-AGB001', 'bloc' => $bloc('PED'), 'telephone' => '+228 90 00 00 05'],
            ['name' => 'Essi Dogbe', 'email' => 'dogbe@gesthos.tg', 'role' => Role::Medecin, 'code' => 'MED-DOG001', 'bloc' => $bloc('MAT'), 'telephone' => '+228 90 00 00 06'],
            ['name' => 'Koffi Amegan', 'email' => 'amegan@gesthos.tg', 'role' => Role::Medecin, 'code' => 'MED-AME001', 'bloc' => $bloc('CAR'), 'telephone' => '+228 90 00 00 07'],
            // Plateau technique et administratif
            ['name' => 'Dede Koudjo', 'email' => 'pharmacie@gesthos.tg', 'role' => Role::Pharmacien, 'code' => 'PHA-D4E5F6', 'bloc' => null, 'telephone' => '+228 90 00 00 08'],
            ['name' => 'Sena Akakpo', 'email' => 'labo@gesthos.tg', 'role' => Role::Laborantin, 'code' => 'LAB-G7H8J9', 'bloc' => null, 'telephone' => '+228 90 00 00 09'],
            ['name' => 'Komla Tetteh', 'email' => 'caisse@gesthos.tg', 'role' => Role::Caissier, 'code' => 'CAI-K2M3N4', 'bloc' => null, 'telephone' => '+228 90 00 00 10'],
            ['name' => 'Abra Sossou', 'email' => 'compta@gesthos.tg', 'role' => Role::Comptable, 'code' => 'CPT-P5Q6R7', 'bloc' => null, 'telephone' => '+228 90 00 00 11'],
        ];

        foreach ($comptes as $c) {
            User::updateOrCreate(['email' => $c['email']], [
                'name' => $c['name'],
                'password' => 'password123',
                'role' => $c['role']->value,
                'code_unique_acces' => $c['code'],
                'bloc_id' => $c['bloc'],
                'telephone' => $c['telephone'],
                'email_verified_at' => now(),
                'actif' => true,
            ]);
        }

        // Patients de démonstration (portail public : e-mail + mot de passe)
        $patients = [
            ['name' => 'Jean Dupont', 'email' => 'patient@gesthos.tg', 'telephone' => '+228 91 11 11 11', 'date_naissance' => '1985-03-12', 'sexe' => 'M', 'assurance_nom' => 'INAM', 'numero_assurance' => 'INAM-2020-4471', 'taux_couverture' => 80, 'allergies' => 'pénicilline', 'groupe_sanguin' => 'O+'],
            ['name' => 'Akossiwa Adjo', 'email' => 'adjo@example.tg', 'telephone' => '+228 92 22 22 22', 'date_naissance' => '1992-07-25', 'sexe' => 'F', 'antecedents' => 'Asthme léger'],
            ['name' => 'Mawuli Sodji', 'email' => 'sodji@example.tg', 'telephone' => '+228 93 33 33 33', 'date_naissance' => '1958-11-02', 'sexe' => 'M', 'antecedents' => 'Hypertension, diabète type 2', 'assurance_nom' => 'Mutuelle Santé Plus', 'taux_couverture' => 50, 'groupe_sanguin' => 'A+'],
            ['name' => 'Bébé Kokou Ametepe', 'email' => 'ametepe@example.tg', 'telephone' => '+228 94 44 44 44', 'date_naissance' => now()->subYears(2)->subMonths(3)->toDateString(), 'sexe' => 'M'],
            ['name' => 'Efua Gbedema', 'email' => 'gbedema@example.tg', 'telephone' => '+228 95 55 55 55', 'date_naissance' => '1996-01-18', 'sexe' => 'F'],
        ];
        foreach ($patients as $p) {
            User::updateOrCreate(['email' => $p['email']], $p + ['password' => 'password123', 'role' => Role::Patient->value, 'email_verified_at' => now()]);
        }
    }
}
