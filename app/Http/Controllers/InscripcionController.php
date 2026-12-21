<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use App\Models\Postulante;
use App\Models\Inscripcion;
use App\Models\Proceso;
use App\Models\AvancePostulante;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\View;

use Carbon\Carbon;
use App\Exports\InscripcionExport;
use App\Exports\TablaGenericaExport;
use Maatwebsite\Excel\Facades\Excel;
use Mpdf\Mpdf;
use GuzzleHttp\Client;

class InscripcionController extends Controller
{
    private function obtenerFotoBase64Inscripcion(string $dni, ?int $idProceso = null): array
    {
        $user = auth()->user();
        if (!$user || !in_array((int) $user->id_rol, [1, 2], true)) {
            return ['ok' => false, 'status' => 403, 'error' => 'La cuenta no puede consultar fotos.'];
        }

        $dni = preg_replace('/[^0-9]/', '', $dni);
        if (strlen($dni) < 8 || strlen($dni) > 12) {
            return ['ok' => false, 'status' => 400, 'error' => 'El DNI no es válido.'];
        }

        $procesoUsuario = (int) $user->id_proceso;
        $procesoFiltro = (int) $idProceso;
        if ((int) $user->id_rol === 2) {
            if (!$procesoUsuario) {
                return ['ok' => false, 'status' => 403, 'error' => 'Tu usuario no tiene un proceso asignado.'];
            }
            $procesoFiltro = 0;
        } elseif (!$procesoFiltro) {
            $procesoFiltro = $procesoUsuario;
        }

        $baseUrl = rtrim((string) config('services.photos.base_url'), '/');
        if ($baseUrl === '') {
            return ['ok' => false, 'status' => 500, 'error' => 'No está configurado el API de fotos.'];
        }

        $fotoTokenPlain = (string) (session('fotos_api_token') ?: config('services.photos.token', ''));
        if ($fotoTokenPlain === '') {
            return ['ok' => false, 'status' => 401, 'error' => 'No hay token autorizado del servicio de fotos en la sesión.'];
        }

        try {
            \Log::info('Consulta foto inscripción', [
                'dni' => $dni,
                'proceso' => $procesoFiltro ?: $procesoUsuario,
                'rol' => (int) $user->id_rol,
                'tiene_token_sesion' => session()->has('fotos_api_token'),
            ]);

            $respuesta = Http::accept('image/jpeg')
                ->withToken($fotoTokenPlain)
                ->timeout(12)
                ->get($baseUrl.'/fotos/jpg/'.rawurlencode($dni));
            if (!$respuesta->successful()) {
                $status = $respuesta->status();
                \Log::warning('Foto inscripción no disponible', [
                    'dni' => $dni,
                    'http_status' => $status,
                    'respuesta' => $respuesta->body(),
                ]);
                $error = match ($status) {
                    401 => 'Token inválido o vencido.',
                    403 => 'La cuenta no tiene permiso para consultar esta foto.',
                    404 => 'No existe una foto dentro del alcance autorizado.',
                    default => 'No se pudo consultar la foto.',
                };
                return ['ok' => false, 'status' => $status === 404 ? 404 : ($status ?: 502), 'error' => $error];
            }

            $contenido = $respuesta->body();
            if ($contenido === '') {
                return ['ok' => false, 'status' => 502, 'error' => 'El API devolvió una imagen vacía.'];
            }

            $headerType = strtolower((string) $respuesta->header('Content-Type'));
            $detectedType = function_exists('finfo_open')
                ? (new \finfo(FILEINFO_MIME_TYPE))->buffer($contenido)
                : null;

            if (
                (!str_contains($headerType, 'image/jpeg') && !str_contains($headerType, 'image/jpg'))
                && (!in_array($detectedType, ['image/jpeg', 'image/jpg'], true))
            ) {
                return ['ok' => false, 'status' => 502, 'error' => 'El API no devolvió una imagen JPEG válida.'];
            }

            return [
                'ok' => true,
                'dni' => $dni,
                'id_proceso' => $procesoFiltro ?: $procesoUsuario,
                'etapa' => 'inscripcion',
                'content_type' => 'image/jpeg',
                'base64' => base64_encode($contenido),
            ];
        } catch (\Throwable $e) {
            report($e);
            return ['ok' => false, 'status' => 502, 'error' => 'No fue posible conectar con el servicio de fotos.'];
        }
    }

    public function fotoBase64(Request $request, string $dni)
    {
        $idProceso = $request->integer('id_proceso') ?: null;
        $resultado = $this->obtenerFotoBase64Inscripcion($dni, $idProceso);

        if (!($resultado['ok'] ?? false)) {
            return response()->json([
                'error' => $resultado['error'] ?? 'No se pudo consultar la foto.',
            ], (int) ($resultado['status'] ?? 502));
        }

        return response()->json([
            'dni' => $resultado['dni'],
            'id_proceso' => $resultado['id_proceso'],
            'etapa' => $resultado['etapa'],
            'content_type' => $resultado['content_type'],
            'base64' => $resultado['base64'],
        ]);
    }

    public function index()
    {
        return Inertia::render('Inscripciones/impresion');
    }

    private function sincronizarHuellasInscripcion(string $dni, int $idProceso): array
    {
        $resultado = ['derecha' => false, 'izquierda' => false];
        $baseUrl = rtrim((string) config('services.fingerlog.base_url'), '/');
        $token = (string) config('services.fingerlog.token');

        if ($baseUrl === '' || $token === '') {
            return $resultado;
        }

        $endpoint = str_ends_with($baseUrl, '/consulta/huellas')
            ? $baseUrl
            : $baseUrl.'/consulta/huellas';

        try {
            $consulta = Http::acceptJson()
                ->withToken($token)
                ->timeout(6)
                ->post($endpoint, [
                    'dni' => $dni,
                    'proceso_id' => $idProceso,
                    'etapa' => 'inscripcion',
                    'tipo' => 'inscripcion',
                ]);

            if (!$consulta->successful()) {
                return $resultado;
            }

            $datos = $consulta->json();
            $huellas = is_array($datos) ? ($datos['huellas'] ?? null) : null;
            if (!is_array($huellas)) {
                return $resultado;
            }

            $carpeta = public_path('documentos/'.$idProceso.'/inscripciones/huellas');
            if (!File::exists($carpeta)) {
                File::makeDirectory($carpeta, 0755, true, true);
            }

            $descargas = [
                'derecha' => ['url' => $huellas['derecha'] ?? null, 'archivo' => $dni.'x.jpg'],
                'izquierda' => ['url' => $huellas['izquierda'] ?? null, 'archivo' => $dni.'.jpg'],
            ];

            foreach ($descargas as $lado => $descarga) {
                $url = is_string($descarga['url']) ? trim($descarga['url']) : '';
                if ($url === '') {
                    $archivoLocal = $carpeta.'/'.$descarga['archivo'];
                    $resultado[$lado] = File::exists($archivoLocal);
                    continue;
                }

                $imagen = Http::accept('image/*')
                    ->withToken($token)
                    ->timeout(6)
                    ->get($url);

                if (!$imagen->successful() || $imagen->body() === '') {
                    continue;
                }

                $temporal = $carpeta.'/'.$descarga['archivo'].'.tmp';
                file_put_contents($temporal, $imagen->body());
                rename($temporal, $carpeta.'/'.$descarga['archivo']);
                $resultado[$lado] = true;
            }

            foreach ($descargas as $lado => $descarga) {
                if (! $resultado[$lado]) {
                    $resultado[$lado] = File::exists($carpeta.'/'.$descarga['archivo']);
                }
            }
        } catch (\Throwable $exception) {
            report($exception);
        }

        return $resultado;
    }

    public function getPostulantes(Request $request)
    {
        $query_where = [];
        $res = Postulante::select(
            'postulante.nro_doc as value',
            DB::raw("CONCAT( postulante.nombres,' ',postulante.primer_apellido, postulante.primer_apellido) as label")
        )
            ->where($query_where)
            ->where(function ($query) use ($request) {
                return $query
                    ->orWhere('postulante.nro_doc', 'LIKE', '%' . $request->term . '%')
                    ->orWhere('postulante.nombres', 'LIKE', '%' . $request->term . '%')
                    ->orWhere('postulante.primer_apellido', 'LIKE', '%' . $request->term . '%');
            })->orderBy('postulante.id', 'DESC')
            ->paginate(10);

        $this->response['estado'] = true;
        $this->response['datos'] = $res;
        return response()->json($this->response, 200);
    }

    public function getPostulanteByDni($dni){

        $sancionado = DB::table('sancionados')
            ->where('dni', $dni)
            ->where('id_proceso', auth()->user()->id_proceso)
            ->first();

        if( $sancionado ){
            $this->response['estado'] = true;
            $this->response['mensaje'] = "El postulante está observado";
            $this->response['motivo'] = $sancionado->motivo ?? 'No especificado';
            $this->response['observacion'] = $sancionado->observacion ?? null;
            return response()->json($this->response, 200);
        }
        else {

            $res = DB::select("SELECT postulante.id as id_postulante, postulante.nro_doc AS dni, postulante.nombres,
            postulante.primer_apellido, postulante.segundo_apellido, postulante.sexo, postulante.fec_nacimiento,
            postulante.foto_url AS postulante_foto, postulante.revisado as postulante_revisado,
            postulante.tiene_revision_activa,
            programa.id AS id_programa, programa.nombre as programa, programa.codigo as cod_programa,
            colegios.id AS id_colegio, concat(colegios.gestion,".'" - "'.", colegios.nombre) AS colegio,
            colegios.id_gestion as id_gestion,
            modalidad.id AS id_modalidad, modalidad.nombre as modalidad,
            procesos.nombre AS proceso, procesos.id as id_proceso,
            departamento.nombre AS departamento, provincia.nombre AS provincia, distritos.nombre AS distrito
            FROM pre_inscripcion
            JOIN postulante ON pre_inscripcion.id_postulante = postulante.id
            JOIN colegios ON postulante.id_colegio = colegios.id
            JOIN programa ON programa.id = pre_inscripcion.id_programa
            JOIN modalidad ON modalidad.id = pre_inscripcion.id_modalidad
            JOIN procesos ON procesos.id = pre_inscripcion.id_proceso
            JOIN ubigeo ON postulante.ubigeo_residencia = ubigeo.ubigeo
            JOIN departamento ON ubigeo.id_departamento = departamento.id
            JOIN provincia ON ubigeo.id_provincia = provincia.id
            JOIN distritos ON ubigeo.id_distrito = distritos.id
            WHERE postulante.nro_doc = ? AND postulante.estado = 1
            AND pre_inscripcion.id_proceso = ?",
                [$dni, auth()->user()->id_proceso]
            );
            if(count($res) > 0 ){
                $resultadoHuellas = $this->sincronizarHuellasInscripcion(
                    $dni,
                    (int) auth()->user()->id_proceso
                );

                $requiereConsultaReniec = ($res[0]->postulante_revisado == 0 || $res[0]->postulante_revisado == null);

                if ($requiereConsultaReniec) {
                    $consulta = DB::table('consultas_reniec')
                        ->orderBy('cant', 'asc')
                        ->first();

                    if ($consulta) {
                        if (!Carbon::now()->isSameDay($consulta->updated_at)) {
                            DB::table('consultas_reniec')
                                ->where('id', $consulta->id)
                                ->update(['cant' => 0, 'updated_at' => now()]);
                            $consulta->cant = 0;
                        }

                        if ($consulta->cant < $consulta->maximo) {
                            DB::table('consultas_reniec')->where('id', $consulta->id)->increment('cant');

                            $response = Http::withHeaders([
                                'Accept' => 'application/json',
                                'Authorization' => 'Bearer '.$consulta->token,
                            ])
                                ->timeout(10)
                                ->get('https://service7.unap.edu.pe/api/v1/reniec/consulta/'.$res[0]->dni);

                            if ($response->ok() && is_array($response['data'] ?? null)) {
                                $data = $response['data'];
                                $postulante = Postulante::find($res[0]->id_postulante);

                                if ($postulante) {
                                    if (!empty($data['apPrimer'])) {
                                        $postulante->primer_apellido = $data['apPrimer'];
                                        $res[0]->primer_apellido = $data['apPrimer'];
                                    }
                                    if (!empty($data['apSegundo'])) {
                                        $postulante->segundo_apellido = $data['apSegundo'];
                                        $res[0]->segundo_apellido = $data['apSegundo'];
                                    }
                                    if (!empty($data['prenombres'])) {
                                        $postulante->nombres = $data['prenombres'];
                                        $res[0]->nombres = $data['prenombres'];
                                    }
                                    if (!empty($data['direccion'])) {
                                        $postulante->direccion = $data['direccion'];
                                    }

                                    if (!empty($data['foto'])) {
                                        $imageData = base64_decode($data['foto']);
                                        if ($imageData !== false) {
                                            $folderPath = public_path('fotos_postulante');
                                            if (!File::exists($folderPath)) {
                                                File::makeDirectory($folderPath, 0755, true, true);
                                            }

                                            $imageName = $res[0]->dni.'.jpg';
                                            File::put($folderPath.'/'.$imageName, $imageData);
                                            $postulante->foto_url = 'fotos_postulante/'.$imageName;
                                            $res[0]->postulante_foto = 'fotos_postulante/'.$imageName;
                                        }
                                    }

                                    $postulante->revisado = 1;
                                    $postulante->save();
                                }
                            }
                        }
                    }
                }

                // Adjuntar estado real de revisión (pre_inscripcion no lo tiene).
                // Fuente: revision_solicitudes, para que el revisor no vea "No hay revisión activa" por error.
                $sol = DB::table('revision_solicitudes')
                    ->where('id_postulante', $res[0]->id_postulante)
                    ->where('estado', '!=', 'completada')
                    ->whereNull('finalizada_at')
                    ->latest('id')
                    ->first();
                if (!$sol) {
                    $sol = DB::table('revision_solicitudes')
                        ->where('id_postulante', $res[0]->id_postulante)
                        ->latest('id')
                        ->first();
                }
                $res[0]->revision_solicitada = $sol && $sol->estado !== 'completada';
                $res[0]->revision_iniciada_at = $sol?->iniciada_at;
                $res[0]->revision_finalizada_at = $sol?->finalizada_at;
                $res[0]->revision_revisor_id = $sol?->revisor_id;
                $res[0]->revision_estado = $sol?->estado;

                $fotoInscripcion = 'documentos/'.auth()->user()->id_proceso.'/inscripciones/fotos/'.$dni.'.jpg';
                $fotoReniec = !empty($res[0]->postulante_foto)
                    ? $res[0]->postulante_foto
                    : null;

                $this->response['estado'] = true;
                $this->response['foto_inscripcion'] = File::exists(public_path($fotoInscripcion))
                    ? $fotoInscripcion
                    : null;
                $this->response['foto_reniec'] = $fotoReniec
                    && File::exists(public_path($fotoReniec))
                    ? $fotoReniec
                    : null;
                $this->response['foto'] = $this->response['foto_reniec']
                    ?: $this->response['foto_inscripcion'];
                $this->response['huellaD'] = $resultadoHuellas['derecha']
                    ? 'documentos/'.auth()->user()->id_proceso.'/inscripciones/huellas/'.$dni.'x.jpg'
                    : null;
                $this->response['huellaI'] = $resultadoHuellas['izquierda']
                    ? 'documentos/'.auth()->user()->id_proceso.'/inscripciones/huellas/'.$dni.'.jpg'
                    : null;
                $this->response['datos'] = $res[0];
                return response()->json($this->response, 200);
            }
            else{
                $this->response['estado'] = true;
                return response()->json($this->response, 200);
            }

        }

    }

    public function getApoderados($dni){
        $res = DB::select('SELECT apoderado.nro_documento, apoderado.paterno,
        apoderado.materno, apoderado.nombres, tipo_apoderado.nombre AS parentesco
        FROM apoderado
        JOIN postulante ON postulante.id = apoderado.id_postulante
        JOIN tipo_apoderado ON tipo_apoderado.id = apoderado.tipo_apoderado
        WHERE postulante.nro_doc = ' . $dni);

        $this->response['estado'] = true;
        $this->response['datos'] = $res;
        return response()->json($this->response, 200);
    }

    public function getVouchers($dni){
        $res = DB::select('SELECT nro_operacion AS operacion, fecha, hora, codigo, monto FROM comprobante
        WHERE estado = 1 AND ndoc_postulante = ' . $dni);

        $this->response['estado'] = true;
        $this->response['datos'] = $res;
        return response()->json($this->response, 200);
    }

    public function getDocumentos($dni){
        $res = DB::select("SELECT
        documento.id, documento.codigo, documento.nombre,
        documento.url, documento.estado, documento.verificado,
        documento.id_tipo_documento,
        tipo_documento.nombre AS tipo
        FROM documento
        LEFT JOIN tipo_documento ON tipo_documento.id = documento.id_tipo_documento
        JOIN postulante ON documento.id_postulante = postulante.id
        WHERE documento.is_deleted = 0
        AND documento.estado = 1
        AND (
            COALESCE(documento.id_tipo_documento, 0) <> 2
            OR (
                documento.id = (
                    SELECT MAX(documento_reciente.id)
                    FROM documento AS documento_reciente
                    WHERE documento_reciente.id_postulante = documento.id_postulante
                    AND documento_reciente.id_tipo_documento = 2
                    AND documento_reciente.is_deleted = 0
                    AND documento_reciente.estado = 1
                )
                AND EXISTS (
                    SELECT 1
                    FROM pre_inscripcion
                    WHERE pre_inscripcion.id_postulante = documento.id_postulante
                    AND pre_inscripcion.id_proceso = ?
                    AND pre_inscripcion.id_programa IN (38, 16)
                )
            )
        )
        AND postulante.nro_doc = ?", [auth()->user()->id_proceso, $dni]);
        $this->response['estado'] = true;
        $this->response['datos'] = $res;
        return response()->json($this->response, 200);
    }

    public function getPreinscipciones($dni){

        $res = DB::select("SELECT
        pre_inscripcion.estado AS estado,
        programa.nombre AS programa,
        procesos.nombre AS proceso,
        modalidad.nombre AS modalidad
        FROM pre_inscripcion
        JOIN programa ON programa.id = pre_inscripcion.id_programa
        JOIN procesos ON procesos.id = pre_inscripcion.id_proceso AND procesos.id = ".auth()->user()->id_proceso ."
        JOIN modalidad ON modalidad.id = pre_inscripcion.id_modalidad
        JOIN postulante ON postulante.id = pre_inscripcion.id_postulante
        WHERE postulante.nro_doc =  $dni AND pre_inscripcion.id_proceso = ". auth()->user()->id_proceso );

        $this->response['estado'] = true;
        $this->response['datos'] = $res;
        return response()->json($this->response, 200);
    }

    public function getInscripciones($dni){

        $res = DB::select("SELECT
        inscripciones.estado AS estado,
        programa.codigo as cod_programa,
        programa.nombre AS programa,
        procesos.nombre AS proceso,
        modalidad.nombre AS modalidad
        FROM inscripciones
        JOIN programa ON programa.id = inscripciones.id_programa
        JOIN procesos ON procesos.id = inscripciones.id_proceso
        JOIN modalidad ON modalidad.id = inscripciones.id_modalidad
        JOIN postulante ON postulante.id = inscripciones.id_postulante
        WHERE postulante.nro_doc = $dni AND inscripciones.id_proceso = ". auth()->user()->id_proceso);

        $this->response['estado'] = true;
        $this->response['datos'] = $res;
        return response()->json($this->response, 200);
    }

    public function Inscribir(Request $request){

        $proceso = Proceso::find(auth()->user()->id_proceso);
        $dni = $request['postulante']['dni_temp'];

        $prog = $request['postulante']['cod_programa'];
        $res = Inscripcion::where('codigo', 'like', $proceso->codigo_proceso.$prog.'%')
            ->max(\DB::raw('CAST(SUBSTRING(codigo, 7) AS UNSIGNED)')) + 1;
        $res = str_pad($res, 4, '0', STR_PAD_LEFT);

        $inscripcion = Inscripcion::create([
            'codigo' => $proceso->codigo_proceso . $prog . $res,
            'id_postulante'=> $request['postulante']['id'],
            'id_proceso'=> auth()->user()->id_proceso,
            'id_programa' => $request['postulante']['id_programa'],
            'id_modalidad' => $request['postulante']['id_modalidad'],
            'estado' => 0,
            'id_usuario' => auth()->id()
        ]);

        $avance = AvancePostulante::firstOrCreate([
            'dni_postulante'=>$request->dni, 
            'id_proceso'=>$request->id_proceso, 
            'avance' => 3,
        ]);

        $this->pdfInscripcion($dni);

        $this->response['estado'] = true;
        $this->response['datos'] = $dni;
        return response()->json($this->response, 200);

    }


    public function Actualizar(Request $request)
    {
        $inscripcion = Inscripcion::find($request->id);
        $proceso = Proceso::find(auth()->user()->id_proceso);

        $cambioPrograma = $inscripcion->id_programa != $request->id_programa;
        $cambioModalidad = $inscripcion->id_modalidad != $request->id_modalidad;
        $solicitaAnulacion = $request->estado;

        if ($cambioPrograma) {
            $inscripcion->estado = 3;
            $inscripcion->observaciones = "Cambio de programa a {$request->id_programa}";
            $inscripcion->save();

            $id_programa = str_pad($request->id_programa, 2, '0', STR_PAD_LEFT);
            $ultimoCodigo = Inscripcion::where('codigo', 'like', $proceso->codigo_proceso . $id_programa . '%')
                ->max(\DB::raw('CAST(SUBSTRING(codigo, 7) AS UNSIGNED)')) + 1;
            $nuevoCorrelativo = str_pad($ultimoCodigo, 4, '0', STR_PAD_LEFT);
            $nuevoCodigo = $proceso->codigo_proceso . $id_programa . $nuevoCorrelativo;


            $inscripcion = Inscripcion::create([
                'codigo' => $nuevoCodigo,
                'id_postulante' => $request->id_postulante,
                'id_proceso' => auth()->user()->id_proceso,
                'id_programa' => $request->id_programa,
                'id_modalidad' => $request->id_modalidad,
                'estado' => 0,
                'id_usuario' => auth()->id(),
            ]);
        }

        if ($cambioModalidad) {
            $observacionActual = $inscripcion->observaciones ?? '';
            $inscripcion->id_modalidad = $request->id_modalidad;
            $inscripcion->observaciones = trim($observacionActual . " Cambio de modalidad a {$request->id_modalidad}");
            $inscripcion->save();
        }

        if (!$cambioPrograma && !$cambioModalidad && $request->estado != $inscripcion->estado) {
            $inscripcion->estado = $request->estado;
            $inscripcion->observaciones = "Estado actualizado manualmente a {$request->estado}.";
            $inscripcion->save();
        }

        // $this->pdfInscripcion($request->dni);

        $this->response = [
            'titulo' => 'REGISTRO MODIFICADO',
            'mensaje' => 'DATOS ACTUALIZADOS CORRECTAMENTE',
            'estado' => true,
        ];
    }



    // public function pdfInscripcion($dni)
    // {
    //     $proceso = Proceso::find(auth()->user()->id_proceso);
    //     $dia1 = $this->formatDate($proceso->fec_1);
    //     $dia2 = $this->formatDate($proceso->fec_2 ?? null);

    //     $carreras_previas = DB::select("
    //         SELECT codigo, cod_car, nombre, condicion
    //         FROM carreras_previas
    //         WHERE dni_postulante = ?
    //     ", [$dni]);

    //     // La etiqueta depende del total de postulaciones históricas reportadas por OTI.
    //     $nroCarrerasPrevias = count($carreras_previas);
    //     try {
    //         $respuestaCarreras = Http::acceptJson()->timeout(8)->post(
    //             'https://service2.unap.edu.pe/TieneCarrerasPrevias/',
    //             [
    //                 'doc_' => $dni,
    //                 'nom_' => 'DIRECCIÓN',
    //                 'app_' => 'ADMISIÓN',
    //                 'apm_' => 'UNAP',
    //             ]
    //         );

    //         $carrerasServicio = $respuestaCarreras->successful() ? $respuestaCarreras->json() : null;
    //         if (is_array($carrerasServicio)) {
    //             $nroCarrerasPrevias = count($carrerasServicio);
    //         }
    //     } catch (\Throwable $e) {
    //         \Illuminate\Support\Facades\Log::warning('No se pudo consultar el servicio OTI para contar carreras previas en la constancia.', [
    //             'dni' => $dni,
    //             'error' => $e->getMessage(),
    //         ]);
    //     }

    //     $datos = DB::select("
    //         SELECT
    //             postulante.nro_doc AS dni,
    //             inscripciones.codigo as codigo,
    //             postulante.nombres AS nombre,
    //             postulante.primer_apellido AS paterno,
    //             postulante.segundo_apellido AS materno,
    //             programa.nombre AS programa,
    //             inscripciones.id_programa as id_programa,
    //             modalidad.nombre AS modalidad,
    //             procesos.nombre AS proceso,
    //             LPAD(codigo_sunedu,3,'0') AS cod_sunedu,
    //             inscripciones.created_at as fecha,
    //             users.name,
    //             users.paterno as upaterno,
    //             users.dni as user_dni
    //         FROM inscripciones
    //         JOIN postulante ON inscripciones.id_postulante = postulante.id
    //         JOIN programa ON inscripciones.id_programa = programa.id
    //         JOIN modalidad ON inscripciones.id_modalidad = modalidad.id
    //         JOIN procesos ON inscripciones.id_proceso = procesos.id
    //         JOIN users ON inscripciones.id_usuario = users.id
    //         WHERE postulante.nro_doc = ?
    //         AND inscripciones.estado = 0
    //         AND inscripciones.id_proceso = ?
    //     ", [$dni, auth()->user()->id_proceso]);

    //     if (empty($datos)) {
    //         abort(404, "No se encontraron datos para el DNI {$dni}");
    //     }

    //     $fotoResultado = $this->obtenerFotoBase64Inscripcion($dni, (int) auth()->user()->id_proceso);
    //     $fotoBase64 = ($fotoResultado['ok'] ?? false) ? $fotoResultado['base64'] : null;
    //     $fotoContentType = ($fotoResultado['ok'] ?? false) ? $fotoResultado['content_type'] : 'image/jpeg';
    //     $foto = public_path('/documentos/' . auth()->user()->id_proceso . '/inscripciones/fotos/' . $dni . '.jpg');

    //     $fotoTemporal = null;
    //     if ($fotoBase64) {
    //         $directorioTemporal = public_path('temp_fotos');
    //         if (!File::exists($directorioTemporal)) {
    //             File::makeDirectory($directorioTemporal, 0755, true, true);
    //         }
    //         $fotoTemporal = $directorioTemporal.'/'.$dni.'.jpg';
    //         file_put_contents($fotoTemporal, base64_decode($fotoBase64, true));
    //         if (File::exists($fotoTemporal)) {
    //             $foto = $fotoTemporal;
    //         }
    //     }

    //     $idProceso = (int) auth()->user()->id_proceso;
    //     $this->sincronizarHuellasInscripcion($dni, $idProceso);

    //     $huellaIzquierdaPath = public_path("documentos/{$idProceso}/inscripciones/huellas/{$dni}.jpg");
    //     $huellaDerechaPath = public_path("documentos/{$idProceso}/inscripciones/huellas/{$dni}x.jpg");
    //     $huellaIzquierda = File::exists($huellaIzquierdaPath) ? $huellaIzquierdaPath : null;
    //     $huellaDerecha = File::exists($huellaDerechaPath) ? $huellaDerechaPath : null;

    //     $data = $datos[0];

    //     $pdf = Pdf::loadView(
    //         'inscripcion.inscripcion',
    //         compact( 'data', 'carreras_previas', 'nroCarrerasPrevias', 'foto', 'fotoBase64', 'fotoContentType', 'huellaIzquierda', 'huellaDerecha', 'dia1', 'dia2')
    //     )->setPaper('A4', 'portrait');

    //     $output = $pdf->output();

    //     if ($fotoTemporal && File::exists($fotoTemporal)) {
    //         File::delete($fotoTemporal);
    //     }

    //     $rutaTemp = tempnam(storage_path('app'), 'inscripcion_');
    //     if ($rutaTemp === false) {
    //         abort(500, 'No se pudo crear el PDF temporal para la firma.');
    //     }

    //     $documento = null;
    //     try {
    //         if (file_put_contents($rutaTemp, $output) === false || filesize($rutaTemp) === 0) {
    //             abort(500, 'El PDF temporal no se generó correctamente.');
    //         }

    //         $idUsuarioFirmante = 973;
    //         $usuarioFirmante = User::find($idUsuarioFirmante);
    //         if (!$usuarioFirmante) {
    //             abort(400, 'No existe la cuenta del usuario firmante 973.');
    //         }

    //         $firmanteDni = $usuarioFirmante->dni;
    //         if (!$firmanteDni) {
    //             abort(400, 'El usuario firmante no tiene DNI configurado.');
    //         }

    //         $passwordFirma = (string) config('app.pass_firma');
    //         if ($passwordFirma === '') {
    //             abort(500, 'No está configurada la clave del certificado de firma.');
    //         }

    //         $documento = fopen($rutaTemp, 'r');
    //         if ($documento === false) {
    //             abort(500, 'No se pudo abrir el PDF temporal para la firma.');
    //         }

    //         $client = new Client(['timeout' => 60]);
    //         $response = $client->post('https://test-admision.unap.edu.pe/service_firma/firmar-dni/', [
    //             'multipart' => [
    //                 ['name' => 'dni', 'contents' => $firmanteDni],
    //                 ['name' => 'password_p12', 'contents' => $passwordFirma],
    //                 ['name' => 'documento', 'contents' => $documento, 'filename' => $dni.'.pdf'],
    //                 ['name' => 'url', 'contents' => ''],
    //                 ['name' => 'x', 'contents' => '20'],
    //                 ['name' => 'y', 'contents' => '195'],
    //                 ['name' => 'width', 'contents' => '300'],
    //                 ['name' => 'height', 'contents' => '70'],
    //                 ['name' => 'firmante', 'contents' => 'Dr. BLadimiro Centeno Herrera'],
    //                 ['name' => 'cargo', 'contents' => 'DIRECTOR DE ADMISION'],
    //             ],
    //         ]);

    //         $pdfFirmado = $response->getBody()->getContents();
    //         if (!str_starts_with($pdfFirmado, '%PDF-')) {
    //             abort(502, 'El servicio de firma no devolvió un PDF firmado válido.');
    //         }

    //         $rutaCarpeta = public_path('/documentos/' . auth()->user()->id_proceso . '/inscripciones/constancias/');
    //         if (!File::exists($rutaCarpeta)) {
    //             File::makeDirectory($rutaCarpeta, 0755, true);
    //         }

    //         $rutaFinal = $rutaCarpeta . $dni . '.pdf';
    //         if (file_put_contents($rutaFinal, $pdfFirmado) === false || filesize($rutaFinal) === 0) {
    //             abort(500, 'No se pudo guardar la constancia firmada.');
    //         }
    //     } finally {
    //         if (is_resource($documento)) {
    //             fclose($documento);
    //         }
    //         if (File::exists($rutaTemp)) {
    //             File::delete($rutaTemp);
    //         }
    //     }

    //     return response()->file($rutaFinal, [
    //         'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
    //         'Pragma' => 'no-cache',
    //         'Expires' => '0',
    //     ]);

    // }

    ## GENERACIÓN DE PDF SIN FIRMA
    public function pdfInscripcion($dni)
    {
        $proceso = Proceso::find(auth()->user()->id_proceso);
        $dia1 = $this->formatDate($proceso->fec_1);
        $dia2 = $this->formatDate($proceso->fec_2 ?? null);

        $carreras_previas = DB::select("
            SELECT codigo, cod_car, nombre, condicion
            FROM carreras_previas
            WHERE dni_postulante = ?
        ", [$dni]);

        $datos = DB::select("
            SELECT
                postulante.nro_doc AS dni,
                inscripciones.codigo as codigo,
                postulante.nombres AS nombre,
                postulante.primer_apellido AS paterno,
                postulante.segundo_apellido AS materno,
                programa.nombre AS programa,
                inscripciones.id_programa as id_programa,
                modalidad.nombre AS modalidad,
                procesos.nombre AS proceso,
                LPAD(codigo_sunedu,3,'0') AS cod_sunedu,
                inscripciones.created_at as fecha,
                users.name,
                users.paterno as upaterno,
                users.dni as user_dni
            FROM inscripciones
            JOIN postulante ON inscripciones.id_postulante = postulante.id
            JOIN programa ON inscripciones.id_programa = programa.id
            JOIN modalidad ON inscripciones.id_modalidad = modalidad.id
            JOIN procesos ON inscripciones.id_proceso = procesos.id
            JOIN users ON inscripciones.id_usuario = users.id
            WHERE postulante.nro_doc = ?
            AND inscripciones.estado = 0
            AND inscripciones.id_proceso = ?
        ", [$dni, auth()->user()->id_proceso]);

        if (empty($datos)) {
            abort(404, "No se encontraron datos para el DNI {$dni}");
        }

        $foto = public_path('/documentos/' . auth()->user()->id_proceso . '/inscripciones/fotos/' . $dni . '.jpg');
        $huellaIzquierda = public_path('/documentos/' . auth()->user()->id_proceso . '/inscripciones/huellas/' . $dni . '.jpg');
        $huellaDerecha = public_path('/documentos/' . auth()->user()->id_proceso . '/inscripciones/huellas/' . $dni . 'x.jpg');

        $data = $datos[0];

        $pdf = Pdf::loadView(
            'inscripcion.inscripcion',
            compact(
                'data',
                'carreras_previas',
                'foto',
                'huellaIzquierda',
                'huellaDerecha',
                'dia1',
                'dia2'
            )
        )->setPaper('A4', 'portrait');

        $rutaCarpeta = public_path('/documentos/' . auth()->user()->id_proceso . '/inscripciones/constancias/');

        if (!File::exists($rutaCarpeta)) {
            File::makeDirectory($rutaCarpeta, 0755, true);
        }

        $rutaFinal = $rutaCarpeta . $dni . '.pdf';

        $pdf->save($rutaFinal);

        return response()->file($rutaFinal);
    }


    // public function pdfInscripcion($dni) {
    //     $proceso = Proceso::find(auth()->user()->id_proceso);
    //     $dateString1 = $proceso->fec_1;
    //     $dateString2 = $proceso->fec_2 ?? null;
    //     $dia1 = $this->formatDate($dateString1);
    //     $dia2 = $this->formatDate($dateString2);

    //     $carreras_previas = DB::select("SELECT codigo, cod_car, nombre, condicion FROM carreras_previas
    //     WHERE dni_postulante = ?", [$dni]);

    //     $datos = DB::select("SELECT
    //         postulante.nro_doc AS dni,
    //         inscripciones.codigo as codigo,
    //         postulante.nombres AS nombre,
    //         postulante.primer_apellido AS paterno,
    //         postulante.segundo_apellido AS materno,
    //         programa.nombre AS programa,
    //         inscripciones.id_programa as id_programa,
    //         modalidad.nombre AS modalidad,
    //         procesos.nombre AS proceso,
    //         LPAD(codigo_sunedu,3,'0') AS cod_sunedu,
    //         inscripciones.created_at as fecha,
    //         users.name, users.paterno as upaterno
    //     FROM inscripciones
    //     JOIN postulante ON inscripciones.id_postulante = postulante.id
    //     JOIN programa ON inscripciones.id_programa = programa.id
    //     JOIN modalidad ON inscripciones.id_modalidad = modalidad.id
    //     JOIN procesos ON inscripciones.id_proceso = procesos.id
    //     JOIN users on inscripciones.id_usuario = users.id
    //     WHERE postulante.nro_doc = ? AND inscripciones.estado = 0 AND inscripciones.id_proceso = ?", [$dni, auth()->user()->id_proceso]);

    //     $foto = public_path('/documentos/' . auth()->user()->id_proceso . '/inscripciones/fotos/' . $dni . '.jpg');
    //     $huellaIzquierda = public_path('/documentos/' . auth()->user()->id_proceso . '/inscripciones/huellas/' . $dni . '.jpg');
    //     $huellaDerecha = public_path('/documentos/' . auth()->user()->id_proceso . '/inscripciones/huellas/' . $dni . 'x.jpg');

    //     $data = $datos[0];
    //     $pdf = Pdf::loadView('inscripcion.inscripcion', compact('data', 'carreras_previas', 'foto', 'huellaIzquierda', 'huellaDerecha', 'dia1', 'dia2'));
    //     $pdf->setPaper('A4', 'portrait');
    //     $output = $pdf->output();

    //     $rutaCarpeta = public_path('/documentos/'.auth()->user()->id_proceso.'/inscripciones/constancias/');
    //     if (!File::exists($rutaCarpeta)) {
    //         File::makeDirectory($rutaCarpeta, 0755, true, true);
    //     }
    //     file_put_contents($rutaCarpeta . $dni . '.pdf', $output);
    //     return $pdf->stream();
    // }

    // function getFileUrlWithHash($path) {
    //     if (File::exists($path)) {
    //         $hash = md5_file($path);
    //         return $path . '?v=' . $hash;
    //     }
    //     return $path;
    // }


    public function expedientesAptos()
    {
        return Inertia::render('Admin/Resultados/ExpedientesAptos');
    }

    private function consultaExpedientesAptos(Request $request)
    {
        $query = DB::table('inscripciones as ins')
            ->join('programa as pro', 'ins.id_programa', '=', 'pro.id')
            ->join('postulante as pos', 'ins.id_postulante', '=', 'pos.id')
            ->join('puntajes as pun', function ($join) {
                $join->on('pun.dni', '=', 'pos.nro_doc')
                    ->on('pun.id_proceso', '=', 'ins.id_proceso');
            })
            ->select(
                'ins.codigo',
                'pro.nombre as programa',
                'pos.primer_apellido',
                'pos.segundo_apellido',
                'pos.nombres',
                'pos.nro_doc'
            )
            ->where('ins.id_proceso', auth()->user()->id_proceso)
            ->where('ins.estado', 0)
            ->where('pun.apto', 'SI');

        if ($request->filled('search')) {
            $search = trim($request->input('search'));
            $query->where(function ($subquery) use ($search) {
                $subquery->where('ins.codigo', 'LIKE', "%{$search}%")
                    ->orWhere('pro.nombre', 'LIKE', "%{$search}%")
                    ->orWhere('pos.primer_apellido', 'LIKE', "%{$search}%")
                    ->orWhere('pos.segundo_apellido', 'LIKE', "%{$search}%")
                    ->orWhere('pos.nombres', 'LIKE', "%{$search}%")
                    ->orWhere('pos.nro_doc', 'LIKE', "%{$search}%");
            });
        }

        return $query->orderBy('pro.nombre')->orderBy('ins.codigo');
    }

    public function listarExpedientesAptos(Request $request)
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $datos = $this->consultaExpedientesAptos($request)
            ->paginate($validated['per_page'] ?? 20);

        return response()->json(['estado' => true, 'datos' => $datos]);
    }

    public function exportarExpedientesAptosExcel(Request $request)
    {
        $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        $datos = $this->consultaExpedientesAptos($request)->get();
        $datos = $datos->map(fn ($item) => [
            'codigo' => $item->codigo,
            'programa' => $item->programa,
            'primer_apellido' => $item->primer_apellido,
            'segundo_apellido' => $item->segundo_apellido,
            'nombres' => $item->nombres,
            'nro_doc' => $item->nro_doc,
        ]);

        return Excel::download(
            new TablaGenericaExport($datos, ['Código', 'Programa', 'Primer apellido', 'Segundo apellido', 'Nombres', 'N° documento']),
            'expedientes_aptos.xlsx'
        );
    }

    public function exportarExpedientesAptosPdf(Request $request)
    {
        $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        $datos = $this->consultaExpedientesAptos($request)->get();
        $proceso = Proceso::find(auth()->user()->id_proceso);
        $usuario = auth()->user()->name;
        $fechaImpresion = now()->format('d/m/Y H:i:s');
        $agrupado = $datos->groupBy('programa');

        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => 'A4',
            'orientation' => 'P',
            'default_font' => 'dejavusanscondensed',
            'margin_left' => 10,
            'margin_right' => 10,
            'margin_top' => 36,
            'margin_bottom' => 20,
            'margin_header' => 6,
            'margin_footer' => 6,
        ]);

        $mpdf->SetTitle('Expedientes aptos - ' . ($proceso->nombre ?? ''));
        $mpdf->SetAuthor($usuario);
        $mpdf->SetDisplayMode('fullpage');
        $mpdf->SetHTMLHeader(View::make('Reportes.expedientes_aptos_header', compact('proceso'))->render());
        $mpdf->SetHTMLFooter(View::make('Reportes.expedientes_aptos_footer', compact('usuario', 'fechaImpresion'))->render());

        if ($agrupado->isEmpty()) {
            $chunk = View::make('Reportes.expedientes_aptos', [
                'programa' => 'Sin registros',
                'postulantes' => collect(),
            ])->render();
            $mpdf->WriteHTML($chunk);
        } else {
            $esPrimero = true;
            foreach ($agrupado as $programa => $postulantes) {
                if (!$esPrimero) {
                    $mpdf->AddPage();
                }
                $esPrimero = false;

                $chunk = View::make('Reportes.expedientes_aptos', compact('programa', 'postulantes'))->render();
                $mpdf->WriteHTML($chunk);
            }
        }

        $filename = 'expedientes_aptos_' . now()->format('YmdHis') . '.pdf';

        return response(
            $mpdf->Output($filename, \Mpdf\Output\Destination::STRING_RETURN),
            200,
            [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            ]
        );
    }

    public function getInscripcionesAdmin(Request $request) {

        $procesoId = auth()->user()->id_proceso;

        $query = Inscripcion::select(
            'inscripciones.id as id', 'procesos.id as id_proceso', 'postulante.id as id_postulante', 'postulante.nro_doc AS dni', 'inscripciones.codigo as codigo', 'postulante.nombres AS nombres',
            'postulante.primer_apellido AS paterno', 'postulante.segundo_apellido AS materno', 'programa.nombre as programa', 'programa.area as area', 'inscripciones.id_programa as id_programa',
            'modalidad.id as id_modalidad', 'modalidad.nombre as modalidad', 'procesos.nombre AS proceso', 'inscripciones.created_at as fecha', 'inscripciones.estado'
        )
        ->join('postulante','inscripciones.id_postulante', 'postulante.id')
        ->join('programa','inscripciones.id_programa', 'programa.id')
        ->join('modalidad','inscripciones.id_modalidad', 'modalidad.id')
        ->join('procesos','inscripciones.id_proceso', 'procesos.id')
        ->where('inscripciones.id_proceso', $procesoId);

        if ($request->filled('programa')) {
            $query->where('inscripciones.id_programa', $request->programa);
        }

        if ($request->filled('area')) {
            $query->where('programa.area', $request->area);
        }

        if ($request->filled('fecha')) {
            $query->whereDate('inscripciones.created_at', $request->fecha);
        }

        if ($request->filled('fecha_inicio') && $request->filled('fecha_fin')) {
            $query->whereBetween('inscripciones.created_at', [$request->fecha_inicio . ' 00:00:00', $request->fecha_fin . ' 23:59:59']);
        }

        if ($request->filled('term')) {
            $term = $request->term;
            $query->where(function ($q) use ($term) {
                $q->where('modalidad.nombre', 'LIKE', "%{$term}%")
                  ->orWhere('postulante.nro_doc', 'LIKE', "%{$term}%")
                  ->orWhere('postulante.nombres', 'LIKE', "%{$term}%")
                  ->orWhere('postulante.primer_apellido', 'LIKE', "%{$term}%")
                  ->orWhere('postulante.segundo_apellido', 'LIKE', "%{$term}%");
            });
        }

        $res = $query->orderByDesc('inscripciones.created_at')->paginate($request->paginashoja ?? 20);

        return response()->json([
            'estado' => true,
            'datos' => $res,
        ], 200);
    }


    public function descargarListaExcel(Request $request){

        $data = Inscripcion::select([
            'inscripciones.created_at as FECHA DE INSCRIPCIÓN',
            'pro.id as COD PROGRAMA',
            'pro.nombre as PROGRAMA DE ESTUDIOS',
            'pro.area as AREA',
            'moda.id as COD MODALIDAD',
            'moda.nombre as MODALIDAD',
            'pos.nro_doc as N° DOCUMENTO',
            DB::raw('UPPER(pos.primer_apellido) as PATERNO'),
            DB::raw('UPPER(pos.segundo_apellido) as MATERNO'),
            DB::raw('UPPER(pos.nombres) as NOMBRES'),
            DB::raw('IF(pos.sexo = 1, "M", "F") as SEXO'),
            'pos.fec_nacimiento as FEC NACIMIENTO',
            DB::raw('TIMESTAMPDIFF(YEAR, pos.fec_nacimiento, CURDATE()) as EDAD'),
            'pos.ubigeo_residencia as UBIGEO RESIDENCIA',
            'dep.nombre as DEPARTAMENTO RESIDENCIA',
            'prov.nombre as PROVINCIA RESIDENCIA',
            'dist.nombre as DISTRITO RESIDENCIA',
            'pos.anio_egreso as EGRESO',
            'col.cod_modular as COD MODULAR',
            'col.ubigeo as UBIGEO COLEGIO',
            'depC.nombre as DEPARTAMENTO COLEGIO',
            'provC.nombre as PROVINCIA COLEGIO',
            'distC.nombre as DISTRITO COLEGIO'
        ])
        ->join('postulante as pos', 'inscripciones.id_postulante', '=', 'pos.id')
        ->join('programa as pro', 'pro.id', '=', 'inscripciones.id_programa')
        ->join('modalidad as moda', 'moda.id', '=', 'inscripciones.id_modalidad')
        ->join('colegios as col', 'col.id', '=', 'pos.id_colegio')
        ->join('ubigeo as ub', 'ub.ubigeo', '=', 'pos.ubigeo_residencia')
        ->join('departamento as dep', 'dep.id', '=', 'ub.id_departamento')
        ->join('provincia as prov', 'prov.id', '=', 'ub.id_provincia')
        ->join('distritos as dist', 'dist.id', '=', 'ub.id_distrito')
        ->join('ubigeo as ubc', 'ubc.ubigeo', '=', 'col.ubigeo')
        ->join('departamento as depC', 'depC.id', '=', 'ubc.id_departamento')
        ->join('provincia as provC', 'provC.id', '=', 'ubc.id_provincia')
        ->join('distritos as distC', 'distC.id', '=', 'ubc.id_distrito')
        ->where('inscripciones.id_proceso', auth()->user()->id_proceso)
        ->where('inscripciones.estado', 0)
        ->orderBy('pro.nombre')
        ->orderBy('pos.primer_apellido')
        ->get();

         return Excel::download(new InscripcionExport($data), 'reporte.xlsx');

    }


    private function formatDate($dateString)
    {
        if (!$dateString) {
            return null;
        }

        try {
            $date = Carbon::createFromFormat('Y-m-d', $dateString);
            return $date->locale('es')->translatedFormat('l j \d\e F');
        } catch (\Exception $e) {
            return null;
        }
    }


}
