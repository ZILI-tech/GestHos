<?php

namespace App\Enums;

/**
 * Cycle de vie d'un dossier patient (cahier des charges §6.3 et §12).
 *
 * pre_enregistre  : le patient a déclaré ses symptômes en ligne, code généré.
 * admis           : le secrétariat a ouvert le dossier (saisie du code ou admission directe).
 * oriente         : le secrétariat a validé l'orientation vers un bloc, le bloc est notifié.
 * en_cours        : un médecin du bloc a pris le patient en charge (statut médical "En cours de traitement").
 * gueri_suivi     : guéri mais en suivi, le dossier reste actif (rendez-vous / téléconsultation).
 * gueri_libere    : guéri et libéré, autorisation de sortie définitive.
 * decede          : registre des décès, clôture médico-légale.
 * clos            : dossier remis au patient par le secrétariat et clôturé administrativement.
 */
enum StatutDossier: string
{
    case PreEnregistre = 'pre_enregistre';
    case Admis = 'admis';
    case Oriente = 'oriente';
    case EnCours = 'en_cours';
    case GueriSuivi = 'gueri_suivi';
    case GueriLibere = 'gueri_libere';
    case Decede = 'decede';
    case Clos = 'clos';

    /** Les quatre statuts médicaux que le médecin doit obligatoirement qualifier. */
    public static function medicaux(): array
    {
        return [self::EnCours, self::GueriSuivi, self::GueriLibere, self::Decede];
    }

    /** Statuts pour lesquels le dossier est considéré comme actif (occupe une place dans le bloc). */
    public static function actifs(): array
    {
        return [self::PreEnregistre, self::Admis, self::Oriente, self::EnCours, self::GueriSuivi];
    }

    /** Statuts occupant réellement une place dans un bloc. */
    public static function occupants(): array
    {
        return [self::Oriente, self::EnCours];
    }

    public function label(): string
    {
        return match ($this) {
            self::PreEnregistre => 'Pré-enregistré',
            self::Admis => 'Admis au secrétariat',
            self::Oriente => 'Orienté vers un bloc',
            self::EnCours => 'En cours de traitement',
            self::GueriSuivi => 'Guéri mais en suivi',
            self::GueriLibere => 'Guéri / Libéré',
            self::Decede => 'Décédé',
            self::Clos => 'Dossier clos',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::PreEnregistre => 'slate',
            self::Admis => 'sky',
            self::Oriente => 'violet',
            self::EnCours => 'blue',
            self::GueriSuivi => 'amber',
            self::GueriLibere => 'emerald',
            self::Decede => 'red',
            self::Clos => 'gray',
        };
    }

    public function isActif(): bool
    {
        return in_array($this, self::actifs(), true);
    }

    public function isMedical(): bool
    {
        return in_array($this, self::medicaux(), true);
    }

    /** Ordre chronologique pour la frise du parcours patient. */
    public function step(): int
    {
        return match ($this) {
            self::PreEnregistre => 1,
            self::Admis => 2,
            self::Oriente => 3,
            self::EnCours => 4,
            self::GueriSuivi, self::GueriLibere, self::Decede => 5,
            self::Clos => 6,
        };
    }
}
