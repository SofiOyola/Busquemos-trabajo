<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Correo de alertas ya procesado (solo su id, sin el contenido). */
class EmailMessage extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['received_at' => 'datetime'];
    }
}
