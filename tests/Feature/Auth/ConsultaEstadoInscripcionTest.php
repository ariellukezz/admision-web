<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Services\Auth\InscripcionLookupService;
use Mockery;
use Tests\TestCase;

class ConsultaEstadoInscripcionTest extends TestCase
{
    public function test_endpoint_requires_authentication(): void
    {
        $this->postJson('/api/v1/inscripciones/verificar', [
            'id_proceso' => 34,
            'dni' => '12345678',
        ])->assertUnauthorized();
    }

    public function test_returns_one_when_postulante_is_registered(): void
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

        $this->postJson('/api/v1/inscripciones/verificar', [
            'id_proceso' => 34,
            'dni' => '12345678',
        ])->assertOk()->assertContent('1');
    }

    public function test_returns_zero_when_postulante_is_not_registered(): void
    {
        $user = new User();
        $user->id = 1;
        $this->actingAs($user, 'sanctum');

        $lookup = Mockery::mock(InscripcionLookupService::class);
        $lookup->shouldReceive('estaInscrito')
            ->once()
            ->with(34, '12345678')
            ->andReturn(0);
        $this->app->instance(InscripcionLookupService::class, $lookup);

        $this->postJson('/api/v1/inscripciones/verificar', [
            'id_proceso' => 34,
            'dni' => '12345678',
        ])->assertOk()->assertContent('0');
    }
}
