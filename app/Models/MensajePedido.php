<?php

namespace App\Models;

use App\Support\ArchivosFotos;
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

        $disco = ArchivosFotos::disco();

        try {
            if (! ArchivosFotos::esDiscoLocal($disco)) {
                return Storage::disk($disco)->temporaryUrl($this->imagen_path, now()->addMinutes(30));
            }
        } catch (\Throwable) {
            // Fallback a URL normal.
        }

        return ArchivosFotos::url($this->imagen_path);
    }
}
