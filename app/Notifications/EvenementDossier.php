<?php

namespace App\Notifications;

use App\Models\Dossier;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * Notification in-app générique (base de données) : bloc notifié d'un nouveau patient,
 * pharmacie informée d'une ordonnance, patient averti d'une mise à jour...
 */
class EvenementDossier extends Notification
{
    use Queueable;

    public function __construct(
        public string $titre,
        public string $message,
        public ?string $url = null,
        public string $niveau = 'info', // info, success, warning, danger
        public ?int $dossierId = null,
    ) {}

    public static function pour(Dossier $dossier, string $titre, string $message, ?string $url = null, string $niveau = 'info'): self
    {
        return new self($titre, $message, $url, $niveau, $dossier->id);
    }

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
            'dossier_id' => $this->dossierId,
        ];
    }
}
