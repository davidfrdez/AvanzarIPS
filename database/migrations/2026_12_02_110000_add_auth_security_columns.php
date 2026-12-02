<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Cambio aditivo: no elimina ni modifica datos existentes.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('usuarios', function (Blueprint $table) {
            $table->boolean('debe_cambiar_clave')->default(false)->after('esta_activo');
            $table->unsignedSmallInteger('intentos_fallidos')->default(0)->after('debe_cambiar_clave');
            $table->timestamp('bloqueado_hasta')->nullable()->after('intentos_fallidos');
            $table->timestamp('ultimo_acceso_at')->nullable()->after('bloqueado_hasta');
        });

        Schema::table('password_reset_codes', function (Blueprint $table) {
            $table->unsignedSmallInteger('intentos')->default(0)->after('code');
        });
    }

    public function down(): void
    {
        Schema::table('password_reset_codes', function (Blueprint $table) {
            $table->dropColumn('intentos');
        });
        Schema::table('usuarios', function (Blueprint $table) {
            $table->dropColumn(['debe_cambiar_clave', 'intentos_fallidos', 'bloqueado_hasta', 'ultimo_acceso_at']);
        });
    }
};
