<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\AccionAuditoria;
use App\Models\User;
use App\Support\Auditoria;
use App\Support\Parametros;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class AuthService
{
    private const MENSAJE_GENERICO = 'Las credenciales son incorrectas o la cuenta no está disponible.';

    /** @return array{token: string, user: User, debe_cambiar_clave: bool} */
    public function login(array $data): array
    {
        $user = User::where('correo', $data['correo'])->first();

        // Mensaje unico para: correo inexistente, clave incorrecta, cuenta inactiva o bloqueada
        // (evita enumerar usuarios). Se calcula un hash para igualar tiempos de respuesta.
        if (! $user) {
            Hash::make($data['password']);
            $this->fallar();
        }

        if ($user->bloqueado_hasta && $user->bloqueado_hasta->isFuture()) {
            $this->fallar();
        }

        if (! Hash::check($data['password'], $user->password)) {
            $this->registrarFallo($user);
            $this->fallar();
        }

        if (! $user->esta_activo || $user->accesoVencido()) {
            Auditoria::registrar(AccionAuditoria::INICIO_SESION_FALLIDO, 'usuarios', $user->id, ['motivo' => 'cuenta_no_disponible'], null, $user->id);
            $this->fallar();
        }

        Auditoria::registrar(AccionAuditoria::INICIO_SESION, 'usuarios', $user->id, [], null, $user->id);

        // Una sola sesion por usuario (pendiente de decision del cliente).
        $user->tokens()->delete();

        // Contadores sin eventos de modelo (evita ruido y copia de campos en la auditoria).
        User::whereKey($user->id)->update([
            'intentos_fallidos' => 0,
            'bloqueado_hasta' => null,
            'ultimo_acceso_at' => now(),
        ]);

        $token = $user->createToken(
            'AvanzarAuthToken',
            ['*'],
            now()->addMinutes(Parametros::int('seguridad.token_expira_minutos'))
        )->plainTextToken;

        $user->load('rol.permisos');

        return [
            'token' => $token,
            'user' => $user,
            'debe_cambiar_clave' => (bool) $user->debe_cambiar_clave,
        ];
    }

    public function logout($user): void
    {
        $token = $user->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }

        Auditoria::registrar(AccionAuditoria::CIERRE_SESION, 'usuarios', $user->id, [], null, $user->id);
    }

    public function cambiarPassword(User $user, string $nuevaPassword): void
    {
        $user->password = $nuevaPassword; // cast 'hashed'
        $user->save();

        User::whereKey($user->id)->update(['debe_cambiar_clave' => false]);

        // Cierra el resto de sesiones; conserva la actual.
        $actual = $user->currentAccessToken();
        $user->tokens()
            ->when($actual instanceof PersonalAccessToken, fn ($q) => $q->where('id', '!=', $actual->id))
            ->delete();
    }

    private function registrarFallo(User $user): void
    {
        $intentos = $user->intentos_fallidos + 1;
        $cambios = ['intentos_fallidos' => $intentos];

        $bloquea = $intentos >= Parametros::int('seguridad.max_intentos');

        if ($bloquea) {
            $cambios['bloqueado_hasta'] = now()->addMinutes(Parametros::int('seguridad.bloqueo_minutos'));
            $cambios['intentos_fallidos'] = 0;
        }

        User::whereKey($user->id)->update($cambios);

        Auditoria::registrar(
            $bloquea ? AccionAuditoria::BLOQUEO_CUENTA : AccionAuditoria::INICIO_SESION_FALLIDO,
            'usuarios', $user->id, ['motivo' => 'clave_incorrecta'], null, $user->id
        );
    }

    private function fallar(): never
    {
        throw ValidationException::withMessages(['correo' => [self::MENSAJE_GENERICO]]);
    }
}
