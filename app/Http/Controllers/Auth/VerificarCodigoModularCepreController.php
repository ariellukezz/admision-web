<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ConsultaEstadoInscripcionRequest;
use App\Services\Auth\CepreColegioVerificationService;
use App\Services\Auth\InscripcionLookupService;
use Illuminate\Http\JsonResponse;

class VerificarCodigoModularCepreController extends Controller
{
    public function __invoke(
        ConsultaEstadoInscripcionRequest $request,
        InscripcionLookupService $inscripcionLookup,
        CepreColegioVerificationService $cepreVerification
    ): JsonResponse {
        $datos = $request->validated();

        return response()->json([
            'estado_inscrito' => $inscripcionLookup->estaInscrito(
                (int) $datos['id_proceso'],
                $datos['dni']
            ),
            ...$cepreVerification->compararCodigoModular($datos['dni']),
        ]);
    }
}
