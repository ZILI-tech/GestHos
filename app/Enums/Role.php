<?php

namespace App\Enums;

enum Role: string
{
    case Patient = 'patient';
    case Secretaire = 'secretaire';
    case Medecin = 'medecin';
    case Pharmacien = 'pharmacien';
    case Laborantin = 'laborantin';
    case Caissier = 'caissier';
    case Comptable = 'comptable';
    case SuperAdmin = 'superadmin';

    /**
     * Normalise une valeur brute (anciens libellés inclus) vers un rôle connu.
     */
    public static function fromLoose(?string $value): ?self
    {
        $value = strtolower(trim((string) $value));

        return match ($value) {
            'patient' => self::Patient,
            'secretaire', 'secrétaire', 'secretariat' => self::Secretaire,
            'medecin', 'médecin', 'doctor', 'medecin_chef', 'chef' => self::Medecin,
            'pharmacien', 'pharmacist', 'pharmacie' => self::Pharmacien,
            'laborantin', 'labo', 'laboratoire' => self::Laborantin,
            'caissier', 'caisse', 'cashier' => self::Caissier,
            'comptable', 'accountant' => self::Comptable,
            'superadmin', 'super_admin', 'admin', 'directeur', 'director' => self::SuperAdmin,
            default => null,
        };
    }

    /** Rôles du personnel hospitalier (créés uniquement par le Super Admin). */
    public static function staff(): array
    {
        return [
            self::Secretaire,
            self::Medecin,
            self::Pharmacien,
            self::Laborantin,
            self::Caissier,
            self::Comptable,
            self::SuperAdmin,
        ];
    }

    /** Rôles que le Super Admin peut créer (hors lui-même). */
    public static function creatable(): array
    {
        return array_values(array_filter(self::staff(), fn (self $r) => $r !== self::SuperAdmin));
    }

    public function label(): string
    {
        return match ($this) {
            self::Patient => 'Patient',
            self::Secretaire => 'Secrétariat',
            self::Medecin => 'Médecin',
            self::Pharmacien => 'Pharmacien',
            self::Laborantin => 'Laborantin',
            self::Caissier => 'Caissier',
            self::Comptable => 'Comptable',
            self::SuperAdmin => 'Directeur (Super Admin)',
        };
    }

    /** Nom de la route du tableau de bord de ce rôle. */
    public function dashboardRoute(): string
    {
        return match ($this) {
            self::Patient => 'patient.dashboard',
            self::Secretaire => 'secretariat.dashboard',
            self::Medecin => 'medecin.dashboard',
            self::Pharmacien => 'pharmacie.dashboard',
            self::Laborantin => 'labo.dashboard',
            self::Caissier => 'caisse.dashboard',
            self::Comptable => 'compta.dashboard',
            self::SuperAdmin => 'admin.dashboard',
        };
    }

    /** Préfixe utilisé pour générer le code unique d'accès (badge / matricule). */
    public function codePrefix(): string
    {
        return match ($this) {
            self::Patient => 'PAT',
            self::Secretaire => 'SEC',
            self::Medecin => 'MED',
            self::Pharmacien => 'PHA',
            self::Laborantin => 'LAB',
            self::Caissier => 'CAI',
            self::Comptable => 'CPT',
            self::SuperAdmin => 'DIR',
        };
    }

    public function isStaff(): bool
    {
        return $this !== self::Patient;
    }

    /** Couleur Tailwind associée (utilisée dans les badges). */
    public function color(): string
    {
        return match ($this) {
            self::Patient => 'sky',
            self::Secretaire => 'violet',
            self::Medecin => 'emerald',
            self::Pharmacien => 'cyan',
            self::Laborantin => 'amber',
            self::Caissier => 'orange',
            self::Comptable => 'rose',
            self::SuperAdmin => 'slate',
        };
    }
}
