<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

#[Fillable(['pedido_id', 'user_id', 'mensaje', 'imagen_path'])]
class MensajePedido extends Model
{
    protected $table = 'mensajes_pedido';

    protected $appends = ['imagen_url'];

    /**
     * @return BelongsTo<Pedido, $this>
     */
    public function pedido(): BelongsTo
    {
        return $this->belongsTo(Pedido::class, 'pedido_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function getImagenUrlAttribute(): ?string
    {
        if (! $this->imagen_path) {
            return null;
        }

        $path = $this->imagen_path;

        $disk = config('filesystems.uploads_disk');

        if ($disk) {
            try {
                return Storage::disk($disk)->temporaryUrl($path, now()->addMinutes(30));
            } catch (\Throwable) {
                return Storage::disk($disk)->url($path);
            }
        }

        return asset($path);
    }
}
