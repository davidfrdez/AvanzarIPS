<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\HashFirma;
use PHPUnit\Framework\TestCase;

/** Etapa 6 (D16): el hash de lo firmado no depende del orden de claves con que el motor devuelve el JSON. */
class HashFirmaTest extends TestCase
{
    private const SELLO = ['nombre' => 'Profesional Ficticio', 'documento' => '980001', 'rol' => null, 'usuario_id' => 1, 'fecha_hora' => '2026-12-03T10:00:00+00:00'];

    public function test_el_orden_de_claves_no_cambia_el_hash(): void
    {
        $reordenado = ['usuario_id' => 1, 'rol' => null, 'fecha_hora' => '2026-12-03T10:00:00+00:00', 'documento' => '980001', 'nombre' => 'Profesional Ficticio'];

        $this->assertSame(
            HashFirma::de([1, ['b' => 2, 'a' => ['y' => 1, 'x' => 2]], self::SELLO]),
            HashFirma::de([1, ['a' => ['x' => 2, 'y' => 1], 'b' => 2], $reordenado]),
        );
    }

    public function test_el_orden_de_las_listas_si_cuenta(): void
    {
        $this->assertNotSame(HashFirma::de([[1, 2, 3]]), HashFirma::de([[3, 2, 1]]));
    }

    public function test_un_cambio_de_contenido_invalida(): void
    {
        $hash = HashFirma::de(['texto' => 'original', 'sello' => self::SELLO]);

        $this->assertTrue(HashFirma::coincide($hash, ['sello' => self::SELLO, 'texto' => 'original']));
        $this->assertFalse(HashFirma::coincide($hash, ['texto' => 'alterado', 'sello' => self::SELLO]));
        $this->assertFalse(HashFirma::coincide(null, ['texto' => 'original']));
    }

    public function test_acepta_hashes_firmados_antes_del_cambio(): void
    {
        $partes = [7, ['zeta' => 1, 'alfa' => 2], self::SELLO];
        $legado = hash('sha256', (string) json_encode($partes, JSON_UNESCAPED_UNICODE));

        $this->assertNotSame($legado, HashFirma::de($partes));
        $this->assertTrue(HashFirma::coincide($legado, $partes));
    }
}
