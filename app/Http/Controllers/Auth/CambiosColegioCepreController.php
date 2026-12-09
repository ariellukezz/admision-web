<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Auth\CepreColegioVerificationService;
use Illuminate\Http\JsonResponse;

class CambiosColegioCepreController extends Controller
{
    public function __invoke(
        int $id_proceso,
        CepreColegioVerificationService $cepreVerification
    ): JsonResponse {
        if ($id_proceso < 1) {
            return response()->json([
                'message' => 'El proceso no es válido.',
            ], 422);
        }

        $resultado = $cepreVerification->listarCambiosColegioPorProceso($id_proceso);

        if ($resultado === null) {
            return response()->json([
                'message' => 'El proceso no corresponde a CEPRE.',
            ], 404);
        }

        return response()->json($resultado);
    }
}
