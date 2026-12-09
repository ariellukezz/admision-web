<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Auth\CepreColegioVerificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SincronizarColegioCepreController extends Controller
{
    public function __invoke(
        Request $request,
        CepreColegioVerificationService $cepreVerification
    ): JsonResponse {
        $idProceso = (int) auth()->user()->id_proceso;
        $modo = $request->input('modo') === 'faltantes' ? 'faltantes' : 'todos';

        if ($idProceso < 1) {
            return response()->json([
                'message' => 'El usuario no tiene un proceso asignado.',
            ], 422);
        }

        $resultado = $cepreVerification->sincronizarColegiosPorProceso($idProceso, $modo);

        if ($resultado === null) {
            return response()->json([
                'message' => 'El proceso asignado no corresponde a CEPRE.',
            ], 404);
        }

        return response()->json($resultado);
    }
}
