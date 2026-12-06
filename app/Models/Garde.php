<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Garde extends Model
{
    protected $fillable = ['user_id', 'bloc_id', 'arrivee_at', 'depart_at', 'taches'];

    protected function casts(): array
    {
        return ['arrivee_at' => 'datetime', 'depart_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function bloc(): BelongsTo
    {
        return $this->belongsTo(Bloc::class);
    }

    public function enCours(): bool
    {
        return $this->depart_at === null;
    }

    public function dureeMinutes(): int
    {
        return (int) $this->arrivee_at->diffInMinutes($this->depart_at ?? now());
    }

    public function dureeHumaine(): string
    {
        $m = $this->dureeMinutes();

        return sprintf('%dh%02d', intdiv($m, 60), $m % 60);
    }
}
