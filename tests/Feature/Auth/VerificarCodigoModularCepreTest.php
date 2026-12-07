<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Services\Auth\CepreColegioVerificationService;
use App\Services\Auth\InscripcionLookupService;
use Mockery;
use Tests\TestCase;

class VerificarCodigoModularCepreTest extends TestCase
{
    public function test_returns_inscription_state_and_modular_code_comparison(): void
    {
        $user = new User();
        $user->id = 1;
        $this->actingAs($user, 'sanctum');

        $lookup = Mockery::mock(InscripcionLookupService::class);
        $lookup->shouldReceive('estaInscrito')
            ->once()
            ->with(34, '12345678')
            ->andReturn(1);
        $this->app->instance(InscripcionLookupService::class, $lookup);

        $verification = Mockery::mock(CepreColegioVerificationService::class);
        $verification->shouldReceive('compararCodigoModular')
            ->once()
            ->with('12345678')
            ->andReturn([
                'codigo_modular_coincide' => 0,
                'cod_modular' => '1154343',
            ]);
        $this->app->instance(CepreColegioVerificationService::class, $verification);

        $this->postJson('/api/v1/inscripciones/verificar-codigo-modular-cepre', [
            'id_proceso' => 34,
            'dni' => '12345678',
        ])->assertOk()->assertExactJson([
            'estado_inscrito' => 1,
            'codigo_modular_coincide' => 0,
            'cod_modular' => '1154343',
        ]);
    }
}
