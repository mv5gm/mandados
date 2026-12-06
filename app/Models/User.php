<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

#[Fillable([
    'name',
    'foto_perfil',
    'cedula',
    'phone',
    'birth_date',
    'email',
    'password',
    'status',
])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, Notifiable;

    /**
     * @var array<int, string>
     */
    protected $appends = ['foto_perfil_url'];

    public const STATUS_ACTIVE = 'active';

    public const STATUS_PENDING = 'pending';

    public const STATUS_SUSPENDED = 'suspended';

    public const STATUS_BLOCKED = 'blocked';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'phone_verified_at' => 'datetime',
            'birth_date' => 'date',
            'password' => 'hashed',
        ];
    }

    /**
     * @return HasOne<Conductor, $this>
     */
    public function conductor(): HasOne
    {
        return $this->hasOne(Conductor::class);
    }

    /**
     * @return HasMany<DireccionCliente, $this>
     */
    public function direcciones(): HasMany
    {
        return $this->hasMany(DireccionCliente::class, 'cliente_id');
    }

    /**
     * @return HasMany<Pedido, $this>
     */
    public function pedidos(): HasMany
    {
        return $this->hasMany(Pedido::class, 'cliente_id');
    }

    /**
     * @return HasMany<CalificacionPedido, $this>
     */
    public function calificaciones(): HasMany
    {
        return $this->hasMany(CalificacionPedido::class, 'cliente_id');
    }

    /**
     * @return HasMany<TokenDispositivo, $this>
     */
    public function tokensDispositivo(): HasMany
    {
        return $this->hasMany(TokenDispositivo::class);
    }

    /**
     * URL pública de la foto de perfil almacenada.
     * Soporta archivos en public/ (nuevo) y rutas antiguas del disco public (storage).
     */
    protected function fotoPerfilUrl(): Attribute
    {
        return Attribute::get(function (): ?string {
            if ($this->foto_perfil === null) {
                return null;
            }

            $path = ltrim($this->foto_perfil, '/');

            if (is_file(public_path($path))) {
                return asset($path);
            }

            return Storage::disk('public')->url($path);
        });
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }
}
