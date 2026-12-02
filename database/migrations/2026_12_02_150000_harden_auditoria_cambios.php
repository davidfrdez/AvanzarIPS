<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Endurece la auditoria: columna paciente_id (accesos a HC), indices de consulta y FK sin cascada
// (borrar un usuario ya no puede arrastrar su auditoria). Cambio aditivo salvo la FK, que solo
// cambia de comportamiento. La proteccion contra UPDATE/DELETE a nivel de BD se activa con
// `php artisan auditoria:proteger` (ver documentation/04-arquitectura.md).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('auditoria_cambios', function (Blueprint $table) {
            $table->dropForeign(['usuario_id']);
        });

        Schema::table('auditoria_cambios', function (Blueprint $table) {
            $table->foreign('usuario_id')->references('id')->on('usuarios')->restrictOnDelete();
            $table->unsignedBigInteger('paciente_id')->nullable()->after('registro_id')->index();
            $table->index(['nombre_tabla', 'registro_id'], 'idx_audit_recurso');
            $table->index('created_at', 'idx_audit_fecha');
        });
    }

    public function down(): void
    {
        Schema::table('auditoria_cambios', function (Blueprint $table) {
            $table->dropIndex('idx_audit_fecha');
            $table->dropIndex('idx_audit_recurso');
            $table->dropIndex(['paciente_id']);
            $table->dropColumn('paciente_id');
            $table->dropForeign(['usuario_id']);
        });

        Schema::table('auditoria_cambios', function (Blueprint $table) {
            $table->foreign('usuario_id')->references('id')->on('usuarios')->cascadeOnDelete();
        });
    }
};
