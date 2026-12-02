<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Rol extends Model
{
    // Laravel por defecto busca la tabla 'rols', así que forzamos 'roles'
    protected $table = 'roles';

    protected $fillable = ['nombre'];

    protected function casts(): array
    {
        return ['es_sistema' => 'boolean'];
    }
    public function usuarios()
    {
        // Un rol tiene muchos usuarios
        return $this->hasMany(User::class);
    }
    public function permisos()
    {
        // belongsToMany(ModeloRelacionado, tabla_pivote, foreign_key_local, foreign_key_relacionada)
        return $this->belongsToMany(Permiso::class, 'permiso_rol', 'rol_id', 'permiso_id');
    }
}
