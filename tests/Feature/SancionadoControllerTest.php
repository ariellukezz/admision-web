<?php

namespace Tests\Feature;

use App\Http\Controllers\SancionadoController;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SancionadoControllerTest extends TestCase
{
    private const DNI = '74543134';
    private const PROCESS_ID = 10;
    private const SERVICE_URL = 'https://test-admision.unap.edu.pe/service_observados/api/v1/observaciones/dni/';

    public function test_external_service_observation_blocks_preinscription(): void
    {
        Http::fake([
            self::SERVICE_URL.self::DNI => Http::response([
                'es_observado' => true,
                'observados' => [
                    ['dni' => self::DNI, 'observaciones' => 'CASO DE SUPLANTACIÓN'],
                ],
            ]),
        ]);

        $response = (new SancionadoController())->getSancionado(self::DNI, self::PROCESS_ID);
        $payload = json_decode($response->getContent(), true);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertTrue($payload['estado']);
        $this->assertSame('CASO DE SUPLANTACIÓN', $payload['datos']['observaciones']);
        Http::assertSent(fn (ClientRequest $request) => $request->url() === self::SERVICE_URL.self::DNI);
    }

    public function test_external_service_non_observed_response_does_not_consult_fallback_table(): void
    {
        Http::fake([
            self::SERVICE_URL.self::DNI => Http::response([
                'es_observado' => false,
                'observados' => [],
            ]),
        ]);

        $response = (new SancionadoController())->getSancionado(self::DNI, self::PROCESS_ID);
        $payload = json_decode($response->getContent(), true);

        $this->assertSame(201, $response->getStatusCode());
        $this->assertFalse($payload['estado']);
        $this->assertNull($payload['datos']);
    }

    public function test_fallback_table_is_used_when_external_service_fails(): void
    {
        $dni = (string) random_int(10000000, 99999999);
        while (DB::table('sancionados')->where('dni', $dni)->where('id_proceso', self::PROCESS_ID)->exists()) {
            $dni = (string) random_int(10000000, 99999999);
        }

        DB::beginTransaction();
        try {
            DB::table('sancionados')->insert([
                'dni' => $dni,
                'paterno' => 'Prueba',
                'materno' => 'Temporal',
                'motivo' => 'Registro histórico',
                'id_proceso' => self::PROCESS_ID,
            ]);

            Http::fake([
                self::SERVICE_URL.$dni => Http::response([], 503),
            ]);

            $response = (new SancionadoController())->getSancionado($dni, self::PROCESS_ID);
            $payload = json_decode($response->getContent(), true);

            $this->assertSame(200, $response->getStatusCode());
            $this->assertTrue($payload['estado']);
            $this->assertSame('Registro histórico', $payload['datos']['motivo']);
        } finally {
            DB::rollBack();
        }
    }
}
