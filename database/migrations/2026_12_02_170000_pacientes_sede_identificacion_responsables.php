<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Etapa 4a.2 — Pacientes: identificador tipo + numero (N9), sede (alcance R-04), EPS normalizada y responsables.
 *
 * Aditiva respecto a los datos (D9: se asume que puede haber datos reales):
 * - Columnas nuevas nullable; no se borra ni se vacia nada. Las columnas heredadas del responsable se conservan.
 * - El unico cambio de restriccion es reemplazar UNIQUE(cedula) por UNIQUE(tipo_documento, cedula). Si ya hubiera
 *   duplicados de (tipo, numero) esta migracion falla sin modificar datos y hay que resolverlos antes.
 * - `pacientes.tipo_documento` sigue guardando el codigo; la validacion contra `tipos_documento` es de la aplicacion
 *   (una FK sobre datos existentes desconocidos podria fallar).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pacientes', function (Blueprint $table) {
            $table->foreignId('sede_id')->nullable()->after('categoria_eps')->constrained('sedes')->restrictOnDelete();
            $table->foreignId('eps_id')->nullable()->after('eps')->constrained('eps')->restrictOnDelete();
            $table->boolean('documento_provisional')->default(false)->after('cedula');
            $table->foreignId('created_by')->nullable()->constrained('usuarios')->restrictOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('usuarios')->restrictOnDelete();

            $table->dropUnique(['cedula']);
            $table->unique(['tipo_documento', 'cedula'], 'pacientes_tipo_numero_unique');
            $table->index(['apellidos', 'nombres']);
        });

        Schema::create('responsables', function (Blueprint $table) {
            $table->id();
            $table->foreignId('paciente_id')->constrained('pacientes')->restrictOnDelete();
            $table->string('nombre');
            $table->string('parentesco', 60);
            $table->string('tipo_documento', 10)->nullable();
            $table->string('numero_documento', 20)->nullable();
            $table->string('telefono', 30)->nullable();
            $table->string('correo', 150)->nullable();
            // Firmante de consentimientos del paciente menor o sin capacidad (PAC-08). Maximo uno activo.
            $table->boolean('es_firmante')->default(false);
            $table->boolean('activo')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('usuarios')->restrictOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('usuarios')->restrictOnDelete();
            $table->timestamps();

            $table->index(['paciente_id', 'activo']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('responsables');

        Schema::table('pacientes', function (Blueprint $table) {
            $table->dropIndex(['apellidos', 'nombres']);
            $table->dropUnique('pacientes_tipo_numero_unique');
            $table->unique('cedula');
            $table->dropConstrainedForeignId('updated_by');
            $table->dropConstrainedForeignId('created_by');
            $table->dropColumn('documento_provisional');
            $table->dropConstrainedForeignId('eps_id');
            $table->dropConstrainedForeignId('sede_id');
        });
    }
};
