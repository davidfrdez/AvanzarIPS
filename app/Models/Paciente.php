<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Paciente extends Model
{
    use HasFactory, SoftDeletes, \App\Traits\Auditable;

    protected $table = 'pacientes';

    protected $fillable = [
        'tipo_documento',
        'cedula',
        'nombres',
        'apellidos',
        'fecha_nacimiento',
        'sexo',
        'direccion',
        'barrio',
        'telefono',
        'correo',
        'ocupacion',
        'eps',
        'regimen_salud',
        'categoria_eps',
        'nombre_responsable',
        'telefono_responsable',
        'parentesco_responsable',
        'sede_id',
        'eps_id',
        'documento_provisional',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'fecha_nacimiento' => 'date',
        'documento_provisional' => 'boolean',
    ];

    public function sede(): BelongsTo { return $this->belongsTo(Sede::class); }
    public function epsCatalogo(): BelongsTo { return $this->belongsTo(Eps::class, 'eps_id'); }
    public function responsables(): HasMany { return $this->hasMany(Responsable::class); }
    public function ingreso(): \Illuminate\Database\Eloquent\Relations\HasOne { return $this->hasOne(Ingreso::class); }
    public function episodios(): HasMany { return $this->hasMany(Episodio::class); }

    /** Edad en anios cumplidos (calculada, no almacenada). */
    public function edad(): ?int
    {
        return $this->fecha_nacimiento?->age;
    }

    public function citas(): HasMany { return $this->hasMany(Cita::class); }
    public function historiasClinicasIngreso(): HasMany { return $this->hasMany(HistoriaClinicaIngreso::class); }
    public function consentimientosLegales(): HasMany { return $this->hasMany(ConsentimientoLegal::class); }
    public function ordenesMedicas(): HasMany { return $this->hasMany(OrdenMedica::class); }
    public function consultasEspecialistas(): HasMany { return $this->hasMany(ConsultaEspecialista::class); }
    public function escalasWeefim(): HasMany { return $this->hasMany(EscalaWeefim::class); }
    public function terapias(): HasMany { return $this->hasMany(Terapia::class); }
}
