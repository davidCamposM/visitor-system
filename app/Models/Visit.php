<?php

namespace App\Models;

use App\Domain\BrokenRule;
use App\Domain\DateRange;
use App\Domain\VisitBeingEdited;
use App\Domain\VisitData;
use App\Enums\Agreement;
use App\Enums\PostgraduateProgram;
use App\Enums\Role;
use App\Enums\VisitorPosition;
use App\Enums\VisitorSex;
use App\Enums\VisitStatus;
use Carbon\CarbonImmutable;
use Database\Factories\VisitFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Visita de una persona a la Facultad (RF-04). Al eliminarla se conserva (eliminación recuperable).
 *
 * No se llena con datos sueltos (Laravel lo impide si no se declara #[Fillable]): solo con fillFrom() y
 * assignTo(), que cuidan las reglas. `created_by`, `form_key` y `deleted_by` los pone el caso de uso, con la
 * cuenta que registra o elimina la visita.
 *
 * @property Agreement|null $agreement vacío en las visitas más antiguas
 * @property int $version
 * @property string|null $form_key el formulario con que se registró
 */
class Visit extends Model
{
    /** @use HasFactory<VisitFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = ['version' => 1];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'visitor_sex' => VisitorSex::class,
            'starts_on' => 'date',
            'ends_on' => 'date',
            'postgraduate_program' => PostgraduateProgram::class,
            'visitor_position' => VisitorPosition::class,
            'agreement' => Agreement::class,
            'edited_at' => 'datetime',
        ];
    }

    /**
     * Copia los datos a sus columnas, sin guardar. Los tipos van en su propia tabla (types()).
     */
    public function fillFrom(VisitData $data): static
    {
        return $this->forceFill([
            'visitor_name' => $data->visitorName,
            'visitor_sex' => $data->visitorSex,
            'visitor_email' => $data->visitorEmail,
            'starts_on' => $data->startsOn,
            'ends_on' => $data->endsOn,
            'postgraduate_program' => $data->postgraduateProgram,
            'origin_institution' => $data->originInstitution,
            'visitor_position' => $data->visitorPosition,
            'visitor_position_other' => $data->visitorPositionOther,
            'agreement' => $data->agreement,
            'agreement_institution' => $data->agreementInstitution,
            'additional_note' => $data->additionalNote,
            'purpose' => $data->purpose,
            'country' => $data->country,
            'location' => $data->location,
        ]);
    }

    /**
     * Deja la visita a cargo de $responsible, sin guardar.
     */
    public function assignTo(User $responsible): static
    {
        if (! $responsible->canReceiveVisits()) {
            throw new BrokenRule("La cuenta {$responsible->id} no puede recibir visitas.");
        }

        return $this->responsible()->associate($responsible);
    }

    /**
     * Anota una edición, sin guardar: sube la versión, para que un formulario abierto antes no la borre.
     */
    public function markAsEditedBy(User $editor): static
    {
        return $this->forceFill([
            'version' => $this->version + 1,
            'edited_by' => $editor->id,
            'edited_at' => now(),
        ]);
    }

    /**
     * Las columnas en que la visita guardada no coincide con $data, y "types" si no coinciden los tipos.
     *
     * @return list<string>
     */
    public function differencesFrom(VisitData $data): array
    {
        $columns = array_keys((clone $this)->fillFrom($data)->getDirty());
        $sameTypes = $this->types->pluck('code')->sort()->values()->all() === collect($data->types)->sort()->values()->all();

        return $sameTypes ? $columns : [...$columns, 'types'];
    }

    /**
     * Si registrar $data a cargo de $responsible repetiría esta visita, dato por dato.
     */
    public function isIdenticalTo(VisitData $data, User $responsible): bool
    {
        return $this->responsible()->is($responsible) && $this->differencesFrom($data) === [];
    }

    /**
     * La visita como está guardada en este momento, reservada para cambiarla: hasta que termine la
     * transacción, cualquier otro cambio a la misma visita espera. Todo caso de uso que la cambia parte aquí.
     *
     * @throws VisitBeingEdited si otra persona la está editando
     */
    public function reserveFor(User $user): self
    {
        $visit = self::query()->lockForUpdate()->findOrFail($this->id);
        $visit->ensureNobodyElseIsEditing($user);

        return $visit;
    }

    /**
     * @throws VisitBeingEdited
     */
    public function ensureNobodyElseIsEditing(User $user): void
    {
        if ($this->editTurn?->blocks($user)) {
            throw new VisitBeingEdited($this->editTurn->summary());
        }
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
     * Fechas para leer en los listados, sin repetir el mes ni el año cuando Desde y Hasta los
     * comparten: "16 dic. 2026", "16 al 18 dic. 2026", "28 nov. al 3 dic. 2026" o
     * "28 dic. 2026 al 3 ene. 2027". Los meses salen en el idioma del sistema (español).
     *
     * @return Attribute<string, never>
     */
    protected function periodLabel(): Attribute
    {
        return Attribute::get(function () {
            [$from, $to] = [$this->starts_on, $this->ends_on];
            $end = $to->translatedFormat('j M Y');

            if ($from->isSameDay($to)) {
                return $end;
            }

            $start = match (true) {
                $from->isSameMonth($to) => $from->format('j'),
                $from->isSameYear($to) => $from->translatedFormat('j M'),
                default => $from->translatedFormat('j M Y'),
            };

            return "{$start} al {$end}";
        });
    }

    /**
     * Cargo para leer: el nombre del cargo de la lista o, con "Otro", el que se escribió. Vacío en las
     * visitas más antiguas, que no lo tienen.
     *
     * @return Attribute<string|null, never>
     */
    protected function positionLabel(): Attribute
    {
        return Attribute::get(fn () => $this->visitor_position === VisitorPosition::Other
            ? ($this->visitor_position_other ?? VisitorPosition::Other->label())
            : $this->visitor_position?->label());
    }

    /**
     * Convenio para leer, en una frase. Vacío en las visitas más antiguas, que no lo tienen.
     *
     * @return Attribute<string|null, never>
     */
    protected function agreementLabel(): Attribute
    {
        return Attribute::get(fn () => match ($this->agreement) {
            null => null,
            Agreement::None => 'No',
            Agreement::Origin => 'Sí, con su institución de origen',
            Agreement::Other => "Sí, con {$this->agreement_institution}",
        });
    }

    /**
     * La institución con que es el convenio, si hay.
     *
     * @return Attribute<string|null, never>
     */
    protected function agreementPartner(): Attribute
    {
        return Attribute::get(fn () => match ($this->agreement) {
            Agreement::Origin => $this->origin_institution,
            Agreement::Other => $this->agreement_institution,
            Agreement::None, null => null,
        });
    }

    /**
     * Tipos para leer (RF-08), en el orden del catálogo y con el programa, si se eligió, junto a Postgrado:
     * ["Postgrado (Magíster)", "Seminario"]. Conviene cargar antes los tipos con `with('types')`.
     *
     * @return Attribute<list<string>, never>
     */
    protected function typeLabels(): Attribute
    {
        return Attribute::get(fn () => $this->types
            ->sortBy('id')
            ->map(fn (VisitType $type) => $type->isPostgraduate() && $this->postgraduate_program
                ? "{$type->name} ({$this->postgraduate_program->label()})"
                : $type->name)
            ->values()
            ->all());
    }

    /**
     * Visitas que la cuenta puede consultar, editar y eliminar: su "entorno" (RF-03, RF-06). Es
     * la única definición; la usan los listados, el detalle, la edición, la eliminación y la
     * exportación. Las visitas eliminadas quedan fuera (SoftDeletes).
     *
     * - Administrador: todas.
     * - Autoridad: las suyas y las de cualquier docente, según el rol actual del responsable;
     *   nunca las de la otra autoridad.
     * - Docente: solo las suyas, aunque las haya registrado otra persona.
     *
     * Si se agrega un rol, `match` falla en vez de mostrar visitas por descuido.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function visibleTo(Builder $query, User $user): void
    {
        match ($user->role) {
            Role::Admin => null,
            // Agrupado para que "o de un docente" nunca anule otras condiciones de la consulta.
            Role::Authority => $query->where(fn (Builder $query) => $query
                ->where('responsible_id', $user->id)
                ->orWhereHas('responsible', fn (Builder $responsible) => $responsible->where('role', Role::Teacher))),
            Role::Teacher => $query->where('responsible_id', $user->id),
        };
    }

    /**
     * Visitas de "Mis visitas": las que tienen a la cuenta como responsable, también las que
     * registró otra persona (RF-04). Es la única definición; la usan el listado y la exportación
     * (RF-10), para que el archivo tenga siempre las mismas visitas que el listado.
     *
     * Las propias siempre están en el alcance del rol, así que visibleTo no quita nada; se aplica
     * igual porque es la regla única de permisos: si cambia, este listado la sigue.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function ownedBy(Builder $query, User $user): void
    {
        $query->visibleTo($user)->whereBelongsTo($user, 'responsible');
    }

    /**
     * Visitas de "Visitas de docentes": las de todos los docentes según su rol actual, también las de
     * cuentas desactivadas; nunca las de una autoridad. Es la única definición; la usan el listado y su
     * exportación (RF-10). Parte de visibleTo, así que solo una autoridad (o el administrador) obtiene
     * alguna; quién ve y descarga el listado lo decide VisitPolicy.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function ofTeachersFor(Builder $query, User $user): void
    {
        $query->visibleTo($user)->whereRelation('responsible', 'role', Role::Teacher);
    }

    /**
     * Orden de los listados y de la exportación: primero la de fecha de inicio más reciente y, con
     * la misma fecha, la registrada después. Así el orden es siempre el mismo y ninguna visita se
     * repite ni se pierde al cambiar de página o al leer por bloques.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function listOrder(Builder $query): void
    {
        $query->orderByDesc('starts_on')->orderByDesc('id');
    }

    /**
     * Visitas que van después de $visit en el orden de listOrder. La exportación lee así cada bloque,
     * a partir de la última visita leída, en vez de pedir a la base de datos que ordene y salte todas
     * las anteriores cada vez. Si listOrder cambia, esto cambia con él.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function afterInListOrder(Builder $query, self $visit): void
    {
        $startsOn = $visit->getRawOriginal('starts_on');

        $query->where(fn (Builder $query) => $query
            ->where('starts_on', '<', $startsOn)
            ->orWhere(fn (Builder $query) => $query->where('starts_on', $startsOn)->where('id', '<', $visit->id)));
    }

    /**
     * Visitas que se solapan total o parcialmente con el período, días límite incluidos (RF-09).
     * Es la única definición del filtro de fechas; la usan el listado y la exportación.
     *
     * - Solo Desde: las que terminan ese día o después.
     * - Solo Hasta: las que empiezan ese día o antes.
     * - Ambas: las que empiezan hasta Hasta y terminan desde Desde. Así, la visita del 28-nov al
     *   3-dic aparece al filtrar diciembre.
     * - Ninguna: no filtra.
     *
     * Las columnas son de tipo fecha, así que se comparan tal cual (sin DATE()) y la consulta usa el
     * índice (starts_on, ends_on) (RNF-05).
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function overlapping(Builder $query, DateRange $range): void
    {
        $query
            ->when($range->from, fn (Builder $query, CarbonImmutable $from) => $query->where('ends_on', '>=', $from->toDateString()))
            ->when($range->to, fn (Builder $query, CarbonImmutable $to) => $query->where('starts_on', '<=', $to->toDateString()));
    }

    /**
     * Visitas que pueden ser la misma que $data: del mismo correo (sin distinguir mayúsculas) y en fechas que
     * se cruzan. No se prohíben, porque una persona puede venir dos veces en esos días por otro motivo.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function similarTo(Builder $query, VisitData $data): void
    {
        $query->where('visitor_email', $data->visitorEmail)->overlapping(new DateRange($data->startsOn, $data->endsOn));
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function responsible(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsible_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'edited_by');
    }

    /**
     * Quién la está editando. Puede estar vencido: pregúntale con isOf() o blocks().
     *
     * @return HasOne<EditTurn, $this>
     */
    public function editTurn(): HasOne
    {
        return $this->hasOne(EditTurn::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function deleter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    /**
     * @return BelongsToMany<VisitType, $this>
     */
    public function types(): BelongsToMany
    {
        return $this->belongsToMany(VisitType::class);
    }
}
