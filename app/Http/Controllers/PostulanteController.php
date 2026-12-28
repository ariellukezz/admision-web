<?php

namespace App\Http\Controllers;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Http\Request;
use App\Models\Proceso;
use App\Models\CarrerasPrevias;
use App\Models\Ingresante;
use App\Models\Postulante;
use App\Models\Apoderado;
use App\Models\Paso;
use App\Models\Cambio;
use App\Exports\TablaGenericaExport;
use Excel;
use App\Models\Documento;
use App\Mail\CodigoVerificacionDatos;
use App\Models\Setting;
use App\Models\SmtpAccount;
use Illuminate\Support\Facades\Config;

class PostulanteController extends Controller
{

  /**
   * Convierte texto a mayúsculas de forma segura
   */
  private function safeUpper($value, $encoding = 'UTF-8')
  {
      if (is_null($value) || $value === '') {
          return $value;
      }
      return mb_strtoupper($value, $encoding);
  }

  private function coincideIdentidadPreexistente(Postulante $postulante, Request $request): bool
  {
      $normalizarTexto = static function ($value): string {
          $value = preg_replace('/\s+/u', ' ', trim((string) $value));
          return mb_strtoupper($value, 'UTF-8');
      };
      $normalizarCelular = static function ($value): string {
          return preg_replace('/\D+/', '', (string) $value);
      };
      $normalizarCorreo = static function ($value): string {
          return mb_strtolower(trim((string) $value), 'UTF-8');
      };
      $normalizarFecha = static function ($value): string {
          return substr(trim((string) $value), 0, 10);
      };
      $coincideSiRegistrado = static function ($registrado, $ingresado, callable $normalizar): bool {
          $valorRegistrado = $normalizar($registrado);
          return $valorRegistrado === '' || $valorRegistrado === $normalizar($ingresado);
      };

      return $coincideSiRegistrado($postulante->primer_apellido, $request->primer_apellido, $normalizarTexto)
          && $coincideSiRegistrado($postulante->segundo_apellido, $request->segundo_apellido, $normalizarTexto)
          && $coincideSiRegistrado($postulante->nombres, $request->nombres, $normalizarTexto)
          && $coincideSiRegistrado($postulante->email, $request->correo, $normalizarCorreo)
          && $coincideSiRegistrado($postulante->celular, $request->celular, $normalizarCelular)
          && $coincideSiRegistrado($postulante->fec_nacimiento, $request->fec_nacimiento, $normalizarFecha);
  }

  public function getPostulanteXDni(Request $request)
  {
    $res = DB::table('postulante as p')
      ->select('p.id','p.primer_apellido','p.segundo_apellido','p.nombres','p.email as correo','p.celular','p.fec_nacimiento',
          'p.ubigeo_nacimiento as ubigeo','p.ubigeo_residencia','p.direccion','p.sexo','p.estado_civil',
          DB::raw("CONCAT(p.ubigeo_nacimiento,'-',depN.nombre,'/',provN.nombre,'/',distN.nombre) AS nacimiento"),
          DB::raw("CONCAT(p.ubigeo_residencia,'-',depR.nombre,'/',provR.nombre,'/',distR.nombre) AS residencia"))
      ->leftJoin('ubigeo as un', 'p.ubigeo_nacimiento', '=', 'un.ubigeo')
      ->leftJoin('departamento as depN', 'un.id_departamento', '=', 'depN.id')
      ->leftJoin('provincia as provN', 'un.id_provincia', '=', 'provN.id')
      ->leftJoin('distritos as distN', 'un.id_distrito', '=', 'distN.id')
      ->leftJoin('ubigeo as ur', 'p.ubigeo_residencia', '=', 'ur.ubigeo')
      ->leftJoin('departamento as depR', 'ur.id_departamento', '=', 'depR.id')
      ->leftJoin('provincia as provR', 'ur.id_provincia', '=', 'provR.id')
      ->leftJoin('distritos as distR', 'ur.id_distrito', '=', 'distR.id')
      ->where('p.nro_doc', $request->nro_doc)
      ->get();

      if(count($res) > 0){
        $this->response['estado'] = true;
        $this->response['datos'] = $res;
        return response()->json($this->response, 200);
      }
      else{
        $this->response['estado'] = false;
        return response()->json($this->response, 200);
      }

  }


  public function getPostulanteXDni2(Request $request)
  {
    $res = DB::table('postulante as p')
        ->select('p.id','p.tipo_doc','p.primer_apellido','p.segundo_apellido','p.apellido_casada','p.nombres','p.email as correo','p.celular','p.fec_nacimiento',
            'p.anio_egreso as egreso','p.id_colegio','p.observaciones','p.ubigeo_nacimiento as ubigeo','p.ubigeo_residencia','p.direccion','p.sexo','p.estado_civil',
            DB::raw("CONCAT(p.ubigeo_nacimiento,'-',depN.nombre,'/',provN.nombre,'/',distN.nombre) AS nacimiento"),
            DB::raw("CONCAT(p.ubigeo_residencia,'-',depR.nombre,'/',provR.nombre,'/',distR.nombre) AS residencia"))
        ->leftJoin('ubigeo as un', 'p.ubigeo_nacimiento', '=', 'un.ubigeo')
        ->leftJoin('departamento as depN', 'un.id_departamento', '=', 'depN.id')
        ->leftJoin('provincia as provN', 'un.id_provincia', '=', 'provN.id')
        ->leftJoin('distritos as distN', 'un.id_distrito', '=', 'distN.id')
        ->leftJoin('ubigeo as ur', 'p.ubigeo_residencia', '=', 'ur.ubigeo')
        ->leftJoin('departamento as depR', 'ur.id_departamento', '=', 'depR.id')
        ->leftJoin('provincia as provR', 'ur.id_provincia', '=', 'provR.id')
        ->leftJoin('distritos as distR', 'ur.id_distrito', '=', 'distR.id')
        ->where('p.nro_doc', $request->nro_doc)
        ->get();

    $this->response['estado'] = true;
    $this->response['datos'] = $res;
    $this->response['requires_email_verification'] = Setting::get('preinscripcion_email_verification', '1') === '1';
    return response()->json($this->response, 200);
  }

  public function getCertificadoPreinscripcion(Request $request, $dni = null)
  {
    $nroDoc = $dni ?? $request->nro_doc;
    if (!$nroDoc) {
        return response()->json(['estado' => false, 'mensaje' => 'El documento es obligatorio'], 422);
    }

    $postulante = Postulante::where('nro_doc', $nroDoc)->first();
    if (!$postulante) {
        return response()->json(['estado' => false, 'mensaje' => 'No se encontró el postulante'], 404);
    }

    $documento = Documento::where('id_postulante', $postulante->id)
        ->where('id_tipo_documento', 1)
        ->where('estado', 1)
        ->where(function ($query) {
            $query->whereNull('is_deleted')->orWhere('is_deleted', false);
        })
        ->orderByDesc('id')
        ->first();

    if (!$documento) {
        return response()->json(['estado' => false, 'mensaje' => 'No hay certificado registrado'], 404);
    }

    return response()->json([
        'estado' => true,
        'datos' => [
            'tipo_certificado' => $documento->observacion,
            'codigo_certificado' => $documento->codigo,
        ],
    ], 200);
  }

  public function enviarCodigoVerificacionDatos(Request $request)
  {
      $request->validate(['nro_doc' => 'required|string']);

      $postulante = DB::table('postulante')->where('nro_doc', $request->nro_doc)->first();
      if (!$postulante || !$postulante->email) {
          return response()->json(['estado' => false, 'mensaje' => 'No se encontró un correo asociado a su documento'], 422);
      }

      $codigo = str_pad(random_int(0, 999999), 6, '0', STR_PAD_LEFT);
      $cacheKey = 'codigo_verif_datos_' . $request->nro_doc;
      Cache::put($cacheKey, $codigo, now()->addMinutes(3));

      // Use a random active SMTP account, or fall back to default config
      $smtp = SmtpAccount::where('is_active', true)->inRandomOrder()->first();
      if ($smtp) {
          Config::set('mail.mailers.smtp_dynamic', [
              'transport'  => $smtp->mailer,
              'host'       => $smtp->host,
              'port'       => $smtp->port,
              'encryption' => $smtp->encryption,
              'username'   => $smtp->username,
              'password'   => $smtp->password,
          ]);
          Config::set('mail.from.address', $smtp->from_address);
          Config::set('mail.from.name', $smtp->from_name);

          try {
              Mail::mailer('smtp_dynamic')->to($postulante->email)->send(new CodigoVerificacionDatos($codigo, $postulante->nombres ?? ''));
          } catch (\Exception $e) {
              $smtp->update([
                  'is_active'     => false,
                  'error_message' => $e->getMessage(),
                  'error_at'      => now(),
              ]);

              $fallback = SmtpAccount::where('is_active', true)->inRandomOrder()->first();
              if ($fallback) {
                  Config::set('mail.mailers.smtp_dynamic', [
                      'transport'  => $fallback->mailer,
                      'host'       => $fallback->host,
                      'port'       => $fallback->port,
                      'encryption' => $fallback->encryption,
                      'username'   => $fallback->username,
                      'password'   => $fallback->password,
                  ]);
                  Config::set('mail.from.address', $fallback->from_address);
                  Config::set('mail.from.name', $fallback->from_name);

                  try {
                      Mail::mailer('smtp_dynamic')->to($postulante->email)->send(new CodigoVerificacionDatos($codigo, $postulante->nombres ?? ''));
                  } catch (\Exception $e2) {
                      $fallback->update([
                          'is_active'     => false,
                          'error_message' => $e2->getMessage(),
                          'error_at'      => now(),
                      ]);
                      return response()->json(['estado' => false, 'mensaje' => 'No se pudo enviar el correo. Intente nuevamente.'], 500);
                  }
              } else {
                  return response()->json(['estado' => false, 'mensaje' => 'No se pudo enviar el correo. Intente nuevamente.'], 500);
              }
          }
      } else {
          try {
              Mail::to($postulante->email)->send(new CodigoVerificacionDatos($codigo, $postulante->nombres ?? ''));
          } catch (\Exception $e) {
              return response()->json(['estado' => false, 'mensaje' => 'No se pudo enviar el correo. Intente nuevamente.'], 500);
          }
      }

      $email = $postulante->email;
      $atPos = strpos($email, '@');
      $masked = $atPos !== false
          ? substr($email, 0, min(3, $atPos)) . '***' . substr($email, $atPos)
          : '***';

      $this->response['estado'] = true;
      $this->response['mensaje'] = 'Código enviado';
      $this->response['email'] = $masked;
      return response()->json($this->response, 200);
  }

  public function verificarCodigoDatos(Request $request)
  {
      $request->validate([
          'nro_doc' => 'required|string',
          'codigo'  => 'required|string|size:6',
      ]);

      $cacheKey = 'codigo_verif_datos_' . $request->nro_doc;
      $cached = Cache::get($cacheKey);

      if (!$cached) {
          return response()->json(['estado' => false, 'mensaje' => 'El código expiró o no fue solicitado'], 422);
      }

      if ($cached !== $request->codigo) {
          return response()->json(['estado' => false, 'mensaje' => 'Código incorrecto'], 422);
      }

      Cache::forget($cacheKey);

      $this->response['estado'] = true;
      $this->response['mensaje'] = 'Código verificado';
      return response()->json($this->response, 200);
  }

  public function saveDniPostulante(Request $request) {

      $postulante = Postulante::create([
        'tipo_doc' => $request->tipo_doc,
        'nro_doc' => $request->nro_doc,
        'nro_doc_opcional' => strlen($request->nro_doc) > 8 ? $request->nro_doc : null,
        'ubigeo_nacimiento' => $request->ubigeo_nacimiento,
        'primer_apellido' => $this->safeUpper($request->paterno),
        'segundo_apellido' => $this->safeUpper($request->materno),
        'nombres' => $this->safeUpper($request->nombres),
        'ubigeo_residencia' => $request->ubigeo_nacimiento
      ]);
      $this->response['tipo'] = 'success';
      $this->response['titulo'] = 'REGISTRO NUEVO';
      $this->response['estado'] = true;
      $this->response['datos'] = $postulante;

      return response()->json($this->response, 200);
  }

  public function savePostulante(Request $request) {

    DB::beginTransaction();
    try {

    $solo_unapellido = 1;
    if($request->segundo_apellido === null){
      $solo_unapellido = 0;
    }

    $validarDatosExistentes = $request->boolean('validar_datos_existentes');
    $postulante = $validarDatosExistentes
        ? Postulante::where('nro_doc', $request->nro_doc)->lockForUpdate()->first()
        : ($request->id
            ? Postulante::find($request->id)
            : Postulante::where('nro_doc', $request->nro_doc)->first());

    if ($validarDatosExistentes && (!$postulante || !$this->coincideIdentidadPreexistente($postulante, $request))) {
        DB::rollBack();
        return response()->json([
            'estado' => false,
            'mensaje' => 'Los nombres, fecha de nacimiento, celular o correo no coinciden con los datos registrados para este documento.',
        ], 422);
    }

    if (!$postulante) {
        $postulante = Postulante::create([
            'tipo_doc' => $request->tipo_doc,
            'nro_doc' => $request->nro_doc,
            'nro_doc_opcional' => strlen($request->nro_doc) > 8 ? $request->nro_doc : null,
            'ubigeo_nacimiento' => $request->ubigeo_nacimiento,
            'sexo' => $request->sexo,
            'estado_civil' => $request->estado_civil,
            'primer_apellido' => $this->safeUpper($request->primer_apellido),
            'segundo_apellido' => $this->safeUpper($request->segundo_apellido),
            'solo_un_apellido' => $solo_unapellido,
            'nombres' => $this->safeUpper($request->nombres),
            'email' => $request->correo,
            'celular' => $request->celular,
            'fec_nacimiento' => $request->fec_nacimiento,
        ]);
        $this->response['tipo'] = 'success';
        $this->response['titulo'] = 'REGISTRO NUEVO';
        $this->response['mensaje'] = 'Postulante '.$postulante->nombres.' creado con exito';
        $this->response['estado'] = true;
        $this->response['datos'] = $postulante;
    } else {
        $postulante->tipo_doc = $request->tipo_doc;
        $postulante->nro_doc = $request->nro_doc;
        $postulante->nro_doc_opcional = strlen($request->nro_doc) > 8 ? $request->nro_doc : null;
        $postulante->ubigeo_nacimiento = $request->ubigeo_nacimiento;
        $postulante->sexo = $request->sexo;
        $postulante->estado_civil = $request->estado_civil;
        $postulante->primer_apellido = $this->safeUpper($request->primer_apellido);
        $postulante->segundo_apellido = $this->safeUpper($request->segundo_apellido);
        $postulante->solo_un_apellido = $solo_unapellido;
        $postulante->nombres = $this->safeUpper($request->nombres);
        $postulante->email = $request->correo;
        $postulante->celular = $request->celular;
        $postulante->fec_nacimiento = $request->fec_nacimiento;
        $postulante->save();

        $this->response['tipo'] = 'info';
        $this->response['titulo'] = '!REGISTRO MODIFICADO!';
        $this->response['mensaje'] = 'Datos del '.$postulante->nombres.' actualizados';
        $this->response['estado'] = true;
        $this->response['datos'] = $postulante;

      }

      DB::commit();
      return response()->json($this->response, 200);

    } catch (\Exception $e) {
      DB::rollBack();
      $this->response['estado'] = false;
      $this->response['mensaje'] = 'Error al guardar: ' . $e->getMessage();
      return response()->json($this->response, 500);
    }

  }

    public function saveResidencia(Request $request ) {

      $postulante = Postulante::find($request->id);
      if($request->pais){
        $postulante->id_pais = $request->pais;
        $postulante->direccion = $request->direccion;
      }else{
        $postulante->ubigeo_residencia = $request->ubigeo_residencia;
        $postulante->direccion = $request->direccion;
      }

      $postulante->save();

      $this->response['tipo'] = 'info';
      $this->response['titulo'] = '!REGISTRO ACTUALIZADO!';
      $this->response['mensaje'] = 'La residencia del '.$postulante->nombres.' se actualizó.';
      $this->response['estado'] = true;
      $this->response['datos'] = $postulante;

        return response()->json($this->response, 200);
    }


    public function saveColegio(Request $request ) {

      $postulante = Postulante::find($request->id);
      $postulante->anio_egreso = $request->anio_egreso;
      $postulante->id_colegio = $request->colegio;
      $postulante->save();

      $this->response['tipo'] = 'info';
      $this->response['titulo'] = '!REGISTRO ACTUALIZADO!';
      $this->response['mensaje'] = 'Los dato del colegio de '.$postulante->nombres.' se actualizó.';
      $this->response['estado'] = true;
      $this->response['datos'] = $postulante;

        return response()->json($this->response, 200);
    }


    private function savePasos($nom, $num, $avan, $pos, $pro) {

      $pasos = null;
      $pasos = Paso::create([
          'nombre' => $nom,
          'nro' => $num,
          'avance' => $avan,
          'postulante' => $pos,
          'proceso' => $pro
      ]);
      $this->response['tipo'] = 'success';
      $this->response['titulo'] = 'PASO REGISTRADO';
      $this->response['mensaje'] = 'Proceso '.$pasos->nombre.' creado con exito';
      $this->response['estado'] = true;
      $this->response['datos'] = $pasos;

      return response()->json($this->response, 200);
    }



  //END PASO 1 PRE INSCRIPCION


  //REVISOR


  public function getPostulantesBiometrico(Request $request)
  {

      $query_where = [];
      $res = Ingresante::select(
        'postulante.id as id_postulante', 'postulante.nro_doc as dni',
        'postulante.primer_apellido', 'postulante.segundo_apellido',
        'postulante.nombres', 'programa.nombre as programa',
        'programa.area', 'modalidad.nombre as modalidad',
        'control_biometrico.codigo_ingreso as codigo'
      )
      ->join('postulante','postulante.nro_doc','resultados.dni_postulante')
      ->join('inscripciones','inscripciones.id_postulante','postulante.id')
      ->join('modalidad','modalidad.id','inscripciones.id_modalidad')
      ->join('programa','programa.id','inscripciones.id_programa')
      ->leftjoin('control_biometrico','control_biometrico.id_postulante','postulante.id')
      ->where('inscripciones.id_proceso','=',auth()->user()->id_proceso)
      ->where('resultados.id_proceso','=',auth()->user()->id_proceso)
      ->where('inscripciones.estado','=',0)
      ->where($query_where)
      ->where(function ($query) use ($request) {
          return $query
            ->orWhere('postulante.nro_doc', 'LIKE', '%' . $request->term . '%')
            ->orWhere('postulante.nombres', 'LIKE', '%' . $request->term . '%')
            ->orWhere('postulante.primer_apellido', 'LIKE', '%' . $request->term . '%')
            ->orWhere(DB::raw("CONCAT(postulante.nombres, ' ', postulante.primer_apellido, ' ', postulante.segundo_apellido)"), 'LIKE', '%' . $request->term . '%')
            ->orWhere(DB::raw("CONCAT(postulante.primer_apellido, ' ', postulante.segundo_apellido, ' ', postulante.nombres)"), 'LIKE', '%' . $request->term . '%');
      })->orderBy('programa.area','ASC')
      ->orderBy('programa.nombre','ASC')
      ->paginate(20);

      $this->response['estado'] = true;
      $this->response['datos'] = $res;
      return response()->json($this->response, 200);
  }


  public function actualizarDatos(Request $request) {


      $registroActual = Postulante::find($request->id);
      $cambios = [];

      $fillable = ['primer_apellido', 'segundo_apellido', 'apellido_casada', 'nombres', 'sexo', 'fec_nacimiento'];

      foreach ($fillable as $campo) {
          if ($registroActual->$campo != $request->$campo) {
              $cambios[$campo] = [
                  'anterior' => $registroActual->$campo,
                  'nuevo' => $request->$campo,
              ];
              $registroActual->$campo = $request->$campo;
          }
      }

      foreach ($cambios as $campo => $valores) {
        if($valores['nuevo'] != null){
          $this->saveCambios('usuarios',$campo, $valores['anterior'], $valores['nuevo'], $request->id);
        }
      }

      $registroActual->save();

      $this->response['tipo'] = 'success';
      $this->response['titulo'] = 'REGISTRO ACTUALIZADO';
      $this->response['estado'] = true;
      return response()->json($this->response, 200);
  }


  public function actualizarDatosIngresante(Request $request) {

    $registroActual = Postulante::find($request->id);
    $registroActual->nombres = $this->safeUpper($request->nombres);
    $registroActual->primer_apellido = $this->safeUpper($request->paterno);
    $registroActual->segundo_apellido = $this->safeUpper($request->materno);
    $registroActual->sexo = $request->sexo;
    $registroActual->tipo_doc = $request->tipo_doc;
    $registroActual->fec_nacimiento = $request->fec_nacimiento;
    $registroActual->save();

    $this->response['tipo'] = 'success';
    $this->response['titulo'] = 'REGISTRO ACTUALIZADO';
    $this->response['estado'] = true;
    return response()->json($this->response, 200);
}

  private function saveCambios($tabla, $campo, $anterior, $nuevo, $id ){
    $cambio = Cambio::create([
      'tabla' => $tabla,
      'campo' => $campo,
      'valor_anterior' => $anterior,
      'valor_nuevo' => $nuevo,
      'id_usuario' => auth()->id(),
      'id_registro' => $id
    ]);
  }


  //CRUD
  public function getPostulantesAdmin(Request $request)
  {
    $query_where = [];

    $res = Postulante::select(
      'id', 'tipo_doc', 'nro_doc', 'primer_apellido', 'segundo_apellido', 'apellido_casada', 'nombres', 'sexo', 'fec_nacimiento',
      'ubigeo_nacimiento', 'ubigeo_residencia', 'celular', 'email', 'estado_civil','direccion','anio_egreso',
      'correo_institucional', 'cod_orcid', 'observaciones', 'id_colegio',
    )
    ->where($query_where)
    ->where(function ($query) use ($request) {
        return $query
            ->orWhere('nro_doc', 'LIKE', '%' . $request->term . '%')
            ->orWhere('email', 'LIKE', '%' . $request->term . '%')
            ->orWhere('celular', 'LIKE', '%' . $request->term . '%')
            ->orWhere(DB::raw("CONCAT(nombres, ' ', primer_apellido, ' ', segundo_apellido)"), 'LIKE', '%' . $request->term . '%')
            ->orWhere(DB::raw("CONCAT(primer_apellido, ' ', segundo_apellido, ' ', nombres)"), 'LIKE', '%' . $request->term . '%');
    })
    ->paginate(20);

    $this->response['estado'] = true;
    $this->response['datos'] = $res;
    return response()->json($this->response, 200);
  }



  public function savePostulanteAdmin(Request $request ) {

        $modalidad = null;
        if (!$request->id) {
          $postulante = Postulante::create([
            'primer_apellido' => $this->safeUpper($request->primer_apellido),
            'segundo_apellido' => $this->safeUpper($request->segundo_apellido),
            'apellido_casada' => $this->safeUpper($request->apellido_casada),
            'nombres' => $this->safeUpper($request->nombres),
            'sexo' => $request->sexo,
            'fec_nacimiento' => $request->fec_nacimiento,
            'ubigeo_nacimiento' => $request->ubigeo_nacimiento,
            'ubigeo_residencia' => $request->ubigeo_residencia,
            'celular' => $request->celular,
            'email' => $request->correo,
            'estado_civil' => $request->estado_civil,
            'direccion' => $request->direccion,
            'anio_egreso' => $request->egreso,
            'nro_doc' => $request->nro_doc,
            'nro_doc_opcional' => strlen($request->nro_doc) > 8 ? $request->nro_doc : null,
            'tipo_doc'=> $request->tipo_doc,
            'observaciones' => $request->observaciones,
            'id_colegio' => $request->colegio,
          ]);
          $this->response['tipo'] = 'success';
          $this->response['titulo'] = 'REGISTRO NUEVO';
          $this->response['mensaje'] = 'Postulante '.$postulante->nombres.' creado con exito';
          $this->response['estado'] = true;
          $this->response['datos'] = $postulante;
      } else {
          $temp = Postulante::find($request->id);
          $postulante = Postulante::find($request->id);
          $postulante->tipo_doc = $request->tipo_doc;
          $postulante->primer_apellido = $this->safeUpper($request->primer_apellido);
          $postulante->segundo_apellido = $this->safeUpper($request->segundo_apellido);
          $postulante->apellido_casada = $this->safeUpper($request->apellido_casada);
          $postulante->nombres = $this->safeUpper($request->nombres);
          $postulante->sexo = $request->sexo;
          $postulante->fec_nacimiento = $request->fec_nacimiento;
          $postulante->ubigeo_nacimiento = $request->ubigeo_nacimiento;
          $postulante->ubigeo_residencia = $request->ubigeo_residencia;
          $postulante->celular = $request->celular;
          $postulante->email = $request->correo;
          $postulante->estado_civil = $request->estado_civil;
          $postulante->direccion = $request->direccion;
          $postulante->anio_egreso = $request->egreso;
          $postulante->nro_doc = $request->nro_doc;
          $postulante->nro_doc_opcional = strlen($request->nro_doc) > 8 ? $request->nro_doc : null;
          $postulante->observaciones = $request->observaciones;
          $postulante->id_colegio = $request->colegio;
          $postulante->id_usuario = auth()->id();
          $postulante->save();

          if( $temp == $postulante ) {
            $this->response['estado'] = false;
          }else
          {
            $this->response['tipo'] = 'info';
            $this->response['titulo'] = '!REGISTRO ACTUALIZADO!';
            $this->response['mensaje'] = 'Datos del '.$postulante->nombres.' actualizados';
            $this->response['estado'] = true;
            $this->response['datos'] = $postulante;
          }

        }

    return response()->json($this->response, 200);
  }

  public function deleteModalidad($id){
    $modalidad = Modalidad::find($id);
    $p = $modalidad;
    $modalidad->delete();

    $this->response['titulo'] = '!REGISTRO ELIMINADO!';
    $this->response['mensaje'] = 'MODALIDAD '.$p->nombre.' ELIMINADA CON EXITO';
    $this->response['estado'] = true;
    $this->response['datos'] = $p;
    return response()->json($this->response, 200);
  }

  public function participa($dni){
    $existeRegistro = DB::table('puntajes')
      ->where('dni', $dni)
      ->where('apto', 'SI')
      ->exists();
    $sancionados = DB::table('sancionados')
      ->where('dni', $dni)
      ->exists();
    if($existeRegistro || $sancionados ){
      $this->response['estado'] = 0;
      return response()->json($this->response, 200);
    }else {
      $this->response['estado'] = 1;
      return response()->json($this->response, 200);
    }
  }


  public function getDataPrisma($dni)
  {
      $url = "https://erpprisma.com/rucdni/l_dni.php?dni=" . $dni;

      $response = Http::get($url);
      $data = explode("|", $response->body());

      if(count($data) >= 5){
          $resultado = [
            'dni' => $data[1],
            'nombre' => $data[2],
            'paterno' => $data[3],
            'materno' => $data[4],
        ];
        $this->response['datos'] = $resultado;
        $this->response['estado'] = true;
        return response()->json($this->response, 200);
      }
      else{
        $this->response['estado'] = false;
        return response()->json($this->response, 200);
      }

  }

  public function registrarCarreras(Request $request){

    $postulante = Postulante::where('nro_doc', $request->dni)->first();
    if($postulante){
      $postulante->carreras_previas = count($request->carreras);
      $postulante->save();
    }

    foreach ($request->carreras as $item) {
      $carrera = CarrerasPrevias::firstOrNew([
          'dni_postulante' => $request->dni,
          'cod_car' => $item['careerId']
      ], [
          'nombre' => $item['career'],
          'fecha' => now(),
          'codigo' => $item['code'],
          'condicion' => $item['cond1tion']
      ]);

      if (!$carrera->exists) {
          $carrera->save();
      }
  }

    $this->response['estado'] = true;
    return response()->json($this->response, 200);

  }

  public function verificarPadres (Request $request){
      $cantidad = Apoderado::join('postulante as pos', 'apoderado.id_postulante', '=', 'pos.id')
      ->whereIn('apoderado.nro_documento', [$request->dnipadre, $request->dnimadre])
      ->where('pos.nro_doc', $request->dni)
      ->count();

      return true;

  }


  public function getCarrerasPrevias(Request $request)
  {
      $participante = $request->input('participante', null);
      $formState = $request->input('formState', null);
      $dni = $participante ? $participante['dni'] : ($formState ? $formState : null);

      if (!$dni) {
          return response()->json([
              'anteriores' => [],
              'loading' => false,
              'modalSancionado' => false,
              'confirmacion' => false,
              'message' => 'No se proporcionaron datos válidos'
          ], 400);
      }

      $payload = [ 'doc_' => $dni, 'nom_' => 'DIRECCIÓN', 'app_' => 'ADMISIÓN', 'apm_' => 'UNAP'];

      try {
          $response = Http::timeout(5)->withHeaders([
              'Content-Type' => 'application/json'
          ])->post('https://service2.unap.edu.pe/TieneCarrerasPrevias/', $payload);

          $data = $response->json();
      } catch (\Exception $e) {
          return response()->json([
              'anteriores' => [],
              'loading' => false,
              'modalSancionado' => false,
              'confirmacion' => false,
              'message' => 'Servicio no disponible'
          ]);
      }

      if ((is_array($data) || $data instanceof Countable) && count($data) > 0) {
          foreach ($data as $item) {
              CarrerasPrevias::updateOrCreate(
                  [
                      'dni_postulante' => $dni,
                      'cod_car' => $item['careerId'],
                  ],
                  [
                      'codigo' => $item['code'],
                      'nombre' => $item['name'],
                      'condicion' => $item['cond1tion'],
                  ]
              );
          }

          return response()->json([
              'anteriores' => $data,
              'loading' => false,
              'modalSancionado' => false,
              'confirmacion' => false,
              'message' => 'Tiene carreras previas'
          ]);
      }

      return response()->json([
          'anteriores' => [],
          'loading' => false,
          'modalSancionado' => false,
          'confirmacion' => false,
          'message' => 'No tiene carreras previas'
      ]);
  }


    //segundas
    public function savePostulanteSegundas(Request $request) {
        DB::beginTransaction();
        try {
            $solo_unapellido = $request->segundo_apellido === null ? 0 : 1;

            if (!$request->id) {
                // Crear nuevo postulante
                $postulante = Postulante::create([
                    'tipo_doc' => $request->tipo_doc,
                    'nro_doc' => $request->nro_doc,
                    'nro_doc_opcional' => strlen($request->nro_doc) > 8 ? $request->nro_doc : null,
                    'ubigeo_nacimiento' => $request->ubigeo_nacimiento,
                    'ubigeo_residencia' => $request->ubigeo_residencia,
                    'sexo' => $request->sexo,
                    'estado_civil' => $request->estado_civil,
                    'primer_apellido' => $this->safeUpper($request->primer_apellido),
                    'segundo_apellido' => $this->safeUpper($request->segundo_apellido),
                    'solo_un_apellido' => $solo_unapellido,
                    'direccion'=> $request->direccion,
                    'anio_egreso'=> $request->egreso,
                    'nombres' => $this->safeUpper($request->nombres),
                    'email' => $request->correo,
                    'celular' => $request->celular,
                    'fec_nacimiento' => $request->fec_nacimiento,
                ]);

                $paso = Paso::firstOrCreate(
                    ['nombre' => 'REGISTRO DE DATOS PERSONALES SEGUNDAS', 'proceso' => $request->proceso],
                    ['nro' => 5, 'avance' => 80, 'postulante' => $postulante->id]
                );

                $this->response = [
                    'tipo' => 'success',
                    'titulo' => 'REGISTRO NUEVO',
                    'mensaje' => 'Proceso ' . $postulante->nombres . ' creado con éxito',
                    'estado' => true,
                    'datos' => $postulante
                ];
            } else {

                $postulante = Postulante::findOrFail($request->id);
                $original = clone $postulante;

                $postulante->update([
                    'tipo_doc' => $request->tipo_doc,
                    'nro_doc' => $request->nro_doc,
                    'nro_doc_opcional' => strlen($request->nro_doc) > 8 ? $request->nro_doc : null,
                    'ubigeo_nacimiento' => $request->ubigeo_nacimiento,
                    'ubigeo_residencia' => $request->ubigeo_residencia,
                    'sexo' => $request->sexo,
                    'estado_civil' => $request->estado_civil,
                    'anio_egreso' => $request->egreso,
                    'primer_apellido' => $this->safeUpper($request->primer_apellido),
                    'segundo_apellido' => $this->safeUpper($request->segundo_apellido),
                    'solo_un_apellido' => $solo_unapellido,
                    'nombres' => $this->safeUpper($request->nombres),
                    'email' => $request->correo,
                    'direccion' => $request->direccion,
                    'celular' => $request->celular,
                    'fec_nacimiento' => $request->fec_nacimiento,
                    'id_usuario' => auth()->id()
                ]);

                Paso::firstOrCreate(
                  ['nombre' => 'REGISTRO DE DATOS PERSONALES SEGUNDAS', 'proceso' => $request->proceso],
                  ['nro' => 5, 'avance' => 80, 'postulante' => $postulante->id]
                );

                if ($original->getAttributes() == $postulante->getAttributes()) {
                    $this->response['estado'] = false;
                } else {
                    $this->response = [
                        'tipo' => 'info',
                        'titulo' => '!REGISTRO MODIFICADO!',
                        'mensaje' => 'Datos de ' . $postulante->nombres . ' actualizados',
                        'estado' => true,
                        'datos' => $postulante
                    ];
                }
            }

            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'tipo' => 'error',
                'titulo' => 'ERROR',
                'mensaje' => 'Ocurrió un problema: ' . $e->getMessage(),
                'estado' => false
            ], 500);
        }

        return response()->json($this->response, 200);
    }

    /**
     * Buscar usuario por DNI para vincular con postulante.
     */
    public function buscarUsuarioPorDni(Request $request)
    {
        $request->validate(['dni' => 'required|string']);

        $user = \App\Models\User::where('dni', $request->dni)->first();

        if (!$user) {
            return response()->json([
                'estado' => false,
                'mensaje' => 'No se encontró un usuario con ese DNI',
            ]);
        }

        // Verificar si el DNI del usuario ya coincide con un postulante (vinculado)
        $postulanteVinculado = Postulante::where('nro_doc', $user->dni)->first();

        return response()->json([
            'estado' => true,
            'datos' => [
                'id' => $user->id,
                'dni' => $user->dni,
                'nombre' => $user->getFullNameAttribute(),
                'email' => $user->email,
                'id_rol' => $user->id_rol,
                'ya_vinculado' => $postulanteVinculado ? $postulanteVinculado->id : null,
            ],
        ]);
    }

    /**
     * Vincular un postulante con un usuario (revisor/admin).
     * La vinculación se hace seteando User.dni = Postulante.nro_doc,
     * ya que la relación User↔Postulante es por DNI.
     */
    public function vincularUsuario(Request $request)
    {
        $request->validate([
            'postulante_id' => 'required|integer|exists:postulante,id',
            'user_id' => 'required|integer|exists:users,id',
        ]);

        $postulante = Postulante::find($request->postulante_id);
        $user = \App\Models\User::find($request->user_id);

        // Verificar si el usuario ya tiene un DNI que corresponde a otro postulante
        if ($user->dni && $user->dni != $postulante->nro_doc) {
            $otroPostulante = Postulante::where('nro_doc', $user->dni)->first();
            if ($otroPostulante) {
                return response()->json([
                    'estado' => false,
                    'mensaje' => 'Este usuario ya tiene DNI ' . $user->dni . ' vinculado al postulante ID: ' . $otroPostulante->id,
                ]);
            }
        }

        // Vincular: setear el DNI del usuario = nro_doc del postulante
        $user->dni = $postulante->nro_doc;
        $user->save();

        return response()->json([
            'estado' => true,
            'mensaje' => 'Postulante vinculado correctamente con ' . $user->getFullNameAttribute() . ' (DNI: ' . $postulante->nro_doc . ')',
        ]);
    }

    public function exportarExcel(Request $request)
    {
        $datos = Postulante::select(
            'id', 'tipo_doc', 'nro_doc', 'primer_apellido', 'segundo_apellido', 'apellido_casada', 'nombres', 'sexo', 'fec_nacimiento',
            'ubigeo_nacimiento', 'ubigeo_residencia', 'celular', 'email', 'estado_civil','direccion','anio_egreso',
            'correo_institucional', 'cod_orcid', 'observaciones', 'id_colegio'
        )
        ->where(function ($query) use ($request) {
            if ($request->filled('term')) {
                $query->orWhere('nro_doc', 'LIKE', '%' . $request->term . '%')
                    ->orWhere('email', 'LIKE', '%' . $request->term . '%')
                    ->orWhere('celular', 'LIKE', '%' . $request->term . '%')
                    ->orWhere(DB::raw("CONCAT(nombres, ' ', primer_apellido, ' ', segundo_apellido)"), 'LIKE', '%' . $request->term . '%')
                    ->orWhere(DB::raw("CONCAT(primer_apellido, ' ', segundo_apellido, ' ', nombres)"), 'LIKE', '%' . $request->term . '%');
            }
        })
        ->get();

        return Excel::download(new TablaGenericaExport($datos, ['ID', 'Tipo Doc', 'Nro Doc', 'Paterno', 'Materno', 'Apellido Casada', 'Nombres', 'Sexo', 'F. Nacimiento', 'Ubigeo Nac.', 'Ubigeo Res.', 'Celular', 'Email', 'Estado Civil', 'Dirección', 'Año Egreso', 'Correo Inst.', 'ORCID', 'Observaciones', 'ID Colegio']), 'postulantes.xlsx');
    }

}
