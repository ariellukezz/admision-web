<?php

namespace Tests\Unit\Services\Auth;

use App\Services\Auth\InscripcionLookupService;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\TestCase;

class InscripcionLookupServiceTest extends TestCase
{
    public function test_builds_lookup_for_the_requested_process(): void
    {
        $idProceso = 2026;
        $documents = ['61279694'];
        $results = collect([
            (object) [
                'nro_doc' => '61279694',
                'nombre' => 'Proceso de admisión',
                'estado' => 'INSCRITO',
            ],
        ]);
        $query = Mockery::mock(Builder::class);

        DB::shouldReceive('table')
            ->once()
            ->with('inscripciones as ins')
            ->andReturn($query);

        $query->shouldReceive('join')
            ->once()
            ->with('postulante as pos', 'ins.id_postulante', '=', 'pos.id')
            ->andReturnSelf();
        $query->shouldReceive('join')
            ->once()
            ->with('procesos as pro', 'ins.id_proceso', '=', 'pro.id')
            ->andReturnSelf();
        $query->shouldReceive('where')
            ->once()
            ->with('ins.id_proceso', $idProceso)
            ->andReturnSelf();
        $query->shouldReceive('where')
            ->once()
            ->with('ins.estado', 0)
            ->andReturnSelf();
        $query->shouldReceive('whereIn')
            ->once()
            ->with('pos.nro_doc', $documents)
            ->andReturnSelf();
        $query->shouldReceive('select')
            ->once()
            ->with('pos.nro_doc', 'pro.nombre')
            ->andReturnSelf();
        $query->shouldReceive('selectRaw')
            ->once()
            ->with("CASE WHEN ins.estado = 0 THEN 'INSCRITO' ELSE 'OBSERVADO' END AS estado")
            ->andReturnSelf();
        $query->shouldReceive('orderBy')
            ->once()
            ->with('pro.nombre', 'asc')
            ->andReturnSelf();
        $query->shouldReceive('get')
            ->once()
            ->andReturn($results);

        $response = app(InscripcionLookupService::class)->buscarInscritos($idProceso, $documents);

        $this->assertInstanceOf(Collection::class, $response);
        $this->assertSame($results, $response);
    }

    public function test_builds_single_document_lookup_with_program_and_modality(): void
    {
        $idProceso = 34;
        $document = '61279694';
        $results = collect();
        $query = Mockery::mock(Builder::class);

        DB::shouldReceive('table')
            ->once()
            ->with('inscripciones as ins')
            ->andReturn($query);

        $query->shouldReceive('join')
            ->once()
            ->with('programa as pro', 'ins.id_programa', '=', 'pro.id')
            ->andReturnSelf();
        $query->shouldReceive('join')
            ->once()
            ->with('postulante as pos', 'ins.id_postulante', '=', 'pos.id')
            ->andReturnSelf();
        $query->shouldReceive('join')
            ->once()
            ->with('modalidad as moda', 'ins.id_modalidad', '=', 'moda.id')
            ->andReturnSelf();
        $query->shouldReceive('where')
            ->once()
            ->with('ins.id_proceso', $idProceso)
            ->andReturnSelf();
        $query->shouldReceive('where')
            ->once()
            ->with('ins.estado', 0)
            ->andReturnSelf();
        $query->shouldReceive('where')
            ->once()
            ->with('pos.nro_doc', $document)
            ->andReturnSelf();
        $query->shouldReceive('select')
            ->once()
            ->with(
                'pos.nro_doc as dni',
                'pro.nombre as programa',
                'moda.nombre as modalidad',
                'pro.area',
            )
            ->andReturnSelf();
        $query->shouldReceive('selectRaw')
            ->once()
            ->with("CASE WHEN ins.estado = 0 THEN 'INSCRITO' ELSE 'OBSERVADO' END AS estado")
            ->andReturnSelf();
        $query->shouldReceive('selectRaw')
            ->once()
            ->with("CASE WHEN pos.sexo = 1 THEN 'M' ELSE 'F' END AS sexo")
            ->andReturnSelf();
        $query->shouldReceive('orderBy')
            ->once()
            ->with('pro.nombre', 'asc')
            ->andReturnSelf();
        $query->shouldReceive('get')
            ->once()
            ->andReturn($results);

        $response = app(InscripcionLookupService::class)
            ->buscarInscripcionPorDni($idProceso, $document);

        $this->assertSame($results, $response);
    }

    public function test_verifies_each_document_for_the_requested_process(): void
    {
        $documents = ['61279694', '12345678'];
        $query = Mockery::mock(Builder::class);

        DB::shouldReceive('table')
            ->once()
            ->with('inscripciones as ins')
            ->andReturn($query);

        $query->shouldReceive('join')
            ->once()
            ->with('postulante as pos', 'ins.id_postulante', '=', 'pos.id')
            ->andReturnSelf();
        $query->shouldReceive('where')
            ->once()
            ->with('ins.id_proceso', 2026)
            ->andReturnSelf();
        $query->shouldReceive('where')
            ->once()
            ->with('ins.estado', 0)
            ->andReturnSelf();
        $query->shouldReceive('whereIn')
            ->once()
            ->with('pos.nro_doc', $documents)
            ->andReturnSelf();
        $query->shouldReceive('pluck')
            ->once()
            ->with('pos.nro_doc')
            ->andReturn(collect(['61279694']));

        $response = app(InscripcionLookupService::class)
            ->verificarInscritosEnLote(2026, $documents);

        $this->assertSame([
            ['dni' => '61279694', 'estado' => 1],
            ['dni' => '12345678', 'estado' => 0],
        ], $response);
    }
}
