<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Tipo del catálogo: Pregrado, Postgrado, Seminario u Otros (RF-08). Lo carga una migración;
 * el sistema lo identifica por su `code`, nunca por su `id`.
 */
#[WithoutTimestamps]
class VisitType extends Model
{
    /**
     * Visitas de este tipo.
     *
     * @return BelongsToMany<Visit, $this>
     */
    public function visits(): BelongsToMany
    {
        return $this->belongsToMany(Visit::class);
    }
}
