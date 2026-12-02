<?php

declare(strict_types=1);

namespace Tests\Feature\Concerns;

use App\Models\AreaIntervencion;
use App\Models\CanalAprendizaje;
use App\Models\Consultorio;
use App\Models\Episodio;
use App\Models\Ingreso;
use App\Models\ModalidadHoras;
use App\Models\NivelFuncionalidad;
use App\Models\ObjetivoRehabilitacion;
use App\Models\Paciente;
use App\Models\Programa;
use App\Models\Rol;
use App\Models\Sede;
use App\Models\Sesion;
use App\Models\User;
use App\Services\CronogramaService;
use App\Services\ProgramaService;
use Database\Seeders\CatalogosRehabilitacionSeeder;
use Database\Seeders\PermisoRolSeeder;
use Database\Seeders\PermisosSeeder;
use Database\Seeders\RolesSeeder;
use Illuminate\Support\Carbon;

/**
 * Escenario ficticio de un dia de rehabilitacion: miercoles 2027-03-10, una sede, coordinador, admision, dos
 * profesionales, un paciente con programa vigente (3 objetivos de COGNITIVO) y cronograma con N sesiones de 45 min
 * desde las 08:00. Ningun dato real.
 */
trait EscenarioRehabilitacion
{
    protected const CLAVE = 'ClaveSegura123';

    protected Sede $sede;

    protected User $coordinador;

    protected User $admision;

    protected User $medico;

    protected User $medico2;

    protected Paciente $paciente;

    protected Episodio $episodio;

    protected Programa $programa;

    protected Consultorio $consultorio;

    protected AreaIntervencion $area;

    protected function prepararEscenario(int $sesionesPorDia = 2): void
    {
        Carbon::setTestNow('2027-03-10 07:00:00');
        $this->seed([RolesSeeder::class, PermisosSeeder::class, PermisoRolSeeder::class, CatalogosRehabilitacionSeeder::class]);

        $this->sede = Sede::create(['nombre' => 'Sede ficticia', 'codigo' => 'SF', 'activo' => true]);
        $this->coordinador = $this->usuario('Coordinador');
        $this->admision = $this->usuario('Admision');
        $this->medico = $this->usuario('Medico', 'Profesional ficticio uno');
        $this->medico2 = $this->usuario('Medico', 'Profesional ficticio dos');
        $this->consultorio = Consultorio::create(['sede_id' => $this->sede->id, 'nombre' => 'Consultorio ficticio 1', 'activo' => true]);

        $this->paciente = Paciente::create([
            'tipo_documento' => 'CC', 'cedula' => '9800000401', 'nombres' => 'Paciente', 'apellidos' => 'Ficticio',
            'fecha_nacimiento' => '2016-06-06', 'sexo' => 'F', 'direccion' => 'Dir', 'barrio' => 'Bar',
            'telefono' => '3000000000', 'eps' => 'EPS Ficticia', 'sede_id' => $this->sede->id,
        ]);
        $ingreso = Ingreso::create(['paciente_id' => $this->paciente->id, 'fecha_ingreso' => now(), 'servicio_destino' => Episodio::SERVICIO_REHABILITACION, 'horas_ordenadas' => 40]);
        $this->episodio = Episodio::create([
            'paciente_id' => $this->paciente->id, 'ingreso_id' => $ingreso->id, 'servicio' => Episodio::SERVICIO_REHABILITACION,
            'estado' => 'activo', 'abierto_at' => now(),
        ]);

        $this->area = AreaIntervencion::where('codigo', 'COGNITIVO')->firstOrFail();
        $objetivos = collect(range(1, 3))->map(fn ($n) => ObjetivoRehabilitacion::create([
            'area_id' => $this->area->id, 'codigo' => "9.{$n}", 'descripcion' => "Objetivo ficticio {$n}", 'orden' => $n,
        ])->id)->all();
        $canal = CanalAprendizaje::create(['nombre' => 'CANAL FICTICIO', 'descripcion' => 'Descripcion ficticia', 'orden' => 10]);

        $servicio = app(ProgramaService::class);
        $borrador = $servicio->crear($this->paciente, $this->medico, [
            'episodio_id' => $this->episodio->id, 'modalidad_id' => ModalidadHoras::where('horas_mes', 40)->value('id'),
            'canal_id' => $canal->id, 'nivel_funcionalidad_id' => NivelFuncionalidad::where('nombre', 'MEDIA')->value('id'),
            'objetivos' => $objetivos,
        ]);
        $this->programa = $servicio->firmar($borrador, $this->medico, self::CLAVE);

        app(CronogramaService::class)->crear($this->paciente, $this->coordinador, [
            'episodio_id' => $this->episodio->id, 'anio' => 2027, 'mes' => 3, 'dias' => ['X'],
            'hora_inicio' => '08:00', 'sesiones_por_dia' => $sesionesPorDia,
        ]);
    }

    protected function usuario(string $rol, ?string $nombre = null): User
    {
        $u = (new User())->forceFill([
            'nombre' => $nombre ?? "Usuario ficticio {$rol}", 'correo' => strtolower($rol).'.'.uniqid().'@example.invalid',
            'password' => self::CLAVE, 'rol_id' => Rol::where('nombre', $rol)->value('id'), 'esta_activo' => true,
            'documento_identidad' => '1000000401', 'profesion' => 'Terapeuta ficticio',
        ]);
        $u->save();
        $u->sedes()->sync([$this->sede->id]);

        return $u;
    }

    /** Sesiones de hoy en orden de hora. */
    protected function sesionesDeHoy()
    {
        return Sesion::whereDate('fecha', '2027-03-10')->orderBy('hora_inicio')->get();
    }

    /** Llegada + asignacion por API. */
    protected function llegarYAsignar(Sesion $sesion, User $profesional, ?string $grupo = null): void
    {
        $this->actingAs($this->admision, 'sanctum')->postJson("/api/sesiones/{$sesion->id}/checkin")->assertOk();
        $this->actingAs($this->coordinador, 'sanctum')->putJson("/api/sesiones/{$sesion->id}/asignacion", [
            'profesional_id' => $profesional->id, 'consultorio_id' => $this->consultorio->id, 'grupo' => $grupo,
        ])->assertOk();
    }
}
