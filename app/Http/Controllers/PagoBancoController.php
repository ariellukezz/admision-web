<?php

namespace App\Http\Controllers;
use App\Models\PagoBanco;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use App\Models\PagoOTI;
use Carbon\Carbon;
use DB;

class PagoBancoController extends Controller
{

  public function getComprobantesDNI(Request $request){
    $res = PagoBanco::select([
        'banco_pagos.secuencia',
        \DB::raw('SUBSTRING(banco_pagos.num_doc, 8, 8) AS dni'),
        \DB::raw('SUBSTRING(banco_pagos.concepto, 7, 2) AS concepto'),
        'banco_pagos.imp_pag', 'banco_pagos.fch_pag', 'banco_pagos.nom_cli',
        'banco_pagos.estado', 'banco_pagos.fecha_usado', 'banco_pagos.id_usuario', 'banco_pagos.id_proceso',
        'procesos.nombre as proceso', 'procesos.id_modalidad_proceso'

    ])
    ->leftjoin('procesos','procesos.id','banco_pagos.id_proceso')
    ->where(\DB::raw('SUBSTRING(num_doc, 8, 8)'), '=', $request->dni)
    ->where('banco_pagos.fch_pag', '>', '2025-01-01')
    ->get();

    $this->response['estado'] = true;
    $this->response['datos'] = $res;
    return response()->json($this->response, 200);
  }


  public function getComprobantesSecuencia(Request $request){
    $res = PagoBanco::select([
        'banco_pagos.secuencia',
        \DB::raw('SUBSTRING(banco_pagos.num_doc, 8, 8) AS dni'),
        \DB::raw('SUBSTRING(banco_pagos.concepto, 7, 2) AS concepto'),
        'banco_pagos.imp_pag', 'banco_pagos.fch_pag', 'banco_pagos.nom_cli',
        'banco_pagos.estado', 'banco_pagos.fecha_usado', 'banco_pagos.id_usuario', 'banco_pagos.id_proceso',
        'procesos.nombre as proceso', 'procesos.id_modalidad_proceso'

    ])
    ->leftjoin('procesos','procesos.id','banco_pagos.id_proceso')
    ->where('banco_pagos.secuencia', '=', $request->secuencia)
    ->where('banco_pagos.fch_pag', '>', '2025-01-01')
    ->get();

    $this->response['estado'] = true;
    $this->response['datos'] = $res;
    return response()->json($this->response, 200);
  }


  public function verificarComprobanteProceso(Request $request){

    $comprobante = PagoBanco::where('fch_pag', $request['comp']['fch_pag'])
    ->where('secuencia', $request['comp']['secuencia'])
    ->first();

    if (!$comprobante) {
      $this->response['type'] = 'error';
      $this->response['titulo'] = '!ERROR!';
      $this->response['mensaje'] = 'No se encontró el comprobante';
      $this->response['estado'] = false;
      return response()->json($this->response, 404);
    }

    if($comprobante->id_usuario == auth()->id() || !$comprobante->id_usuario){

      if( $request['comp']['estado'] == 1 ){
        $comprobante->estado = 0;
        $comprobante->fecha_usado = null;
        $comprobante->id_proceso =  null;
        $comprobante->id_usuario = auth()->id();
        $comprobante->dni_postulante = null;
      }else{
        if( $request['comp']['estado'] == 0 ){
          $comprobante->estado = 1;
          $comprobante->fecha_usado = date('Y-m-d H:i:s');
          $comprobante->id_proceso = auth()->user()->id_proceso;
          $comprobante->id_usuario = auth()->id();
          $comprobante->dni_postulante = $request['comp']['dni'];
        }
      }

      $comprobante->save();

      $this->response['type'] = 'success';
      $this->response['titulo'] = '!COMPROBANTE ACTUALIZADO!';
      $this->response['mensaje'] = '';
      $this->response['estado'] = true;
      $this->response['datos'] = $comprobante;
    }else{
      $this->response['type'] = 'error';
      $this->response['titulo'] = '!ERROR AL ACTUALIZAR!';
      $this->response['mensaje'] = 'OTRO USUARIO YA MODIFICÓ ESTE COMPROBANTE';
      $this->response['estado'] = true;
      $this->response['datos'] = $comprobante;
    }

    return response()->json($this->response, 200);
  }




  public function getComprobanteConcepto($secuencia)
  {
      $database2 = 'mysql_secondary';

      // Usar bindings para evitar inyección SQL
      $res = DB::connection($database2)->select("SELECT * FROM banco_pagos_admision WHERE secuencia = ?", [$secuencia]);

      // Preparar la respuesta
      $this->response['estado'] = true;
      $this->response['datos'] = $res;

      // Devolver la respuesta en formato JSON
      return response()->json($this->response, 200);
  }


  public function getPagosAdmision(Request $request)
  {
    $term = trim((string) $request->input('term', ''));
    $res = PagoBanco::select(
        'num_mat',
        'num_doc',
        'secuencia',
        DB::raw('SUBSTRING(concepto, -3) AS concepto'),
        DB::raw('SUBSTRING(num_doc, -8) AS dni'),
        'imp_pag',
        'fch_pag',
        'nom_cli',
        'id'
      )
      ->where(function ($query) use ($term) {
          return $query
              ->orWhere('secuencia', 'LIKE', '%' . $term . '%')
              ->orWhere('nom_cli', 'LIKE', '%' . $term . '%')
              ->orWhere(DB::raw('SUBSTRING(num_doc, -8)'), 'LIKE', '%' . $term . '%');
      })->orderByDesc('id')
      ->paginate(50);

    $this->response['estado'] = true;
    $this->response['datos'] = $res;
    return response()->json($this->response, 200);

  }

  public function buscarPostulantePago(Request $request)
  {
    $datos = $request->validate(['dni' => ['required', 'regex:/^\d{8}$/']]);
    $postulante = DB::table('postulante')
      ->select('nro_doc as dni', 'nombres', 'primer_apellido as paterno', 'segundo_apellido as materno')
      ->where('nro_doc', $datos['dni'])
      ->first();

    if (!$postulante) {
      return response()->json(['estado' => false, 'mensaje' => 'No se encontró un postulante con ese DNI.'], 404);
    }

    return response()->json(['estado' => true, 'datos' => $postulante]);
  }

  public function registrarPagoManual(Request $request)
  {
    $datos = $request->validate([
      'dni' => ['required', 'regex:/^\d{8}$/', 'exists:postulante,nro_doc'],
      'fecha' => ['required', 'date_format:Y-m-d'],
      'hora' => ['required', 'date_format:H:i'],
      'secuencia' => ['required', 'string', 'max:40'],
      'concepto' => ['required', 'in:00000026,00000039,00000028,00000027'],
      'monto' => ['required', 'numeric', 'gt:0', 'max:999999.99'],
    ]);

    $baseDatosPrincipal = DB::connection('mysql');
    $postulante = $baseDatosPrincipal->table('postulante')->where('nro_doc', $datos['dni'])->first();
    $existe = $baseDatosPrincipal->table('banco_pagos')
      ->where('secuencia', $datos['secuencia'])
      ->whereRaw('RIGHT(num_doc, 8) = ?', [$datos['dni']])
      ->exists();

    if ($existe) {
      return response()->json(['estado' => false, 'mensaje' => 'Ya existe un pago con esa secuencia y DNI.'], 422);
    }

    try {
      $baseDatosPrincipal->table('banco_pagos')->insert([
        'cod_uni' => '',
        'num_mat' => '',
        'secuencia' => $datos['secuencia'],
        'tip_doc' => '',
        'situacion' => '',
        'concepto' => $datos['concepto'],
        'tip_per' => '',
        'sede' => '',
        'num_doc' => $datos['dni'],
        'imp_pag' => $datos['monto'],
        'tip_pag' => '',
        'for_pag' => '',
        'fch_pag' => $datos['fecha'],
        'hra_pag' => $datos['hora'].':00',
        'cod_caj' => '',
        'cod_age' => '',
        'num_che' => '',
        'cod_ban' => '',
        'con_pag' => '',
        'fch_env' => null,
        'nom_cli' => trim($postulante->primer_apellido.' '.$postulante->segundo_apellido.' '.$postulante->nombres),
        'cuenta' => '',
        'ano_aca' => now()->format('Y'),
        'per_aca' => '',
        'estado' => 0,
        'fecha_usado' => null,
        'id_usuario' => null,
        'id_proceso' => null,
        'dni_postulante' => $datos['dni'],
        'created_at' => now(),
        'updated_at' => now(),
      ]);
    } catch (\Throwable $exception) {
      report($exception);
      return response()->json([
        'estado' => false,
        'mensaje' => 'No se pudo guardar el pago. Revisa los datos y vuelve a intentarlo.',
      ], 500);
    }

    return response()->json(['estado' => true, 'mensaje' => 'Pago registrado correctamente.']);
  }

  public function vincularPagosPorDni()
  {
    $db = DB::connection('mysql');
    $proceso = (int) auth()->user()->id_proceso;
    $conceptos = ['00000026', '00000027', '00000028', '00000039'];
    $desde = '2026-12-01';
    $bancoRegistrados = 0;
    $cajaRegistrados = 0;
    $serviciosFallidos = 0;

    try {
      $pagosBanco = $db->table('banco_pagos as bp')
        ->join('postulante as p', DB::raw('RIGHT(bp.num_doc, 8)'), '=', 'p.nro_doc')
        ->join('inscripciones as ins', 'ins.id_postulante', '=', 'p.id')
        ->where('bp.fch_pag', '>=', '2026-12-01')
        ->whereIn('bp.concepto', $conceptos)
        ->where('ins.id_proceso', $proceso)
        ->where('ins.estado', 0)
        ->select('bp.secuencia', 'bp.imp_pag', 'bp.fch_pag', 'bp.concepto', 'p.nro_doc', 'ins.id_programa')
        ->distinct()
        ->get();

      $dnis = [];
      foreach ($pagosBanco as $pago) {
        $dnis[$pago->nro_doc] = true;
        $yaVinculado = $db->table('pagos_general')->where('operacion', $pago->secuencia)->exists();
        if (!$yaVinculado) {
          $medicoPermitido = $pago->concepto !== '00000039' || in_array((int) $pago->id_programa, [16, 38], true);
          if (!$medicoPermitido) continue;

          $db->table('pagos_general')->insert([
            'dni' => $pago->nro_doc,
            'operacion' => $pago->secuencia,
            'fecha' => $pago->fch_pag,
            'monto' => $pago->imp_pag,
            'medio' => 'Banco',
            'proceso' => $proceso,
          ]);
          $db->table('banco_pagos')->where('secuencia', $pago->secuencia)
            ->whereRaw('RIGHT(num_doc, 8) = ?', [$pago->nro_doc])
            ->update(['dni_postulante' => $pago->nro_doc]);
          $bancoRegistrados++;
        }
      }

      foreach (array_keys($dnis) as $dni) {
        try {
          $response = Http::timeout(6)->acceptJson()->get(
            'http://tesoreria.unap.edu.pe/services/document/',
            ['w' => $dni, 'd' => $desde]
          );
          if (!$response->successful() || !is_array($response->json('data'))) {
            $serviciosFallidos++;
            continue;
          }

          $programas = $db->table('inscripciones')
            ->join('postulante', 'postulante.id', '=', 'inscripciones.id_postulante')
            ->where('postulante.nro_doc', $dni)
            ->where('inscripciones.id_proceso', $proceso)
            ->where('inscripciones.estado', 0)
            ->pluck('inscripciones.id_programa')
            ->map(fn ($id) => (int) $id)
            ->all();

          foreach ($response->json('data') as $item) {
            $operacion = trim((string) ($item['paymentTitle'] ?? ''));
            $fecha = $item['paymentDatetime'] ?? null;
            $monto = (float) ($item['paymentAmount'] ?? 0);
            if (!$operacion || !$fecha || $monto <= 0 || $db->table('pagos_general')->where('operacion', $operacion)->exists()) continue;

            $conceptoCaja = trim((string) ($item['concepto'] ?? $item['description'] ?? $item['paymentConcept'] ?? ''));
            $esMedico = str_contains($conceptoCaja, '039') || ($monto >= 30 && $monto <= 31.99);
            $esCarpeta = str_contains($conceptoCaja, '028') || ($monto >= 20 && $monto <= 21.99);
            $esDerechoAdmision = preg_match('/(?:026|027)/', $conceptoCaja) === 1 || ($monto >= 200 && $monto <= 201.99);
            if ($esMedico && !array_intersect($programas, [16, 38])) continue;
            if (!$esMedico && !$esCarpeta && !$esDerechoAdmision) continue;

            $db->table('pagos_general')->insert([
              'dni' => $dni,
              'operacion' => $operacion,
              'fecha' => $fecha,
              'monto' => $item['paymentAmount'],
              'medio' => 'Caja',
              'proceso' => $proceso,
            ]);
            $cajaRegistrados++;
          }
        } catch (\Throwable $exception) {
          $serviciosFallidos++;
          report($exception);
        }
      }

      return response()->json([
        'estado' => true,
        'actualizados' => $bancoRegistrados + $cajaRegistrados,
        'banco' => $bancoRegistrados,
        'caja' => $cajaRegistrados,
        'servicios_fallidos' => $serviciosFallidos,
        'desde' => $desde,
      ]);
    } catch (\Throwable $exception) {
      report($exception);
      return response()->json([
        'estado' => false,
        'mensaje' => 'No se pudieron vincular los pagos en la base de datos principal.',
      ], 500);
    }
  }

  public function actualizarPagosAdmision()
  {
    $ultimaFecha = DB::table('banco_pagos')->max('fch_pag');
    $desde = $ultimaFecha
      ? Carbon::parse($ultimaFecha)->subDays(2)->toDateString()
      : now()->subDays(90)->toDateString();

    $sincronizados = 0;
    $fechaultimaActualizacion = now();
    $columnasAActualizar = [
      'cod_uni', 'num_mat', 'tip_doc', 'situacion', 'concepto', 'tip_per', 'sede',
      'imp_pag', 'tip_pag', 'for_pag', 'fch_pag', 'hra_pag', 'cod_caj', 'cod_age',
      'num_che', 'cod_ban', 'con_pag', 'fch_env', 'nom_cli', 'cuenta', 'ano_aca',
      'per_aca', 'updated_at',
    ];

    $mysqli = null;
    try {
      $conexion = config('database.connections.mysql_third');
      $mysqli = new \mysqli(
        $conexion['host'],
        $conexion['username'],
        $conexion['password'],
        $conexion['database'],
        (int) $conexion['port']
      );
      $mysqli->set_charset('utf8');
      $fechaSql = "'".$mysqli->real_escape_string($desde)."'";
      $ultimoPago = null;

      do {
        $cursorSql = '';
        if ($ultimoPago) {
          $ultimaFechaSql = "'".$mysqli->real_escape_string((string) $ultimoPago['fch_pag'])."'";
          $ultimaSecuenciaSql = "'".$mysqli->real_escape_string((string) $ultimoPago['secuencia'])."'";
          $ultimoDocumentoSql = "'".$mysqli->real_escape_string((string) $ultimoPago['num_doc'])."'";
          $cursorSql = " AND (fch_pag > {$ultimaFechaSql}
            OR (fch_pag = {$ultimaFechaSql} AND (
              secuencia > {$ultimaSecuenciaSql}
              OR (secuencia = {$ultimaSecuenciaSql} AND num_doc > {$ultimoDocumentoSql})
            )))";
        }

        // SQL directo para compatibilidad con el proxy MySQL (evita error 1615
        // al preparar consultas remotas); cada lectura queda limitada a 500 filas.
        $sql = "SELECT
          cod_uni, num_mat, secuencia, tip_doc, situacion, concepto,
          tip_per, sede, num_doc, imp_pag, tip_pag, for_pag,
          CASE WHEN fch_pag = '0000-00-00' OR fch_pag = '0000-00-00 00:00:00'
            THEN NULL ELSE fch_pag END AS fch_pag,
          hra_pag, cod_caj, cod_age, num_che, cod_ban, con_pag,
          CASE WHEN fch_env = '0000-00-00' OR fch_env = '0000-00-00 00:00:00'
            THEN NULL ELSE fch_env END AS fch_env,
          nom_cli, cuenta, ano_aca, per_aca, estado, fecha_usado
        FROM banco_pagos_admision
        WHERE concepto IN ('00000026', '00000039', '00000028', '00000027')
          AND fch_pag > {$fechaSql}{$cursorSql}
        ORDER BY fch_pag ASC, secuencia ASC, num_doc ASC
        LIMIT 500";

        $resultado = $mysqli->query($sql);
        $pagos = $resultado->fetch_all(MYSQLI_ASSOC);
        $resultado->free();

        if ($pagos === []) {
          break;
        }

        $lote = [];
        foreach ($pagos as $pago) {
          $fechaUsado = in_array($pago['fecha_usado'], ['0000-00-00', '0000-00-00 00:00:00'], true)
            ? null
            : $pago['fecha_usado'];

          $lote[] = [
            'cod_uni' => $pago['cod_uni'],
            'num_mat' => $pago['num_mat'],
            'secuencia' => $pago['secuencia'],
            'tip_doc' => $pago['tip_doc'],
            'situacion' => $pago['situacion'],
            'concepto' => $pago['concepto'],
            'tip_per' => $pago['tip_per'],
            'sede' => $pago['sede'],
            'num_doc' => $pago['num_doc'],
            'imp_pag' => $pago['imp_pag'],
            'tip_pag' => $pago['tip_pag'],
            'for_pag' => $pago['for_pag'],
            'fch_pag' => $pago['fch_pag'],
            'hra_pag' => $pago['hra_pag'],
            'cod_caj' => $pago['cod_caj'],
            'cod_age' => $pago['cod_age'],
            'num_che' => $pago['num_che'],
            'cod_ban' => $pago['cod_ban'],
            'con_pag' => $pago['con_pag'],
            'fch_env' => $pago['fch_env'],
            'nom_cli' => $pago['nom_cli'],
            'cuenta' => $pago['cuenta'],
            'ano_aca' => $pago['ano_aca'],
            'per_aca' => $pago['per_aca'],
            // Estado y asignación locales se conservan cuando el pago ya existe.
            'estado' => (string) $pago['estado'] === '1' ? 1 : 0,
            'fecha_usado' => $fechaUsado,
            'id_usuario' => null,
            'id_proceso' => null,
            'dni_postulante' => null,
            'created_at' => $fechaultimaActualizacion,
            'updated_at' => $fechaultimaActualizacion,
          ];
        }

        DB::table('banco_pagos')->upsert(
          $lote,
          ['secuencia', 'num_doc'],
          $columnasAActualizar
        );
        $sincronizados += count($lote);
        $ultimoPago = end($pagos);
      } while (count($pagos) === 500);
      $mysqli->close();
    } catch (\Throwable $exception) {
      if ($mysqli instanceof \mysqli) {
        $mysqli->close();
      }
      report($exception);

      return response()->json([
        'estado' => false,
        'mensaje' => 'No se pudo actualizar la tabla local de pagos desde la tercera conexión.',
      ], 503);
    }

    return response()->json([
      'estado' => true,
      'desde' => $desde,
      'sincronizados' => $sincronizados,
    ]);

  }

  public function getPagosOTI(Request $request)
  {
    $query_where = [];
   // array_push($query_where, ['filial.cod_dep', '=', 'provincia.cod_dep']);
    $res = PagoOTI::on('mysql_secondary')
    ->where(function ($query) use ($request) {
        $query->orWhere('secuencia', 'LIKE', '%' . $request->term . '%')
              ->orWhereRaw("RIGHT(num_doc, 8) LIKE ?", ["%{$request->term}%"])
              ->orWhere('nom_cli', 'LIKE', '%' . $request->term . '%');
    })
    ->paginate(50);

    $this->response['estado'] = true;
    $this->response['datos'] = $res;
    return response()->json($this->response, 200);

    $estudiantes = PagoOTI::on('mysql_secondary')->get();

  }








}
