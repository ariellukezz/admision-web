<?php

namespace Tests\Unit\Services\Auth;

use App\Services\Auth\CepreColegioVerificationService;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Mockery;
use Tests\TestCase;

class CepreColegioVerificationServiceTest extends TestCase
{
    private const DNI = '60487043';
    private const API_URL = 'https://sistemas.cepreuna.edu.pe/api/v1/'.self::DNI;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.cepreuna.base_url' => 'https://sistemas.cepreuna.edu.pe/api/v1',
            'services.cepreuna.token' => 'test-token',
        ]);
    }

    public function test_returns_one_when_cepre_and_linked_modular_codes_match(): void
    {
        $this->fakeCeperModularCode('1154343');
        $this->mockLinkedModularCode('1154343');

        $resultado = app(CepreColegioVerificationService::class)
            ->compararCodigoModular(self::DNI);

        $this->assertSame(['codigo_modular_coincide' => 1], $resultado);
        Http::assertSent(fn (ClientRequest $request) =>
            $request->url() === self::API_URL
            && $request->hasHeader('Authorization', 'test-token')
        );
    }

    public function test_returns_zero_and_cepre_modular_code_when_codes_differ(): void
    {
        $this->fakeCeperModularCode('1154343');
        $this->mockLinkedModularCode('1234567');

        $resultado = app(CepreColegioVerificationService::class)
            ->compararCodigoModular(self::DNI);

        $this->assertSame([
            'codigo_modular_coincide' => 0,
            'cod_modular' => '1154343',
        ], $resultado);
    }

    private function fakeCeperModularCode(string $codigo): void
    {
        Http::fake([
            self::API_URL => Http::response([
                ['cod_modular' => $codigo],
                ['cod_modular' => $codigo],
            ]),
        ]);
    }

    private function mockLinkedModularCode(?string $codigo): void
    {
        $query = Mockery::mock(Builder::class);
        DB::shouldReceive('table')
            ->once()
            ->with('postulante as pos')
            ->andReturn($query);
        $query->shouldReceive('leftJoin')
            ->once()
            ->with('colegios as col', 'col.id', '=', 'pos.id_colegio')
            ->andReturnSelf();
        $query->shouldReceive('where')
            ->once()
            ->with('pos.nro_doc', self::DNI)
            ->andReturnSelf();
        $query->shouldReceive('value')
            ->once()
            ->with('col.cod_modular')
            ->andReturn($codigo);
    }
}
