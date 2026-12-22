<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Domain\AccountData;
use App\Domain\BrokenRule;
use App\Enums\Role;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * Cuenta de una persona (RF-02).
 *
 * No se llena con datos sueltos (Laravel lo impide si no se declara #[Fillable]): sus datos entran por
 * fillFrom(), que cuida el perfil. La contraseña y el estado los cambian sus casos de uso.
 *
 * @property Role $role
 */
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => Role::class,
            'is_active' => 'boolean',
        ];
    }

    /**
     * Copia los datos a sus columnas, sin guardar. Una cuenta nueva nace con cualquier rol; una que ya
     * existe no pasa a otro perfil (Role::changeableTo).
     */
    public function fillFrom(AccountData $data): static
    {
        if ($this->exists && ! $this->role->canChangeTo($data->role)) {
            throw new BrokenRule("La cuenta {$this->id} no puede pasar a otro perfil: {$data->role->label()}.");
        }

        return $this->forceFill([
            'name' => $data->name,
            'email' => $data->email,
            'role' => $data->role,
        ]);
    }

    /**
     * Si se le pueden asignar visitas: una cuenta activa de docente o autoridad. Al desactivarla
     * conserva las que tenía, pero no recibe más.
     */
    public function canReceiveVisits(): bool
    {
        return $this->is_active && $this->role->canHaveVisits();
    }

    /**
     * Visitas de las que la cuenta es responsable: su entorno propio, aunque las haya
     * registrado otra cuenta.
     *
     * @return HasMany<Visit, $this>
     */
    public function visits(): HasMany
    {
        return $this->hasMany(Visit::class, 'responsible_id');
    }
}
