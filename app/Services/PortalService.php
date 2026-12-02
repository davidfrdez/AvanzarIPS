<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\AccionAuditoria;
use App\Exceptions\ReglaNegocioException;
use App\Mail\InvitacionPortal;
use App\Models\Paciente;
use App\Models\PortalAcceso;
use App\Models\PortalInvitacion;
use App\Models\Responsable;
use App\Models\Rol;
use App\Models\User;
use App\Support\Auditoria;
use App\Support\CatalogoPermisos;
use App\Support\Parametros;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Accesos al portal externo (Etapa 5, E1 — decision 69): Admision invita al responsable activo del paciente o al
 * propio paciente adulto; la persona activa su cuenta con el codigo del correo y su propia clave. El rol Portal no
 * tiene sedes, por lo que ninguna consulta interna le devuelve pacientes: solo ve lo que sus accesos vigentes permiten.
 */
final class PortalService
{
    /**
     * Invita a un responsable (responsable_id) o al propio paciente adulto (sin responsable).
     * Si la persona ya tiene cuenta activa del portal, el acceso queda activo sin nuevo codigo.
     *
     * @return array{acceso: PortalAcceso, codigo_enviado: bool}
     */
    public function invitar(Paciente $paciente, ?int $responsableId, User $actor): array
    {
        [$correo, $nombre, $responsable] = $this->destinatario($paciente, $responsableId);

        return DB::transaction(function () use ($paciente, $responsable, $correo, $nombre, $actor): array {
            $usuario = $this->usuarioPortal($correo, $nombre);

            $duplicado = PortalAcceso::where('usuario_id', $usuario->id)->where('paciente_id', $paciente->id)
                ->where('responsable_id', $responsable?->id)->where('estado', '!=', PortalAcceso::REVOCADO)->exists();
            if ($duplicado) {
                throw new ReglaNegocioException('Esta persona ya tiene una invitación o un acceso vigente a este paciente.', 409);
            }

            $yaActiva = $usuario->esta_activo && PortalAcceso::where('usuario_id', $usuario->id)->where('estado', PortalAcceso::ACTIVO)->exists();

            $acceso = PortalAcceso::create([
                'usuario_id' => $usuario->id, 'paciente_id' => $paciente->id, 'responsable_id' => $responsable?->id,
                'estado' => $yaActiva ? PortalAcceso::ACTIVO : PortalAcceso::INVITADO,
                'invitado_por' => $actor->id, 'invitado_at' => now(), 'activado_at' => $yaActiva ? now() : null,
            ]);

            if (! $yaActiva) {
                $this->emitirCodigo($usuario);
            }

            return ['acceso' => $acceso->refresh(), 'codigo_enviado' => ! $yaActiva];
        });
    }

    public function reenviar(PortalAcceso $acceso): void
    {
        if ($acceso->estado !== PortalAcceso::INVITADO) {
            throw new ReglaNegocioException('Solo se reenvía la invitación de un acceso que aún no se ha activado.');
        }
        $this->emitirCodigo($acceso->usuario);
    }

    public function revocar(PortalAcceso $acceso, string $motivo, User $actor): PortalAcceso
    {
        if ($acceso->estado === PortalAcceso::REVOCADO) {
            throw new ReglaNegocioException('El acceso ya fue revocado.');
        }

        return DB::transaction(function () use ($acceso, $motivo, $actor): PortalAcceso {
            $acceso->update([
                'estado' => PortalAcceso::REVOCADO, 'revocado_por' => $actor->id, 'revocado_at' => now(), 'motivo_revocacion' => $motivo,
            ]);

            // Sin otro acceso no revocado, la cuenta del portal se desactiva y se cierran sus sesiones.
            $usuario = $acceso->usuario;
            $quedan = PortalAcceso::where('usuario_id', $usuario->id)->where('estado', '!=', PortalAcceso::REVOCADO)->exists();
            if (! $quedan) {
                $usuario->update(['esta_activo' => false]);
                $usuario->tokens()->delete();
                PortalInvitacion::where('usuario_id', $usuario->id)->whereNull('usada_at')->update(['expira_at' => now()]);
            }

            return $acceso->refresh();
        });
    }

    /**
     * Activacion publica: correo + codigo + clave nueva. Respuesta identica ante cualquier fallo (no revela si el
     * correo existe). Cada fallo cuenta un intento; agotados, el codigo deja de servir y hay que reenviarlo.
     */
    public function activar(string $correo, string $codigo, string $password): bool
    {
        $usuario = User::where('correo', Str::lower(trim($correo)))
            ->whereHas('rol', fn ($r) => $r->where('nombre', CatalogoPermisos::ROL_PORTAL))->first();
        if (! $usuario) {
            return false;
        }

        $invitacion = PortalInvitacion::where('usuario_id', $usuario->id)->whereNull('usada_at')->latest('id')->first();
        if (! $invitacion || $invitacion->expira_at->isPast() || $invitacion->intentos >= Parametros::int('seguridad.otp_max_intentos')) {
            return false;
        }
        if (! Hash::check(Str::upper(trim($codigo)), $invitacion->codigo_hash)) {
            PortalInvitacion::whereKey($invitacion->id)->increment('intentos');

            return false;
        }

        $pendientes = PortalAcceso::where('usuario_id', $usuario->id)->where('estado', PortalAcceso::INVITADO);
        if (! (clone $pendientes)->exists()) {
            return false;
        }

        DB::transaction(function () use ($usuario, $invitacion, $pendientes, $password): void {
            $usuario->password = $password; // cast 'hashed'
            $usuario->esta_activo = true;
            $usuario->save();
            User::whereKey($usuario->id)->update(['debe_cambiar_clave' => false, 'intentos_fallidos' => 0, 'bloqueado_hasta' => null]);
            $usuario->tokens()->delete();

            $invitacion->update(['usada_at' => now()]);
            $pendientes->get()->each(fn (PortalAcceso $a) => $a->update(['estado' => PortalAcceso::ACTIVO, 'activado_at' => now()]));

            Auditoria::registrar(AccionAuditoria::EDITAR, 'portal_activacion', $usuario->id, ['estado' => PortalAcceso::ACTIVO], null, $usuario->id);
        });

        return true;
    }

    /** @return array{0: string, 1: string, 2: ?Responsable} correo, nombre y responsable (null = el paciente) */
    private function destinatario(Paciente $paciente, ?int $responsableId): array
    {
        if ($responsableId !== null) {
            $r = Responsable::where('paciente_id', $paciente->id)->whereKey($responsableId)->first();
            if (! $r || ! $r->activo) {
                throw new ReglaNegocioException('El responsable no existe o no está activo en la ficha del paciente.');
            }
            if (blank($r->correo)) {
                throw new ReglaNegocioException('El responsable no tiene correo registrado; agrégalo en la ficha antes de invitarlo.');
            }

            return [Str::lower(trim((string) $r->correo)), (string) $r->nombre, $r];
        }

        $edad = $paciente->edad();
        if ($edad === null || $edad < Parametros::int('consentimientos.edad_mayoria')) {
            throw new ReglaNegocioException('El paciente es menor de edad (o no tiene fecha de nacimiento): se invita a su responsable.');
        }
        if (blank($paciente->correo)) {
            throw new ReglaNegocioException('El paciente no tiene correo registrado; agrégalo en la ficha antes de invitarlo.');
        }

        return [Str::lower(trim((string) $paciente->correo)), trim("{$paciente->nombres} {$paciente->apellidos}"), null];
    }

    /** Reutiliza la cuenta del portal con ese correo o la crea inactiva. Un correo de usuario interno no se reutiliza. */
    private function usuarioPortal(string $correo, string $nombre): User
    {
        $rolPortal = Rol::where('nombre', CatalogoPermisos::ROL_PORTAL)->firstOrFail();
        $existente = User::withTrashed()->where('correo', $correo)->first();

        if ($existente) {
            if ($existente->rol_id !== $rolPortal->id || $existente->trashed()) {
                throw new ReglaNegocioException('Ese correo pertenece a una cuenta interna de la plataforma; registra otro correo para el portal.', 409);
            }

            return $existente;
        }

        $usuario = (new User())->forceFill([
            'nombre' => $nombre, 'correo' => $correo, 'rol_id' => $rolPortal->id,
            // Clave aleatoria que nadie conoce: la persona fija la suya al activar.
            'password' => Str::random(40), 'esta_activo' => false,
        ]);
        $usuario->save();

        return $usuario;
    }

    /** Invalida los codigos anteriores, guarda solo el hash del nuevo y lo envia por correo. */
    private function emitirCodigo(User $usuario): void
    {
        PortalInvitacion::where('usuario_id', $usuario->id)->whereNull('usada_at')->update(['expira_at' => now()]);

        $codigo = Str::upper(Str::random(8));
        PortalInvitacion::create([
            'usuario_id' => $usuario->id, 'codigo_hash' => Hash::make($codigo),
            'expira_at' => now()->addHours(Parametros::int('portal.invitacion_horas')),
        ]);

        try {
            Mail::to($usuario->correo)->send(new InvitacionPortal($codigo, rtrim((string) config('app.frontend_url'), '/').'/portal/activar'));
        } catch (Throwable $e) {
            // Sin datos personales en el log; Admision puede reenviar la invitacion.
            Log::error('Fallo el envio de la invitacion al portal', ['exception' => $e::class]);
        }
    }
}
