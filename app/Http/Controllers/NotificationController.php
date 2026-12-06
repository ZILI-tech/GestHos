<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\View\View;

class NotificationController extends Controller
{
    public function index(Request $request): View
    {
        $notifications = $request->user()->notifications()->paginate(25);

        return view('notifications.index', compact('notifications'));
    }

    /**
     * Flux JSON interrogé périodiquement par l'en-tête : nombre de non lues et dernières notifications,
     * pour afficher une alerte et jouer un son à l'arrivée d'une nouvelle notification.
     */
    public function flux(Request $request): JsonResponse
    {
        // Rappels de rendez-vous envoyés au fil de l'utilisation (au plus une fois par minute), même sans planificateur
        app(\App\Services\RappelRendezVousService::class)->declencher();

        $user = $request->user();
        $recentes = $user->unreadNotifications()->latest()->limit(5)->get()->map(fn (DatabaseNotification $n) => [
            'id' => $n->id,
            'titre' => $n->data['titre'] ?? 'Notification',
            'message' => $n->data['message'] ?? '',
            'url' => $n->data['url'] ?? null,
            'niveau' => $n->data['niveau'] ?? 'info',
            'date' => $n->created_at->toIso8601String(),
            'ts' => $n->created_at->getTimestampMs(),
        ])->values();

        return response()->json(['non_lues' => $user->unreadNotifications()->count(), 'recentes' => $recentes]);
    }

    public function lire(Request $request, string $id): RedirectResponse
    {
        $n = $request->user()->notifications()->findOrFail($id);
        $n->markAsRead();

        return $n->data['url'] ?? null ? redirect($n->data['url']) : back();
    }

    public function toutLire(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications->markAsRead();

        return back()->with('success', 'Toutes les notifications sont marquées comme lues.');
    }
}
