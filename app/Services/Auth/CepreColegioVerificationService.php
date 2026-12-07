<?php

namespace App\Services\Auth;

use Illuminate\Http\Client\HttpClientException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\HttpException;

class CepreColegioVerificationService
{
    /**
     * @return array{codigo_modular_coincide: int, cod_modular?: string}
     */
    public function compararCodigoModular(string $dni): array
    {
        $baseUrl = rtrim((string) config('services.cepreuna.base_url'), '/');
        $token = (string) config('services.cepreuna.token');

        if ($token === '') {
            throw new HttpException(503, 'El servicio CEPREUNA no está configurado.');
        }

        try {
            $respuesta = Http::acceptJson()
                ->withHeaders(['Authorization' => $token])
                ->timeout(8)
                ->get($baseUrl.'/'.rawurlencode($dni))
                ->throw();
        } catch (HttpClientException $exception) {
            Log::warning('No se pudo consultar el servicio de participantes CEPREUNA.', [
                'exception_class' => get_class($exception),
            ]);

            throw new HttpException(502, 'No se pudo consultar el servicio CEPREUNA.');
        }

        $respuestaJson = $respuesta->json();
        if (!is_array($respuestaJson)) {
            throw new HttpException(502, 'El servicio CEPREUNA devolvió una respuesta inválida.');
        }

        $registros = array_is_list($respuestaJson) ? $respuestaJson : [$respuestaJson];
        $codigoCepre = null;
        foreach ($registros as $registro) {
            if (is_array($registro) && isset($registro['cod_modular']) && is_scalar($registro['cod_modular'])) {
                $codigoCepre = trim((string) $registro['cod_modular']);
                if ($codigoCepre !== '') {
                    break;
                }
            }
        }

        if ($codigoCepre === null || $codigoCepre === '') {
            throw new HttpException(502, 'El servicio CEPREUNA no devolvió un código modular.');
        }

        $codigoVinculado = DB::table('postulante as pos')
            ->leftJoin('colegios as col', 'col.id', '=', 'pos.id_colegio')
            ->where('pos.nro_doc', $dni)
            ->value('col.cod_modular');

        $coincide = $codigoVinculado !== null
            && trim((string) $codigoVinculado) === $codigoCepre;

        $resultado = ['codigo_modular_coincide' => (int) $coincide];
        if (!$coincide) {
            $resultado['cod_modular'] = $codigoCepre;
        }

        return $resultado;
    }
}
