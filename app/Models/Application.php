<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Una postulación. Solo existe cuando Sofía la marca; abrir el link no cuenta. */
class Application extends Model
{
    public const STATUSES = ['pendiente', 'aplicada', 'en_proceso', 'entrevista', 'oferta', 'rechazada', 'retirada'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['applied_at' => 'date', 'next_action_at' => 'date'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function vacancy(): BelongsTo
    {
        return $this->belongsTo(Vacancy::class);
    }
}
