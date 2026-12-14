<?php

namespace Tests\Feature;

use App\Http\Controllers\InscripcionController;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use ReflectionMethod;
use Tests\TestCase;

class FingerlogHuellasSyncTest extends TestCase
{
    public function test_lookup_uses_the_endpoint_once_for_base_or_full_url_configuration(): void
    {
        $expectedEndpoint = 'https://biometrico.unap.edu.pe/biometrico/huellas/v2/biometria/consulta/huellas';
        $lookup = new ReflectionMethod(InscripcionController::class, 'sincronizarHuellasInscripcion');
        $lookup->setAccessible(true);

        foreach ([
            'https://biometrico.unap.edu.pe/biometrico/huellas/v2/biometria',
            $expectedEndpoint,
        ] as $configuredUrl) {
            Config::set('services.fingerlog.base_url', $configuredUrl);
            Config::set('services.fingerlog.token', 'test-token');
            Http::fake([$expectedEndpoint => Http::response([])]);

            $lookup->invoke(new InscripcionController(), '12345678', 1);

            Http::assertSent(fn (ClientRequest $request) => $request->url() === $expectedEndpoint);
        }
    }
}
