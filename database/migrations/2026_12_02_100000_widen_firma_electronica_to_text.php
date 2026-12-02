<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// La firma se guarda cifrada (cast `encrypted`); una imagen en base64 cifrada
// desborda string(255). Se amplia a TEXT. Cambio aditivo: no elimina datos.
return new class extends Migration
{
    public function up(): void
    {
        foreach (['terapias', 'consultas_especialistas'] as $tabla) {
            Schema::table($tabla, function (Blueprint $table) {
                $table->text('firma_electronica')->change();
            });
        }
    }

    public function down(): void
    {
        // Reversion intencionalmente vacia: volver a string(255) podria truncar firmas.
    }
};
