<?php

declare(strict_types=1);

namespace App\Traits;

use App\Enums\AccionAuditoria;
use App\Models\Paciente;
use App\Support\Auditoria;
use Illuminate\Database\Eloquent\Model;

/**
 * Trait Auditable — registra created/updated/deleted/restored en `auditoria_cambios` (Ley 2015)
 * a traves de App\Support\Auditoria. El detalle NO incluye datos personales ni hashes: solo los nombres
 * de los campos tocados y el valor de los campos de lista blanca (ver Auditoria::VALORES_PERMITIDOS).
 */
trait Auditable
{
    public static function bootAuditable(): void
    {
        static::created(fn (Model $m) => self::registrarAuditoria(AccionAuditoria::CREAR, $m));
        static::updated(fn (Model $m) => self::registrarAuditoria(AccionAuditoria::EDITAR, $m));
        static::deleted(fn (Model $m) => self::registrarAuditoria(AccionAuditoria::ELIMINAR, $m));

        if (method_exists(static::class, 'restored')) {
            static::restored(fn (Model $m) => self::registrarAuditoria(AccionAuditoria::RESTAURAR, $m));
        }
    }

    protected static function registrarAuditoria(AccionAuditoria $accion, Model $model): void
    {
        if ($accion === AccionAuditoria::EDITAR) {
            $nuevos = $model->getDirty();
            if (empty($nuevos)) {
                return; // falso positivo de updated()
            }
            $anteriores = array_intersect_key($model->getOriginal(), $nuevos);
            $detalle = Auditoria::detalleDeCambios($nuevos, $anteriores);
        } elseif ($accion === AccionAuditoria::CREAR) {
            $detalle = Auditoria::detalleDeCambios($model->getAttributes());
        } else {
            $detalle = ['campos' => [], 'valores' => []];
        }

        $pacienteId = $model instanceof Paciente
            ? (int) $model->getKey()
            : ($model->getAttribute('paciente_id') !== null ? (int) $model->getAttribute('paciente_id') : null);

        Auditoria::registrar($accion, $model->getTable(), (int) $model->getKey(), $detalle, $pacienteId);
    }
}
