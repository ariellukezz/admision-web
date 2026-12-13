<?php

namespace App\Services\Auth;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class InscripcionLookupService
{
    public function estaInscrito(int $idProceso, string $numeroDocumento): int
    {
        return (int) DB::table('inscripciones as ins') 
            ->join('postulante as pos', 'ins.id_postulante', '=', 'pos.id')
            ->where('ins.id_proceso', $idProceso)
            ->where('ins.estado', 0)
            ->where('pos.nro_doc', $numeroDocumento)
            ->exists();
    }

    /**
     * @param array<int, string> $numerosDocumento
     * @return Collection<int, object>
     */
    // public function buscarInscritos(int $idProceso, array $numerosDocumento): Collection
    // {
    //     return DB::table('inscripciones as ins')
    //         ->join('postulante as pos', 'ins.id_postulante', '=', 'pos.id')
    //         ->join('procesos as pro', 'ins.id_proceso', '=', 'pro.id')
    //         ->where('ins.id_proceso', $idProceso)
    //         ->where('ins.estado', 0)
    //         ->whereIn('pos.nro_doc', $numerosDocumento)
    //         ->select('pos.nro_doc', 'pro.nombre')
    //         ->selectRaw("CASE WHEN ins.estado = 0 THEN 'INSCRITO' ELSE 'OBSERVADO' END AS estado")
    //         ->orderBy('pro.nombre', 'asc')
    //         ->get();
    // }


    public function buscarInscritos(int $idProceso, array $numerosDocumento): Collection
{
    return DB::table('pos_temp as temp')
        ->whereIn('temp.dni', $numerosDocumento)
        ->select(
            'temp.dni as nro_doc',
            DB::raw('NULL as nombre')
        )
        ->selectRaw("'INSCRITO' AS estado")
        ->orderBy('temp.numero', 'asc')
        ->get();
}

    /**
     * @return Collection<int, object>
     */
    public function buscarInscripcionPorDni(int $idProceso, string $numeroDocumento): Collection
    {

        return DB::table('pos_temp as temp')
            ->where('temp.dni', $numeroDocumento)
            ->select(
                'temp.dni as dni',
                DB::raw('NULL as programa'),
                DB::raw('NULL as modalidad'),
                'temp.area as area'
            )
            ->selectRaw("'INSCRITO' AS estado")
            ->selectRaw("NULL AS sexo")
            ->get();

        // return DB::table('inscripciones as ins')
        //     ->join('programa as pro', 'ins.id_programa', '=', 'pro.id')
        //     ->join('postulante as pos', 'ins.id_postulante', '=', 'pos.id')
        //     ->join('modalidad as moda', 'ins.id_modalidad', '=', 'moda.id')
        //     ->where('ins.id_proceso', $idProceso)
        //     ->where('ins.estado', 0)
        //     ->where('pos.nro_doc', $numeroDocumento)
        //     ->select(
        //         'pos.nro_doc as dni',
        //         'pro.nombre as programa',
        //         'moda.nombre as modalidad',
        //         'pro.area',
        //     )
        //     ->selectRaw("CASE WHEN ins.estado = 0 THEN 'INSCRITO' ELSE 'OBSERVADO' END AS estado")
        //     ->selectRaw("CASE WHEN pos.sexo = 1 THEN 'M' ELSE 'F' END AS sexo")
        //     ->orderBy('pro.nombre', 'asc')
        //     ->get();
    }

    /**
     * @param array<int, string> $numerosDocumento
     * @return array<int, array{dni: string, estado: int}>
     */
    public function verificarInscritosEnLote(int $idProceso, array $numerosDocumento): array
    {
        $inscritos = DB::table('inscripciones as ins')
            ->join('postulante as pos', 'ins.id_postulante', '=', 'pos.id')
            ->where('ins.id_proceso', $idProceso)
            ->where('ins.estado', 0)
            ->whereIn('pos.nro_doc', $numerosDocumento)
            ->pluck('pos.nro_doc')
            ->map(fn ($dni) => (string) $dni)
            ->all();

        $inscritosPorDni = array_fill_keys($inscritos, true);

        return array_map(
            fn (string $dni) => [
                'dni' => $dni,
                'estado' => (int) isset($inscritosPorDni[$dni]),
            ],
            $numerosDocumento
        );
    }

    public function contarPorProceso(int $idProceso): ?array
    {
        $esProcesoCepreuna = DB::table('procesos as proceso')
            ->join('modalidad_proceso as modalidad', 'modalidad.id', '=', 'proceso.id_modalidad_proceso')
            ->where('proceso.id', $idProceso)
            ->where(function ($query) {
                $query->where('modalidad.nombre', 'LIKE', '%CEPREUNA%')
                    ->orWhere('proceso.nombre', 'LIKE', '%CEPREUNA%');
            })
            ->exists();

        if (! $esProcesoCepreuna) {
            return null;
        }

        $preinscritos = DB::table('pre_inscripcion')
            ->where('id_proceso', $idProceso)
            ->count();

        $inscritos = DB::table('inscripciones')
            ->where('id_proceso', $idProceso)
            ->where('estado', 0)
            ->count();

        return [
            'pre_inscritos' => (int) $preinscritos,
            'inscritos' => (int) $inscritos,
        ];
    }
}
