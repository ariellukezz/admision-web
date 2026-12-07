<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\VerificarInscripcionesLoteRequest;
use App\Services\Auth\InscripcionLookupService;
use Illuminate\Http\JsonResponse;

class VerificarInscripcionesLoteController extends Controller
{
    public function __invoke(
        VerificarInscripcionesLoteRequest $request,
        InscripcionLookupService $inscripcionLookup
    ): JsonResponse {
        $datos = $request->validated();

        return response()->json([
            'data' => $inscripcionLookup->verificarInscritosEnLote(
                (int) $datos['id_proceso'],
                $datos['dnis']
            ),
        ]);
    }
}
