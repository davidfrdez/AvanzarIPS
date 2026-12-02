<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Mail\SendResetCode;
use App\Models\PasswordResetCode;
use App\Models\User;
use App\Support\Parametros;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Throwable;

class PasswordResetController extends Controller
{
    /** Respuesta identica exista o no el correo (evita enumerar usuarios). */
    public function sendCode(Request $request): JsonResponse
    {
        $data = $request->validate(['correo' => 'required|email']);

        $user = User::where('correo', $data['correo'])->where('esta_activo', true)->first();

        if ($user) {
            PasswordResetCode::where('correo', $data['correo'])->delete();

            // 8 caracteres alfanumericos; se guarda solo su hash.
            $code = Str::upper(Str::random(8));

            PasswordResetCode::create([
                'correo' => $data['correo'],
                'code' => Hash::make($code),
                'created_at' => now(),
            ]);

            try {
                Mail::to($data['correo'])->send(new SendResetCode($code, config('app.frontend_url')));
            } catch (Throwable $e) {
                // Se registra el error sin datos personales y no se informa al cliente.
                Log::error('Fallo el envio del codigo de recuperacion', ['exception' => $e::class]);
            }
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Si el correo está registrado, recibirás un código de recuperación.',
        ]);
    }

    public function validateCode(Request $request): JsonResponse
    {
        $data = $request->validate([
            'correo' => 'required|email',
            'code' => 'required|string',
        ]);

        if (! $this->codigoValido($data['correo'], $data['code'])) {
            return $this->errorCodigo();
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Código válido, puedes proceder a cambiar la contraseña.',
        ]);
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'correo' => 'required|email',
            'code' => 'required|string',
            'password' => ['required', 'string', 'confirmed', Password::min(8)->mixedCase()->numbers()],
        ]);

        if (! $this->codigoValido($data['correo'], $data['code'])) {
            return $this->errorCodigo();
        }

        $user = User::where('correo', $data['correo'])->where('esta_activo', true)->first();

        if (! $user) {
            return $this->errorCodigo();
        }

        $user->password = $data['password']; // cast 'hashed'
        $user->save();

        // Desbloquea, quita la obligacion de cambio y cierra sesiones abiertas.
        User::whereKey($user->id)->update([
            'intentos_fallidos' => 0,
            'bloqueado_hasta' => null,
            'debe_cambiar_clave' => false,
        ]);
        $user->tokens()->delete();

        PasswordResetCode::where('correo', $data['correo'])->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Contraseña actualizada con éxito',
        ]);
    }

    /** Valida codigo, expiracion e intentos; cuenta cada fallo y borra el codigo al agotarse. */
    private function codigoValido(string $correo, string $code): bool
    {
        $record = PasswordResetCode::where('correo', $correo)->latest('id')->first();

        if (! $record) {
            return false;
        }

        $expirado = $record->created_at->addMinutes(Parametros::int('seguridad.otp_minutos'))->isPast();

        if ($expirado || $record->intentos >= Parametros::int('seguridad.otp_max_intentos')) {
            $record->delete();

            return false;
        }

        if (! Hash::check(Str::upper($code), $record->code)) {
            PasswordResetCode::whereKey($record->id)->increment('intentos');

            return false;
        }

        return true;
    }

    private function errorCodigo(): JsonResponse
    {
        return response()->json([
            'status' => 'error',
            'message' => 'El código es incorrecto o ha expirado.',
        ], 422);
    }
}
