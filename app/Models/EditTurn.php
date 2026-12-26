<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * El turno de quien está editando una visita (RF-06): mientras dura, nadie más la cambia. Hay a lo más uno
 * por visita. Uno vencido puede seguir guardado: no bloquea a nadie, y lo reemplaza el siguiente.
 *
 * Es de la cuenta y no de la ventana: con dos ventanas, la persona no se bloquea a sí misma.
 */
class EditTurn extends Model
{
    /**
     * Cuánto dura sin escribir. Mientras se escribe, el formulario lo renueva.
     */
    public const MINUTES = 10;

    public $incrementing = false;

    public $timestamps = false;

    protected $primaryKey = 'visit_id';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public function isOf(User $user): bool
    {
        return $this->isRunning() && $this->user_id === $user->id;
    }

    public function blocks(User $user): bool
    {
        return $this->isRunning() && $this->user_id !== $user->id;
    }

    /**
     * Para leer: "Ana Pérez está editando esta visita desde las 10:32."
     */
    public function summary(): string
    {
        return "{$this->user->name} está editando esta visita desde las {$this->started_at->format('H:i')}.";
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    private function isRunning(): bool
    {
        return $this->expires_at?->isFuture() ?? false;
    }
}
