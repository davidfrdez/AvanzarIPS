<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Cambio aditivo: tablas nuevas. Nada se elimina; los catalogos se desactivan, no se borran (NFR-04).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sedes', function (Blueprint $table) {
            $table->id();
            $table->string('nombre')->unique();
            $table->string('codigo', 30)->nullable()->unique();
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });

        Schema::create('eps', function (Blueprint $table) {
            $table->id();
            $table->string('nombre')->unique();
            $table->string('codigo', 30)->nullable()->unique();
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });

        Schema::create('usuario_sedes', function (Blueprint $table) {
            $table->foreignId('usuario_id')->constrained('usuarios')->restrictOnDelete();
            $table->foreignId('sede_id')->constrained('sedes')->restrictOnDelete();
            $table->primary(['usuario_id', 'sede_id']);
        });

        Schema::create('parametros', function (Blueprint $table) {
            $table->id();
            $table->string('clave')->unique();
            $table->text('valor');
            $table->timestamps();
        });

        // Historial append-only de cambios de parametros (quien, cuando, de que valor a cual).
        Schema::create('parametros_historial', function (Blueprint $table) {
            $table->id();
            $table->string('clave')->index();
            $table->text('valor_anterior')->nullable();
            $table->text('valor_nuevo');
            $table->foreignId('usuario_id')->nullable()->constrained('usuarios')->nullOnDelete();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('parametros_historial');
        Schema::dropIfExists('parametros');
        Schema::dropIfExists('usuario_sedes');
        Schema::dropIfExists('eps');
        Schema::dropIfExists('sedes');
    }
};
