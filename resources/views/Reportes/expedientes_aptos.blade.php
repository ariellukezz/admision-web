<style>
    .aptos-title {
        margin: 0 0 8px;
        color: #0f172a;
        font-family: 'dejavusanscondensed', sans-serif;
        font-size: 12pt;
        text-align: center;
        text-transform: uppercase;
    }
    .aptos-table {
        width: 100%;
        border-collapse: collapse;
        font-family: 'dejavusanscondensed', sans-serif;
    }
    .aptos-table th {
        padding: 7px 5px;
        border-bottom: 1px solid #64748b;
        background: #e8eef5;
        color: #0f172a;
        font-size: 8pt;
        text-align: left;
    }
    .aptos-table td {
        padding: 6px 5px;
        border-bottom: 1px solid #cbd5e1;
        color: #1e293b;
        font-size: 8pt;
    }
    .aptos-table tbody tr:nth-child(even) {
        background: #f8fafc;
    }
    .aptos-number {
        width: 35px;
        text-align: center !important;
    }
    .aptos-code, .aptos-dni {
        width: 90px;
        text-align: center;
    }
    .aptos-empty {
        padding: 24px;
        color: #64748b;
        text-align: center;
    }
</style>

<h2 class="aptos-title">
    Programa de estudios: {{ $programa }}
    @if ($postulantes->isNotEmpty())
        <br><small>{{ $postulantes->count() }} postulantes aptos</small>
    @endif
</h2>

<table class="aptos-table">
    <thead>
        <tr>
            <th class="aptos-number">N°</th>
            <th class="aptos-code">Código</th>
            <th>Programa</th>
            <th>Primer apellido</th>
            <th>Segundo apellido</th>
            <th class="aptos-dni">N° documento</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($postulantes->values() as $dato)
            <tr>
                <td class="aptos-number">{{ $loop->iteration }}</td>
                <td class="aptos-code">{{ $dato->codigo }}</td>
                <td>{{ $dato->programa }}</td>
                <td>{{ $dato->primer_apellido }}</td>
                <td>{{ $dato->segundo_apellido }}</td>
                <td class="aptos-dni">{{ $dato->nro_doc }}</td>
            </tr>
        @empty
            <tr>
                <td colspan="6" class="aptos-empty">No se encontraron postulantes.</td>
            </tr>
        @endforelse
    </tbody>
</table>
