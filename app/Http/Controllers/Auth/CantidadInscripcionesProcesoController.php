<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Auth\InscripcionLookupService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CantidadInscripcionesProcesoController extends Controller
{
    public function __invoke(
        Request $request,
        InscripcionLookupService $inscripcionLookup
    ): JsonResponse {
        $validated = $request->validate([
            'id_proceso' => ['required', 'integer', 'min:1'],
        ]);

        $idProceso = (int) $validated['id_proceso'];

        $cantidad = $inscripcionLookup->contarPorProceso($idProceso);

        if ($cantidad === null) {
            return response()->json([
                'message' => 'El proceso no corresponde a CEPREUNA.',
            ], 404);
        }

        return response()->json($cantidad);
    }
}
