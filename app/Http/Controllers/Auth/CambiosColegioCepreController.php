<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Auth\CepreColegioVerificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CambiosColegioCepreController extends Controller
{
    public function __invoke(
        Request $request,
        CepreColegioVerificationService $cepreVerification
    ): JsonResponse {
        $validated = $request->validate([
            'id_proceso' => ['required', 'integer', 'min:1'],
        ]);

        $idProceso = (int) $validated['id_proceso'];
        $resultado = $cepreVerification->listarCambiosColegioPorProceso($idProceso);

        if ($resultado === null) {
            return response()->json([
                'message' => 'El proceso no corresponde a CEPRE.',
            ], 404);
        }

        return response()->json($resultado);
    }
}
