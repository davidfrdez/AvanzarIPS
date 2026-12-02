<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** HC unica y continua por paciente (HC-01): se abre con el primer documento clinico y nunca se cierra ni se borra. */
class HistoriaClinica extends Model
{
    use Auditable;

    protected $table = 'historias_clinicas';

    protected $fillable = ['paciente_id', 'abierta_at', 'created_by'];

    protected function casts(): array
    {
        return ['abierta_at' => 'datetime'];
    }

    public function paciente(): BelongsTo
    {
        return $this->belongsTo(Paciente::class);
    }

    public function documentos(): HasMany
    {
        return $this->hasMany(HcDocumento::class);
    }
}
