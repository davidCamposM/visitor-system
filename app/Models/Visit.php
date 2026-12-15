<?php

namespace App\Models;

use App\Enums\PostgraduateProgram;
use App\Enums\VisitorSex;
use App\Enums\VisitStatus;
use Database\Factories\VisitFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Visita de una persona a la Facultad (RF-04). Al eliminarla se conserva (eliminación recuperable).
 *
 * `created_by` y `deleted_by` no se llenan con los datos de un formulario: los asigna el sistema
 * a partir de la cuenta que registra o elimina la visita.
 */
#[Fillable([
    'visitor_name',
    'visitor_sex',
    'visitor_email',
    'starts_on',
    'ends_on',
    'postgraduate_program',
    'origin_institution',
    'purpose',
    'country',
    'location',
    'responsible_id',
])]
class Visit extends Model
{
    /** @use HasFactory<VisitFactory> */
    use HasFactory, SoftDeletes;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'visitor_sex' => VisitorSex::class,
            'starts_on' => 'date',
            'ends_on' => 'date',
            'postgraduate_program' => PostgraduateProgram::class,
        ];
    }

    /**
     * Estado calculado con las fechas y el día de hoy (RF-07): Próxima, En curso o Finalizada.
     * No se guarda en la base de datos.
     *
     * @return Attribute<VisitStatus, never>
     */
    protected function status(): Attribute
    {
        return Attribute::get(fn () => VisitStatus::forDates($this->starts_on, $this->ends_on));
    }

    /**
     * Docente o autoridad que responde por la visita: la visita está en su entorno.
     *
     * @return BelongsTo<User, $this>
     */
    public function responsible(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsible_id');
    }

    /**
     * Cuenta que registró la visita. No cambia aunque la visita se reasigne.
     *
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Cuenta que eliminó la visita, mientras siga eliminada.
     *
     * @return BelongsTo<User, $this>
     */
    public function deleter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    /**
     * Tipos de la visita: hasta dos del catálogo (RF-08).
     *
     * @return BelongsToMany<VisitType, $this>
     */
    public function types(): BelongsToMany
    {
        return $this->belongsToMany(VisitType::class);
    }
}
