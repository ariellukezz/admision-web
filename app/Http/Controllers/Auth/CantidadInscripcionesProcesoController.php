<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Auth\InscripcionLookupService;
use Illuminate\Http\JsonResponse;

class CantidadInscripcionesProcesoController extends Controller
{
    public function __invoke(
        int $id_proceso,
        InscripcionLookupService $inscripcionLookup
    ): JsonResponse {
        if ($id_proceso < 1) {
            return response()->json([
                'message' => 'El proceso no es válido.',
            ], 422);
        }

        return response()->json([
            'data' => $inscripcionLookup->contarPorProceso($id_proceso),
        ]);
    }
}
