<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            RolesSeeder::class,          // 1. Primero nacen los roles base (Administrador, Médico, etc.)
            EspecialidadesSeeder::class, // 2. Se crean las especialidades (1: Sin especificar, 2: Fisioterapia, etc.)
            SuperAdminSeeder::class,     // 3a. Super Admin inicial desde variables de entorno (sin credenciales en el repo)
            SuperAdminTemporalSeeder::class, // 3c. Acceso total TEMPORAL (opcional, con vencimiento)
            UsuariosSeeder::class,       // 3b. Profesional ficticio solo en local (SEED_DEMO_USERS=true)
            PermisosSeeder::class,       // 4. Se definen todos los permisos disponibles en el sistema
            PermisoRolSeeder::class,     // 5. Se vinculan los permisos específicos a cada rol (Tabla pivote)
            TiposDocumentoSeeder::class, // 5b. Catalogo de tipos de documento (incluye el provisional de N9)
            DocumentosIngresoSeeder::class, // 5c. Checklist de documentos del ingreso (F1)
            FormatosSeeder::class, // 5d. Formato de HC de ingreso v1 (F1)
            ConsentimientoPlantillasSeeder::class, // 5e. Plantillas de consentimiento SIN texto (N10)
            CatalogosRehabilitacionSeeder::class, // 5f. Areas, funcionalidad y modalidades de horas (4b.1)
            PacientesSeeder::class,      // 6. Se crea paciente de prueba ANTES de Citas 
            CitaSeeder::class,           // 7. Se programan las citas vinculando pacientes, médicos y especialidades
            ObjetivosSeeder::class,      // 8. Se crea el árbol base de Objetivos, Actividades y Respuestas
        ]);
    }
}
