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

    /**
     * Lista los preinscritos cuyo código modular vinculado difiere de colegio_cepre.
     * Solo considera procesos CEPRE y no modifica registros.
     *
     * @return array<int, array{dni: string, cod_modular_admision: ?string, cod_modular_cepre: ?string}>|null
     */
    public function listarCambiosColegioPorProceso(int $idProceso): ?array
    {
        $esProcesoCepre = DB::table('procesos as proceso')
            ->join('modalidad_proceso as modalidad', 'modalidad.id', '=', 'proceso.id_modalidad_proceso')
            ->where('proceso.id', $idProceso)
            ->where(function ($query) {
                $query->where('modalidad.nombre', 'LIKE', '%CEPRE%')
                    ->orWhere('proceso.nombre', 'LIKE', '%CEPRE%');
            })
            ->exists();

        if (! $esProcesoCepre) {
            return null;
        }

        $preinscritos = collect();

        try {
            $preinscritos = DB::table('pre_inscripcion as pre')
                ->join('postulante as pos', 'pos.id', '=', 'pre.id_postulante')
                ->leftJoin('colegios as col', 'col.id', '=', 'pos.id_colegio')
                ->where('pre.id_proceso', $idProceso)
                ->select(
                    'pos.nro_doc as dni',
                    'pos.colegio_cepre',
                    'col.cod_modular as cod_modular_vinculado'
                )
                ->distinct()
                ->get();
        } catch (\Throwable $exception) {
            Log::error('No se pudo listar los cambios de colegio CEPRE.', [
                'id_proceso' => $idProceso,
                'exception' => $exception->getMessage(),
            ]);
            throw new HttpException(502, 'No se pudo consultar los cambios de colegio.');
        }

        $cambios = [];

        foreach ($preinscritos as $preinscrito) {
            $codigoVinculado = trim((string) ($preinscrito->cod_modular_vinculado ?? ''));
            $codigoCepre = trim((string) ($preinscrito->colegio_cepre ?? ''));

            if ($codigoVinculado === $codigoCepre) {
                continue;
            }

            $cambios[] = [
                'dni' => (string) $preinscrito->dni,
                'cod_modular_admision' => $codigoVinculado !== '' ? $codigoVinculado : null,
                'cod_modular_cepre' => $codigoCepre !== '' ? $codigoCepre : null,
            ];
        }

        return $cambios;
    }

    /**
     * Actualiza colegio_cepre sin crear columnas ni migraciones.
     *
     * @return array{proceso_aceptado: bool, modo: string, procesados: int, actualizados: int, sin_codigo: int, errores: int}|null
     */
    public function sincronizarColegiosPorProceso(int $idProceso, string $modo = 'todos'): ?array
    {
        $esProcesoCepre = DB::table('procesos as proceso')
            ->join('modalidad_proceso as modalidad', 'modalidad.id', '=', 'proceso.id_modalidad_proceso')
            ->where('proceso.id', $idProceso)
            ->where(function ($query) {
                $query->where('modalidad.nombre', 'LIKE', '%CEPRE%')
                    ->orWhere('proceso.nombre', 'LIKE', '%CEPRE%');
            })
            ->exists();

        if (! $esProcesoCepre) {
            return null;
        }

        $modo = $modo === 'faltantes' ? 'faltantes' : 'todos';

        $query = DB::table('pre_inscripcion as pre')
            ->join('postulante as pos', 'pos.id', '=', 'pre.id_postulante')
            ->where('pre.id_proceso', $idProceso)
            ->select('pos.id', 'pos.nro_doc')
            ->distinct();

        if ($modo === 'faltantes') {
            $query->where(function ($query) {
                $query->whereNull('pos.colegio_cepre')
                    ->orWhere('pos.colegio_cepre', '');
            });
        }

        $preinscritos = $query->get();
        $procesados = 0;
        $actualizados = 0;
        $sinCodigo = 0;
        $errores = 0;
        $limitados = 0;

        foreach ($preinscritos as $preinscrito) {
            $procesados++;

            try {
                $respuesta = null;

                for ($intento = 1; $intento <= 3; $intento++) {
                    $respuesta = Http::acceptJson()
                        ->withHeaders(['Authorization' => $this->obtenerTokenCepre()])
                        ->timeout(8)
                        ->get($this->obtenerUrlCepre().'/'.rawurlencode((string) $preinscrito->nro_doc));

                    if ($respuesta->status() !== 429) {
                        break;
                    }

                    $limitados++;
                    if ($intento < 3) {
                        usleep(750000 * $intento);
                    }
                }

                if ($respuesta === null || $respuesta->status() === 429) {
                    $errores++;
                    continue;
                }

                if (!$respuesta->successful()) {
                    $errores++;
                    continue;
                }

                $respuestaJson = $respuesta->json();
                $registros = is_array($respuestaJson)
                    ? (array_is_list($respuestaJson) ? $respuestaJson : [$respuestaJson])
                    : [];

                $codigoCepre = null;
                foreach ($registros as $registro) {
                    if (is_array($registro) && isset($registro['cod_modular']) && is_scalar($registro['cod_modular'])) {
                        $codigo = trim((string) $registro['cod_modular']);
                        if ($codigo !== '') {
                            $codigoCepre = $codigo;
                            break;
                        }
                    }
                }

                if ($codigoCepre === null) {
                    $sinCodigo++;
                    continue;
                }

                $filas = DB::table('postulante')
                    ->where('id', $preinscrito->id)
                    ->update(['colegio_cepre' => mb_substr($codigoCepre, 0, 10)]);

                $actualizados += $filas;

                usleep(100000);
            } catch (HttpClientException) {
                $errores++;
            } catch (\Throwable) {
                $errores++;
            }
        }

        return [
            'proceso_aceptado' => true,
            'modo' => $modo,
            'procesados' => $procesados,
            'actualizados' => $actualizados,
            'sin_codigo' => $sinCodigo,
            'errores' => $errores,
            'limitados' => $limitados,
        ];
    }

    private function obtenerUrlCepre(): string
    {
        return rtrim((string) config('services.cepreuna.base_url'), '/');
    }

    private function obtenerTokenCepre(): string
    {
        return (string) config('services.cepreuna.token');
    }
}
