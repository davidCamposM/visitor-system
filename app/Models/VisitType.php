<?php

namespace App\Models;

use App\Domain\BrokenRule;
use App\Domain\VisitData;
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
     * Ids de estos códigos. Uno que no existe es un error: ignorarlo guardaría la visita con un tipo
     * de menos.
     *
     * @param  list<string>  $codes
     * @return list<int>
     */
    public static function idsOf(array $codes): array
    {
        $ids = self::query()->whereIn('code', $codes)->pluck('id', 'code');
        $unknown = array_diff($codes, $ids->keys()->all());

        if ($unknown !== []) {
            throw new BrokenRule('No existe este tipo de visita: '.implode(', ', $unknown).'.');
        }

        return $ids->values()->all();
    }

    public function isPostgraduate(): bool
    {
        return $this->code === VisitData::POSTGRADUATE;
    }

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
