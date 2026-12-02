<?php

declare(strict_types=1);

namespace App\Enums;

enum AccionAuditoria: string
{
    case CREAR = 'CREAR';
    case EDITAR = 'EDITAR';
    case ELIMINAR = 'ELIMINAR';
    case RESTAURAR = 'RESTAURAR';
    case CONSULTAR = 'CONSULTAR';
    case CARGA_MASIVA = 'CARGA_MASIVA';
    case INICIO_SESION = 'INICIO_SESION';
    case CIERRE_SESION = 'CIERRE_SESION';
    case INICIO_SESION_FALLIDO = 'INICIO_SESION_FALLIDO';
    case BLOQUEO_CUENTA = 'BLOQUEO_CUENTA';
    case FIRMAR = 'FIRMAR';
    case FIRMA_FALLIDA = 'FIRMA_FALLIDA';
    case PUBLICAR = 'PUBLICAR';
    case EXPORTAR = 'EXPORTAR';
}
