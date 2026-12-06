<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * Notification in-app générique (hors dossier patient) : paie, avances sur salaire, grille salariale…
 * Même format que EvenementDossier : affichée dans la cloche, avec alerte et son en temps réel.
 */
class NotificationInterne extends Notification
{
    use Queueable;

    public function __construct(
        public string $titre,
        public string $message,
        public ?string $url = null,
        public string $niveau = 'info', // info, success, warning, danger
        public ?string $categorie = null,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'titre' => $this->titre,
            'message' => $this->message,
            'url' => $this->url,
            'niveau' => $this->niveau,
            'categorie' => $this->categorie,
        ];
    }
}
