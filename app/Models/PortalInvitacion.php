<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Codigo de activacion de una cuenta del portal. Solo se guarda su hash. */
class PortalInvitacion extends Model
{
    protected $table = 'portal_invitaciones';

    protected $fillable = ['usuario_id', 'codigo_hash', 'expira_at', 'intentos', 'usada_at'];

    protected $hidden = ['codigo_hash'];

    protected function casts(): array
    {
        return ['expira_at' => 'datetime', 'usada_at' => 'datetime', 'usuario_id' => 'integer', 'intentos' => 'integer'];
    }
}
