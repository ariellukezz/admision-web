<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Services\Auth\InscripcionLookupService;
use Mockery;
use Tests\TestCase;

class VerificarInscripcionesLoteTest extends TestCase
{
    public function test_returns_an_enrollment_state_for_each_document(): void
    {
        $user = new User();
        $user->id = 1;
        $this->actingAs($user, 'sanctum');

        $lookup = Mockery::mock(InscripcionLookupService::class);
        $lookup->shouldReceive('verificarInscritosEnLote')
            ->once()
            ->with(34, ['12345678', '87654321'])
            ->andReturn([
                ['dni' => '12345678', 'estado' => 1],
                ['dni' => '87654321', 'estado' => 0],
            ]);
        $this->app->instance(InscripcionLookupService::class, $lookup);

        $this->postJson('/api/v1/inscripciones/verificar-lote', [
            'id_proceso' => 34,
            'dnis' => ['12345678', '87654321'],
        ])->assertOk()->assertExactJson([
            'data' => [
                ['dni' => '12345678', 'estado' => 1],
                ['dni' => '87654321', 'estado' => 0],
            ],
        ]);
    }

    public function test_requires_valid_document_numbers(): void
    {
        $user = new User();
        $user->id = 1;
        $this->actingAs($user, 'sanctum');

        $this->postJson('/api/v1/inscripciones/verificar-lote', [
            'id_proceso' => 34,
            'dnis' => ['123'],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['dnis.0']);
    }
}
