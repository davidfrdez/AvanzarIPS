<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Etapa 5 — Portal externo (EXT-02): accesos de responsables y pacientes, invitaciones y PQRS.
 * Solo tablas nuevas (aditivo, D9). Nada se borra: los accesos se revocan con motivo y las PQRS se cierran.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Un usuario del rol Portal puede tener acceso a varios pacientes (por ejemplo, hermanos).
        // responsable_id nulo = el propio paciente (adulto).
        Schema::create('portal_accesos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->constrained('usuarios')->restrictOnDelete();
            $table->foreignId('paciente_id')->constrained('pacientes')->restrictOnDelete();
            $table->foreignId('responsable_id')->nullable()->constrained('responsables')->restrictOnDelete();
            $table->string('estado', 10)->default('invitado'); // invitado | activo | revocado
            $table->foreignId('invitado_por')->nullable()->constrained('usuarios')->restrictOnDelete();
            $table->timestamp('invitado_at')->nullable();
            $table->timestamp('activado_at')->nullable();
            $table->foreignId('revocado_por')->nullable()->constrained('usuarios')->restrictOnDelete();
            $table->timestamp('revocado_at')->nullable();
            $table->text('motivo_revocacion')->nullable();
            $table->timestamps();

            $table->index(['usuario_id', 'estado']);
            $table->index(['paciente_id', 'estado']);
        });

        // Codigo de activacion de la cuenta del portal (solo su hash), con vencimiento e intentos.
        Schema::create('portal_invitaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->constrained('usuarios')->restrictOnDelete();
            $table->string('codigo_hash');
            $table->timestamp('expira_at');
            $table->unsignedTinyInteger('intentos')->default(0);
            $table->timestamp('usada_at')->nullable();
            $table->timestamps();

            $table->index(['usuario_id', 'usada_at']);
        });

        // PQRS (EXT-02). Estados: recibida -> en_tramite -> respondida -> cerrada.
        Schema::create('pqrs', function (Blueprint $table) {
            $table->id();
            $table->string('radicado', 20)->unique();
            $table->string('tipo', 12); // peticion | queja | reclamo | sugerencia | felicitacion
            $table->foreignId('paciente_id')->constrained('pacientes')->restrictOnDelete();
            $table->foreignId('usuario_id')->constrained('usuarios')->restrictOnDelete(); // quien radica (rol Portal)
            $table->string('asunto', 200);
            $table->text('descripcion');
            $table->string('estado', 12)->default('recibida');
            $table->date('vence_el');
            $table->foreignId('tramitada_por')->nullable()->constrained('usuarios')->restrictOnDelete();
            $table->timestamp('tramitada_at')->nullable();
            $table->text('nota_tramite')->nullable(); // interna, no se muestra en el portal
            $table->text('respuesta')->nullable();
            $table->foreignId('respondida_por')->nullable()->constrained('usuarios')->restrictOnDelete();
            $table->timestamp('respondida_at')->nullable();
            $table->foreignId('cerrada_por')->nullable()->constrained('usuarios')->restrictOnDelete();
            $table->timestamp('cerrada_at')->nullable();
            $table->timestamps();

            $table->index(['estado', 'vence_el']);
            $table->index(['paciente_id', 'created_at']);
            $table->index('usuario_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pqrs');
        Schema::dropIfExists('portal_invitaciones');
        Schema::dropIfExists('portal_accesos');
    }
};
